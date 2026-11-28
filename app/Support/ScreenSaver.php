<?php

namespace App\Support;

use App\Models\Setting;

/**
 * How the kiosk's idle screen saver behaves. Admins can change these; the
 * built-in values apply until they do.
 */
class ScreenSaver
{
    public const SETTING = 'screen_saver';

    public const DEFAULTS = [
        'enabled' => true,
        // Untouched this long, the screen saver starts.
        'idle_seconds' => 60,
        // How long each slide stays up.
        'slide_seconds' => 8,
        // Mix in the latest public announcements and upcoming events.
        'include_announcements' => true,
        // Slowly turn the 3D campus behind the slides.
        'show_campus_3d' => true,
    ];

    /**
     * @return array{enabled: bool, idle_seconds: int, slide_seconds: int, include_announcements: bool, show_campus_3d: bool}
     */
    public static function current(): array
    {
        $saved = Setting::get(self::SETTING);

        /** @var array{enabled: bool, idle_seconds: int, slide_seconds: int, include_announcements: bool, show_campus_3d: bool} */
        return array_replace(self::DEFAULTS, is_array($saved) ? array_intersect_key($saved, self::DEFAULTS) : []);
    }
}
