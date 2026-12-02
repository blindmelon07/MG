<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SaveChatbotFaqRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'category' => ['nullable', 'string', 'max:100'],
            'question' => ['required', 'string', 'max:255'],
            'answer' => ['required', 'string', 'max:5000'],
            'answer_filipino' => ['nullable', 'string', 'max:5000'],
            'keywords' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * The validated FAQ with keywords split from the comma-separated field.
     *
     * @return array{category: ?string, question: string, answer: string, answer_filipino: ?string, keywords: list<string>, is_active: bool}
     */
    public function faq(): array
    {
        $keywords = collect(explode(',', (string) $this->validated('keywords')))
            ->map(fn (string $keyword): string => trim(strtolower($keyword)))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return [
            'category' => $this->validated('category') ?: null,
            'question' => trim($this->validated('question')),
            'answer' => trim($this->validated('answer')),
            'answer_filipino' => trim((string) $this->validated('answer_filipino')) ?: null,
            'keywords' => $keywords,
            'is_active' => $this->boolean('is_active'),
        ];
    }
}
