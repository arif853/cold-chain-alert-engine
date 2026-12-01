<?php

namespace Tests\Feature;

use App\Jobs\ProcessReading;
use App\Models\Reading;
use App\Models\Sensor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class ReadingIngestionTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    public function test_valid_reading_returns_202_and_is_queued(): void
    {
        Queue::fake();
        [$t, $key] = $this->makeTenant();
        $this->inTenant($t, fn () => Sensor::create(['external_id' => 'fridge-01', 'name' => 'F']));

        $this->withToken($key)->postJson('/api/readings', [
            'sensor_id' => 'fridge-01', 'value' => 9.2, 'timestamp' => now()->subMinute()->toIso8601String(),
        ])->assertStatus(202);

        Queue::assertPushedOn('readings', ProcessReading::class);
    }

    public function test_timestamp_more_than_5_minutes_in_future_is_rejected(): void
    {
        Queue::fake();
        [$t, $key] = $this->makeTenant();
        $this->inTenant($t, fn () => Sensor::create(['external_id' => 'fridge-01', 'name' => 'F']));

        $this->withToken($key)->postJson('/api/readings', [
            'sensor_id' => 'fridge-01', 'value' => 9, 'timestamp' => now()->addMinutes(6)->toIso8601String(),
        ])->assertUnprocessable()->assertJsonValidationErrors('timestamp');

        $this->withToken($key)->postJson('/api/readings', [
            'sensor_id' => 'fridge-01', 'value' => 9, 'timestamp' => now()->addMinutes(4)->toIso8601String(),
        ])->assertStatus(202);
    }

    public function test_invalid_payload_is_rejected(): void
    {
        [$t, $key] = $this->makeTenant();

        $this->withToken($key)->postJson('/api/readings', ['sensor_id' => '', 'value' => 'hot', 'timestamp' => 'nope'])
            ->assertUnprocessable()->assertJsonValidationErrors(['sensor_id', 'value', 'timestamp']);
    }

    public function test_duplicate_readings_are_ignored(): void
    {
        [$t] = $this->makeTenant();
        $sensor = $this->inTenant($t, fn () => Sensor::create(['external_id' => 's', 'name' => 'S']));
        $ts = now()->subMinutes(3)->toIso8601String();

        ProcessReading::dispatchSync($t->id, $sensor->id, 5.0, $ts);
        ProcessReading::dispatchSync($t->id, $sensor->id, 5.0, $ts);

        $this->assertSame(1, $this->inTenant($t, fn () => Reading::count()));
    }
}
