<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $uuid
 * @property string $session_id
 * @property string $source
 * @property string|null $kiosk
 * @property string $type
 * @property string|null $category
 * @property int|null $subject_id
 * @property string|null $label
 * @property string|null $term
 * @property string|null $path
 * @property CarbonInterface $occurred_at
 *
 * One anonymous thing a visitor did on the kiosk: opened a page, or picked
 * a building, office or person they searched for.
 */
#[Fillable(['uuid', 'session_id', 'source', 'kiosk', 'type', 'category', 'subject_id', 'label', 'term', 'path', 'occurred_at'])]
class KioskEvent extends Model
{
    public $timestamps = false;

    public const TYPES = ['page_view', 'search'];

    /** What a search event points at. "building" covers every campus map place. */
    public const CATEGORIES = ['building', 'office', 'personnel', 'manual', 'announcement'];

    protected static function booted(): void
    {
        static::creating(function (KioskEvent $event): void {
            $event->uuid ??= (string) Str::uuid();
            $event->occurred_at ??= now();
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'subject_id' => 'integer',
        ];
    }
}
