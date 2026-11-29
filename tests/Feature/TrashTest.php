<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientProject;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\ProjectFile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TrashTest extends TestCase
{
    use RefreshDatabase;

    private User $founder;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake(ProjectFile::DISK);
        $this->founder = User::factory()->create(['role' => 'founder', 'name' => 'Abyan']);
    }

    private function client(string $email = 'sari@klien.co'): Client
    {
        return Client::query()->create(['name' => 'Sari', 'email' => $email, 'locale' => 'id', 'password' => 'rahasia123', 'activated_at' => now()]);
    }

    private function project(Client $client): ClientProject
    {
        return ClientProject::query()->create(['code' => ClientProject::nextCode(), 'client_id' => $client->id, 'title' => 'Website', 'status' => 'in_progress']);
    }

    public function test_deleted_project_goes_to_trash_and_can_be_restored_with_its_files(): void
    {
        $project = $this->project($this->client());
        Storage::disk(ProjectFile::DISK)->put("projects/{$project->code}/brief.pdf", 'PDF');
        Invoice::query()->create(['client_id' => $project->client_id, 'client_project_id' => $project->id, 'title' => 'DP', 'status' => 'draft', 'items' => [], 'issue_date' => now(), 'due_date' => now()]);

        $this->actingAs($this->founder, 'web')->delete(route('app.projects.destroy', $project->code))
            ->assertRedirect(route('app.projects.index'))->assertSessionHas('status', fn ($m) => str_contains($m, 'tempat sampah'));

        $this->assertSoftDeleted($project);
        $this->get(route('app.projects.show', $project->code))->assertNotFound();
        Storage::disk(ProjectFile::DISK)->assertExists("projects/{$project->code}/brief.pdf");
        $this->assertSame(1, Invoice::query()->where('client_project_id', $project->id)->count(), 'Draf invoice tetap ada sampai dihapus permanen.');

        $this->get(route('app.trash.index'))->assertInertia(fn (Assert $page) => $page->component('App/Settings/Trash')
            ->has('items', 1)->where('items.0.type', 'project')->where('items.0.deleted_by', 'Abyan'));

        $this->post(route('app.trash.restore', ['project', $project->id]))->assertSessionHas('status');
        $this->assertNotSoftDeleted($project);
        $this->get(route('app.projects.show', $project->code))->assertOk();
    }

    public function test_items_older_than_30_days_are_purged_permanently_with_their_files(): void
    {
        $project = $this->project($this->client());
        Storage::disk(ProjectFile::DISK)->put("projects/{$project->code}/brief.pdf", 'PDF');
        Invoice::query()->create(['client_id' => $project->client_id, 'client_project_id' => $project->id, 'title' => 'DP', 'status' => 'draft', 'items' => [], 'issue_date' => now(), 'due_date' => now()]);
        $lead = Lead::query()->create(['name' => 'Budi', 'email' => 'budi@lead.co', 'source' => 'chat', 'stage' => 'new']);

        $project->delete();
        $lead->delete();
        ClientProject::withTrashed()->whereKey($project->id)->update(['deleted_at' => now()->subDays(31)]);
        Lead::withTrashed()->whereKey($lead->id)->update(['deleted_at' => now()->subDays(10)]);

        $this->artisan('codevas:empty-trash')->assertSuccessful();

        $this->assertNull(ClientProject::withTrashed()->find($project->id));
        Storage::disk(ProjectFile::DISK)->assertMissing("projects/{$project->code}/brief.pdf");
        $this->assertSame(0, Invoice::query()->count());
        $this->assertNotNull(Lead::withTrashed()->find($lead->id), 'Lead baru 10 hari di tempat sampah: belum dihapus.');
    }

    public function test_trashed_client_cannot_log_in_and_email_conflicts_are_explained(): void
    {
        $client = $this->client();
        $this->actingAs($this->founder, 'web')->delete(route('app.clients.destroy', $client))->assertSessionHas('status');
        $this->assertSoftDeleted($client);

        auth('web')->logout();
        $this->post(route('portal.login.store'), ['email' => 'sari@klien.co', 'password' => 'rahasia123'])->assertSessionHasErrors();
        $this->assertGuest('client');

        // Deal untuk email yang sama → diarahkan memulihkan dari tempat sampah, bukan error 500.
        $lead = Lead::query()->create(['name' => 'Sari', 'email' => 'sari@klien.co', 'source' => 'chat', 'stage' => 'negotiation']);
        $this->actingAs($this->founder, 'web')->post(route('app.leads.convert', $lead), [
            'client' => ['name' => 'Sari', 'email' => 'sari@klien.co', 'locale' => 'id'],
            'project' => ['title' => 'Web'],
        ])->assertSessionHas('error', fn ($m) => str_contains($m, 'Tempat sampah'));

        // Buat project dengan klien baru beremail sama → pesan validasi yang jelas.
        $this->post(route('app.projects.store'), ['client' => ['name' => 'Sari', 'email' => 'sari@klien.co'], 'title' => 'Web'])
            ->assertSessionHasErrors(['client.email' => 'Email ini sudah dipakai klien lain (cek juga Tempat sampah — klien yang dihapus bisa dipulihkan founder).']);
    }

    public function test_client_with_a_trashed_project_cannot_be_deleted_and_project_waits_for_its_client(): void
    {
        $client = $this->client();
        $project = $this->project($client);
        $project->delete();

        $this->actingAs($this->founder, 'web')->delete(route('app.clients.destroy', $client))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'tempat sampah'));
        $this->assertNotSoftDeleted($client);

        $this->delete(route('app.trash.destroy', ['project', $project->id]))->assertSessionHas('status');
        $this->assertNull(ClientProject::withTrashed()->find($project->id));
    }

    public function test_new_project_codes_never_reuse_a_trashed_code(): void
    {
        $first = $this->project($this->client());
        $first->delete();

        $this->assertNotSame($first->code, ClientProject::nextCode());
    }

    public function test_only_founders_manage_the_trash(): void
    {
        $lead = Lead::query()->create(['name' => 'Budi', 'source' => 'chat', 'stage' => 'new']);
        $lead->delete();

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin, 'web')->get(route('app.trash.index'))->assertForbidden();
        $this->post(route('app.trash.restore', ['lead', $lead->id]))->assertForbidden();
        $this->assertSoftDeleted($lead);
    }
}
