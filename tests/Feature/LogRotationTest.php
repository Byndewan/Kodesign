<?php

namespace Tests\Feature;

use App\Support\Errors\DevPeriod;
use App\Support\Errors\LogReader;
use Tests\TestCase;

class LogRotationTest extends TestCase
{
    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    private function log(string $date, string $message): void
    {
        $file = storage_path("logs/laravel-{$date}.log");
        file_put_contents($file, "[{$date} 10:00:00] testing.ERROR: {$message}\n");
        $this->files[] = $file;
    }

    public function test_logs_rotate_daily_and_are_kept_30_days(): void
    {
        $this->assertSame('daily', config('logging.channels.stack.channels')[0] ?? null);
        $this->assertSame(30, (int) config('logging.channels.daily.days'));
    }

    public function test_reader_combines_daily_files_within_the_period(): void
    {
        $today = now()->toDateString();
        $old = now()->subDays(20)->toDateString();
        $this->log($today, 'uji-rotasi hari ini');
        $this->log($old, 'uji-rotasi lama');

        $reader = new LogReader;

        $week = $reader->read('debug', 'uji-rotasi', period: DevPeriod::make('7d'));
        $this->assertSame(['uji-rotasi hari ini'], array_column($week['entries'], 'message'));

        $month = $reader->read('debug', 'uji-rotasi', period: DevPeriod::make('30d'));
        $this->assertSame(['uji-rotasi hari ini', 'uji-rotasi lama'], array_column($month['entries'], 'message'));
        $this->assertGreaterThanOrEqual(2, $month['files']);
    }
}
