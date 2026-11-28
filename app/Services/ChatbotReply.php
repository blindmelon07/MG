<?php

namespace App\Services;

/**
 * What the kiosk chatbot said, and which predefined FAQ (if any) it came from.
 */
final readonly class ChatbotReply
{
    public function __construct(
        public string $answer,
        public ?int $faqId = null,
    ) {}
}
