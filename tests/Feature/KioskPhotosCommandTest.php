<?php

use App\Models\DirectoryEntry;
use Database\Seeders\FacultyDirectorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['kiosk.mode' => true]);
    Storage::fake('public');
});

/** The smallest valid PNG, so the file reads as a real picture. */
function tinyPng(): string
{
    return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
}

test('it says when no one has a photo', function () {
    $this->artisan('kiosk:check-photos')
        ->expectsOutputToContain('No directory entry has a photo')
        ->assertFailed();
});

test('it lists photo files that are missing or are not pictures', function () {
    DirectoryEntry::factory()->create(['name' => 'Ana', 'photo_path' => 'directory/ana.jpg']);
    DirectoryEntry::factory()->create(['name' => 'Ben', 'photo_path' => 'directory/ben.jpg']);
    Storage::disk('public')->put('directory/ben.jpg', '<html>Checking your browser</html>');

    $this->artisan('kiosk:check-photos')
        ->expectsOutputToContain('missing:      Ana')
        ->expectsOutputToContain('not a picture: Ben')
        ->expectsOutputToContain('php artisan kiosk:sync')
        ->assertFailed();
});

test('with --fix it replaces damaged staff photos with the bundled ones', function () {
    (new FacultyDirectorySeeder)->run();
    $path = DirectoryEntry::whereNotNull('photo_path')->orderBy('id')->value('photo_path');
    Storage::disk('public')->put($path, '<html>Checking your browser</html>');
    Http::fake(['http://localhost/storage/*' => Http::response(tinyPng(), 200, ['Content-Type' => 'image/jpeg'])]);

    $this->artisan('kiosk:check-photos --fix')
        ->expectsOutputToContain('Deleted 1 damaged file(s)')
        ->expectsOutputToContain('The photos work on this PC')
        ->assertSuccessful();

    expect(Storage::disk('public')->mimeType($path))->toBe('image/jpeg');
});

test('it confirms the photos work when the web server hands them out', function () {
    DirectoryEntry::factory()->create(['photo_path' => 'directory/ana.png']);
    Storage::disk('public')->put('directory/ana.png', tinyPng());
    Http::fake(['http://localhost/storage/*' => Http::response(tinyPng(), 200, ['Content-Type' => 'image/png'])]);

    $this->artisan('kiosk:check-photos')
        ->expectsOutputToContain('The photos work on this PC')
        ->assertSuccessful();
});

test('it says when the web server does not hand the photos out', function () {
    DirectoryEntry::factory()->create(['photo_path' => 'directory/ana.png']);
    Storage::disk('public')->put('directory/ana.png', tinyPng());
    Http::fake(['*' => Http::response('Not Found', 404, ['Content-Type' => 'text/html'])]);

    $this->artisan('kiosk:check-photos')
        ->expectsOutputToContain('the web server does not hand them to the browser')
        ->assertFailed();
});
