# Cold-Chain Alert Engine (Laravel 13 · MySQL · Redis queues · Sanctum)

Multi-tenant backend: sensors post readings → queue evaluates tenant alert rules → state changes send **signed, retried webhooks**.

## 1. Setup

এই project-টি একটি complete Laravel 13 application। 

### প্রয়োজনীয় software

- PHP 8.3 বা তার বেশি (Laravel 13 এবং Composer setup-এর জন্য)
- Composer 2
- Node.js ও npm
- Docker Desktop এবং Docker Compose, অথবা local MySQL 8.4 ও Redis 7
- Git (GitHub clone পদ্ধতির জন্য)

### A. GitHub থেকে setup

```bash
git clone https://github.com/arif853/cold-chain-alert-engine.git
cd cold-chain-alert-engine
```

### B. ZIP download করে setup

1. GitHub repository-এর **Code > Download ZIP** থেকে ZIP download করুন।
2. ZIP-টি extract করুন।
3. Terminal-এ extracted project folder-এ যান।

Windows PowerShell:

```powershell
cd C:\path\to\cold-chain-alert-engine
```

macOS/Linux:

```bash
cd /path/to/cold-chain-alert-engine
```

### Dependencies ও environment

Project folder-এ terminal খুলুন এবং dependency install করুন:

```bash
composer install
npm install
```

Environment file তৈরি করুন:

```bash
# macOS/Linux
cp .env.example .env

# Windows PowerShell
Copy-Item .env.example .env
```

`php artisan key:generate` command দিয়ে application key তৈরি করুন।

```bash
php artisan key:generate
```

### Database ও Redis চালু করা

Docker ব্যবহার করলে:

```bash
docker compose up -d
```

`docker-compose.yml`-এর MySQL ও Redis credentials নিচের মতো `.env`-তে ব্যবহার করুন:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=cold_chain
DB_USERNAME=root
DB_PASSWORD=root

QUEUE_CONNECTION=redis
REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
REDIS_PASSWORD=null

WEBHOOK_ALLOW_PRIVATE=true
```

`phpredis` PHP extension না থাকলে Composer-এর `predis/predis` dependency ব্যবহার করতে `REDIS_CLIENT=predis` দিন।

Docker না ব্যবহার করলে locally MySQL 8.4 database `cold_chain` ও Redis 7 চালু করে আপনার MySQL/Redis credentials অনুযায়ী `.env` পরিবর্তন করুন।

Environment cache clear করুন, database migrate ও demo data seed করুন:

```bash
php artisan optimize:clear
php artisan migrate --seed
npm run build
```

Seed process দুইটি tenant তৈরি করবে এবং প্রতিটি tenant-এর sensor API key **একবার** terminal-এ দেখাবে। তাই key/credentials save করে রাখুন।

### Application চালানো

নিচের command আলাদা আলাদা terminal-এ চালান:

```bash
php artisan serve
php artisan queue:work redis --queue=readings,default --tries=1
php artisan queue:work redis --queue=webhooks
php artisan schedule:work
```

- `readings` worker sensor reading ও alert evaluation প্রক্রিয়া করে।
- `webhooks` worker webhook delivery ও retry চালায়।
- `schedule:work` প্রতি মিনিটে offline sensor check চালায়।

Tests চালাতে:

```bash
php artisan test
```

Demo accounts (password `password-123456`): `owner@acme.test`, `staff@acme.test`, `owner@globex.test`, `staff@globex.test`.
Create more tenants: `php artisan tenant:create "Name" owner@example.com`.

### Try the full flow
```bash
WEBHOOK_SECRET=whsec_demo_secret_123456 FAIL_FIRST=2 php -S 127.0.0.1:9000 tools/mock-receiver.php   # verifies signature, fails first 2 attempts
php tools/simulate-sensors.php --key=<acme sensor key> --sensors=fridge-01 --backfill=40 --spike=10:25
```
The backfill sends readings with past timestamps, so the 10-minute rule fires/resolves instantly. Watch the receiver log: one `alert.triggered`, 2 failed attempts, then success with the **same** `X-Event-Id`; later `alert.resolved`.
Then call `GET /api/webhook-deliveries` and `GET /api/alerts`. Import `Cold-Chain.postman_collection.json` (login stores token and tenant id).

## 2. Architecture

```
Sensor ──POST /api/readings (API key)──▶ [validate • tenant from key • 202] ──▶ queue:readings
                                                                                   │ ProcessReading (tenant-aware)
                                       lock sensor row ▶ insert reading (unique) ▶ update latest ▶ AlertEvaluator (per rule)
                                                                                   │ state change only
                                                         WebhookDispatcher: 1 event (dedupe key) + 1 delivery per endpoint
                                                                                   ▼
                                              queue:webhooks ── DeliverWebhook (1 attempt/job, HMAC, 5s timeout) ──▶ Tenant URL
