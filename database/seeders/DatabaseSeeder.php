<?php

namespace Database\Seeders;

use App\Models\AlertRule;
use App\Models\Sensor;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WebhookEndpoint;
use App\Support\TenantContext;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Two tenants so tenant isolation can be demonstrated immediately. Password for all users: "password-123456". */
    public function run(TenantContext $ctx): void
    {
        foreach ([['Acme Pharmacy', 'acme', 'fridge-01'], ['Globex Foods', 'globex', 'freezer-01']] as [$name, $slug, $sensorId]) {
            [$tenant, $key] = Tenant::provision($name);

            $owner = User::create(['name' => "$name Owner", 'email' => "owner@$slug.test", 'password' => 'password-123456']);
            $staff = User::create(['name' => "$name Staff", 'email' => "staff@$slug.test", 'password' => 'password-123456']);
            $tenant->users()->attach($owner->id, ['role' => 'owner']);
            $tenant->users()->attach($staff->id, ['role' => 'staff']);

            $ctx->run($tenant->id, function () use ($sensorId, $slug) {
                $sensor = Sensor::create(['external_id' => $sensorId, 'name' => ucfirst($slug).' sensor', 'location' => 'Main storage', 'offline_after_minutes' => 15]);
                AlertRule::create(['sensor_id' => $sensor->id, 'condition' => '>', 'threshold' => 8, 'duration_minutes' => 10]);
                WebhookEndpoint::create([
                    'url' => env('SEED_WEBHOOK_URL', 'http://127.0.0.1:9000/webhook'), // needs WEBHOOK_ALLOW_PRIVATE=true locally
                    'secret' => 'whsec_demo_secret_123456',
                    'events' => ['alert.triggered', 'alert.resolved', 'sensor.offline'],
                ]);
            });

            $this->command?->info("Tenant #{$tenant->id} {$name}: owner@{$slug}.test / staff@{$slug}.test | sensor {$sensorId} | sensor API key: {$key}");
        }
    }
}
