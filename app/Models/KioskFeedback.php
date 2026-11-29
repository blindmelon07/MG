<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $uuid
 * @property string|null $session_id
 * @property string $source
 * @property string|null $kiosk
 * @property int $rating
 * @property string|null $topic
 * @property string|null $comment
 * @property Carbon $created_at
 */
#[Fillable(['uuid', 'session_id', 'source', 'kiosk', 'rating', 'topic', 'comment', 'created_at'])]
class KioskFeedback extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'kiosk_feedback';

    /** @var array<string, string> */
    public const TOPICS = [
        'navigation' => 'Campus map & directions',
        'directory' => 'Directory',
        'announcements' => 'Announcements',
        'manual' => 'School manual',
        'chatbot' => 'Chatbot',
        'general' => 'General',
    ];

    protected static function booted(): void
    {
        static::creating(function (KioskFeedback $feedback): void {
            $feedback->uuid ??= (string) Str::uuid();
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rating' => 'integer',
        ];
    }
}
