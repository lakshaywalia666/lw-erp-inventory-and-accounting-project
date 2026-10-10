<?php

namespace App\Services\Backup;

use App\Models\BackupRecord;
use App\Models\BusinessSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BackupService
{
    private const EXCLUDED = ['migrations', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'sessions', 'password_reset_tokens', 'backup_records'];

    public function createDatabase(?int $userId = null): BackupRecord
    {
        $tables = $this->tables();
        $filename = 'database-'.now()->format('Ymd-His').'-'.Str::lower(Str::random(20)).'.ndjson.gz';
        $path = 'backups/'.$filename;
        Storage::disk('local')->makeDirectory('backups');
        $absolute = Storage::disk('local')->path($path);
        $handle = gzopen($absolute, 'wb9');
        if ($handle === false) {
            throw new \RuntimeException('Unable to create the private backup file.');
        }
        $rows = 0;
        try {
            $this->write($handle, ['format' => 'business-erp-ndjson', 'version' => 1, 'created_at' => now()->toIso8601String(), 'driver' => DB::getDriverName(), 'tables' => $tables]);
            foreach ($tables as $table) {
                $this->write($handle, ['record' => 'table', 'table' => $table]);
                DB::table($table)->orderBy($this->orderColumn($table))->chunk(500, function ($records) use ($handle, $table, &$rows): void {
                    foreach ($records as $record) {
                        $this->write($handle, ['record' => 'row', 'table' => $table, 'data' => (array) $record]);
                        $rows++;
                    }
                });
            }
            $this->write($handle, ['record' => 'end', 'rows' => $rows]);
        } finally {
            gzclose($handle);
        }

        return BackupRecord::query()->create([
            'type' => 'database', 'disk' => 'local', 'path' => $path, 'filename' => $filename,
            'size' => filesize($absolute), 'sha256' => hash_file('sha256', $absolute), 'status' => 'complete',
            'metadata' => ['rows' => $rows, 'tables' => count($tables), 'driver' => DB::getDriverName()], 'created_by' => $userId,
        ]);
    }

    public function createConfiguration(?int $userId = null): BackupRecord
    {
        $filename = 'configuration-'.now()->format('Ymd-His').'-'.Str::lower(Str::random(20)).'.json';
        $path = 'backups/'.$filename;
        $settings = BusinessSetting::query()->where('is_private', false)->get(['key', 'value', 'type', 'group'])->toArray();
        $json = json_encode(['format' => 'business-erp-configuration', 'version' => 1, 'created_at' => now()->toIso8601String(), 'settings' => $settings], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        Storage::disk('local')->put($path, $json);
        $absolute = Storage::disk('local')->path($path);

        return BackupRecord::query()->create(['type' => 'configuration', 'disk' => 'local', 'path' => $path, 'filename' => $filename, 'size' => filesize($absolute), 'sha256' => hash_file('sha256', $absolute), 'status' => 'complete', 'metadata' => ['settings' => count($settings)], 'created_by' => $userId]);
    }

    public function restore(BackupRecord $backup): void
    {
        if ($backup->type !== 'database' || $backup->status !== 'complete') {
            throw ValidationException::withMessages(['backup' => 'Choose a complete database backup.']);
        }
        $absolute = Storage::disk($backup->disk)->path($backup->path);
        if (! is_file($absolute) || ! hash_equals($backup->sha256, hash_file('sha256', $absolute))) {
            throw ValidationException::withMessages(['backup' => 'Backup file is missing or its checksum does not match.']);
        }
        [$header, $tables] = $this->validateFile($absolute);
        $current = $this->tables();
        if (array_diff($tables, $current) !== []) {
            throw ValidationException::withMessages(['backup' => 'Backup contains tables not present in this application version.']);
        }

        $driver = DB::getDriverName();
        $this->foreignKeys(false, $driver);
        try {
            DB::transaction(function () use ($absolute, $tables): void {
                foreach (array_reverse($tables) as $table) {
                    DB::table($table)->delete();
                }
                $handle = gzopen($absolute, 'rb');
                $buffer = [];
                $bufferTable = null;
                while (! gzeof($handle)) {
                    $line = gzgets($handle);
                    if ($line === false) {
                        break;
                    }
                    $record = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
                    if (($record['record'] ?? null) !== 'row') {
                        continue;
                    }
                    if ($bufferTable !== $record['table'] || count($buffer) >= 250) {
                        if ($buffer !== []) {
                            DB::table($bufferTable)->insert($buffer);
                        } $buffer = [];
                        $bufferTable = $record['table'];
                    }
                    $buffer[] = $record['data'];
                }
                if ($buffer !== []) {
                    DB::table($bufferTable)->insert($buffer);
                }
                gzclose($handle);
            }, 1);
        } finally {
            $this->foreignKeys(true, $driver);
        }
        Cache::flush();
    }

    public function delete(BackupRecord $backup): void
    {
        Storage::disk($backup->disk)->delete($backup->path);
        $backup->delete();
    }

    public function prune(): int
    {
        $automatic = BackupRecord::query()->whereNull('created_by')->where('type', 'database')->latest()->get();
        $keep = collect();
        foreach ($automatic as $backup) {
            $age = $backup->created_at->diffInDays(now());
            $bucket = $age < 7 ? 'day-'.$backup->created_at->format('Y-m-d') : ($age < 35 ? 'week-'.$backup->created_at->format('o-W') : 'month-'.$backup->created_at->format('Y-m'));
            if (! $keep->has($bucket) && ($age < 7 || ($age < 35 && $keep->filter(fn ($v, $k) => str_starts_with($k, 'week-'))->count() < 4) || ($age < 220 && $keep->filter(fn ($v, $k) => str_starts_with($k, 'month-'))->count() < 6))) {
                $keep->put($bucket, $backup->id);
            }
        }
        $delete = $automatic->whereNotIn('id', $keep->values());
        foreach ($delete as $backup) {
            $this->delete($backup);
        }

        return $delete->count();
    }

    private function validateFile(string $absolute): array
    {
        $handle = gzopen($absolute, 'rb');
        if ($handle === false) {
            throw ValidationException::withMessages(['backup' => 'Backup cannot be opened.']);
        }
        $first = gzgets($handle);
        $header = $first === false ? null : json_decode($first, true);
        if (($header['format'] ?? null) !== 'business-erp-ndjson' || ($header['version'] ?? null) !== 1 || ! is_array($header['tables'] ?? null)) {
            gzclose($handle);
            throw ValidationException::withMessages(['backup' => 'Backup header is invalid.']);
        }
        $allowed = $this->tables();
        $seenEnd = false;
        while (! gzeof($handle)) {
            $line = gzgets($handle);
            if ($line === false) {
                break;
            } $record = json_decode($line, true);
            if (! is_array($record)) {
                gzclose($handle);
                throw ValidationException::withMessages(['backup' => 'Backup contains invalid JSON data.']);
            } if (isset($record['table']) && ! in_array($record['table'], $allowed, true)) {
                gzclose($handle);
                throw ValidationException::withMessages(['backup' => 'Backup contains an invalid table name.']);
            } if (($record['record'] ?? null) === 'end') {
                $seenEnd = true;
            }
        }
        gzclose($handle);
        if (! $seenEnd) {
            throw ValidationException::withMessages(['backup' => 'Backup is incomplete.']);
        }

        return [$header, $header['tables']];
    }

    private function tables(): array
    {
        if (DB::getDriverName() === 'sqlite') {
            $names = collect(DB::select("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'"))->pluck('name')->all();
        } else {
            $names = collect(DB::select('SHOW TABLES'))->map(fn ($row) => array_values((array) $row)[0])->all();
        }

        return collect($names)->reject(fn ($table) => in_array($table, self::EXCLUDED, true))->sort()->values()->all();
    }

    private function orderColumn(string $table): string
    {
        $columns = collect(DB::getSchemaBuilder()->getColumnListing($table));

        return $columns->contains('id') ? 'id' : $columns->first();
    }

    private function foreignKeys(bool $enabled, string $driver): void
    {
        if ($driver === 'mysql') {
            DB::statement('SET FOREIGN_KEY_CHECKS='.($enabled ? '1' : '0'));
        }
        if ($driver === 'sqlite') {
            DB::statement('PRAGMA foreign_keys = '.($enabled ? 'ON' : 'OFF'));
        }
    }

    private function write($handle, array $data): void
    {
        gzwrite($handle, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
    }
}
