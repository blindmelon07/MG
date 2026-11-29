<?php

namespace App\Support\Reports;

use App\Models\Announcement;
use App\Models\ChatbotFaq;
use App\Models\ChatbotLog;
use App\Models\KioskEvent;
use App\Models\KioskFeedback;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Reports & Analytics for one date range: kiosk usage, searches, chatbot,
 * FAQs, announcements and visitor feedback. Days and hours are counted in
 * the campus time zone; the database stores UTC.
 */
class KioskReport
{
    /** @var list<int> */
    public const PRESETS = [7, 30, 90, 365];

    public const MAX_DAYS = 366;

    private string $tz;

    public function __construct(
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
    ) {
        $this->tz = $from->getTimezone()->getName();
    }

    /**
     * The range from ?from=&to= (dates), or ?days= (a preset), else the last 30 days.
     */
    public static function fromRequest(Request $request): self
    {
        $tz = (string) config('kiosk.report_timezone', 'Asia/Manila');
        $today = CarbonImmutable::now($tz)->endOfDay();

        $from = self::date($request->query('from'), $tz);
        $to = self::date($request->query('to'), $tz);

        if ($from && $to) {
            if ($from->gt($to)) {
                [$from, $to] = [$to, $from];
            }

            $to = $to->min($today)->endOfDay();
            $from = $from->max($to->subDays(self::MAX_DAYS - 1)->startOfDay())->startOfDay();

            return new self($from, $to);
        }

        $days = in_array((int) $request->query('days'), self::PRESETS, true) ? (int) $request->query('days') : 30;

        return new self($today->subDays($days - 1)->startOfDay(), $today);
    }

    private static function date(mixed $value, string $tz): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            return CarbonImmutable::createFromFormat('!Y-m-d', $value, $tz) ?: null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function days(): int
    {
        return (int) $this->from->diffInDays($this->to->startOfDay()) + 1;
    }

    public function label(): string
    {
        return $this->from->format('M j, Y').' – '.$this->to->format('M j, Y');
    }

