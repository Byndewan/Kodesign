<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Client;
use App\Models\ClientProject;
use App\Models\User;
use App\Support\ViewAsClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ViewAsClientTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private ClientProject $project;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->client = Client::query()->create([
            'name' => 'Sari Wijaya', 'email' => 'sari@klien.co', 'locale' => 'id',
            'password' => 'rahasia123', 'activated_at' => now(),
        ]);
        $this->project = ClientProject::query()->create(['code' => 'CDV-2611-001', 'client_id' => $this->client->id, 'title' => 'Website PT Maju', 'status' => 'in_progress']);
    }

    private function developer(): User
    {
        return User::factory()->create(['role' => 'founder', 'is_developer' => true, 'name' => 'Dev Raka']);
    }

    public function test_developer_sees_the_portal_as_the_client_and_it_is_logged(): void
    {
        $dev = $this->developer();

        $this->actingAs($dev, 'web')->post(route('app.developer.view-as.start', $this->client))->assertRedirect(route('portal.dashboard'));

        $this->get(route('portal.dashboard'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Portal/Dashboard')
                ->where('auth.client.id', $this->client->id)
                ->where('viewAs.client', 'Sari Wijaya')
                ->where('realtime', null));
        $this->get(route('portal.projects.show', $this->project->code))->assertOk();

        // Tidak ada login sungguhan sebagai klien.
        $this->assertNull($this->client->fresh()->last_login_at);
        $this->assertFalse(session()->has(auth('client')->getName()));

        $this->assertDatabaseHas('activities', ['client_id' => $this->client->id, 'event' => 'view_as.started', 'causer_id' => $dev->id, 'visible_to_client' => false]);

        $this->post(route('portal.view-as.stop'))->assertRedirect(route('app.clients.show', $this->client));
        $this->assertDatabaseHas('activities', ['client_id' => $this->client->id, 'event' => 'view_as.ended']);
        $this->get(route('portal.dashboard'))->assertRedirect(route('portal.login'));
    }

    public function test_every_write_action_is_blocked_while_viewing_as_client(): void
    {
        $this->actingAs($this->developer(), 'web')->post(route('app.developer.view-as.start', $this->client));

        $this->from(route('portal.projects.show', $this->project->code))
            ->post(route('portal.requests.store', $this->project->code), ['title' => 'Ubah warna', 'body' => 'Tolong ubah warna tombol'])
            ->assertRedirect(route('portal.projects.show', $this->project->code))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'hanya untuk melihat'));
        $this->put(route('portal.profile.update'), ['name' => 'Diubah', 'locale' => 'en'])->assertSessionHas('error');
        $this->put(route('portal.profile.password'), ['current_password' => 'x', 'password' => 'baru12345', 'password_confirmation' => 'baru12345'])->assertSessionHas('error');
        $this->post(route('portal.logout'))->assertSessionHas('error');

        $this->assertSame(0, $this->project->requests()->count());
        $this->assertSame('Sari Wijaya', $this->client->fresh()->name);
        $this->assertTrue(auth('web')->check(), 'Developer tetap login di panel.');
    }

    public function test_only_developers_can_view_as_client_and_the_mode_expires(): void
    {
        $founder = User::factory()->create(['role' => 'founder', 'is_developer' => false]);
        $this->actingAs($founder, 'web')->post(route('app.developer.view-as.start', $this->client))->assertForbidden();

        $dev = $this->developer();
        $this->actingAs($dev, 'web')->post(route('app.developer.view-as.start', $this->client));
        session()->put(ViewAsClient::SESSION.'.started_at', now()->subMinutes(31)->toIso8601String());

        $this->get(route('portal.dashboard'))->assertRedirect(route('portal.login'));
        $this->assertNull(session(ViewAsClient::SESSION));
        $this->assertSame(1, Activity::query()->where('event', 'view_as.ended')->count());
    }

    public function test_revoking_developer_access_ends_the_mode(): void
    {
        $dev = $this->developer();
        $this->actingAs($dev, 'web')->post(route('app.developer.view-as.start', $this->client));

        $dev->forceFill(['is_developer' => false])->save();
        $this->actingAs($dev->fresh(), 'web')->get(route('portal.dashboard'))->assertRedirect(route('portal.login'));
    }
}
