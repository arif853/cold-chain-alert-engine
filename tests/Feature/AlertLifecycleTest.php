<?php

namespace Tests\Feature;

use App\Enums\AlertState;
use App\Jobs\ProcessReading;
use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\Sensor;
use App\Models\WebhookEndpoint;
use App\Models\WebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class AlertLifecycleTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    private $tenant;
    private Sensor $sensor;
    private AlertRule $rule;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(); // receiver answers 200
        config(['coldchain.webhooks.allow_private' => true]);

        [$this->tenant] = $this->makeTenant();
        [$this->sensor, $this->rule] = $this->inTenant($this->tenant, function () {
            $s = Sensor::create(['external_id' => 'fridge-01', 'name' => 'F']);
            $r = AlertRule::create(['sensor_id' => $s->id, 'condition' => '>', 'threshold' => 8, 'duration_minutes' => 10]);
            WebhookEndpoint::create(['url' => 'http://127.0.0.1/hook', 'secret' => 'secret-secret-123456', 'events' => ['alert.triggered', 'alert.resolved']]);

            return [$s, $r];
        });
    }

    private function feed(string $time, float $value): void
    {
        ProcessReading::dispatchSync($this->tenant->id, $this->sensor->id, $value, "2026-11-26T{$time}Z");
    }

    private function events(): array
    {
        return $this->inTenant($this->tenant, fn () => WebhookEvent::orderBy('id')->pluck('type')->all());
    }

    public function test_alert_fires_only_after_full_duration_once_and_resolves(): void
    {
        $this->feed('19:00:00', 9.0);
        $this->feed('19:05:00', 9.1);
        $this->assertSame([], $this->events(), 'condition has not held for 10 minutes yet');

        $this->feed('19:10:00', 9.4);
        $this->assertSame(['alert.triggered'], $this->events());

        $this->feed('19:11:00', 9.8);
        $this->feed('19:12:00', 9.9);
        $this->assertSame(['alert.triggered'], $this->events(), 'no webhook while already ALERTING');

        $this->feed('19:15:00', 6.0);
        $this->assertSame(['alert.triggered', 'alert.resolved'], $this->events());

        $alert = $this->inTenant($this->tenant, fn () => Alert::first());
        $this->assertSame(AlertState::Resolved, $alert->state);
        $this->assertSame(9.4, $alert->trigger_value);
        $this->assertSame(6.0, $alert->resolved_value);
        $this->assertNotNull($alert->ended_at);
    }

    public function test_a_good_reading_resets_the_duration_window(): void
    {
        $this->feed('19:00:00', 9.0);
        $this->feed('19:06:00', 7.0); // back to normal => window resets
        $this->feed('19:12:00', 9.0);
        $this->feed('19:15:00', 9.0); // only 3 min of breach

        $this->assertSame([], $this->events());
    }

    public function test_zero_duration_triggers_immediately(): void
    {
        $this->inTenant($this->tenant, fn () => $this->rule->update(['duration_minutes' => 0]));
        $this->feed('19:00:00', 9.0);

        $this->assertSame(['alert.triggered'], $this->events());
    }

    public function test_out_of_order_late_reading_does_not_rewind_state(): void
    {
        $this->feed('19:10:00', 7.0); // newer, normal
        $this->feed('19:00:00', 9.5); // older, arrives late
        $this->feed('19:05:00', 9.5);

        $this->assertSame([], $this->events());
        $rule = $this->inTenant($this->tenant, fn () => $this->rule->fresh());
        $this->assertNull($rule->breach_started_at);
        $this->assertSame('2026-11-26 19:10:00', $rule->last_evaluated_at->format('Y-m-d H:i:s'));
    }

    public function test_reprocessing_same_reading_never_creates_a_second_alert(): void
    {
        $this->inTenant($this->tenant, fn () => $this->rule->update(['duration_minutes' => 0]));
        $this->feed('19:00:00', 9.0);
        $this->feed('19:00:00', 9.0);

        $this->assertSame(1, $this->inTenant($this->tenant, fn () => Alert::count()));
        $this->assertCount(1, $this->events());
    }
}
