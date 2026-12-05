<?php

use App\Models\Announcement;
use App\Models\CampusLocation;
use App\Models\ChatbotLog;
use App\Models\DirectoryEntry;
use App\Models\Setting;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SyncOutboxEvent;
use App\Models\User;
use App\Support\Sync\KioskSync;
use App\Support\Sync\SyncTables;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

uses(RefreshDatabase::class);

const SYNC_TOKEN = 'test-sync-token';

/** Configure this copy as both the main server and a kiosk replica of it. */
function configureSync(): void
{
    config([
        'sync.server_token' => SYNC_TOKEN,
        'sync.cloud_url' => 'https://cloud.test',
        'sync.token' => SYNC_TOKEN,
    ]);
}

/**
 * Answer the kiosk's HTTP calls from this app's own sync API. With
 * $recorded, replay answers captured earlier (a snapshot of the "server").
 *
 * @param  array<string, array{0: string, 1: int, 2: string}>  $recorded
 * @param  list<string>  $calls
 */
function serveSyncFromApp($test, array &$recorded, array &$calls, bool $replay = false): void
{
    // A fresh fake: stubs from an earlier Http::fake() would answer first.
    Http::swap(new Factory(app('events')));

    Http::fake(function (Request $request) use ($test, &$recorded, &$calls, $replay) {
        $path = Str::after($request->url(), 'https://cloud.test');
        $calls[] = $request->method().' '.$path;

        if ($replay && isset($recorded[$path])) {
            [$body, $status, $type] = $recorded[$path];

            return Http::response($body, $status, ['Content-Type' => $type]);
        }

        $headers = ['Authorization' => 'Bearer '.SYNC_TOKEN, 'Accept' => 'application/json'];
        $response = $request->method() === 'POST'
            ? $test->postJson($path, $request->data(), $headers)
            : $test->get($path, $headers);

        $content = $response->baseResponse instanceof StreamedResponse
            ? $response->streamedContent()
            : $response->getContent();

        $recorded[$path] = [$content, $response->status(), (string) $response->headers->get('Content-Type')];

        return Http::response($content, $response->status(), ['Content-Type' => (string) $response->headers->get('Content-Type')]);
    });
}

test('the sync API is hidden without a server token and needs the right token', function () {
    config(['sync.server_token' => null]);
    $this->getJson(route('sync.manifest'))->assertNotFound();

    config(['sync.server_token' => SYNC_TOKEN]);
    $this->getJson(route('sync.manifest'))->assertUnauthorized();
    $this->withToken('wrong')->getJson(route('sync.manifest'))->assertUnauthorized();
    $this->withToken(SYNC_TOKEN)->getJson(route('sync.manifest'))
        ->assertOk()
        ->assertJsonStructure(['schema', 'tables' => ['students', 'announcements'], 'files']);
});

test('staff accounts are sent without passwords, students with their hashed password', function () {
    config(['sync.server_token' => SYNC_TOKEN]);
    User::factory()->withTwoFactor()->create();
    $student = Student::factory()->create();
    $student->password = 'secret-pass-1';
    $student->save();

    $user = $this->withToken(SYNC_TOKEN)->getJson(route('sync.table', 'users'))->json('rows.0');
    expect($user)->toHaveKeys(['id', 'name', 'email', 'role'])
        ->not->toHaveKeys(['password', 'two_factor_secret', 'remember_token']);

    $row = $this->withToken(SYNC_TOKEN)->getJson(route('sync.table', 'students'))->json('rows.0');
    expect(Hash::check('secret-pass-1', $row['password']))->toBeTrue()
        ->and($row)->not->toHaveKey('remember_token');

    $this->withToken(SYNC_TOKEN)->getJson(route('sync.table', 'passkeys'))->assertNotFound();
});

test('only files that synced rows point at can be downloaded', function () {
    config(['sync.server_token' => SYNC_TOKEN]);
    Storage::fake('public');
    Storage::disk('public')->put('campus-locations/gate.jpg', 'jpeg');
    Storage::disk('public')->put('private/secret.txt', 'nope');
    CampusLocation::factory()->create(['photo_path' => 'campus-locations/gate.jpg']);

    $this->withToken(SYNC_TOKEN)->get(route('sync.file', ['path' => 'campus-locations/gate.jpg']))->assertOk();
    $this->withToken(SYNC_TOKEN)->get(route('sync.file', ['path' => 'private/secret.txt']))->assertNotFound();
});

test('staff photos in the directory are sent to kiosks', function () {
    config(['sync.server_token' => SYNC_TOKEN]);
    Storage::fake('public');
    Storage::disk('public')->put('directory/staff.jpg', 'jpeg');
    DirectoryEntry::factory()->create(['category' => 'personnel', 'photo_path' => 'directory/staff.jpg']);

    expect(collect(SyncTables::files())->pluck('path'))->toContain('directory/staff.jpg');
    $this->withToken(SYNC_TOKEN)->get(route('sync.file', ['path' => 'directory/staff.jpg']))->assertOk();
});

