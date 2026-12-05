<?php

use App\Models\DirectoryEntry;
use Database\Seeders\FacultyDirectorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(fn () => Storage::fake('public'));

function seededDirector(): DirectoryEntry
{
    return DirectoryEntry::where('name', 'Rev. Fr. Rey Genaro M. Malabanan, CRS')
        ->where('department', 'Administration')
        ->sole();
}

test('the faculty seeder adds staff with their photos', function () {
    (new FacultyDirectorySeeder)->run();

    $director = seededDirector();

    expect($director->photo_path)->toMatch('#^directory/malabanan-[0-9a-f]{8}\.jpg$#');
    Storage::disk('public')->assertExists($director->photo_path);
});

test('seeding again restores photo files that are missing, under the name the database expects', function () {
    (new FacultyDirectorySeeder)->run();

    // As on a kiosk: rows synced from the main server, but no photo files.
    $path = seededDirector()->photo_path;
    Storage::disk('public')->delete($path);

    (new FacultyDirectorySeeder)->run();

    expect(seededDirector()->photo_path)->toBe($path);
    Storage::disk('public')->assertExists($path);
});

test('seeding again replaces a photo file that is not a picture', function () {
    (new FacultyDirectorySeeder)->run();

    $path = seededDirector()->photo_path;
    Storage::disk('public')->put($path, '<html>Checking your browser</html>');

    (new FacultyDirectorySeeder)->run();

    expect(Storage::disk('public')->mimeType($path))->toBe('image/jpeg');
});

test('seeding again leaves a photo an admin uploaded alone', function () {
    (new FacultyDirectorySeeder)->run();

    seededDirector()->forceFill(['photo_path' => 'directory/uploaded-by-admin.jpg'])->save();

    (new FacultyDirectorySeeder)->run();

    expect(seededDirector()->photo_path)->toBe('directory/uploaded-by-admin.jpg');
    Storage::disk('public')->assertMissing('directory/uploaded-by-admin.jpg');
});
