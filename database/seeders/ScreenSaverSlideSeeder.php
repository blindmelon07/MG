<?php

namespace Database\Seeders;

use App\Models\ScreenSaverSlide;
use Illuminate\Database\Seeder;

/**
 * A few starter slides so the screen saver isn't empty on day one. The
 * school edits or replaces them under Admin → Screen Saver.
 */
class ScreenSaverSlideSeeder extends Seeder
{
    public function run(): void
    {
        $slides = [
            [
                'kind' => 'reminder',
                'title' => 'Need directions? Touch the screen.',
                'body' => 'Pick any building, office or staff member and the kiosk will show you the way in 3D.',
            ],
            [
                'kind' => 'inspiration',
                'title' => 'Every day is a new chance to learn something great.',
                'body' => null,
            ],
            [
                'kind' => 'reminder',
                'title' => 'Have a question? Ask our AI assistant.',
                'body' => 'Tap the chat button at the bottom corner of the screen for quick answers about the school.',
            ],
            [
                'kind' => 'inspiration',
                'title' => 'Dream big, work hard, stay humble.',
                'body' => null,
            ],
        ];

        foreach ($slides as $order => $slide) {
            ScreenSaverSlide::firstOrCreate(
                ['title' => $slide['title']],
                $slide + ['is_active' => true, 'sort_order' => $order],
            );
        }
    }
}
