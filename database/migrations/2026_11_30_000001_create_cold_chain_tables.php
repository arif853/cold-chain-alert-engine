<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->char('sensor_key_hash', 64)->unique();
            $t->string('sensor_key_prefix', 12);
            $t->timestamps();
        });

        Schema::create('tenant_user', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('role', 20);
            $t->timestamps();
            $t->unique(['tenant_id', 'user_id']);
            $t->index('user_id');
        });

        Schema::create('sensors', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->string('external_id', 100);
            $t->string('name');
            $t->string('location')->nullable();
            $t->string('unit', 16)->default('°C');
            $t->unsignedSmallInteger('offline_after_minutes')->default(15);
            $t->timestamp('last_reading_at')->nullable();
            $t->double('last_value')->nullable();
            $t->boolean('is_offline')->default(false);
            $t->timestamp('offline_since')->nullable();
            $t->timestamps();
            $t->unique(['tenant_id', 'external_id']);
            $t->index(['tenant_id', 'is_offline']);
        });

        Schema::create('readings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignId('sensor_id')->constrained()->cascadeOnDelete();
            $t->double('value');
            $t->timestamp('recorded_at');
            $t->timestamp('received_at')->nullable();
            $t->unique(['sensor_id', 'recorded_at']);
            $t->index(['tenant_id', 'recorded_at']);
        });

        Schema::create('alert_rules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignId('sensor_id')->constrained()->cascadeOnDelete();
            $t->string('condition', 1); // > or <
            $t->double('threshold');
            $t->unsignedSmallInteger('duration_minutes')->default(0);
            $t->boolean('is_active')->default(true);
            $t->string('state', 16)->default('ok');
            $t->timestamp('breach_started_at')->nullable();
            $t->timestamp('last_evaluated_at')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'sensor_id']);
            $t->index(['tenant_id', 'state']);
        });

        Schema::create('alerts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignId('alert_rule_id')->constrained()->cascadeOnDelete();
            $t->foreignId('sensor_id')->constrained()->cascadeOnDelete();
            $t->string('state', 16);
            $t->timestamp('breach_started_at')->nullable();
            $t->timestamp('started_at');
            $t->timestamp('ended_at')->nullable();
            $t->double('trigger_value');
            $t->double('resolved_value')->nullable();
            $t->unsignedBigInteger('open_key')->nullable()->unique();
            $t->timestamps();
            $t->index(['tenant_id', 'state', 'started_at']);
            $t->index(['tenant_id', 'sensor_id', 'started_at']);
        });

        Schema::create('webhook_endpoints', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->string('url', 2048);
            $t->text('secret');
            $t->json('events');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->softDeletes();
            $t->index(['tenant_id', 'is_active']);
        });

        Schema::create('webhook_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->string('event_id', 40)->unique();
            $t->string('dedupe_key', 191);
            $t->string('type', 40);
            $t->json('payload');
            $t->timestamp('created_at')->nullable();
            $t->unique(['tenant_id', 'dedupe_key']);
            $t->index(['tenant_id', 'type']);
        });

        Schema::create('webhook_deliveries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignId('webhook_event_id')->constrained()->cascadeOnDelete();
            $t->foreignId('webhook_endpoint_id')->constrained()->cascadeOnDelete();
            $t->string('status', 16)->default('pending');
            $t->unsignedSmallInteger('attempts')->default(0);
            $t->unsignedSmallInteger('cycle_start')->default(0);
            $t->unsignedSmallInteger('last_response_code')->nullable();
            $t->string('last_error')->nullable();
            $t->timestamp('next_retry_at')->nullable();
            $t->timestamp('delivered_at')->nullable();
            $t->timestamps();
            $t->unique(['webhook_event_id', 'webhook_endpoint_id']);
            $t->index(['tenant_id', 'webhook_endpoint_id', 'status']);
            $t->index(['tenant_id', 'status', 'created_at']);
        });

        Schema::create('webhook_delivery_attempts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $t->foreignId('webhook_delivery_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('attempt_no');
            $t->string('status', 16);
            $t->unsignedSmallInteger('response_code')->nullable();
            $t->string('error')->nullable();
            $t->unsignedInteger('duration_ms')->nullable();
            $t->timestamp('next_retry_at')->nullable();
            $t->timestamp('created_at')->nullable();
            $t->index('webhook_delivery_id');
        });
    }

    public function down(): void
    {
        foreach (['webhook_delivery_attempts', 'webhook_deliveries', 'webhook_events', 'webhook_endpoints', 'alerts', 'alert_rules', 'readings', 'sensors', 'tenant_user', 'tenants'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
