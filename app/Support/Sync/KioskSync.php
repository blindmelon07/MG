<?php

namespace App\Support\Sync;

use App\Models\SyncOutboxEvent;
use Illuminate\Support\Str;

/**
 * The kiosk PC's side of the sync with the main server.
 */
class KioskSync
{
    /** Cache key (local to the kiosk) for the last sync's outcome. */
    public const STATUS_KEY = 'sync.status';

    /** Cache key for the server table versions the kiosk last copied. */
    public const FINGERPRINTS_KEY = 'sync.fingerprints';

    /**
     * Is this copy a kiosk replica that syncs with a main server?
     */
    public static function isReplica(): bool
    {
        return filled(config('sync.cloud_url')) && filled(config('sync.token'));
    }

    /**
     * Queue a local change for the main server. Does nothing on the main
     * server itself, where the change already happened in the real data.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function record(string $type, array $payload): void
    {
        if (! self::isReplica()) {
            return;
        }

        SyncOutboxEvent::create([
            'uuid' => (string) Str::uuid(),
            'type' => $type,
            'payload' => $payload,
            'occurred_at' => now(),
        ]);
    }
}
