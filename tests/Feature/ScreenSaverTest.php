<?php

use App\Models\Announcement;
use App\Models\ScreenSaverSlide;
use App\Models\User;
use App\Support\ScreenSaver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('the kiosk feed has the settings and active slides in order', function () {
    ScreenSaverSlide::factory()->create(['title' => 'Second', 'sort_order' => 2]);
    ScreenSaverSlide::factory()->create(['title' => 'First', 'sort_order' => 1]);
    ScreenSaverSlide::factory()->inactive()->create(['title' => 'Hidden']);

    $this->getJson(route('screen-saver.feed'))
        ->assertOk()
        ->assertJsonPath('settings.idle_seconds', ScreenSaver::DEFAULTS['idle_seconds'])
        ->assertJsonCount(2, 'slides')
        ->assertJsonPath('slides.0.title', 'First')
        ->assertJsonPath('slides.1.title', 'Second');
});

test('the feed mixes in public announcements and upcoming events only', function () {
    Announcement::factory()->published()->event()->create(['title' => 'Foundation Day']);
    Announcement::factory()->published()->create(['title' => 'Enrollment is open']);
    Announcement::factory()->create(['title' => 'Still a draft']);
    Announcement::factory()->published()->create(['title' => 'For one class', 'audience' => 'targeted']);

    $titles = collect($this->getJson(route('screen-saver.feed'))->json('slides'))->pluck('title');

    expect($titles->all())->toBe(['Foundation Day', 'Enrollment is open']);

    $event = collect($this->getJson(route('screen-saver.feed'))->json('slides'))->firstWhere('title', 'Foundation Day');
    expect($event['kind'])->toBe('event')->and($event['meta'])->not->toBeNull();
});

test('admins can turn off announcements in the screen saver', function () {
    $admin = User::factory()->withTwoFactor()->create(['role' => 'admin']);
    Announcement::factory()->published()->create();

    $this->actingAs($admin)->put(route('admin.screen-saver-settings.update'), [
        'enabled' => '1',
        'idle_seconds' => 120,
        'slide_seconds' => 10,
        'show_campus_3d' => '1',
    ])->assertRedirect(route('admin.screen-saver-slides.index'));

    expect(ScreenSaver::current())->toBe([
        'enabled' => true,
        'idle_seconds' => 120,
        'slide_seconds' => 10,
        'include_announcements' => false,
        'show_campus_3d' => true,
    ]);

    $this->getJson(route('screen-saver.feed'))->assertJsonCount(0, 'slides');
});

test('screen saver timings must be sensible', function () {
    $admin = User::factory()->withTwoFactor()->create(['role' => 'admin']);

    $this->actingAs($admin)->put(route('admin.screen-saver-settings.update'), [
        'idle_seconds' => 3,
        'slide_seconds' => 500,
    ])->assertSessionHasErrors(['idle_seconds', 'slide_seconds']);
});

test('admins can add, edit and delete slides with pictures', function () {
    Storage::fake('public');
    $admin = User::factory()->withTwoFactor()->create(['role' => 'admin']);

    $this->actingAs($admin)->get(route('admin.screen-saver-slides.index'))->assertOk();

    // A picture slide needs its picture.
    $this->actingAs($admin)->post(route('admin.screen-saver-slides.store'), [
        'kind' => 'image',
    ])->assertSessionHasErrors('image');

    $this->actingAs($admin)->post(route('admin.screen-saver-slides.store'), [
        'kind' => 'image',
        'image' => UploadedFile::fake()->image('campus.jpg', 1920, 1080),
        'is_active' => '1',
    ])->assertRedirect(route('admin.screen-saver-slides.index'));

    $slide = ScreenSaverSlide::sole();
    Storage::disk('public')->assertExists($slide->image_path);
    $oldPath = $slide->image_path;

    // Changing the type keeps the picture unless a new one is uploaded.
    $this->actingAs($admin)->put(route('admin.screen-saver-slides.update', $slide), [
        'kind' => 'image',
        'title' => 'Our campus',
        'image' => UploadedFile::fake()->image('new.jpg'),
    ])->assertRedirect();

    $slide->refresh();
    expect($slide->title)->toBe('Our campus')->and($slide->is_active)->toBeFalse();
    Storage::disk('public')->assertMissing($oldPath);
    Storage::disk('public')->assertExists($slide->image_path);

    $this->actingAs($admin)->delete(route('admin.screen-saver-slides.destroy', $slide));

    expect(ScreenSaverSlide::count())->toBe(0);
    Storage::disk('public')->assertMissing($slide->image_path);
});

test('text slides need a title', function () {
    $admin = User::factory()->withTwoFactor()->create(['role' => 'admin']);

    $this->actingAs($admin)->post(route('admin.screen-saver-slides.store'), [
        'kind' => 'reminder',
    ])->assertSessionHasErrors('title');
});

test('non-admins cannot manage the screen saver', function () {
    $teacher = User::factory()->withTwoFactor()->create(['role' => 'teacher']);

    $this->actingAs($teacher)->get(route('admin.screen-saver-slides.index'))->assertForbidden();
});
