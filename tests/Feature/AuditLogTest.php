<?php

namespace Tests\Feature;

use App\Mail\TeamNotification;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\PaymentAccount;
use App\Models\User;
use App\Services\Sheets\GoogleSheets;
use App\Support\Audit\Audit;
use App\Support\Audit\AuditIntegrity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    private User $founder;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->founder = User::factory()->create(['role' => 'founder', 'name' => 'Abyan', 'email' => 'abyan@codevas.test']);
        User::factory()->create(['role' => 'founder', 'email' => 'founder2@codevas.test']);
        AuditLog::query()->getQuery()->delete(); // mulai bersih (pembuatan user di atas ikut tercatat)
    }

    private function account(): PaymentAccount
    {
        return PaymentAccount::query()->create(['type' => 'bank', 'provider' => 'BCA', 'account_name' => 'Codevas', 'account_number' => '1234567890', 'is_active' => true]);
    }

    public function test_changing_a_bank_account_is_audited_and_every_founder_is_emailed(): void
    {
        $account = $this->account();
        $this->actingAs($this->founder, 'web');

        $account->update(['account_number' => '9999999999']);

        $log = AuditLog::query()->where('action', 'payment_account.updated')->sole();
        $this->assertSame(['old' => '1234567890', 'new' => '9999999999'], $log->changes['account_number']);
        $this->assertSame('Abyan', $log->actor_name);
        $this->assertSame('billing', $log->area);
        $this->assertSame('Rekening pembayaran diubah', Audit::label($log));

        Mail::assertQueued(TeamNotification::class, fn ($m) => $m->hasTo('founder2@codevas.test')
            && str_contains($m->title, 'Rekening pembayaran diubah oleh Abyan')
            && str_contains($m->body, '1234567890 → 9999999999'));
        Mail::assertQueued(TeamNotification::class, fn ($m) => $m->hasTo('abyan@codevas.test'));
    }

    public function test_passwords_and_secrets_are_never_stored(): void
    {
        $this->actingAs($this->founder, 'web');

        $this->founder->update(['password' => 'password-baru-123', 'role' => 'admin']);
        app(GoogleSheets::class)->saveCredentials('123-abc.apps.googleusercontent.com', 'client-secret-sangat-rahasia');

        $user = AuditLog::query()->where('action', 'user.updated')->sole();
        $this->assertSame(['old' => 'founder', 'new' => 'admin'], $user->changes['role']);
        $this->assertSame('•••• (diubah)', $user->changes['password']['new']);

        $raw = DB::table('audit_logs')->pluck('changes')->implode(' ');
        $this->assertStringNotContainsString('password-baru-123', $raw);
        $this->assertStringNotContainsString('client-secret-sangat-rahasia', $raw);
        $this->assertSame('integration', AuditLog::query()->where('action', 'setting.created')->sole()->area);
    }

    public function test_team_logins_and_failed_attempts_are_recorded(): void
    {
        $this->post(route('admin.login.store'), ['email' => 'abyan@codevas.test', 'password' => 'salah'])->assertSessionHasErrors();
        $this->post(route('admin.login.store'), ['email' => 'abyan@codevas.test', 'password' => 'password'])->assertRedirect();

        $failed = AuditLog::query()->where('action', 'auth.failed')->sole();
        $this->assertSame('abyan@codevas.test', $failed->meta['email']);
        $this->assertTrue($failed->meta['account_exists']);
        $this->assertNotNull($failed->ip);
        $this->assertSame(1, AuditLog::query()->where('action', 'auth.login')->count());
    }

    public function test_rolled_back_changes_are_not_recorded(): void
    {
        $account = $this->account();
        $before = AuditLog::query()->count();

        try {
            DB::transaction(function () use ($account) {
                $account->update(['account_number' => '5555']);
                throw new \RuntimeException('batal');
            });
        } catch (\RuntimeException) {
        }

        $this->assertSame($before, AuditLog::query()->count());
    }

    public function test_entries_cannot_be_changed_and_direct_tampering_breaks_the_chain(): void
    {
        $account = $this->account();
        $account->update(['account_number' => '1111']);
        $account->update(['account_number' => '2222']);

        $this->assertTrue(Audit::verify()['ok']);

        $log = AuditLog::query()->first();
        try {
            $log->update(['subject_label' => 'diubah']);
            $this->fail('Audit log seharusnya tidak bisa diubah.');
        } catch (LogicException) {
        }

        // Diubah langsung di database (di luar aplikasi) → rantai putus & founder diberi tahu.
        $target = AuditLog::query()->orderBy('id')->skip(1)->first();
        DB::table('audit_logs')->where('id', $target->id)->update(['changes' => '{"account_number":{"old":"x","new":"y"}}']);

        Cache::forget('audit:integrity');
        $result = AuditIntegrity::check(full: true);
        $this->assertFalse($result['ok']);
        $this->assertSame($target->id, $result['broken_at']);
        Mail::assertSent(TeamNotification::class, fn ($m) => str_contains($m->title, 'audit log diubah di luar aplikasi'));

        // Baris dihapus langsung juga ketahuan.
        DB::table('audit_logs')->where('id', $target->id)->update(['changes' => $target->getRawOriginal('changes')]);
        $this->assertTrue(Audit::verify()['ok']);
        DB::table('audit_logs')->where('id', $target->id)->delete();
        $this->assertFalse(Audit::verify()['ok']);
    }

    public function test_only_founders_can_open_the_audit_log(): void
    {
        $this->account()->update(['account_number' => '7777']);

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin, 'web')->get(route('app.audit.index'))->assertForbidden();

        $this->actingAs($this->founder, 'web')->get(route('app.audit.index', ['area' => 'billing']))
            ->assertInertia(fn (Assert $page) => $page->component('App/Audit/Index')
                ->where('integrity.ok', true)
                ->where('logs.data.0.action', 'payment_account.updated')
                ->where('logs.data.0.danger', true));

        $this->post(route('app.audit.verify'))->assertSessionHas('status');
    }

    public function test_deleting_a_client_records_a_snapshot(): void
    {
        $client = Client::query()->create(['name' => 'Sari', 'email' => 'sari@klien.co', 'locale' => 'id']);
        $this->actingAs($this->founder, 'web');

        $client->delete();

        $log = AuditLog::query()->where('subject_type', Audit::subjectType($client))->latest('id')->first();
        $this->assertStringStartsWith('client.', $log->action);
        $this->assertSame('sari@klien.co', $log->changes['email']['old']);
    }
}
