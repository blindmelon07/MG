<?php

namespace App\Support\Sync;

use App\Models\SyncOutboxEvent;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * One sync of a kiosk PC with the main server:
 *
 * 1. Push: send what happened on the kiosk (kept in the outbox while offline).
 * 2. Pull: copy every table that changed on the server, all in one database
 *    transaction, so the kiosk never shows half-updated data.
 * 3. Files: download uploaded pictures the kiosk doesn't have yet.
 *
 * If the server can't be reached, nothing local changes and the kiosk keeps
 * working from its copy; the next run catches up.
 */
class KioskSyncRunner
{
    /** @var callable(string): void */
    private $log;

    /**
     * @param  (callable(string): void)|null  $log
     */
    public function __construct(?callable $log = null)
    {
        $this->log = $log ?? fn (string $line) => null;
    }

    /**
     * @return array{pushed: int, tables: list<string>, files: int, file_errors: int}
     */
    public function run(bool $full = false): array
    {
        if (! KioskSync::isReplica()) {
            throw new RuntimeException('This copy is not set up as a kiosk replica (set SYNC_CLOUD_URL and SYNC_TOKEN).');
        }

        $pushed = $this->push();
        $manifest = $this->manifest();
        $tables = $this->pull($manifest['tables'], $full);
        [$files, $fileErrors] = $this->downloadFiles($manifest['files']);

        return ['pushed' => $pushed, 'tables' => $tables, 'files' => $files, 'file_errors' => $fileErrors];
    }

    private function client(int $timeout = 30): PendingRequest
    {
        return Http::baseUrl(config('sync.cloud_url').'/api/sync')
            ->withToken((string) config('sync.token'))
            ->withHeaders(['X-Kiosk-Name' => (string) config('sync.kiosk_name')])
            ->acceptJson()
            ->connectTimeout(10)
            ->timeout($timeout);
    }

    /**
     * Sends waiting kiosk changes, oldest first. Any failure stops the whole
     * sync, so a pull can't overwrite changes the server hasn't seen yet.
     */
    private function push(): int
    {
        $sent = 0;

        while (true) {
            $batch = SyncOutboxEvent::pending()->orderBy('id')->limit(200)->get();

            if ($batch->isEmpty()) {
                return $sent;
            }

            $response = $this->client()->post('push', [
                'events' => $batch->map(fn (SyncOutboxEvent $event) => [
                    'uuid' => $event->uuid,
                    'type' => $event->type,
                    'payload' => $event->payload,
                    'occurred_at' => $event->occurred_at->toIso8601String(),
                ])->all(),
            ])->throw();

            $received = (array) $response->json('received', []);
            SyncOutboxEvent::whereIn('uuid', $received)->update(['sent_at' => now()]);
            $sent += count($received);

            // Sent events older than a month are just clutter.
            SyncOutboxEvent::where('sent_at', '<', now()->subMonth())->delete();

            if (count($received) < $batch->count()) {
                throw new RuntimeException('The main server did not accept every kiosk change; will retry.');
            }

            ($this->log)("Sent {$batch->count()} kiosk change(s) to the main server.");
        }
    }

    /**
     * @return array{schema: string, tables: array<string, string>, files: list<array{path: string, size: int}>}
     */
    private function manifest(): array
    {
        $manifest = $this->client()->get('manifest')->throw()->json();

        if (! is_array($manifest) || ! is_array($manifest['tables'] ?? null) || ! is_array($manifest['files'] ?? null)) {
            throw new RuntimeException('The main server did not answer with sync data. Check SYNC_CLOUD_URL and that SYNC_SERVER_TOKEN is set there.');
        }

        if (($manifest['schema'] ?? null) !== SyncTables::schemaVersion()) {
            throw new RuntimeException('The kiosk and the main server run different versions of the system. Update this kiosk (git pull, composer install, php artisan migrate), then sync again.');
        }

        $tables = [];

        foreach ($manifest['tables'] as $table => $fingerprint) {
            $tables[(string) $table] = (string) $fingerprint;
        }

        $files = [];

        foreach ($manifest['files'] as $file) {
            if (is_array($file) && isset($file['path'], $file['size'])) {
                $files[] = ['path' => (string) $file['path'], 'size' => (int) $file['size']];
            }
        }

        return ['schema' => (string) $manifest['schema'], 'tables' => $tables, 'files' => $files];
    }