test('a kiosk copies the server data and files, replacing its own copy in one go', function () {
    configureSync();
    Storage::fake('public');
    Storage::disk('public')->put('campus-locations/gate.jpg', 'jpeg-bytes');

    $gate = CampusLocation::factory()->create(['name' => 'Main Gate', 'photo_path' => 'campus-locations/gate.jpg']);
    $office = DirectoryEntry::factory()->create(['campus_location_id' => $gate->id]);
    $announcement = Announcement::factory()->published()->create();
    Setting::put('kiosk_theme', ['light' => ['primary' => '#111111']]);
    User::factory()->create();

    // Snapshot of "the server".
    $recorded = [];
    $calls = [];
    serveSyncFromApp($this, $recorded, $calls);
    $this->artisan('kiosk:sync')->assertSuccessful();

    // The kiosk's copy drifts: renamed, deleted, extra rows, a lost picture.
    $gate->update(['name' => 'Renamed locally']);
    $announcement->delete();
    DirectoryEntry::factory()->create(['name' => 'Stray']);
    Setting::put('kiosk_theme', ['light' => ['primary' => '#999999']]);
    Storage::disk('public')->delete('campus-locations/gate.jpg');
    Cache::forget(KioskSync::FINGERPRINTS_KEY);

    // Here "server" and "kiosk" share one disk, so the server's copy of the
    // picture is gone too: answer that download from the snapshot.
    $recorded['/api/sync/files?path=campus-locations%2Fgate.jpg'] = ['jpeg-bytes', 200, 'image/jpeg'];
    serveSyncFromApp($this, $recorded, $calls, replay: true);
    $this->artisan('kiosk:sync')->assertSuccessful();

    expect(CampusLocation::sole()->name)->toBe('Main Gate')
        ->and(Announcement::whereKey($announcement->id)->exists())->toBeTrue()
        ->and(DirectoryEntry::pluck('id')->all())->toBe([$office->id])
        ->and(Setting::get('kiosk_theme'))->toBe(['light' => ['primary' => '#111111']]);
    Storage::disk('public')->assertExists('campus-locations/gate.jpg');

    // Staff copies can't be signed in to.
    expect(Hash::check('password', User::first()->password))->toBeFalse();
    expect(Cache::get(KioskSync::STATUS_KEY)['ok'])->toBeTrue();
});

test('a kiosk only downloads tables that changed since its last sync', function () {
    configureSync();
    Storage::fake('public');
    CampusLocation::factory()->create();

    $recorded = [];
    $calls = [];
    serveSyncFromApp($this, $recorded, $calls);
    $this->artisan('kiosk:sync')->assertSuccessful();

    $calls = [];
    $this->artisan('kiosk:sync')->assertSuccessful();
    expect(collect($calls)->filter(fn ($c) => str_contains($c, '/tables/'))->all())->toBe([]);

    DirectoryEntry::factory()->create();
    $calls = [];
    $this->artisan('kiosk:sync')->assertSuccessful();
    expect(collect($calls)->filter(fn ($c) => str_contains($c, '/tables/'))->values()->all())
        ->toBe(['GET /api/sync/tables/directory_entries?page=1']);
});

test('offline, the sync fails gracefully and the kiosk keeps its data', function () {
    configureSync();
    CampusLocation::factory()->create(['name' => 'Main Gate']);
    Http::fake(fn () => throw new ConnectionException('Could not resolve host'));

    $this->artisan('kiosk:sync')
        ->expectsOutputToContain("Couldn't reach the main server")
        ->expectsOutputToContain('Details: Could not resolve host')
        ->assertFailed();

    expect(CampusLocation::sole()->name)->toBe('Main Gate')
        ->and(Cache::get(KioskSync::STATUS_KEY)['ok'])->toBeFalse();
});

test('a download that is not the real picture is not kept', function () {
    configureSync();
    Storage::fake('public');
    Http::fake([
        '*/manifest' => Http::response(['schema' => SyncTables::schemaVersion(), 'tables' => [], 'files' => [['path' => 'directory/staff.jpg', 'size' => 2048]]]),
        '*/files*' => Http::response('<html>Checking your browser...</html>', 200, ['Content-Type' => 'text/html']),
        '*' => Http::response(['accepted' => []]),
    ]);

    $this->artisan('kiosk:sync')
        ->expectsOutputToContain("Couldn't download directory/staff.jpg")
        ->assertSuccessful();

    Storage::disk('public')->assertMissing('directory/staff.jpg');
});

test('a missing https certificate bundle is explained', function () {
    configureSync();
    Http::fake(fn () => throw new ConnectionException('cURL error 60: SSL certificate problem: unable to get local issuer certificate'));

    $this->artisan('kiosk:sync')
        ->expectsOutputToContain('In php.ini set curl.cainfo')
        ->assertFailed();
});

test('a kiosk on a different version refuses to copy data', function () {
    configureSync();
    Http::fake(['*/manifest' => Http::response(['schema' => 'something_else', 'tables' => [], 'files' => []])]);

    $this->artisan('kiosk:sync')->expectsOutputToContain('different versions')->assertFailed();
});

