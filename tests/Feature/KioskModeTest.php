<?php

use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(fn () => config(['kiosk.mode' => true]));

test('a kiosk PC opens the kiosk pages', function (string $route) {
    $this->get(route($route))->assertOk();
})->with(['home', 'directory.index', 'manuals.index', 'announcements.index', 'maps.index', 'student.login']);

test('a kiosk PC shows synced pictures even without the public storage link', function () {
    Storage::fake('public');
    Storage::disk('public')->put('directory/staff.jpg', 'jpeg-bytes');

    $this->get('/storage/directory/staff.jpg')->assertOk();
    $this->get('/storage/directory/missing.jpg')->assertNotFound();
    $this->get('/storage/../.env')->assertNotFound();

    // Unsigned uploads are refused (404 in production, 403 elsewhere).
    expect($this->put('/storage/directory/staff.jpg?upload=1', ['x' => 'y'])->status())->toBeIn([403, 404]);
    expect(Storage::disk('public')->get('directory/staff.jpg'))->toBe('jpeg-bytes');
});

test('a kiosk PC turns away staff and admin pages, even for a signed-in admin', function () {
    $this->get(route('login'))->assertNotFound();
    $this->get(route('dashboard'))->assertNotFound();
    $this->get('/settings/profile')->assertNotFound();

    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)->get(route('admin.directory-entries.index'))->assertNotFound();
    $this->actingAs($admin)->post(route('admin.directory-entries.store'), [])->assertNotFound();
});

test('students signing in on a kiosk PC always get a kiosk session', function () {
    $this->get(route('student.login'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('kiosk/student/login')
            ->where('kioskMode', true));

    $student = Student::factory()->create();
    $student->forceFill(['password' => bcrypt('secret-pass-123')])->save();

    $this->post(route('student.login.store'), [
        'student_number' => $student->student_number,
        'password' => 'secret-pass-123',
        'remember' => true,
    ]);

    expect(session('student_kiosk'))->toBeTrue();
});

test('without kiosk mode everything works as before', function () {
    config(['kiosk.mode' => false]);

    $this->get(route('login'))->assertOk();
    $this->get(route('home'))->assertInertia(fn (Assert $page) => $page->where('kioskMode', false));
});
