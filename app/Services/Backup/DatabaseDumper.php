<?php

namespace App\Services\Backup;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Dump & pulihkan database untuk backup.
 *
 * - MySQL/MariaDB: memakai `mysqldump` (konsisten lewat --single-transaction). Bila program itu
 *   tidak tersedia di server, dump dibuat oleh PHP (tabel per tabel) dengan format yang sama.
 * - SQLite: salinan file database yang konsisten (VACUUM INTO).
 */
class DatabaseDumper
{
    /** Penanda akhir dump buatan PHP (mysqldump menulis "-- Dump completed"). */
    public const PHP_DUMP_FOOTER = '-- codevas dump completed';

    private const MAX_STATEMENT_BYTES = 512 * 1024;

    public function connection(): Connection
    {
        return DB::connection();
    }

    public function driver(): string
    {
        return $this->connection()->getDriverName();
    }

    /** Nama file dump di dalam ZIP. */
    public function filename(): string
    {
        return $this->driver() === 'sqlite' ? 'database.sqlite' : 'database.sql';
    }

    /**
     * @return array{driver: string, method: string, tables: array<string, int>}
     */
    public function dump(string $target): array
    {
        $tables = $this->tableCounts();

        $method = match ($this->driver()) {
            'sqlite' => $this->dumpSqlite($target),
            'mysql', 'mariadb' => $this->dumpMysql($target),
            default => throw new RuntimeException("Driver database {$this->driver()} belum didukung untuk backup."),
        };

        return ['driver' => $this->driver(), 'method' => $method, 'tables' => $tables];
    }

    /** @return array<string, int> jumlah baris per tabel (untuk manifest & pengecekan) */
    public function tableCounts(): array
    {
        $counts = [];
        foreach ($this->tables() as $table) {
            $counts[$table] = (int) DB::table($table)->count();
        }

        return $counts;
    }

    /** @return list<string> */
    public function tables(): array
    {
        // MySQL: getTables() tanpa skema mengembalikan tabel SEMUA database di server → batasi ke database aplikasi.
        $schema = $this->driver() === 'sqlite' ? null : $this->connection()->getDatabaseName();

        return collect(Schema::connection($this->connection()->getName())->getTables($schema))
            ->when($schema, fn ($tables) => $tables->where('schema', $schema))
            ->pluck('name')
            ->reject(fn ($name) => str_starts_with($name, 'sqlite_'))
            ->sort()->values()->all();
    }

    // ================================================================ dump

    private function dumpSqlite(string $target): string
    {
        @unlink($target);

        // VACUUM INTO = salinan konsisten tercepat; tidak bisa dipakai di dalam transaksi.
        if ($this->connection()->transactionLevel() === 0) {
            try {
                $this->connection()->statement('VACUUM INTO ?', [$target]);
            } catch (Throwable) {
                @unlink($target);
            }
        }

        if (! is_file($target) || filesize($target) === 0) {
            $this->copySqlite($target);
        }

        if (! is_file($target) || filesize($target) === 0) {
            throw new RuntimeException('Salinan database SQLite gagal dibuat.');
        }

        return 'sqlite';
    }

    /** Salin struktur & isi ke file SQLite baru lewat koneksi terpisah. */
    private function copySqlite(string $target): void
    {
        $source = $this->connection()->getPdo();
        $copy = new \PDO('sqlite:'.$target);
        $copy->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $copy->beginTransaction();

        $objects = $source->query("SELECT type, name, sql FROM sqlite_master WHERE sql IS NOT NULL AND name NOT LIKE 'sqlite_%' ORDER BY CASE type WHEN 'table' THEN 0 ELSE 1 END")->fetchAll(\PDO::FETCH_ASSOC);

        foreach ($objects as $object) {
            $copy->exec($object['sql']);
            if ($object['type'] !== 'table') {
                continue;
            }

            $rows = $source->query('SELECT * FROM "'.str_replace('"', '""', $object['name']).'"');
            $insert = null;
            while ($row = $rows->fetch(\PDO::FETCH_ASSOC)) {
                $insert ??= $copy->prepare('INSERT INTO "'.str_replace('"', '""', $object['name']).'" ("'
                    .implode('","', array_map(fn ($c) => str_replace('"', '""', $c), array_keys($row))).'") VALUES ('
                    .implode(',', array_fill(0, count($row), '?')).')');
                $insert->execute(array_values($row));
            }
        }

        $copy->commit();
        $copy = null;
    }

    private function dumpMysql(string $target): string
    {
        $binary = $this->binary((string) config('codevas.backup.mysqldump', 'mysqldump'));

        if ($binary) {
            $config = $this->connection()->getConfig();
            $process = new Process([
                $binary,
                '--host='.($config['host'] ?? '127.0.0.1'),
                '--port='.($config['port'] ?? 3306),
                '--user='.($config['username'] ?? 'root'),
                '--single-transaction', '--quick', '--routines', '--triggers', '--no-tablespaces',
                '--default-character-set=utf8mb4',
                '--result-file='.$target,
                $config['database'],
            ], null, ['MYSQL_PWD' => (string) ($config['password'] ?? '')], null, 3600);
            $process->run();

            if ($process->isSuccessful() && is_file($target) && filesize($target) > 0) {
                return 'mysqldump';
            }

            report(new RuntimeException('mysqldump gagal, beralih ke dump PHP: '.mb_substr($process->getErrorOutput(), 0, 300)));
        }

        $this->dumpMysqlWithPhp($target);

        return 'php';
    }

