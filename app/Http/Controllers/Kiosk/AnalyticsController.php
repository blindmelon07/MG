<?php

namespace App\Http\Controllers\Kiosk;

use App\Http\Controllers\Controller;
use App\Models\KioskEvent;
use App\Support\Reports\VisitorSource;
use App\Support\Sync\KioskSync;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Anonymous usage pings from the kiosk pages, for Reports & Analytics.
 */
class AnalyticsController extends Controller
{
    public function store(Request $request): Response
    {
        $data = $request->validate([
            'session_id' => ['required', 'uuid'],
            'type' => ['required', Rule::in(KioskEvent::TYPES)],
            'category' => ['nullable', 'required_if:type,search', Rule::in(KioskEvent::CATEGORIES)],
            'subject_id' => ['nullable', 'integer', 'min:1'],
            'label' => ['nullable', 'string', 'max:255'],
            'term' => ['nullable', 'string', 'max:100'],
            'path' => ['nullable', 'string', 'max:255'],
        ]);

        $term = isset($data['term']) ? mb_strtolower(trim(preg_replace('/\s+/', ' ', $data['term']) ?? '')) : '';

        $event = KioskEvent::create([
            'session_id' => $data['session_id'],
            'source' => VisitorSource::of($request),
            'kiosk' => VisitorSource::kiosk(),
            'type' => $data['type'],
            'category' => $data['category'] ?? null,
            'subject_id' => $data['subject_id'] ?? null,
            'label' => $data['label'] ?? null,
            'term' => $term !== '' ? $term : null,
            'path' => $data['path'] ?? null,
        ]);

        KioskSync::record('kiosk.event', [
            ...$event->only(['uuid', 'session_id', 'source', 'kiosk', 'type', 'category', 'subject_id', 'label', 'term', 'path']),
            'occurred_at' => $event->occurred_at->toIso8601String(),
        ]);

        return response()->noContent();
    }
}