test('kiosk changes are recorded only on a kiosk replica', function () {
    $change = function (Student $student) {
        $temporary = $student->issueTemporaryPassword();

        $this->flushSession();
        $this->actingAs($student->fresh(), 'student')->put(route('student.password.update'), [
            'current_password' => $temporary,
            'password' => 'new-secret-123',
            'password_confirmation' => 'new-secret-123',
        ])->assertRedirect(route('student.grades'));
    };

    $change(Student::factory()->create());
    expect(SyncOutboxEvent::count())->toBe(0);

    configureSync();
    $change(Student::factory()->create());

    $event = SyncOutboxEvent::sole();
    expect($event->type)->toBe('student.password')
        ->and(Hash::check('new-secret-123', $event->payload['password']))->toBeTrue();
});

test('kiosk changes are pushed before pulling, and a failed push blocks the pull', function () {
    configureSync();
    CampusLocation::factory()->create(['name' => 'Main Gate']);
    KioskSync::record('chatbot.log', [
        'uuid' => (string) Str::uuid(), 'session_id' => 's', 'question' => 'Q?', 'answer' => 'A.',
        'matched_faq_id' => null, 'created_at' => now()->toIso8601String(),
    ]);

    Http::fake(['*/push' => Http::response('boom', 500), '*' => Http::response(['schema' => 'x'])]);
    $this->artisan('kiosk:sync')->assertFailed();
    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/manifest'));
    expect(SyncOutboxEvent::pending()->count())->toBe(1);

    $recorded = [];
    $calls = [];
    serveSyncFromApp($this, $recorded, $calls);
    $this->artisan('kiosk:sync')->assertSuccessful();

    expect(SyncOutboxEvent::pending()->count())->toBe(0)
        ->and($calls[0])->toBe('POST /api/sync/push');
});

test('the server applies kiosk changes safely, even twice', function () {
    config(['sync.server_token' => SYNC_TOKEN]);
    $student = Student::factory()->create(['updated_at' => now()->subHour()]);
    $math = Subject::factory()->create(['name' => 'Math']);
    $logUuid = (string) Str::uuid();

    $events = [
        ['uuid' => (string) Str::uuid(), 'type' => 'student.password', 'occurred_at' => now()->toIso8601String(),
            'payload' => ['student_id' => $student->id, 'password' => Hash::make('from-kiosk-1'), 'must_change_password' => false]],
        ['uuid' => (string) Str::uuid(), 'type' => 'student.subjects', 'occurred_at' => now()->toIso8601String(),
            'payload' => ['student_id' => $student->id, 'school_year' => '2026-2027', 'semester' => '1st', 'subject_ids' => [$math->id, 9999]]],
        ['uuid' => (string) Str::uuid(), 'type' => 'student.login', 'occurred_at' => now()->toIso8601String(),
            'payload' => ['student_id' => $student->id]],
        ['uuid' => (string) Str::uuid(), 'type' => 'chatbot.log', 'occurred_at' => now()->toIso8601String(),
            'payload' => ['uuid' => $logUuid, 'session_id' => 'k1', 'question' => 'Where?', 'answer' => 'There.', 'matched_faq_id' => 42, 'created_at' => now()->subMinute()->toIso8601String()]],
        ['uuid' => (string) Str::uuid(), 'type' => 'chatbot.feedback', 'occurred_at' => now()->toIso8601String(),
            'payload' => ['uuid' => $logUuid, 'helpful' => true]],
    ];

    foreach ([1, 2] as $_) {
        $this->withToken(SYNC_TOKEN)->postJson(route('sync.push'), ['events' => $events])
            ->assertOk()
            ->assertJsonCount(5, 'received');
    }

    $student->refresh();
    expect(Hash::check('from-kiosk-1', $student->password))->toBeTrue()
        ->and($student->last_login_at)->not->toBeNull()
        ->and($student->subjects()->pluck('subjects.id')->all())->toBe([$math->id]);

    $log = ChatbotLog::sole();
    expect($log->was_helpful)->toBeTrue()->and($log->matched_faq_id)->toBeNull();
});

test('a password reset on the server wins over an older kiosk change', function () {
    config(['sync.server_token' => SYNC_TOKEN]);
    $student = Student::factory()->create();
    $student->password = 'reset-by-registrar';
    $student->save();

    $this->withToken(SYNC_TOKEN)->postJson(route('sync.push'), ['events' => [[
        'uuid' => (string) Str::uuid(),
        'type' => 'student.password',
        'occurred_at' => now()->subDay()->toIso8601String(),
        'payload' => ['student_id' => $student->id, 'password' => Hash::make('old-kiosk-pass'), 'must_change_password' => false],
    ]]])->assertOk();

    expect(Hash::check('reset-by-registrar', $student->fresh()->password))->toBeTrue();
});

test('backups need MySQL', function () {
    $this->artisan('db:backup')->expectsOutputToContain('MySQL')->assertFailed();
});
