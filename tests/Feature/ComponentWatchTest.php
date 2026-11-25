<?php

namespace Tests\Feature;

use App\Mail\TeamNotification;
use App\Models\User;
use App\Support\Errors\ComponentWatch;
use App\Support\Errors\SystemHealth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ComponentWatchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['codevas.errors.component_alerts' => true, 'queue.default' => 'database', 'broadcasting.default' => 'null']);
        User::factory()->create(['email' => 'dev@test.local', 'role' => 'founder', 'is_developer' => true]);
    }

    private function healthyBeats(): void
    {
        Cache::put(SystemHealth::HEARTBEAT_SCHEDULER, now()->toIso8601String());
        Cache::put(SystemHealth::HEARTBEAT_QUEUE, now()->toIso8601String());
    }

    public function test_nothing_is_reported_while_components_are_healthy(): void
    {
        $this->healthyBeats();

        $this->assertSame([], ComponentWatch::run());
        Mail::assertNothingSent();
    }

    public function test_dead_scheduler_alerts_once_after_15_minutes_and_reports_recovery(): void
    {
        Cache::put(SystemHealth::HEARTBEAT_SCHEDULER, now()->subMinutes(20)->toIso8601String());
        Cache::put(SystemHealth::HEARTBEAT_QUEUE, now()->toIso8601String());

        $this->assertArrayHasKey('scheduler', ComponentWatch::run());
        ComponentWatch::run(); // masih mati → tidak dikirim lagi
        Mail::assertSent(TeamNotification::class, 1);
        Mail::assertSent(TeamNotification::class, fn ($m) => $m->hasTo('dev@test.local') && str_contains($m->title, 'cron'));

        $this->healthyBeats();
        $this->assertSame([], ComponentWatch::run());
        Mail::assertSent(TeamNotification::class, fn ($m) => str_contains($m->title, 'pulih'));
    }

    public function test_jobs_waiting_too_long_mean_the_worker_is_down(): void
    {
        $this->healthyBeats();
        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => now()->subMinutes(30)->timestamp, 'created_at' => now()->subMinutes(30)->timestamp]);

        $this->assertArrayHasKey('queue', ComponentWatch::run());
    }

    public function test_a_component_down_less_than_15_minutes_is_not_reported_yet(): void
    {
        Cache::put(SystemHealth::HEARTBEAT_SCHEDULER, now()->subMinutes(5)->toIso8601String());

        $this->assertSame([], ComponentWatch::run());
        Mail::assertNothingSent();
    }

    public function test_developers_see_a_banner_in_the_panel(): void
    {
        Cache::put(SystemHealth::HEARTBEAT_SCHEDULER, now()->subHour()->toIso8601String());
        ComponentWatch::run();

        $dev = User::query()->where('email', 'dev@test.local')->first();
        $this->actingAs($dev, 'web')->get(route('app.dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('systemDown.0.label', 'Jadwal otomatis (cron)'));

        $staff = User::factory()->create(['role' => 'staff']);
        $this->actingAs($staff, 'web')->get(route('app.dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('systemDown', null));
    }
}