    public function filename(string $extension): string
    {
        return 'kiosk-report-'.$this->from->format('Y-m-d').'-to-'.$this->to->format('Y-m-d').'.'.$extension;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'range' => [
                'from' => $this->from->format('Y-m-d'),
                'to' => $this->to->format('Y-m-d'),
                'days' => $this->days(),
                'label' => $this->label(),
                'timezone' => $this->tz,
            ],
            'usage' => $this->usage(),
            'searches' => $this->searches(),
            'chatbot' => $this->chatbot(),
            'faqs' => $this->faqs(),
            'announcements' => $this->announcements(),
            'feedback' => $this->feedback(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function usage(): array
    {
        $daily = $this->emptyDays(['sessions' => 0, 'page_views' => 0]);
        $hourly = array_fill(0, 24, 0);
        $sources = [];
        $kiosks = [];
        $durations = [];

        $sessions = KioskEvent::query()
            ->whereBetween('occurred_at', $this->utcRange())
            ->groupBy('session_id')
            ->selectRaw('session_id, min(occurred_at) as started_at, max(occurred_at) as ended_at, max(source) as source, max(kiosk) as kiosk')
            ->toBase()
            ->get();

        foreach ($sessions as $session) {
            $start = $this->local((string) $session->started_at);
            $day = $start->format('Y-m-d');

            if (isset($daily[$day])) {
                $daily[$day]['sessions']++;
            }

            $hourly[(int) $start->format('G')]++;
            $sources[$session->source] = ($sources[$session->source] ?? 0) + 1;
            $kiosk = $session->kiosk ?? ($session->source === 'kiosk' ? 'Main server' : null);

            if ($kiosk !== null) {
                $kiosks[$kiosk] = ($kiosks[$kiosk] ?? 0) + 1;
            }

            $durations[] = $start->diffInSeconds($this->local((string) $session->ended_at));
        }

        $pageViews = 0;

        foreach ($this->hourlyCounts(KioskEvent::where('type', 'page_view'), 'occurred_at') as $day => $count) {
            $pageViews += $count;

            if (isset($daily[$day])) {
                $daily[$day]['page_views'] += $count;
            }
        }

        $sections = [];

        $paths = KioskEvent::where('type', 'page_view')
            ->whereBetween('occurred_at', $this->utcRange())
            ->groupBy('path')
            ->selectRaw('path, count(*) as total')
            ->toBase()
            ->get();

        foreach ($paths as $row) {
            $section = self::section((string) $row->path);
            $sections[$section] = ($sections[$section] ?? 0) + (int) $row->total;
        }

        arsort($sections);
        arsort($sources);
        arsort($kiosks);

        $total = $sessions->count();

        return [
            'sessions' => $total,
            'page_views' => $pageViews,
            'pages_per_session' => $total > 0 ? round($pageViews / $total, 1) : 0,
            'average_seconds' => $durations === [] ? 0 : (int) round(array_sum($durations) / count($durations)),
            'busiest_hour' => $total > 0 ? array_search(max($hourly), $hourly, true) : null,
            'daily' => array_map(
                fn (string $date, array $row) => ['date' => $date, ...$row],
                array_keys($daily),
                $daily,
            ),
            'hourly' => array_map(fn (int $hour, int $count) => ['hour' => $hour, 'sessions' => $count], array_keys($hourly), $hourly),
            'sections' => self::ranked($sections),
            'sources' => array_map(
                fn (array $row) => [...$row, 'label' => VisitorSource::LABELS[$row['label']] ?? ucfirst($row['label'])],
                self::ranked($sources),
            ),
            'kiosks' => self::ranked($kiosks),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function searches(): array
    {
        $base = fn () => KioskEvent::where('type', 'search')->whereBetween('occurred_at', $this->utcRange());

        $top = fn (string $category) => $base()
            ->where('category', $category)
            ->whereNotNull('label')
            ->groupBy('subject_id')
            ->selectRaw('subject_id, max(label) as label, count(*) as total')
            ->orderByDesc('total')
            ->limit(10)
            ->toBase()
            ->get()
            ->map(fn ($row) => ['label' => (string) $row->label, 'count' => (int) $row->total])
            ->all();

        $terms = $base()
            ->whereNotNull('term')
            ->groupBy('term')
            ->selectRaw('term, count(*) as total')
            ->orderByDesc('total')
            ->limit(15)
            ->toBase()
            ->get()
            ->map(fn ($row) => ['label' => (string) $row->term, 'count' => (int) $row->total])
            ->all();

        $byCategory = $base()->groupBy('category')->selectRaw('category, count(*) as total')->toBase()->pluck('total', 'category');

        return [
            'total' => (int) $byCategory->sum(),
            'buildings' => $top('building'),
            'offices' => $top('office'),
            'personnel' => $top('personnel'),
            'terms' => $terms,
            'by_category' => [
                ['label' => 'Buildings & facilities', 'count' => (int) ($byCategory['building'] ?? 0)],
                ['label' => 'Offices', 'count' => (int) ($byCategory['office'] ?? 0)],
                ['label' => 'Personnel', 'count' => (int) ($byCategory['personnel'] ?? 0)],
                ['label' => 'School manual', 'count' => (int) ($byCategory['manual'] ?? 0)],
                ['label' => 'Announcements', 'count' => (int) ($byCategory['announcement'] ?? 0)],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function chatbot(): array
    {
        $logs = fn () => ChatbotLog::whereBetween('created_at', $this->utcRange());

        $daily = $this->emptyDays(['inquiries' => 0]);

        foreach ($this->hourlyCounts(ChatbotLog::query(), 'created_at') as $day => $count) {
            if (isset($daily[$day])) {
                $daily[$day]['inquiries'] += $count;
            }
        }

        $inquiries = $logs()->count();
        $helpful = $logs()->where('was_helpful', true)->count();
        $notHelpful = $logs()->where('was_helpful', false)->count();
        $rated = $helpful + $notHelpful;
        $matched = $logs()->whereNotNull('matched_faq_id')->count();

        return [
            'inquiries' => $inquiries,
            'conversations' => $logs()->distinct()->count('session_id'),
            'answered_from_faq' => $matched,
            'faq_match_rate' => $inquiries > 0 ? (int) round($matched / $inquiries * 100) : 0,
            'helpful' => $helpful,
            'not_helpful' => $notHelpful,
            'unrated' => $inquiries - $rated,
            'helpful_rate' => $rated > 0 ? (int) round($helpful / $rated * 100) : null,
            'daily' => array_map(
                fn (string $date, array $row) => ['date' => $date, ...$row],
                array_keys($daily),
                $daily,
            ),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function faqs(): array
    {
        $logs = fn () => ChatbotLog::whereBetween('created_at', $this->utcRange());

        $matched = $logs()
            ->whereNotNull('matched_faq_id')
            ->groupBy('matched_faq_id')
            ->selectRaw('matched_faq_id, count(*) as total')
            ->orderByDesc('total')
            ->limit(10)
            ->toBase()
            ->get();

        $questions = ChatbotFaq::whereIn('id', $matched->pluck('matched_faq_id'))->pluck('question', 'id');

        $common = fn (Builder $query, int $limit) => $query
            ->groupByRaw('lower(question)')
            ->selectRaw('lower(question) as question, count(*) as total')
            ->orderByDesc('total')
            ->limit($limit)
            ->toBase()
            ->get()
            ->map(fn ($row) => ['label' => self::clip((string) $row->question), 'count' => (int) $row->total])
            ->all();

        return [
            'top_faqs' => $matched
                ->map(fn ($row) => [
                    'label' => (string) ($questions[$row->matched_faq_id] ?? 'Deleted FAQ'),
                    'count' => (int) $row->total,
                ])
                ->all(),
            'top_questions' => $common($logs(), 15),
            // Questions no FAQ answered: candidates for new FAQs.
            'unmatched_questions' => $common($logs()->whereNull('matched_faq_id'), 15),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function announcements(): array
    {
        $range = $this->utcRange();
        $status = Announcement::groupBy('status')->selectRaw('status, count(*) as total')->toBase()->pluck('total', 'status');

        $recent = Announcement::query()
            ->where(fn ($query) => $query->whereBetween('published_at', $range)
                ->orWhereBetween('archived_at', $range)
                ->orWhereBetween('created_at', $range))
            ->latest('updated_at')
            ->limit(50)
            ->get(['id', 'title', 'type', 'status', 'published_at', 'archived_at', 'created_at'])
            ->map(fn (Announcement $a) => [
                'id' => $a->id,
                'title' => $a->title,
                'type' => $a->type,
                'status' => $a->status,
                'published_at' => $a->published_at?->setTimezone($this->tz)->format('Y-m-d H:i'),
                'archived_at' => $a->archived_at?->setTimezone($this->tz)->format('Y-m-d H:i'),
            ])
            ->all();

        return [
            'published' => (int) ($status['published'] ?? 0),
            'archived' => (int) ($status['archived'] ?? 0),
            'draft' => (int) ($status['draft'] ?? 0),
            'published_in_range' => Announcement::whereBetween('published_at', $range)->count(),
            'archived_in_range' => Announcement::whereBetween('archived_at', $range)->count(),
            'events_in_range' => Announcement::where('type', 'event')->whereBetween('published_at', $range)->count(),
            'recent' => $recent,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function feedback(int $recentLimit = 20): array
    {
        $query = fn () => KioskFeedback::whereBetween('created_at', $this->utcRange());

        $ratings = $query()->groupBy('rating')->selectRaw('rating, count(*) as total')->toBase()->pluck('total', 'rating');
        $total = (int) $ratings->sum();
        $sum = $ratings->reduce(fn (int $carry, $count, $rating) => $carry + (int) $rating * (int) $count, 0);

        $topics = $query()
            ->groupBy('topic')
            ->selectRaw('topic, count(*) as total, avg(rating) as average')
            ->orderByDesc('total')
            ->toBase()
            ->get()
            ->map(fn ($row) => [
                'label' => KioskFeedback::TOPICS[$row->topic] ?? 'Not specified',
                'count' => (int) $row->total,
                'average' => round((float) $row->average, 1),
            ])
            ->all();

        $positive = (int) ($ratings[4] ?? 0) + (int) ($ratings[5] ?? 0);

        return [
            'total' => $total,
            'average' => $total > 0 ? round($sum / $total, 1) : null,
            'satisfaction' => $total > 0 ? (int) round($positive / $total * 100) : null,
            'with_comments' => $query()->whereNotNull('comment')->count(),
            'distribution' => array_map(fn (int $stars) => ['rating' => $stars, 'count' => (int) ($ratings[$stars] ?? 0)], [5, 4, 3, 2, 1]),
            'topics' => $topics,
            'recent' => $query()
                ->whereNotNull('comment')
                ->latest('created_at')
                ->limit($recentLimit)
                ->get()
                ->map(fn (KioskFeedback $f) => [
                    'id' => $f->id,
                    'rating' => $f->rating,
                    'topic' => KioskFeedback::TOPICS[$f->topic] ?? null,
                    'comment' => (string) $f->comment,
                    'source' => VisitorSource::LABELS[$f->source] ?? $f->source,
                    'kiosk' => $f->kiosk,
                    'created_at' => $f->created_at->setTimezone($this->tz)->format('Y-m-d H:i'),
                ])
                ->all(),
        ];
    }

    /**
     * The kiosk page a path belongs to.
     */
    public static function section(string $path): string
    {
        $path = '/'.trim(strtok($path, '?') ?: '', '/');

        return match (true) {
            $path === '/' => 'Home & wayfinding',
            str_starts_with($path, '/directory') => 'Directory',
            str_starts_with($path, '/manuals') => 'School manual',
            str_starts_with($path, '/announcements') => 'Announcements & events',
            str_starts_with($path, '/maps') => 'Campus map',
            str_starts_with($path, '/student') => 'My Acads',
            default => 'Other',
        };
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function utcRange(): array
    {
        return [
            Carbon::instance($this->from)->setTimezone('UTC'),
            Carbon::instance($this->to)->setTimezone('UTC'),
        ];
    }

    private function local(string $utc): CarbonImmutable
    {
        return CarbonImmutable::parse($utc, 'UTC')->setTimezone($this->tz);
    }

    /**
     * Row counts per local day, counted per UTC hour in the database so the
     * shift to campus time stays exact.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @param  'occurred_at'|'created_at'  $column
     * @return array<string, int> local date => count
     */
    private function hourlyCounts(Builder $query, string $column): array
    {
        // Spelled out per column so only fixed SQL ever reaches the query.
        $sqlite = DB::connection()->getDriverName() === 'sqlite';
        $bucket = match ($column) {
            'occurred_at' => $sqlite ? "strftime('%Y-%m-%d %H', occurred_at)" : "DATE_FORMAT(occurred_at, '%Y-%m-%d %H')",
            'created_at' => $sqlite ? "strftime('%Y-%m-%d %H', created_at)" : "DATE_FORMAT(created_at, '%Y-%m-%d %H')",
        };

        $days = [];

        $rows = $query->whereBetween($column, $this->utcRange())
            ->groupByRaw($bucket)
            ->selectRaw($bucket.' as bucket, count(*) as total')
            ->toBase()
            ->get();

        foreach ($rows as $row) {
            $day = CarbonImmutable::createFromFormat('Y-m-d H', (string) $row->bucket, 'UTC')
                ?->setTimezone($this->tz)
                ->format('Y-m-d');

            if ($day !== null) {
                $days[$day] = ($days[$day] ?? 0) + (int) $row->total;
            }
        }

        return $days;
    }

    /**
     * @template T of array<string, int>
     *
     * @param  T  $row
     * @return array<string, T>
     */
    private function emptyDays(array $row): array
    {
        $days = [];

        for ($day = $this->from; $day->lte($this->to); $day = $day->addDay()) {
            $days[$day->format('Y-m-d')] = $row;
        }

        return $days;
    }

    /**
     * @param  array<string, int>  $counts
     * @return list<array{label: string, count: int}>
     */
    private static function ranked(array $counts): array
    {
        return array_map(
            fn (string|int $label, int $count) => ['label' => (string) $label, 'count' => $count],
            array_keys($counts),
            $counts,
        );
    }

    private static function clip(string $text, int $length = 140): string
    {
        $text = trim(preg_replace('/\s+/', ' ', $text) ?? '');

        return mb_strlen($text) > $length ? mb_substr($text, 0, $length - 1).'…' : $text;
    }
}
