<?php

namespace App\Http\Controllers\Sync;

use App\Http\Controllers\Controller;
use App\Support\Sync\SyncPushHandler;
use App\Support\Sync\SyncTables;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The main server's sync API for kiosk PCs: what changed, the rows of a
 * table, uploaded files, and changes made on the kiosk.
 */
class SyncServerController extends Controller
{
    public function manifest(): JsonResponse
    {
        return response()->json([
            'schema' => SyncTables::schemaVersion(),
            'tables' => collect(SyncTables::names())
                ->mapWithKeys(fn (string $table) => [$table => SyncTables::fingerprint($table)]),
            'files' => SyncTables::files(),
        ]);
    }

    public function table(Request $request, string $table): JsonResponse
    {
        abort_unless(SyncTables::has($table), 404);

        $perPage = max(1, min(5000, (int) config('sync.page_size')));
        $page = max(1, $request->integer('page', 1));

        $rows = SyncTables::ordered($table)
            ->select(SyncTables::columns($table))
            ->offset(($page - 1) * $perPage)
            ->limit($perPage + 1)
            ->get();

        return response()->json([
            'rows' => $rows->take($perPage)->values(),
            'has_more' => $rows->count() > $perPage,
        ]);
    }

    public function file(Request $request): StreamedResponse
    {
        $path = $request->string('path')->toString();
        $disk = Storage::disk('public');

        abort_unless($path !== '' && SyncTables::isSyncedFile($path) && $disk->exists($path), 404);

        return $disk->download($path);
    }

    public function push(Request $request, SyncPushHandler $handler): JsonResponse
    {
        $data = $request->validate([
            'events' => ['present', 'array', 'max:500'],
            'events.*.uuid' => ['required', 'uuid'],
            'events.*.type' => ['required', 'string', 'max:50'],
            'events.*.payload' => ['present', 'array'],
            'events.*.occurred_at' => ['required', 'date'],
        ]);

        $kiosk = $request->header('X-Kiosk-Name', 'kiosk');
        $received = [];

        foreach ($data['events'] as $event) {
            try {
                $handler->apply($event, $kiosk);
            } catch (\Throwable $e) {
                // One bad event mustn't block the rest forever.
                Log::error("Sync: couldn't apply {$event['type']} from kiosk {$kiosk}: {$e->getMessage()}");
            }

            $received[] = $event['uuid'];
        }

        return response()->json(['received' => $received]);
    }
}
