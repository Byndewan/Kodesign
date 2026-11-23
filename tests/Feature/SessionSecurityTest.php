<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use App\Support\AuthSessions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Durasi "Ingat saya" & keluarnya perangkat lain saat password diganti. */
class SessionSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    /** Request sebagai perangkat lain: tanpa state guard di memori, hanya sesi/cookie miliknya. */
    protected function asDevice(array $session = [], array $cookies = []): static
    {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->withSession($session);
        $this->defaultCookies = [];
        foreach ($cookies as $name => $value) {
            $this->withCookie($name, $value);
        }

        return $this;
    }

    protected function recaller(TestResponse $response, string $guard): ?string
    {
        return $response->getCookie(Auth::guard($guard)->getRecallerName())?->getValue();
    }

    protected function assertCookieLivesDays(TestResponse $response, string $guard, int $days): void
    {
        $cookie = $response->getCookie(Auth::guard($guard)->getRecallerName());
        $this->assertNotNull($cookie, 'cookie "Ingat saya" tidak dikirim');
        $this->assertEqualsWithDelta(now()->addDays($days)->getTimestamp(), $cookie->getExpiresTime(), 120);
    }

    public function test_team_remember_me_lasts_7_days_and_password_change_signs_out_other_devices(): void
    {
        $user = User::factory()->create(['role' => 'founder', 'email' => 'tim@kodesign.id', 'password' => 'PasswordLama123']);
        $guardKey = Auth::guard('web')->getName();

        // Perangkat A login dengan "Ingat saya" → cookie berumur 7 hari.
        $login = $this->post(route('admin.login.store'), ['email' => 'tim@kodesign.id', 'password' => 'PasswordLama123', 'remember' => '1']);
        $login->assertRedirect(route('app.dashboard'));
        $this->assertCookieLivesDays($login, 'web', 7);
        $oldRecaller = $this->recaller($login, 'web');

        // Perangkat B: sesi lain yang dibuat dengan password lama.
        $otherDevice = [$guardKey => $user->id, AuthSessions::key('web') => AuthSessions::fingerprint($user)];
        $this->asDevice($otherDevice)->get('/app')->assertOk();

        // Perangkat A mengganti password.
        $this->asDevice([$guardKey => $user->id, AuthSessions::key('web') => AuthSessions::fingerprint($user)], [Auth::guard('web')->getRecallerName() => $oldRecaller]);
        $change = $this->put(route('admin.profile.update'), [
            'name' => $user->name, 'email' => $user->email,
            'current_password' => 'PasswordLama123', 'password' => 'PasswordBaru456', 'password_confirmation' => 'PasswordBaru456',
        ]);
        $change->assertSessionHas('status')->assertSessionHasNoErrors();
        $newRecaller = $this->recaller($change, 'web');
        $this->assertNotNull($newRecaller, 'perangkat A mendapat cookie "Ingat saya" baru');
        $this->assertCookieLivesDays($change, 'web', 7);
        $currentSession = session()->all();

        // Perangkat A tetap masuk.
        $this->asDevice($currentSession)->get('/app')->assertOk();
        $this->asDevice([], [Auth::guard('web')->getRecallerName() => $newRecaller])->get('/app')->assertOk();

        // Perangkat B keluar: halaman, realtime, dan cookie "Ingat saya" lama.
        $this->asDevice($otherDevice)->get('/app')->assertRedirect(route('admin.login'));
        $this->assertGuest('web');
        $this->asDevice($otherDevice)->postJson('/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => 'private-admin'])->assertUnauthorized();
        $this->asDevice([], [Auth::guard('web')->getRecallerName() => $oldRecaller])->get('/app')->assertRedirect(route('admin.login'));
    }

    public function test_client_remember_me_lasts_30_days_and_password_change_or_reset_signs_out_other_devices(): void
    {
        $client = Client::query()->create(['name' => 'Sari', 'email' => 'sari@klien.co', 'locale' => 'id', 'password' => 'RahasiaLama123', 'activated_at' => now()]);
        $guardKey = Auth::guard('client')->getName();

        $login = $this->post(route('portal.login.store'), ['email' => 'sari@klien.co', 'password' => 'RahasiaLama123', 'remember' => true]);
        $login->assertRedirect(route('portal.dashboard'));
        $this->assertCookieLivesDays($login, 'client', 30);
        $oldRecaller = $this->recaller($login, 'client');

        $otherDevice = [$guardKey => $client->id, AuthSessions::key('client') => AuthSessions::fingerprint($client)];
        $this->asDevice($otherDevice)->get(route('portal.dashboard'))->assertOk();

        // Ganti password dari profil portal.
        $this->asDevice($otherDevice, [Auth::guard('client')->getRecallerName() => $oldRecaller]);
        $this->put(route('portal.profile.password'), ['current_password' => 'RahasiaLama123', 'password' => 'RahasiaBaru456', 'password_confirmation' => 'RahasiaBaru456'])
            ->assertSessionHas('status')->assertSessionHasNoErrors();
        $this->asDevice(session()->all())->get(route('portal.dashboard'))->assertOk();

        $this->asDevice($otherDevice)->get(route('portal.dashboard'))->assertRedirect(route('portal.login'));
        $this->asDevice([], [Auth::guard('client')->getRecallerName() => $oldRecaller])->get(route('portal.dashboard'))->assertRedirect(route('portal.login'));

        // Reset password lewat email (lupa password) juga mengeluarkan sesi yang masih terbuka.
        $client->refresh();
        $openSession = [$guardKey => $client->id, AuthSessions::key('client') => AuthSessions::fingerprint($client)];
        $this->asDevice($openSession)->get(route('portal.dashboard'))->assertOk();
        $token = Password::broker('clients')->createToken($client);
        $this->asDevice()->post(route('portal.password.store'), ['token' => $token, 'email' => 'sari@klien.co', 'password' => 'RahasiaReset789', 'password_confirmation' => 'RahasiaReset789']);
        $this->assertTrue(password_verify('RahasiaReset789', $client->fresh()->password));
        $this->asDevice($openSession)->get(route('portal.dashboard'))->assertRedirect(route('portal.login'));
    }

    public function test_sessions_from_before_this_change_keep_working(): void
    {
        $user = User::factory()->create(['role' => 'founder']);

        // Sesi lama belum punya sidik jari password → diikat otomatis, tidak dikeluarkan.
        $this->asDevice([Auth::guard('web')->getName() => $user->id])->get('/app')->assertOk();
        $this->assertSame(AuthSessions::fingerprint($user), session(AuthSessions::key('web')));
    }
}