scheduler (1/min) ─▶ one CheckOfflineSensors job per tenant ─▶ sensor.offline (once per outage)
Dashboard: user ─Sanctum token + X-Tenant-ID─▶ policies ─▶ tenant-scoped Eloquent ─▶ API Resources
```

## 3. Multi-tenancy strategy (shared DB, `tenant_id` everywhere)
- **Data**: every tenant-owned table has `tenant_id`; models use `BelongsToTenant` → a global `TenantScope`. **No tenant context ⇒ `WHERE 1=0` (fail closed).** `tenant_id` is never mass-assignable; it is stamped on create.
- **Request context**: dashboard → `ResolveTenant` reads `X-Tenant-ID` and checks membership in `tenant_user`; non-member or unknown tenant ⇒ **404**. It runs *before* route-model binding, so another tenant's `{id}` simply does not exist ⇒ **404, never 403**. Validation rules (`exists`, `unique`) are tenant-scoped too.
- **Sensors**: `AuthenticateSensorKey` hashes the presented key (SHA-256) and looks up the tenant; plaintext is shown once (creation / rotation).
- **Authorization**: one `TenantResourcePolicy` (Owner = manage, Staff = read) + gates `manage-tenant`/`view-tenant`; policies also re-check `tenant_id` on the instance (defence in depth). Controllers only call `authorize()`.
- **Background work**: jobs carry `tenantId` and rebuild context with `TenantContext::run()` (restored in `finally`). The minute scheduler fans out **one job per tenant**. Workers also clear context between loops.
- **No inference**: unknown sensor / foreign sensor / foreign id all look the same (422 / 404); member creation responds identically whether the e-mail exists elsewhere.

## 4. Alert states
Per rule: `OK → ALERTING → RESOLVED` (RESOLVED behaves like OK for the next breach). Each rule stores `breach_started_at` and `last_evaluated_at`.
1. Reading breaks the rule: set `breach_started_at` if empty; when `reading_ts − breach_started_at ≥ duration` ⇒ **ALERTING** (duration 0 ⇒ immediate), create `alerts` row, emit `alert.triggered`.
2. Reading does not break the rule: clear `breach_started_at`; if ALERTING ⇒ **RESOLVED**, close the alert (`ended_at`, value), emit `alert.resolved`.
3. Only a **state change** emits; further bad readings while ALERTING do nothing.
- **Duplicates**: `UNIQUE(sensor_id, recorded_at)` + `INSERT IGNORE`; a duplicate stops processing.
- **Out-of-order**: all logic uses the reading's timestamp. A reading older than `last_evaluated_at` is stored (history) but does not rewind the state machine; "latest reading" is by timestamp, not arrival.
- **Concurrency**: `SELECT … FOR UPDATE` on the sensor row serialises one sensor's readings. Safety nets: `alerts.open_key` UNIQUE (one open alert per rule) and `webhook_events UNIQUE(tenant_id, dedupe_key)`.
- **sensor.offline**: scheduled job; an atomic `UPDATE … WHERE is_offline=0` decides the winner ⇒ once per outage; flag clears on the next newer reading.

## 5. Webhook delivery & retries
- Event body (`id=evt_<ulid>`, type, created_at, tenant_id, data) is created once; one `webhook_deliveries` row per subscribed active endpoint. Jobs are dispatched `afterCommit`.
- Headers: `X-Event-Id`, `X-Timestamp`, `X-Signature: sha256=HMAC_SHA256(secret, "{timestamp}.{body}")` (timestamp inside the MAC ⇒ replay protection; `tools/mock-receiver.php` shows verification).
- 5s timeout, no redirects. Non-2xx / timeout ⇒ retry with delays **10s, 1m, 5m, 30m, 2h** (1 try + 5 retries = 6 attempts) ⇒ then `failed`. Same event id and body on every attempt.
- One job = one attempt; the next attempt is a delayed job and `next_retry_at` is logged. Every attempt is a row in `webhook_delivery_attempts` (status, code, error, duration, next retry).
- Owner re-send starts a new cycle (fresh retry budget, history kept). Staff: 403. Other tenant: 404.
- **SSRF**: https-only (http allowed only with `WEBHOOK_ALLOW_PRIVATE=true`), no credentials in URL, DNS resolved and every IP must be public (blocks loopback/private/link-local/CGNAT); checked on save **and** at send time, and the validated IP is pinned to the connection (DNS-rebinding safe).
- Secrets: encrypted at rest, `$hidden`, returned once at creation, never logged.

## 6. Performance
- Ingestion = validate + 1 indexed lookup + enqueue + 202. No evaluation in the request.
- Rules are evaluated incrementally from state (`breach_started_at`) — **never** loading readings into memory.
- Indexes: `readings UNIQUE(sensor_id, recorded_at)`, `alerts (tenant_id,state,started_at)` and `(tenant_id,sensor_id,started_at)`, `webhook_deliveries (tenant_id,endpoint,status)`, `sensors UNIQUE(tenant_id, external_id)`.
- Sensor status reads denormalised `last_reading_at/last_value` (no join/scan). Lists eager-load and are paginated (max 100).
- Separate queues (`readings`, `webhooks`) and workers: a slow endpoint (max 5s per attempt) never delays ingestion; scale webhook workers independently.
- Rate limits: readings per key and per IP, login per email+IP, API per user.

## 7. Key decisions & trade-offs
- **Shared DB + global scope** over DB-per-tenant: simpler ops, still fail-closed; costs: discipline (raw `DB::table` bypasses the scope; the ones used pass `tenant_id` explicitly).
- **SHA-256 for sensor keys** (not bcrypt): keys are 160-bit random, so a fast hash is safe and permits indexed lookup per request.
- **Retries as delayed jobs** instead of Laravel `backoff`: exact `next_retry_at` logging and manual resend cycles.
- **Late readings don't change state**: simple and deterministic; a late *breach* reading older than the evaluated point is kept as history only.
- **Duration needs a reading**: a rule can't fire from silence; silence is covered by `sensor.offline`.
- Signed payload is `"{ts}.{body}"`, not the bare body: stronger (replay), documented for receivers.
- MySQL assumed for row locks (SQLite in tests ignores `FOR UPDATE`; logic is also guarded by unique constraints).
- Not done: per-tenant queue fairness / circuit breaker for dead endpoints, reading retention/partitioning, OpenAPI docs.

## 8. API summary (all under `/api`, JSON; lists: `{data, links, meta}`; errors: `{message, errors?}`)
| Area | Endpoint | Owner | Staff |
|---|---|---|---|
| Ingest | `POST /readings` (sensor key) | – | – |
| Auth | `POST /auth/login`, `POST /auth/logout`, `GET /me` | ✔ | ✔ |
| Sensors | `GET/POST /sensors`, `GET/PUT/DELETE /sensors/{id}`, `GET /sensors/{id}/readings`, `GET /sensor-status` | ✔ | read |
| Rules | `GET/POST /alert-rules`, `GET/PUT/DELETE /alert-rules/{id}`, `GET /alerts?from&to&sensor_id&state` | ✔ | read |
| Webhooks | `GET/POST/PUT/DELETE /webhook-endpoints`, `GET /webhook-deliveries?endpoint_id&status`, `GET /webhook-deliveries/{id}`, `POST /webhook-deliveries/{id}/resend` | ✔ | read (no resend) |
| Users | `GET/POST /members`, `PUT/DELETE /members/{id}`, `POST /sensor-key/rotate` | ✔ | list only |