    /**
     * @param  array<string, string>  $fingerprints
     * @return list<string> the tables that were copied
     */
    private function pull(array $fingerprints, bool $full): array
    {
        $known = $full ? [] : (array) Cache::get(KioskSync::FINGERPRINTS_KEY, []);
        $changed = array_values(array_filter(
            SyncTables::names(),
            fn (string $table) => isset($fingerprints[$table]) && ($known[$table] ?? null) !== $fingerprints[$table],
        ));

        if ($changed === []) {
            ($this->log)('Everything is up to date.');

            return [];
        }

        // Download everything first; only then touch the local database.
        $dir = storage_path('app/sync-download');
        File::ensureDirectoryExists($dir);
        $downloads = [];

        foreach ($changed as $table) {
            $downloads[$table] = $this->download($table, "{$dir}/{$table}.jsonl");
        }

        $oldSettingKeys = in_array('settings', $changed, true) ? DB::table('settings')->pluck('key')->all() : [];

        $this->replace($downloads);

        foreach ($downloads as $file) {
            File::delete($file);
        }

        // Settings are cached; drop the stale values.
        if ($oldSettingKeys !== [] || in_array('settings', $changed, true)) {
            foreach (array_unique([...$oldSettingKeys, ...DB::table('settings')->pluck('key')->all()]) as $key) {
                Cache::forget("settings.{$key}");
            }
        }

        Cache::forever(KioskSync::FINGERPRINTS_KEY, array_merge($known, array_intersect_key($fingerprints, array_flip($changed))));
        ($this->log)('Updated: '.implode(', ', $changed).'.');

        return $changed;
    }

    private function download(string $table, string $path): string
    {
        $handle = self::open($path, 'w');
        $page = 1;

        try {
            do {
                $response = $this->client(120)->get("tables/{$table}", ['page' => $page])->throw();

                foreach ((array) $response->json('rows', []) as $row) {
                    fwrite($handle, json_encode($row, JSON_UNESCAPED_UNICODE)."\n");
                }

                $page++;
            } while ($response->json('has_more'));
        } finally {
            fclose($handle);
        }

        return $path;
    }

    /**
     * Swap in the downloaded tables in one go.
     *
     * @param  array<string, string>  $downloads  table => downloaded rows file
     */
    private function replace(array $downloads): void
    {
        // Staff accounts arrive without passwords; give them one nobody knows.
        $lockedPassword = Hash::make(Str::random(40));

        // Parent and child tables are replaced together, in any order.
        Schema::disableForeignKeyConstraints();

        try {
            DB::transaction(function () use ($downloads, $lockedPassword): void {
                foreach ($downloads as $table => $file) {
                    $localColumns = array_flip(Schema::getColumnListing($table));
                    DB::table($table)->delete();

                    $chunk = [];
                    $handle = self::open($file, 'r');

                    while (($line = fgets($handle)) !== false) {
                        $row = array_intersect_key((array) json_decode($line, true), $localColumns);

                        if ($table === 'users') {
                            $row['password'] = $lockedPassword;
                        }

                        $chunk[] = $row;

                        if (count($chunk) === 200) {
                            DB::table($table)->insert($chunk);
                            $chunk = [];
                        }
                    }

                    fclose($handle);

                    if ($chunk !== []) {
                        DB::table($table)->insert($chunk);
                    }
                }
            });
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    /**
     * @return resource
     */
    private static function open(string $path, string $mode)
    {
        $handle = fopen($path, $mode);

        if ($handle === false) {
            throw new RuntimeException("Couldn't open {$path}. Check the storage folder's permissions.");
        }

        return $handle;
    }

    /**
     * @param  list<array{path: string, size: int}>  $files
     * @return array{0: int, 1: int} downloaded, failed
     */
    private function downloadFiles(array $files): array
    {
        $disk = Storage::disk('public');
        $downloaded = 0;
        $failed = 0;

        foreach ($files as $file) {
            $path = $file['path'];

            if ($disk->exists($path) && $disk->size($path) === $file['size']) {
                continue;
            }

            try {
                $response = $this->client(300)->get('files', ['path' => $path])->throw();
                $body = $response->body();

                // Something other than the file (e.g. a hosting error page)
                // would show as a broken picture, so don't keep it.
                if (strlen($body) !== $file['size']) {
                    throw new RuntimeException(sprintf(
                        'got %d bytes (%s) instead of the %d-byte file',
                        strlen($body),
                        $response->header('Content-Type') ?: 'unknown type',
                        $file['size'],
                    ));
                }

                $disk->put($path, $body);
                $downloaded++;
            } catch (\Throwable $e) {
                // A missing picture isn't worth failing the sync over.
                $failed++;
                ($this->log)("Couldn't download {$path}: {$e->getMessage()}");
            }
        }

        if ($downloaded > 0) {
            ($this->log)("Downloaded {$downloaded} file(s).");
        }

        return [$downloaded, $failed];
    }
}
