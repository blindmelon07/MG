<?php

namespace App\Http\Requests\Admin;

use App\Models\ScreenSaverSlide;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveScreenSaverSlideRequest extends FormRequest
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
        /** @var ScreenSaverSlide|null $slide */
        $slide = $this->route('screen_saver_slide');
        $hasImage = $slide?->image_path !== null && ! $this->boolean('remove_image');

        return [
            'kind' => ['required', Rule::in(ScreenSaverSlide::KINDS)],
            // A text slide needs words; a picture slide needs the picture.
            'title' => ['nullable', 'required_unless:kind,image', 'string', 'max:120'],
            'body' => ['nullable', 'string', 'max:600'],
            'image' => [
                Rule::requiredIf(fn () => $this->input('kind') === 'image' && ! $hasImage),
                'nullable',
                'image',
                'max:10240',
            ],
            'remove_image' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array{kind: string, title: ?string, body: ?string, is_active: bool, sort_order: int}
     */
    public function slide(): array
    {
        return [
            'kind' => $this->validated('kind'),
            'title' => $this->validated('title') ?: null,
            'body' => $this->validated('body') ?: null,
            'is_active' => $this->boolean('is_active'),
            'sort_order' => (int) ($this->validated('sort_order') ?? 0),
        ];
    }
}
