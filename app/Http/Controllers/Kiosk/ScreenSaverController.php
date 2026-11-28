<?php

namespace App\Http\Controllers\Kiosk;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\ScreenSaverSlide;
use App\Support\ScreenSaver;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;

/**
 * What the kiosk's idle screen saver shows. Fetched by the page itself, so
 * every kiosk screen gets fresh slides without a page load.
 */
class ScreenSaverController extends Controller
{
    public function feed(): JsonResponse
    {
        $settings = ScreenSaver::current();

        $slides = ScreenSaverSlide::active()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (ScreenSaverSlide $slide) => [
                'key' => "slide-{$slide->id}",
                'kind' => $slide->kind,
                'title' => $slide->title,
                'body' => $slide->body,
                'image_url' => $slide->image_url,
                'meta' => null,
            ]);

        if ($settings['include_announcements']) {
            $slides = $slides->concat($this->announcementSlides());
        }

        return response()->json([
            'settings' => $settings,
            'slides' => $slides->values(),
        ]);
    }

    /**
     * Upcoming events first, then the newest announcements; only those meant
     * for everyone, since the screen is public.
     *
     * @return list<array<string, mixed>>
     */
    private function announcementSlides(): array
    {
        $today = Date::today();

        return Announcement::published()
            ->where('audience', 'all')
            ->where(fn ($query) => $query->where('type', '!=', 'event')
                ->orWhere('event_start_at', '>=', $today)
                ->orWhere('event_end_at', '>=', $today))
            ->with(['media' => fn ($query) => $query->where('type', 'image')->orderBy('sort_order')])
            ->orderByRaw("case when type = 'event' then 0 else 1 end")
            ->latest('published_at')
            ->take(5)
            ->get()
            ->map(function (Announcement $announcement): array {
                $meta = null;

                if ($announcement->type === 'event' && $announcement->event_start_at) {
                    $meta = $announcement->event_start_at->format('l, F j · g:i A');

                    if ($announcement->location) {
                        $meta .= " · {$announcement->location}";
                    }
                }

                return [
                    'key' => "announcement-{$announcement->id}",
                    'kind' => $announcement->type === 'event' ? 'event' : 'announcement',
                    'title' => $announcement->title,
                    'body' => Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags($announcement->content)) ?? ''), 220),
                    'image_url' => $announcement->media->first()?->url,
                    'meta' => $meta,
                ];
            })
            ->all();
    }
}
