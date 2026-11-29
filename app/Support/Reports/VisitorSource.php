<?php

namespace App\Support\Reports;

use App\Support\Sync\KioskSync;
use Illuminate\Http\Request;

/**
 * Where a kiosk visitor is: at a kiosk PC, on a phone, or in a browser.
 */
class VisitorSource
{
    /** @var array<string, string> */
    public const LABELS = [
        'kiosk' => 'Kiosk PC',
        'mobile' => 'Phone / tablet',
        'web' => 'Web browser',
    ];

    public static function of(Request $request): string
    {
        if (config('kiosk.mode')) {
            return 'kiosk';
        }

        return preg_match('/Android|iPhone|iPad|iPod|Mobile/i', (string) $request->userAgent()) ? 'mobile' : 'web';
    }

    /**
     * The kiosk PC's name when this copy is a kiosk replica.
     */
    public static function kiosk(): ?string
    {
        return KioskSync::isReplica() ? mb_substr((string) config('sync.kiosk_name'), 0, 100) : null;
    }
}
