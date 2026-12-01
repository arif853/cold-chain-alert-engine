<?php

namespace Tests\Feature;

use App\Jobs\ProcessReading;
use App\Models\Reading;
use App\Models\Sensor;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    public function test_other_tenants_resources_return_404_not_403(): void
    {
        [$a, , $ownerA] = $this->makeTenant('A');
        [$b] = $this->makeTenant('B');
        $sensorB = $this->inTenant($b, fn () => Sensor::create(['external_id' => 's-b', 'name' => 'B sensor']));

        $client = $this->actingInTenant($ownerA, $a);
        $client->getJson("/api/sensors/{$sensorB->id}")->assertNotFound();
        $client->putJson("/api/sensors/{$sensorB->id}", ['name' => 'hacked'])->assertNotFound();
        $client->deleteJson("/api/sensors/{$sensorB->id}")->assertNotFound();
        $client->getJson('/api/sensors')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_user_cannot_use_a_tenant_they_do_not_belong_to(): void
    {
        [$a, , $ownerA] = $this->makeTenant('A');
        [$b] = $this->makeTenant('B');

        $this->actingInTenant($ownerA, $b)->getJson('/api/sensors')->assertNotFound();
        $this->actingInTenant($ownerA, $a)->withHeader('X-Tenant-ID', 'abc')->getJson('/api/sensors')->assertNotFound();
    }

    public function test_staff_can_read_but_not_manage(): void
    {
        [$a, , , $staffA] = $this->makeTenant('A');
        $client = $this->actingInTenant($staffA, $a);

        $client->getJson('/api/sensors')->assertOk();
        $client->postJson('/api/sensors', ['external_id' => 'x', 'name' => 'x'])->assertForbidden();
        $client->postJson('/api/members', ['email' => 'n@x.test', 'name' => 'n', 'password' => 'password-123456', 'role' => 'staff'])->assertForbidden();
    }

    public function test_sensor_key_cannot_write_to_another_tenants_sensor(): void
    {
        [$a, $keyA] = $this->makeTenant('A');
        [$b] = $this->makeTenant('B');
        $this->inTenant($b, fn () => Sensor::create(['external_id' => 'only-b', 'name' => 'B']));

        $this->withToken($keyA)->postJson('/api/readings', [
            'sensor_id' => 'only-b', 'value' => 5, 'timestamp' => now()->toIso8601String(),
        ])->assertUnprocessable();

        $this->withHeader('Authorization', '')->postJson('/api/readings', [])->assertUnauthorized();
        $this->withToken('wrong')->postJson('/api/readings', [])->assertUnauthorized();
    }

    public function test_queue_job_cannot_touch_another_tenants_sensor(): void
    {
        [$a] = $this->makeTenant('A');
        [$b] = $this->makeTenant('B');
        $sensorB = $this->inTenant($b, fn () => Sensor::create(['external_id' => 's-b', 'name' => 'B']));

        // A job carrying tenant A's id but tenant B's sensor id must do nothing.
        ProcessReading::dispatchSync($a->id, $sensorB->id, 99.0, now()->subMinute()->toIso8601String());

        $this->assertSame(0, $this->inTenant($b, fn () => Reading::count()));
        $this->assertNull(app(TenantContext::class)->id(), 'context must be restored after a job');
    }

    public function test_queries_without_tenant_context_return_nothing(): void
    {
        [$a] = $this->makeTenant('A');
        $this->inTenant($a, fn () => Sensor::create(['external_id' => 's', 'name' => 'S']));

        $this->assertSame(0, Sensor::count());
    }
}
