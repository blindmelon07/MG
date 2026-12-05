<?php

namespace App\Console\Commands;

use App\Models\DirectoryEntry;
use Database\Seeders\FacultyDirectorySeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Finds out why the directory's staff photos don't show on this PC: checks
 * each step from the database row to the picture reaching the browser.
 */
class KioskPhotosCommand extends Command
{
    protected $signature = 'kiosk:check-photos
        {--fix : Delete damaged photo files and put the bundled staff photos back}';

    protected $description = "Find out why the directory's staff photos don't show on this PC";

    public function handle(): int
    {
        $disk = Storage::disk('public');
        $people = DirectoryEntry::whereNotNull('photo_path')->orderBy('id')->get();

        $this->line('Kiosk mode:   '.(config('kiosk.mode') ? 'on' : 'OFF'));
        $this->line('APP_URL:      '.config('app.url'));
        $this->line('Photo folder: '.$disk->path(''));
        $this->line('public\storage: '.$this->describeLink());
        $this->newLine();

        if ($people->isEmpty()) {
            $this->error('No directory entry has a photo in this database.');
            $this->line('Upload photos on the main server, then run: php artisan kiosk:sync');

            return self::FAILURE;
        }

        $missing = [];
        $notImages = [];

        foreach ($people as $person) {
            if (! $disk->exists($person->photo_path)) {
                $missing[] = $person;
            } elseif (! $this->isImage($disk->path($person->photo_path))) {
                $notImages[] = $person;
            }
        }

        $this->line("{$people->count()} people have photos: ".count($missing).' missing, '.count($notImages).' not pictures.');

        foreach (array_slice($missing, 0, 5) as $person) {
            $this->line("  missing:      {$person->name} ({$person->photo_path})");
        }

        foreach (array_slice($notImages, 0, 5) as $person) {
            $start = Str::limit(trim((string) file_get_contents($disk->path($person->photo_path), length: 120)), 80);
            $this->line("  not a picture: {$person->name} ({$person->photo_path}) starts with: {$start}");
        }

        $this->newLine();

        if (($missing !== [] || $notImages !== []) && $this->option('fix')) {
            foreach ($notImages as $person) {
                $disk->delete($person->photo_path);
            }

            $this->line('Deleted '.count($notImages).' damaged file(s). Putting the bundled staff photos back...');
            $this->call('db:seed', ['--class' => FacultyDirectorySeeder::class, '--force' => true]);
            $this->newLine();

            // Check again, without fixing twice.
            return $this->call('kiosk:check-photos');
        }

        if ($missing !== [] || $notImages !== []) {
            $this->error('Some photo files are missing or damaged on this PC.');
            $this->line('To fix them, run: php artisan kiosk:check-photos --fix');
            $this->line('Photos the seeder did not add come from the main server: run php artisan kiosk:sync');
            $this->line('If the sync says "Couldn\'t download", the main server is not sending the pictures:');
            $this->line('update the main server too (git pull there) and check the photos open on it.');

            return self::FAILURE;
        }

        // Every file is here: can the browser get one?
        $person = $people->first();
        $url = $person->photo_url;
        $absolute = Str::startsWith($url, ['http://', 'https://']) ? $url : 'http://localhost'.$url;

        $this->line("Opening {$person->name}'s photo: {$absolute}");

        try {
            $response = Http::timeout(10)->get($absolute);
            $type = (string) $response->header('Content-Type');
            $this->line("  answer: {$response->status()} {$type}");

            if ($response->successful() && Str::startsWith($type, 'image/')) {
                $this->info('The photos work on this PC. If the kiosk still shows them broken, restart the PC to clear Edge\'s cache.');

                return self::SUCCESS;
            }
        } catch (\Throwable $e) {
            $this->line('  answer: '.$e->getMessage());
        }

        $this->newLine();
        $this->error('The photo files are here, but the web server does not hand them to the browser.');

        if (! Str::startsWith($absolute, 'http://localhost/')) {
            $this->line('The photo link points away from this PC. Set KIOSK_MODE=true and APP_URL=http://localhost in .env,');
            $this->line('then run: php artisan optimize:clear');
        } else {
            $this->line('Check Apache\'s document root is '.public_path().' (see docs\\kiosk-setup.md, step 1),');
            $this->line('then run, in a terminal opened as administrator:');
            $this->line('  rmdir "'.public_path('storage').'"');
            $this->line('  php artisan storage:link');
            $this->line('  php artisan optimize:clear');
        }

        return self::FAILURE;
    }

    private function describeLink(): string
    {
        $link = public_path('storage');

        if (! file_exists($link) && ! is_link($link)) {
            return 'missing (Laravel serves the photos itself)';
        }

        $target = @readlink($link);

        if ($target === false) {
            return 'a normal folder, not a link (was it copied from another PC?)';
        }

        return realpath($target) === realpath(storage_path('app/public'))
            ? "OK ({$target})"
            : "points to the WRONG folder: {$target}";
    }

    private function isImage(string $path): bool
    {
        return Str::startsWith((string) @mime_content_type($path), 'image/');
    }
}