    /** Dump tabel per tabel dengan PHP (struktur + isi), bisa dipulihkan dengan `mysql` maupun importer di bawah. */
    private function dumpMysqlWithPhp(string $target): void
    {
        $pdo = $this->connection()->getPdo();
        $out = fopen($target, 'wb');

        try {
            fwrite($out, "-- codevas database backup (PHP)\n-- ".now()->toIso8601String()."\n\n");
            fwrite($out, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET UNIQUE_CHECKS=0;\n\n");

            foreach ($this->tables() as $table) {
                $create = (array) DB::selectOne('SHOW CREATE TABLE `'.str_replace('`', '``', $table).'`');
                $ddl = (string) array_values($create)[1];

                fwrite($out, "DROP TABLE IF EXISTS `{$table}`;\n".str_replace("\n", ' ', $ddl).";\n");

                // INSERT digabung sampai ±512 KB (di bawah max_allowed_packet MySQL default 1 MB).
                $buffer = [];
                $bufferBytes = 0;
                foreach (DB::table($table)->cursor() as $row) {
                    $values = '('.implode(',', array_map(fn ($v) => $this->literal($pdo, $v), (array) $row)).')';
                    if ($buffer && $bufferBytes + strlen($values) > self::MAX_STATEMENT_BYTES) {
                        fwrite($out, "INSERT INTO `{$table}` VALUES ".implode(',', $buffer).";\n");
                        [$buffer, $bufferBytes] = [[], 0];
                    }
                    $buffer[] = $values;
                    $bufferBytes += strlen($values) + 1;
                }
                if ($buffer) {
                    fwrite($out, "INSERT INTO `{$table}` VALUES ".implode(',', $buffer).";\n");
                }
                fwrite($out, "\n");
            }

            fwrite($out, "SET FOREIGN_KEY_CHECKS=1;\nSET UNIQUE_CHECKS=1;\n".self::PHP_DUMP_FOOTER."\n");
        } finally {
            fclose($out);
        }
    }

    /** Nilai SQL; baris baru di-escape sehingga setiap pernyataan selalu berakhir dengan ";\n". */
    private function literal(\PDO $pdo, mixed $value): string
    {
        if ($value === null) {
            return 'NULL';
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        return "'".strtr((string) $value, ['\\' => '\\\\', "\0" => '\\0', "\n" => '\\n', "\r" => '\\r', "'" => "\\'", '"' => '\\"', "\x1a" => '\\Z'])."'";
    }

    // ================================================================ cek & pulihkan

    /** Dump utuh? (tidak terpotong di tengah) */
    public static function looksComplete(string $path, string $driver): bool
    {
        if (! is_file($path) || filesize($path) === 0) {
            return false;
        }

        if ($driver === 'sqlite') {
            return file_get_contents($path, false, null, 0, 16) === "SQLite format 3\0";
        }

        $handle = fopen($path, 'rb');
        fseek($handle, -min(4096, filesize($path)), SEEK_END);
        $tail = (string) stream_get_contents($handle);
        fclose($handle);

        return str_contains($tail, '-- Dump completed') || str_contains($tail, self::PHP_DUMP_FOOTER);
    }

    public function restore(string $path): string
    {
        if ($this->driver() === 'sqlite') {
            $database = $this->connection()->getConfig('database');
            if ($database === ':memory:') {
                throw new RuntimeException('Database SQLite in-memory tidak bisa dipulihkan.');
            }
            DB::disconnect();
            copy($path, $database);
            DB::reconnect();

            return 'sqlite';
        }

        $binary = $this->binary((string) config('codevas.backup.mysql', 'mysql'));
        if ($binary) {
            $config = $this->connection()->getConfig();
            $process = new Process([
                $binary,
                '--host='.($config['host'] ?? '127.0.0.1'),
                '--port='.($config['port'] ?? 3306),
                '--user='.($config['username'] ?? 'root'),
                '--default-character-set=utf8mb4',
                $config['database'],
            ], null, ['MYSQL_PWD' => (string) ($config['password'] ?? '')], fopen($path, 'rb'), 3600);
            $process->run();

            if (! $process->isSuccessful()) {
                throw new RuntimeException('Pemulihan database gagal: '.mb_substr($process->getErrorOutput(), 0, 500));
            }

            return 'mysql';
        }

        $this->importWithPhp($path);

        return 'php';
    }

    /** Jalankan file dump pernyataan demi pernyataan (setiap pernyataan diakhiri ";" di akhir baris). */
    private function importWithPhp(string $path): void
    {
        $pdo = $this->connection()->getPdo();
        $handle = fopen($path, 'rb');
        $statement = '';

        try {
            while (($line = fgets($handle)) !== false) {
                $trimmed = rtrim($line, "\r\n");
                if ($statement === '' && ($trimmed === '' || str_starts_with($trimmed, '--'))) {
                    continue;
                }

                $statement .= $line;
                if (str_ends_with(rtrim($trimmed), ';')) {
                    $pdo->exec($statement);
                    $statement = '';
                }
            }
        } finally {
            fclose($handle);
        }
    }

    private function binary(string $configured): ?string
    {
        if ($configured === '') {
            return null;
        }
        if (is_file($configured)) {
            return $configured;
        }

        try {
            return (new ExecutableFinder)->find($configured);
        } catch (Throwable) {
            return null;
        }
    }
}
