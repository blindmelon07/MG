<?php

namespace App\Http\Controllers\Kiosk;

use App\Http\Controllers\Controller;
use App\Models\KioskFeedback;
use App\Support\Reports\VisitorSource;
use App\Support\Sync\KioskSync;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Ratings and suggestions visitors leave on the kiosk.
 */
class FeedbackController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'session_id' => ['nullable', 'uuid'],
            'rating' => ['required', 'integer', 'between:1,5'],
            'topic' => ['nullable', Rule::in(array_keys(KioskFeedback::TOPICS))],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);

        $feedback = KioskFeedback::create([
            'session_id' => $data['session_id'] ?? null,
            'source' => VisitorSource::of($request),
            'kiosk' => VisitorSource::kiosk(),
            'rating' => $data['rating'],
            'topic' => $data['topic'] ?? null,
            'comment' => filled($data['comment'] ?? null) ? trim($data['comment']) : null,
        ]);

        KioskSync::record('kiosk.feedback', [
            ...$feedback->only(['uuid', 'session_id', 'source', 'kiosk', 'rating', 'topic', 'comment']),
            'created_at' => $feedback->created_at->toIso8601String(),
        ]);

        return response()->json(['status' => 'ok']);
    }
}
