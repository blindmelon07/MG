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
#[Fillable(['category', 'question', 'answer', 'answer_filipino', 'keywords', 'is_active'])]
class ChatbotFaq extends Model
{
    /** @use HasFactory<ChatbotFaqFactory> */
    use HasFactory;

    /** Setting key for the message shown when the chatbot has no answer. */
    public const FALLBACK_SETTING = 'chatbot.fallback_message';

    /** The same message for questions asked in Filipino. */
    public const FALLBACK_FILIPINO_SETTING = 'chatbot.fallback_message_filipino';

    public const DEFAULT_FALLBACK = "Sorry, that information isn't available right now. For further assistance, please check the School Directory and contact the concerned office, or ask any school staff member nearby.";

    public const DEFAULT_FALLBACK_FILIPINO = 'Paumanhin, wala pang impormasyon tungkol dito sa ngayon. Para sa karagdagang tulong, tingnan ang School Directory at makipag-ugnayan sa kinauukulang opisina, o magtanong sa sinumang kawani ng paaralan na malapit sa iyo.';

    /**
     * The school's message for when the chatbot has no answer. For a
     * Filipino question with no Filipino message set, the school's own
     * English message wins over the built-in Filipino one, so whatever
     * the school wrote (e.g. "ask the Guidance Office") still reaches people.
     */
    public static function fallbackMessage(bool $filipino = false): string
    {
        $english = self::setting(self::FALLBACK_SETTING);

        if ($filipino) {
            return self::setting(self::FALLBACK_FILIPINO_SETTING) ?? $english ?? self::DEFAULT_FALLBACK_FILIPINO;
        }

        return $english ?? self::DEFAULT_FALLBACK;
    }

    private static function setting(string $key): ?string
    {
        $message = Setting::get($key);

        return is_string($message) && trim($message) !== '' ? $message : null;
    }

    /**
     * The answer to give: the Filipino one for a Filipino question, when
     * the school has written one.
     */
    public function answerFor(bool $filipino): string
    {
        return $filipino && filled($this->answer_filipino) ? $this->answer_filipino : $this->answer;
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
