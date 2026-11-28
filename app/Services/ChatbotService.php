<?php

namespace App\Services;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIException;
use Anthropic\Messages\TextBlock;
use App\Models\Announcement;
use App\Models\ChatbotFaq;
use App\Models\DirectoryEntry;
use App\Models\Manual;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ChatbotService
{
    /** @var list<string> */
    private const STOPWORDS = [
        'a', 'an', 'the', 'is', 'are', 'was', 'were', 'be', 'been', 'being',
        'do', 'does', 'did', 'i', 'you', 'he', 'she', 'it', 'we', 'they',
        'my', 'your', 'his', 'her', 'its', 'our', 'their', 'what', 'when',
        'where', 'who', 'why', 'how', 'which', 'can', 'could', 'would',
        'should', 'will', 'shall', 'of', 'in', 'on', 'at', 'to', 'for',
        'and', 'or', 'but', 'with', 'about', 'this', 'that', 'these',
        'those', 'me', 'us', 'them', 'please', 'tell', 'know', 'there',
    ];

    private ?Client $client;

    public function __construct()
    {
        $this->client = config('services.anthropic.enabled')
            ? new Client(apiKey: config('services.anthropic.api_key'))
            : null;
    }

    /**
     * Predefined FAQs win first, so school-approved answers are given word
     * for word, instantly, and even when the AI service is unreachable.
     *
     * @param  array<int, array{role: string, content: string}>  $history
     */
    public function ask(string $question, array $history = []): ChatbotReply
    {
        $faq = $this->matchFaq($question);

        if ($faq !== null) {
            return new ChatbotReply($faq->answer, $faq->id);
        }

        if ($this->client !== null) {
            $answer = $this->askClaude($question, $history);

            if ($answer !== null) {
                return new ChatbotReply($answer);
            }
        }

        return new ChatbotReply($this->answerLocally($question));
    }

    /**
     * Finds the active FAQ that best fits the question: any of its admin-set
     * keywords appearing in the question, or most of its own question's
     * words being asked.
     */
    public function matchFaq(string $question): ?ChatbotFaq
    {
        $questionLower = ' '.preg_replace('/[^a-z0-9]+/', ' ', strtolower($question)).' ';
        $asked = $this->extractKeywords($question);

        if ($asked === []) {
            return null;
        }

        $best = null;
        $bestScore = 0.0;

        foreach (ChatbotFaq::active()->get() as $faq) {
            $score = 0.0;

            foreach ($faq->keywords ?? [] as $keyword) {
                $phrase = trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower((string) $keyword)));

                if ($phrase !== '' && str_contains($questionLower, " {$phrase} ")) {
                    $score += 2 + substr_count($phrase, ' ');
                }
            }

            $faqWords = $this->extractKeywords($faq->question);

            if ($faqWords !== []) {
                $overlap = count(array_intersect($faqWords, $asked));
                $coverage = $overlap / count($faqWords);
                $needed = min(2, count($faqWords));

                if ($overlap >= $needed && $coverage >= 0.6) {
                    $score += $coverage * 3;
                }
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $faq;
            }
        }

        return $best;
    }

    /**
     * @param  array<int, array{role: string, content: string}>  $history
     */
    private function askClaude(string $question, array $history): ?string
    {
        $messages = [];

        foreach ($history as $turn) {
            $messages[] = [
                'role' => $turn['role'] === 'assistant' ? 'assistant' : 'user',
                'content' => $turn['content'],
            ];
        }

        $messages[] = ['role' => 'user', 'content' => $question];

        try {
            $response = $this->client->messages->create(
                maxTokens: 4096,
                messages: $messages,
                model: config('services.anthropic.model'),
                system: $this->buildGroundingContext(),
            );
        } catch (APIException $e) {
            Log::error('Chatbot API error: '.$e->getMessage());

            return null;
        }

        foreach ($response->content as $block) {
            if ($block instanceof TextBlock) {
                return $block->text;
            }
        }

        return null;
    }

    /**
     * Free, offline fallback: keyword-matches the question against published
     * manuals and announcements instead of calling an external API.
     */
    private function answerLocally(string $question): string
    {
        $keywords = $this->extractKeywords($question);

        if ($keywords === []) {
            return ChatbotFaq::fallbackMessage();
        }

        $best = null;
        $bestScore = 0;

        foreach (Manual::published()->get() as $manual) {
            $score = $this->score($keywords, $manual->title, $manual->content);

            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $manual;
            }
        }

        foreach (Announcement::published()->get() as $announcement) {
            $score = $this->score($keywords, $announcement->title, $announcement->content);

            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $announcement;
            }
        }

        return $best === null ? ChatbotFaq::fallbackMessage() : $this->formatLocalAnswer($best);
    }

    /**
     * @return list<string>
     */
    private function extractKeywords(string $question): array
    {
        preg_match_all('/[a-z0-9]+/', strtolower($question), $matches);

        $words = array_filter(
            $matches[0],
            fn (string $word): bool => strlen($word) >= 3 && ! in_array($word, self::STOPWORDS, true),
        );

        return array_values(array_unique($words));
    }

    /**
     * @param  list<string>  $keywords
     */
    private function score(array $keywords, string $title, string $content): int
    {
        $titleLower = strtolower($title);
        $contentLower = strtolower($content);
        $score = 0;
        $matched = 0;

        foreach ($keywords as $keyword) {
            $hits = substr_count($titleLower, $keyword) * 3 + substr_count($contentLower, $keyword);
            $score += $hits;
            $matched += $hits > 0 ? 1 : 0;
        }

        // One common word ("campus", "school") isn't a match: most of what
        // was asked must be there, or the visitor gets the fallback message.
        return $matched >= (int) ceil(count($keywords) / 2) ? $score : 0;
    }

    private function formatLocalAnswer(Manual|Announcement $model): string
    {
        $normalized = preg_replace('/\s+/', ' ', trim($model->content));
        $excerpt = Str::limit($normalized ?: $model->content, 500);

        if ($model instanceof Manual) {
            return "**{$model->title}**\n\n{$excerpt}\n\nSee the School Manual section for the full entry.";
        }

        $meta = '';

        if ($model->type === 'event' && $model->event_start_at) {
            $meta = ' — '.$model->event_start_at->toDayDateTimeString();

            if ($model->location) {
                $meta .= " at {$model->location}";
            }
        }

        return "**{$model->title}**{$meta}\n\n{$excerpt}\n\nSee the Announcements & Events section for more.";
    }

    private function buildGroundingContext(): string
    {
        $manuals = Manual::published()
            ->with('category')
            ->orderBy('title')
            ->limit(50)
            ->get();

        $announcements = Announcement::published()
            ->orderByDesc('published_at')
            ->limit(30)
            ->get();

        $manualSection = $manuals->isEmpty()
            ? 'No manual entries are published yet.'
            : $manuals->map(function (Manual $manual): string {
                $content = Str::limit($manual->content, 2000);

                return "### {$manual->title} ({$manual->category->name})\n{$content}";
            })->implode("\n\n");

        $announcementSection = $announcements->isEmpty()
            ? 'No announcements are published yet.'
            : $announcements->map(function (Announcement $announcement): string {
                $meta = '';

                if ($announcement->type === 'event' && $announcement->event_start_at) {
                    $meta = ' | Event date: '.$announcement->event_start_at->toDayDateTimeString();

                    if ($announcement->location) {
                        $meta .= " at {$announcement->location}";
                    }
                }

                $content = Str::limit($announcement->content, 1000);

                return "### {$announcement->title} ({$announcement->type}{$meta})\n{$content}";
            })->implode("\n\n");

        $faqs = ChatbotFaq::active()->orderBy('category')->orderBy('question')->limit(100)->get();

        $faqSection = $faqs->isEmpty()
            ? 'No FAQs are set up yet.'
            : $faqs->map(fn (ChatbotFaq $faq): string => "Q: {$faq->question}\nA: {$faq->answer}")
                ->implode("\n\n");

        $offices = DirectoryEntry::orderBy('category')->orderBy('name')->limit(80)->get();

        $directorySection = $offices->isEmpty()
            ? 'No offices are listed yet.'
            : $offices->map(function (DirectoryEntry $office): string {
                $details = array_filter([
                    $office->category,
                    $office->position,
                    $office->floor_room ?: $office->room,
                    $office->office_hours ? "Hours: {$office->office_hours}" : null,
                    $office->phone ? "Phone: {$office->phone}" : null,
                    $office->email ? "Email: {$office->email}" : null,
                ]);

                return "- {$office->name}".($details === [] ? '' : ' — '.implode(' | ', $details));
            })->implode("\n");

        $fallback = ChatbotFaq::fallbackMessage();

        return <<<PROMPT
        You are the AI assistant for the AI-Powered Smart Information Kiosk at Aemilianum College Inc. You answer questions from students, faculty, and visitors about school policies, procedures, offices, and events on a public touchscreen kiosk.

        Answer ONLY using the reference material below. Do not make up policies, dates, names, or details.

        If the answer isn't in the reference material, never leave the person without a reply. Respond with this school-approved message:
        "{$fallback}"
        When one of the offices in the School Directory below is clearly the right one for the question, name it and give its location or contact details after that message.

        Keep answers short, clear, and friendly — suited for a touchscreen kiosk, not a long essay.

        ## Frequently Asked Questions (school-approved answers — prefer these)
        {$faqSection}

        ## School Directory (offices and personnel)
        {$directorySection}

        ## School Manual
        {$manualSection}

        ## Announcements & Events
        {$announcementSection}
        PROMPT;
    }
}
