<?php

namespace Database\Seeders;

use App\Models\CampusLocation;
use App\Models\DirectoryEntry;
use Illuminate\Database\Seeder;

class SchoolDirectorSeeder extends Seeder
{
    /**
     * Seed ACI's School Directors, from the "ACI School Directors" wall sign,
     * as personnel in the School Directory. The current director is placed at
     * the School Director's Office; former directors are listed without a
     * location, so the kiosk doesn't send visitors looking for them.
     */
    public function run(): void
    {
        $directors = [
            // [name, term, current?]
            ['Fr. Rey Genaro Malabanan, CRS', '2018 – Present', true],
            ['Fr. Romel E. Ermita, CRS', '2012 – 2018', false],
            ['Bro. Eugene Libut, CRS', '2008 – 2012', false],
            ['Fr. Richard Germanetto, CRS', '1996 – 2008', false],
            ['Fr. Valerio Fenoglio, CRS', '1985 – 1996', false],
        ];

        $office = DirectoryEntry::where('category', 'office')
            ->where('name', "School Director's Office")
            ->first();
        $officeLocationId = $office?->campus_location_id
            ?? CampusLocation::where('name', 'AIT Building')->value('id');

        foreach ($directors as $order => [$name, $term, $isCurrent]) {
            DirectoryEntry::firstOrCreate(
                ['category' => 'personnel', 'name' => $name],
                [
                    'position' => $isCurrent ? 'School Director' : 'Former School Director',
                    'description' => "School Director, {$term}.",
                    'campus_location_id' => $isCurrent ? $officeLocationId : null,
                    'room' => $isCurrent ? ($office?->room ?? "School Director's Office") : null,
                    'floor_room' => $isCurrent ? $office?->floor_room : null,
                    'sort_order' => $order,
                ],
            );
        }
    }
}
