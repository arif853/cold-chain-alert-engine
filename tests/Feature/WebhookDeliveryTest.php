<?php

namespace Tests\Feature;

use App\Enums\DeliveryStatus;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Services\WebhookDispatcher;
use App\Services\WebhookSigner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesTenants;
use Tests\TestCase;

class WebhookDeliveryTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    private const SECRET = 'whsec_test_secret_123456';

    /** @return array{0:\App\Models\Tenant,1:\App\Models\User} */
    private function arrange(string $url = 'http://127.0.0.1/hook'): array
    {
        config(['coldchain.webhooks.allow_private' => true]);
        [$tenant, , $owner] = $this->makeTenant();
        $this->inTenant($tenant, fn () => WebhookEndpoint::create(['url' => $url, 'secret' => self::SECRET, 'events' => ['alert.triggered']]));

        return [$tenant, $owner];
    }

    private function emit($tenant): void
    {
        $this->inTenant($tenant, fn () => app(WebhookDispatcher::class)->dispatch('alert.triggered', ['sensor_id' => 'f', 'value' => 9.4], 'k-'.uniqid()));
    }

    private function delivery($tenant): WebhookDelivery
    {
        return $this->inTenant($tenant, fn () => WebhookDelivery::with('attemptLogs')->firstOrFail());
    }

    public function test_retries_until_success_with_same_event_id_and_valid_signature(): void
    {
        Http::fakeSequence()->push('err', 500)->push('err', 503)->push('ok', 200);
        [$tenant] = $this->arrange();

        $this->emit($tenant);

        $d = $this->delivery($tenant);
        $this->assertSame(DeliveryStatus::Success, $d->status);
        $this->assertSame(3, $d->attempts);
        $this->assertCount(3, $d->attemptLogs);

        $ids = [];
        Http::assertSentCount(3);
        Http::assertSent(function (Request $req) use (&$ids) {
            $ids[] = $req->header('X-Event-Id')[0];
            $expected = (new WebhookSigner())->sign($req->body(), (int) $req->header('X-Timestamp')[0], self::SECRET);

            return $req->header('X-Signature')[0] === $expected;
        });
        $this->assertCount(1, array_unique($ids), 'every retry carries the same event id');
    }

    public function test_gives_up_after_initial_try_plus_five_retries(): void
    {
        Http::fake(['*' => Http::response('boom', 500)]);
        [$tenant] = $this->arrange();

        $this->emit($tenant);

        $d = $this->delivery($tenant);
        $this->assertSame(DeliveryStatus::Failed, $d->status);
        $this->assertSame(6, $d->attempts);
    }

    public function test_private_targets_are_blocked_when_not_allowed(): void
    {
        Http::fake();
        [$tenant] = $this->arrange('http://127.0.0.1/hook');
        config(['coldchain.webhooks.allow_private' => false]);

        $this->emit($tenant);

        Http::assertNothingSent();
        $this->assertSame(DeliveryStatus::Failed, $this->delivery($tenant)->status);
    }

    public function test_endpoint_api_rejects_private_urls_and_never_returns_the_secret_again(): void
    {
        [$tenant, $owner] = $this->arrange();
        config(['coldchain.webhooks.allow_private' => false]);
        $client = $this->actingInTenant($owner, $tenant);

        $client->postJson('/api/webhook-endpoints', ['url' => 'https://10.0.0.5/x', 'events' => ['alert.triggered']])
            ->assertUnprocessable()->assertJsonValidationErrors('url');

        $client->getJson('/api/webhook-endpoints')->assertOk()->assertJsonMissingPath('data.0.secret');
    }

    public function test_owner_can_resend_staff_cannot_and_other_tenant_gets_404(): void
    {
        $response = Http::response('boom', 500);
        Http::fake(function (Request $request) use (&$response) {
            return $response;
        });
        [$tenant, $owner] = $this->arrange();
        $staff = \App\Models\User::factory()->create();
        $tenant->users()->attach($staff->id, ['role' => 'staff']);
        [$other, , $otherOwner] = $this->makeTenant('Other');

        $this->emit($tenant);
        $d = $this->delivery($tenant);
        $this->assertSame(DeliveryStatus::Failed, $d->status);

        $this->actingInTenant($otherOwner, $other)->postJson("/api/webhook-deliveries/{$d->id}/resend")->assertNotFound();
        $this->actingInTenant($staff, $tenant)->postJson("/api/webhook-deliveries/{$d->id}/resend")->assertForbidden();

        $response = Http::response('ok', 200);
        $this->actingInTenant($owner, $tenant)->postJson("/api/webhook-deliveries/{$d->id}/resend")->assertStatus(202);

        $this->assertSame(DeliveryStatus::Success, $this->delivery($tenant)->status);
    }
}
