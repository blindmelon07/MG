<?php

namespace App\Console\Commands;

use App\Models\SyncOutboxEvent;
use App\Support\Sync\KioskSync;
use App\Support\Sync\KioskSyncRunner;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class KioskSyncCommand extends Command
{
    protected $signature = 'kiosk:sync
        {--full : Copy every table again, not just the ones that changed}
        {--status : Show how the last sync went}
        {--make-token : Print a new random sync token}';

    protected $description = 'Sync this kiosk PC with the main server: send kiosk changes up, copy new data down';

    public function handle(): int
    {
        if ($this->option('make-token')) {
            $this->line(Str::random(64));

            return self::SUCCESS;
        }

        if ($this->option('status')) {
            return $this->showStatus();
        }

        $startedAt = now();

        try {
            $result = (new KioskSyncRunner(fn (string $line) => $this->line($line)))->run((bool) $this->option('full'));
        } catch (\Throwable $e) {
            $message = $e instanceof ConnectionException
                ? "Couldn't reach the main server (offline?). The kiosk keeps working from its local copy."
                : $e->getMessage();

            $this->remember([
                'ok' => false,
                'at' => $startedAt->toIso8601String(),
                'error' => $message,
            ]);
            Log::warning("Kiosk sync failed: {$e->getMessage()}");
            $this->error($message);

            if ($e instanceof ConnectionException) {
                $this->line('Server: '.config('sync.cloud_url'));
                $this->line('Details: '.$e->getMessage());

                // XAMPP's PHP ships without the certificates needed for https.
                if (Str::contains($e->getMessage(), ['cURL error 60', 'cURL error 77', 'SSL certificate'])) {
                    $this->line("PHP can't check the server's https certificate. In php.ini set curl.cainfo and openssl.cafile to a cacert.pem file (see docs\\kiosk-setup.md), then restart Apache.");
                }
            }

            return self::FAILURE;
        }

        $this->remember([
            'ok' => true,
            'at' => $startedAt->toIso8601String(),
            'last_success_at' => $startedAt->toIso8601String(),
            ...$result,
        ]);
        $this->info('Sync complete.');

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $status
     */
    private function remember(array $status): void
    {
        $previous = (array) Cache::get(KioskSync::STATUS_KEY, []);

        Cache::forever(KioskSync::STATUS_KEY, [
            'last_success_at' => $previous['last_success_at'] ?? null,
            ...$status,
        ]);
    }

    private function showStatus(): int
    {
        $status = (array) Cache::get(KioskSync::STATUS_KEY, []);

        $this->table(['', ''], [
            ['Set up as kiosk replica', KioskSync::isReplica() ? 'yes ('.config('sync.cloud_url').')' : 'no'],
            ['Last attempt', $status['at'] ?? 'never'],
            ['Last attempt result', isset($status['ok']) ? ($status['ok'] ? 'OK' : 'FAILED: '.$status['error']) : '—'],
            ['Last successful sync', $status['last_success_at'] ?? 'never'],
            ['Kiosk changes waiting to send', (string) SyncOutboxEvent::pending()->count()],
        ]);

        return self::SUCCESS;
    }
}
