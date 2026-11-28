<?php

namespace App\Models;

use Database\Factories\ScreenSaverSlideFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * One slide the kiosk shows while nobody is using it: a picture (such as a
 * 3D render of the campus), an announcement, a reminder or an inspirational
 * message.
 */
#[Fillable(['kind', 'title', 'body', 'is_active', 'sort_order'])]
class ScreenSaverSlide extends Model
{
    /** @use HasFactory<ScreenSaverSlideFactory> */
    use HasFactory;

    public const KINDS = ['announcement', 'reminder', 'inspiration', 'image'];

    protected $hidden = ['image_path'];

    protected $appends = ['image_url'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @param  Builder<ScreenSaverSlide>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    protected function imageUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->image_path
            ? Storage::disk('public')->url($this->image_path)
            : null);
    }
}
