<?php

use App\Models\Announcement;
use App\Models\ChatbotFaq;
use App\Models\ChatbotLog;
use App\Models\KioskEvent;
use App\Models\KioskFeedback;
use App\Models\User;
use App\Support\Reports\KioskReport;
use App\Support\Reports\KioskReportWorkbook;
use App\Support\Sync\SyncPushHandler;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

function kioskVisitId(): string
{
    return (string) Str::uuid();
}

test('the kiosk records page views and searches anonymously', function () {
    $session = kioskVisitId();

    $this->postJson(route('analytics.events.store'), [
        'session_id' => $session,
        'type' => 'page_view',
        'path' => '/directory',
    ])->assertNoContent();

    $this->postJson(route('analytics.events.store'), [
        'session_id' => $session,
        'type' => 'search',
        'category' => 'office',
        'subject_id' => 4,
        'label' => 'Registrar',
        'term' => '  REGIS  ',
    ])->assertNoContent();

    expect(KioskEvent::count())->toBe(2)
        ->and(KioskEvent::where('type', 'search')->first())
        ->category->toBe('office')
        ->label->toBe('Registrar')
        ->term->toBe('regis')
        ->source->toBe('web');
});

test('analytics events are validated', function () {
    $this->postJson(route('analytics.events.store'), ['session_id' => 'nope', 'type' => 'hack'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['session_id', 'type']);

    $this->postJson(route('analytics.events.store'), ['session_id' => kioskVisitId(), 'type' => 'search'])
        ->assertJsonValidationErrors(['category']);
});

test('visitors can leave feedback', function () {
    $this->postJson(route('feedback.store'), [
        'session_id' => kioskVisitId(),
        'rating' => 4,
        'topic' => 'navigation',
        'comment' => ' The map is great ',
    ])->assertOk();

    expect(KioskFeedback::sole())
        ->rating->toBe(4)
        ->topic->toBe('navigation')
        ->comment->toBe('The map is great');

    $this->postJson(route('feedback.store'), ['rating' => 9, 'topic' => 'other'])
        ->assertJsonValidationErrors(['rating', 'topic']);
});

test('tracking and feedback stay open on a kiosk PC', function () {
    config(['kiosk.mode' => true]);

    $this->postJson(route('analytics.events.store'), ['session_id' => kioskVisitId(), 'type' => 'page_view', 'path' => '/'])
        ->assertNoContent();
    $this->postJson(route('feedback.store'), ['rating' => 5])->assertOk();

    expect(KioskEvent::sole()->source)->toBe('kiosk')
        ->and(KioskFeedback::sole()->source)->toBe('kiosk');
});

test('only admins can open reports', function () {
    $this->get(route('admin.reports.index'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->withTwoFactor()->create(['role' => 'teacher']))
        ->get(route('admin.reports.index'))
        ->assertForbidden();
});

test('the report summarizes usage, searches, chatbot, faqs, announcements and feedback', function () {
    Carbon::setTestNow('2026-11-20 03:00:00'); // 11 AM in Manila

    $a = kioskVisitId();
    $b = kioskVisitId();
    KioskEvent::create(['session_id' => $a, 'source' => 'kiosk', 'type' => 'page_view', 'path' => '/']);
    KioskEvent::create(['session_id' => $a, 'source' => 'kiosk', 'type' => 'page_view', 'path' => '/directory']);
    KioskEvent::create(['session_id' => $a, 'source' => 'kiosk', 'type' => 'search', 'category' => 'building', 'subject_id' => 1, 'label' => 'Library', 'term' => 'lib']);
    KioskEvent::create(['session_id' => $b, 'source' => 'mobile', 'type' => 'page_view', 'path' => '/maps']);
    KioskEvent::create(['session_id' => $b, 'source' => 'mobile', 'type' => 'search', 'category' => 'building', 'subject_id' => 1, 'label' => 'Library']);
    KioskEvent::create(['session_id' => $b, 'source' => 'mobile', 'type' => 'search', 'category' => 'office', 'subject_id' => 2, 'label' => 'Registrar']);

    $faq = ChatbotFaq::factory()->create(['question' => 'When is enrollment?']);
    ChatbotLog::create(['session_id' => 'x', 'question' => 'When is enrollment?', 'matched_faq_id' => $faq->id, 'answer' => 'June', 'was_helpful' => true]);
    ChatbotLog::create(['session_id' => 'x', 'question' => 'Where is the gym?', 'answer' => 'Sorry', 'was_helpful' => false]);
    ChatbotLog::create(['session_id' => 'y', 'question' => 'where is the GYM?', 'answer' => 'Sorry']);

    Announcement::factory()->create(['status' => 'published', 'published_at' => now()]);
    Announcement::factory()->create(['status' => 'archived', 'published_at' => now()->subDays(3), 'archived_at' => now()]);

    KioskFeedback::create(['source' => 'kiosk', 'rating' => 5, 'topic' => 'navigation', 'comment' => 'Very helpful']);
    KioskFeedback::create(['source' => 'mobile', 'rating' => 2]);

    $this->actingAs(User::factory()->create(['role' => 'admin']))
        ->get(route('admin.reports.index', ['days' => 7]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/reports/index')
            ->where('selectedDays', 7)
            ->where('report.range.days', 7)
            ->where('report.usage.sessions', 2)
            ->where('report.usage.page_views', 3)
            ->where('report.usage.busiest_hour', 11)
            ->where('report.usage.daily.6', ['date' => '2026-11-20', 'sessions' => 2, 'page_views' => 3])
            ->where('report.searches.total', 3)
            ->where('report.searches.buildings.0', ['label' => 'Library', 'count' => 2])
            ->where('report.searches.offices.0', ['label' => 'Registrar', 'count' => 1])
            ->where('report.searches.terms.0', ['label' => 'lib', 'count' => 1])
            ->where('report.chatbot.inquiries', 3)
            ->where('report.chatbot.conversations', 2)
            ->where('report.chatbot.answered_from_faq', 1)
            ->where('report.chatbot.helpful_rate', 50)
            ->where('report.faqs.top_faqs.0', ['label' => 'When is enrollment?', 'count' => 1])
            ->where('report.faqs.unmatched_questions.0', ['label' => 'where is the gym?', 'count' => 2])
            ->where('report.announcements.published', 1)
            ->where('report.announcements.archived', 1)
            ->where('report.announcements.archived_in_range', 1)
            ->where('report.feedback.total', 2)
            ->where('report.feedback.average', 3.5)
            ->where('report.feedback.satisfaction', 50)
            ->has('report.feedback.recent', 1));

    Carbon::setTestNow();
});

test('a custom date range is used and kept within limits', function () {
    $report = KioskReport::fromRequest(Request::create('/', 'GET', ['from' => '2026-11-10', 'to' => '2026-11-01']));

    expect($report->from->format('Y-m-d'))->toBe('2026-11-01')
        ->and($report->to->format('Y-m-d'))->toBe('2026-11-10')
        ->and($report->days())->toBe(10);
});

test('reports download as pdf and excel', function () {
    KioskFeedback::create(['source' => 'kiosk', 'rating' => 1, 'comment' => '=HYPERLINK("http://evil")']);
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)
        ->get(route('admin.reports.export', ['format' => 'pdf', 'days' => 30]))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    $this->actingAs($admin)
        ->get(route('admin.reports.export', ['format' => 'xlsx']))
        ->assertOk()
        ->assertDownload();

    // A visitor's comment is written as text, never as a formula.
    $sheet = KioskReportWorkbook::build(KioskReport::fromRequest(Request::create('/')))->getSheetByName('Feedback');
    $cell = collect($sheet->getRowIterator())
        ->flatMap(fn ($row) => iterator_to_array($row->getCellIterator()))
        ->first(fn ($cell) => str_contains((string) $cell->getValue(), 'HYPERLINK'));

    expect($cell->getDataType())->toBe('s');
});

test('admins can archive and restore announcements', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $announcement = Announcement::factory()->create(['status' => 'published', 'published_at' => now()->subDay()]);
    $publishedAt = $announcement->published_at->toDateTimeString();

    $this->actingAs($admin)->post(route('admin.announcements.archive', $announcement))->assertRedirect();

    $announcement->refresh();
    expect($announcement->status)->toBe('archived')
        ->and($announcement->archived_at)->not->toBeNull()
        ->and(Announcement::published()->count())->toBe(0);

    $this->get(route('admin.announcements.index', ['status' => 'archived']))
        ->assertInertia(fn (Assert $page) => $page->where('status', 'archived')->has('announcements.data', 1));

    $this->post(route('admin.announcements.restore', $announcement))->assertRedirect();

    $announcement->refresh();
    expect($announcement->status)->toBe('published')
        ->and($announcement->archived_at)->toBeNull()
        ->and($announcement->published_at->toDateTimeString())->toBe($publishedAt);
});

test('kiosk usage and feedback from a kiosk PC reach the main server once', function () {
    $handler = app(SyncPushHandler::class);
    $event = [
        'uuid' => (string) Str::uuid(),
        'type' => 'kiosk.event',
        'payload' => [
            'uuid' => (string) Str::uuid(),
            'session_id' => kioskVisitId(),
            'source' => 'kiosk',
            'kiosk' => 'Lobby',
            'type' => 'search',
            'category' => 'building',
            'subject_id' => 3,
            'label' => 'Gym',
            'term' => null,
            'path' => null,
            'occurred_at' => '2026-11-20T01:00:00+00:00',
        ],
        'occurred_at' => '2026-11-20T01:00:00+00:00',
    ];
    $feedback = [
        'uuid' => (string) Str::uuid(),
        'type' => 'kiosk.feedback',
        'payload' => ['uuid' => (string) Str::uuid(), 'rating' => 5, 'topic' => 'general', 'comment' => 'Nice', 'kiosk' => 'Lobby', 'created_at' => '2026-11-20T01:00:00+00:00'],
        'occurred_at' => '2026-11-20T01:00:00+00:00',
    ];

    expect($handler->apply($event, 'Lobby'))->toBeTrue()
        ->and($handler->apply($event, 'Lobby'))->toBeTrue()
        ->and($handler->apply($feedback, 'Lobby'))->toBeTrue()
        ->and($handler->apply($feedback, 'Lobby'))->toBeTrue();

    expect(KioskEvent::sole())->kiosk->toBe('Lobby')->label->toBe('Gym')
        ->and(KioskFeedback::sole())->rating->toBe(5)->kiosk->toBe('Lobby');
});
