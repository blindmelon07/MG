<?php

namespace Database\Seeders;

use App\Models\DirectoryEntry;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

class FacultyDirectorySeeder extends Seeder
{
    private const ADMINISTRATION = 'Administration';

    private const FORMER_DIRECTORS = 'Former School Directors';

    private const CEB = 'College of Education and Business';

    private const CECTLA = 'College of Engineering, Computer Studies, Technology and Liberal Arts';

    private const MIT = 'Master in Information Technology';

    /**
     * Seed the school's faculty org chart ("ORG PIC with Name") as personnel
     * in the School Directory, with photos, in the chart's order. A person who
     * teaches in several groups is listed under each, as on the chart.
     *
     * Safe to run again: entries are matched on name and group, and a photo
     * an admin has since changed is left alone.
     */
    public function run(): void
    {
        $groups = [
            // [group, default position, [[name, photo, position override], ...]]
            [self::ADMINISTRATION, null, [
                ['Rev. Fr. Rey Genaro M. Malabanan, CRS', 'malabanan', 'School Director'],
                ['Dr. Lydia D. Doctor', 'doctor', 'Assistant Director for Academics; OIC-Dean, '.self::CEB],
                ['Dr. Josefina R. Sarmiento, MIT', 'sarmiento-josefina', 'Dean, CECTLA'],
            ]],
            ['Full-Time Faculty – '.self::CEB, 'Full-Time Faculty', [
                ['Yanna J. Esteria', 'esteria'],
                ['Dave B. Jacob, LPT', 'jacob'],
            ]],
            ['Full-Time Faculty – '.self::CECTLA, 'Full-Time Faculty', [
                ['Laila L. Delito', 'delito'],
                ['Marinel D. Jaso', 'jaso'],
                ['Edlyn S. De La Cruz, LPT', 'de-la-cruz'],
                ['Janus Ceasar G. Bongon, LPT', 'bongon'],
            ]],
            ['Part-Time Faculty – '.self::CEB, 'Part-Time Faculty', [
                ['Lydia D. Doctor, PhD', 'doctor'],
                ['Sharwen Cloyd J. Labayani, LPT', 'labayani'],
                ['Rona Jane E. Garzola, LPT', 'garzola'],
                ['Seelyn John L. Gitana, LPT', 'gitana'],
                ['Francis Luis B. Lacuin, LPT', 'lacuin'],
                ['Bryan Soriano, LPT', 'soriano'],
                ['Leonard L. Patria, LPT', 'patria', 'Basic Education Principal'],
                ['Naralyn D. Jasareno, LPT', 'jasareno'],
                ['Merriam M. Salandanan, LPT', 'salandanan'],
                ['Wilfredo J. Gavarra, MAEd, MEd (Lead)', 'gavarra'],
                ['Marilyn D. Berdin, MPA', 'berdin', 'Assistant Director for Administration'],
                // The chart has no photo of him yet.
                ['Honesto N. Borromeo, PhD', null],
                ['Shyve N. Ygona', 'ygona'],
            ]],
            ['Part-Time Faculty – '.self::CECTLA, 'Part-Time Faculty', [
                ['Jerome J. Capariño, ECT, ECE', 'caparino'],
                ['Joji C. Dig, LPT', 'dig-joji'],
                ['McKee M. Dig', 'dig-mckee'],
                ['Louie Escarcha, ECT, ECE', 'escarcha'],
                ['Joselito B. Jesalva, Jr., ECT, ECE', 'jesalva'],
                ['Oliver J. Sepnio, MSECE, PSECE', 'sepnio'],
                ['Juluis Alvin E. Bausa', 'bausa-juluis'],
                ['Ierene Joyce R. Sarmiento, LPT, MIT', 'sarmiento-ierene'],
                ['Orlando D. Doncillo, PhD', 'doncillo'],
                ['Jayson Esperanzate', 'esperanzate'],
                ['Ryan Jay M. Galos, LPT', 'galos'],
                ['Paul Ian Dealca, MPE', 'dealca'],
                ['Albert Dominic G. Lagco', 'lagco'],
                ['Rev. Fr. Mandee N. Batac, CRS', 'batac'],
                ['Josefina R. Sarmiento, MIT, PhD', 'sarmiento-josefina'],
            ]],
            ['Full-Time Faculty – '.self::MIT, 'Full-Time Faculty', [
                ['Josefina R. Sarmiento, PhD', 'sarmiento-josefina'],
            ]],
            ['Part-Time Faculty – '.self::MIT, 'Part-Time Faculty', [
                ['Milan E. Bausa, MIT', 'bausa-milan'],
                ['Marco L. Espinosa, MIT', 'espinosa'],
                ['Marneil Allen G. Sanchez, MIT', 'sanchez'],
                ['Richard G. Rabulan, MIT', 'rabulan'],
            ]],
            ['General Education (GEC) Faculty', 'GEC Faculty', [
                ['Rev. Fr. Mandee N. Batac, CRS', 'batac'],
                ['Dave B. Jacob, LPT', 'jacob'],
                ['Yanna J. Esteria', 'esteria'],
                ['Marilyn D. Berdin, MPA', 'berdin'],
                ['Paul Ian Dealca, MPE', 'dealca'],
                ['Merriam M. Salandanan, LPT', 'salandanan'],
                ['Wilfredo J. Gavarra, MAEd, MEd (Lead)', 'gavarra'],
                ['Joji C. Dig, LPT', 'dig-joji'],
                ['Honesto N. Borromeo, PhD', null],
                ['McKee M. Dig', 'dig-mckee'],
                ['Joselito B. Jesalva, Jr., ECT, ECE', 'jesalva'],
                ['Juluis Alvin E. Bausa', 'bausa-juluis'],
                ['Jayson Esperanzate', 'esperanzate'],
                ['Albert Dominic G. Lagco', 'lagco'],
            ]],
        ];

        // The current director was seeded before the org chart; he becomes
        // its first entry instead of being listed twice.
        DirectoryEntry::where('category', 'personnel')
            ->where('name', 'Fr. Rey Genaro Malabanan, CRS')
            ->update(['name' => 'Rev. Fr. Rey Genaro M. Malabanan, CRS', 'department' => self::ADMINISTRATION]);

        $order = 0;

        foreach ($groups as [$group, $defaultPosition, $people]) {
            foreach ($people as $person) {
                [$name, $photo] = $person;

                $entry = DirectoryEntry::firstOrNew([
                    'category' => 'personnel',
                    'name' => $name,
                    'department' => $group,
                ]);
                $entry->position ??= $person[2] ?? $defaultPosition;
                $entry->sort_order = $order++;

                if ($photo !== null && $entry->photo_path === null) {
                    $entry->photo_path = $this->storePhoto($photo);
                } elseif ($photo !== null && $this->isMissingSeededPhoto($entry->photo_path, $photo)) {
                    // A kiosk gets these rows from the main server, which
                    // named the photo: put the bundled one under that name.
                    $this->copyPhoto($photo, $entry->photo_path);
                }

                $entry->save();
            }
        }

        // Former directors close the list.
        $formerDirectors = DirectoryEntry::where('category', 'personnel')
            ->where('position', 'Former School Director')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        foreach ($formerDirectors as $entry) {
            $entry->update([
                'department' => self::FORMER_DIRECTORS,
                'sort_order' => $order++,
            ]);
        }
    }

    /**
     * Copies a bundled photo to the public disk, once per entry, so removing
     * one entry's photo never takes another's with it.
     */
    private function storePhoto(string $photo): string
    {
        $path = 'directory/'.$photo.'-'.bin2hex(random_bytes(4)).'.jpg';

        $this->copyPhoto($photo, $path);

        return $path;
    }

    /**
     * A photo this seeder made (not one an admin uploaded) whose file is gone
     * or isn't a picture (e.g. an error page saved by an older sync).
     */
    private function isMissingSeededPhoto(string $path, string $photo): bool
    {
        if (preg_match('#^directory/'.preg_quote($photo, '#').'-[0-9a-f]{8}\.jpg$#', $path) !== 1) {
            return false;
        }

        $disk = Storage::disk('public');

        return ! $disk->exists($path) || ! str_starts_with((string) $disk->mimeType($path), 'image/');
    }

    private function copyPhoto(string $photo, string $path): void
    {
        Storage::disk('public')->put($path, file_get_contents(database_path("seeders/photos/directory/{$photo}.jpg")));
    }
}
