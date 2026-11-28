<?php

namespace App\Models;

use Database\Factories\ChatbotFaqFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A predefined, school-approved answer the kiosk chatbot gives word for word.
 */
#[Fillable(['category', 'question', 'answer', 'keywords', 'is_active'])]
class ChatbotFaq extends Model
{
    /** @use HasFactory<ChatbotFaqFactory> */
    use HasFactory;

    /** Setting key for the message shown when the chatbot has no answer. */
    public const FALLBACK_SETTING = 'chatbot.fallback_message';

    public const DEFAULT_FALLBACK = "Sorry, that information isn't available right now. For further assistance, please check the School Directory and contact the concerned office, or ask any school staff member nearby.";

    public static function fallbackMessage(): string
    {
        $message = Setting::get(self::FALLBACK_SETTING);

        return is_string($message) && trim($message) !== '' ? $message : self::DEFAULT_FALLBACK;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'keywords' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @param  Builder<ChatbotFaq>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * @return HasMany<ChatbotLog, $this>
     */
    public function logs(): HasMany
    {
        return $this->hasMany(ChatbotLog::class, 'matched_faq_id');
    }
}
