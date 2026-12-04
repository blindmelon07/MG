<?php

namespace App\Services;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIException;
use Anthropic\Messages\TextBlock;
use Anthropic\RequestOptions;
use App\Models\Announcement;
use App\Models\ChatbotFaq;
use App\Models\DirectoryEntry;
use App\Models\Manual;
use GuzzleHttp\Client as HttpClient;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ChatbotService
{
    private const HISTORY_TURNS = 6;

    private ?Client $client;

    public function __construct()
    {
        $this->client = config('services.anthropic.enabled')
            ? new Client(
                apiKey: config('services.anthropic.api_key'),
                requestOptions: RequestOptions::with(
                    // No retries: when the internet is down a retry only makes
                    // the visitor wait longer for the offline answer.
                    maxRetries: 0,
                    // The SDK leaves timeouts to the HTTP client, and Guzzle's
                    // default is to wait forever. A kiosk on a network with no
                    // internet would otherwise hang ~20s on every question.
                    transporter: new HttpClient([
                        'connect_timeout' => (float) config('services.anthropic.connect_timeout'),
                        'timeout' => (float) config('services.anthropic.timeout'),
                        'http_errors' => false,
                    ]),
                ),
            )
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
        $filipino = ChatbotLanguage::isFilipino($question);

        if ($faq !== null) {
            return new ChatbotReply($faq->answerFor($filipino), $faq->id);
        }

        if ($this->client !== null) {
            $answer = $this->askClaude($question, $history);

            if ($answer !== null) {
                return new ChatbotReply($answer);
            }
        }

        return new ChatbotReply($this->answerLocally($question, $filipino));
    }

    /**
     * Finds the active FAQ that best fits the question: any of its admin-set
     * keywords appearing in the question, or most of its own question's
     * words being asked. Questions may be in English, Filipino or a mix,
     * and misspelled (see ChatbotLanguage).
     */
    public function matchFaq(string $question): ?ChatbotFaq
    {
        $faqs = ChatbotFaq::active()->get();
        $vocabulary = ChatbotLanguage::vocabulary(
            ...$faqs->flatMap(fn (ChatbotFaq $faq): array => [$faq->question, ...($faq->keywords ?? [])]),
        );
        $asked = $this->wordsOf(ChatbotLanguage::concepts($question, $vocabulary));

        if ($asked === []) {
            return null;
        }

        $best = null;
        $bestScore = 0.0;

        foreach ($faqs as $faq) {
            $score = 0.0;

            foreach ($faq->keywords ?? [] as $keyword) {
                $phrase = ChatbotLanguage::concepts((string) $keyword);

                if ($phrase !== [] && $this->countMatched($phrase, $asked) === count($phrase)) {
                    $score += 1 + count($phrase);
                }
            }

            $faqWords = ChatbotLanguage::concepts($faq->question);

            if ($faqWords !== []) {
                $overlap = $this->countMatched($faqWords, $asked);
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

        // Only the last few turns: each one is resent (and billed) on every question.
        foreach (array_slice($history, -self::HISTORY_TURNS) as $turn) {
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
                // The school info is the same for every question, so it's cached:
                // repeat reads within a few minutes cost about a tenth as much.
                system: [
                    ['type' => 'text', 'text' => $this->buildGroundingContext(), 'cacheControl' => ['type' => 'ephemeral']],
                ],
                outputConfig: ['effort' => config('services.anthropic.effort')],
            );
        } catch (APIException $e) {
            Log::error('Chatbot API error: '.$e->getMessage());

            return null;
        }

        if ($response->stopReason === 'refusal') {
            Log::warning('Chatbot: Claude declined a question', ['question' => $question]);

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
    private function answerLocally(string $question, bool $filipino): string
    {
        $manuals = Manual::published()->get();
        $announcements = Announcement::published()->get();
        $vocabulary = ChatbotLanguage::vocabulary(
            ...$manuals->flatMap(fn (Manual $m): array => [$m->title, $m->content]),
            ...$announcements->flatMap(fn (Announcement $a): array => [$a->title, $a->content]),
        );
        $keywords = ChatbotLanguage::concepts($question, $vocabulary);

        if ($keywords === []) {
            return ChatbotFaq::fallbackMessage($filipino);
        }

        $best = null;
        $bestScore = 0;

        foreach ($manuals as $manual) {
            $score = $this->score($keywords, $manual->title, $manual->content);

            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $manual;
            }
        }

        foreach ($announcements as $announcement) {
            $score = $this->score($keywords, $announcement->title, $announcement->content);

            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $announcement;
            }
        }

        return $best === null ? ChatbotFaq::fallbackMessage($filipino) : $this->formatLocalAnswer($best, $filipino);
    }

    /**
     * @param  list<list<string>>  $concepts
     * @return array<string, true>
     */
    private function wordsOf(array $concepts): array
    {
        $words = [];

        foreach ($concepts as $alternatives) {
            foreach ($alternatives as $word) {
                $words[$word] = true;
            }
        }

        return $words;
    }

    /**
     * How many of the concepts were asked, in any of their words.
     *
     * @param  list<list<string>>  $concepts
     * @param  array<string, true>  $asked
     */
    private function countMatched(array $concepts, array $asked): int
    {
        return count(array_filter(
            $concepts,
            fn (array $alternatives): bool => array_intersect_key(array_flip($alternatives), $asked) !== [],
        ));
    }

    /**
     * @param  list<list<string>>  $keywords  concepts, each matched by any of its words
     */
    private function score(array $keywords, string $title, string $content): int
    {
        $titleText = strtolower(Str::ascii($title));
        $contentText = strtolower(Str::ascii($content));
        $score = 0;
        $matched = 0;

        foreach ($keywords as $alternatives) {
            $hits = 0;

            foreach ($alternatives as $word) {
                // At the start of a word: "uniform" finds "uniforms", but
                // "fee" doesn't find "coffee".
                $pattern = '/\b'.preg_quote($word, '/').'/';
                $hits += preg_match_all($pattern, $titleText) * 3 + preg_match_all($pattern, $contentText);
            }

            $score += $hits;
            $matched += $hits > 0 ? 1 : 0;
        }

        // One common word ("campus", "school") isn't a match: most of what
        // was asked must be there, or the visitor gets the fallback message.
        return $matched >= (int) ceil(count($keywords) / 2) ? $score : 0;
    }

    private function formatLocalAnswer(Manual|Announcement $model, bool $filipino): string
    {
        $normalized = preg_replace('/\s+/', ' ', trim($model->content));
        $excerpt = Str::limit($normalized ?: $model->content, 500);

        if ($model instanceof Manual) {
            $more = $filipino
                ? 'Tingnan ang School Manual para sa buong detalye.'
                : 'See the School Manual section for the full entry.';

            return "**{$model->title}**\n\n{$excerpt}\n\n{$more}";
        }

        $meta = '';

        if ($model->type === 'event' && $model->event_start_at) {
            $meta = ' — '.$model->event_start_at->toDayDateTimeString();

            if ($model->location) {
                $meta .= " at {$model->location}";
            }
        }

        $more = $filipino
            ? 'Tingnan ang Announcements & Events para sa iba pang detalye.'
            : 'See the Announcements & Events section for more.';

        return "**{$model->title}**{$meta}\n\n{$excerpt}\n\n{$more}";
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
            : $faqs->map(fn (ChatbotFaq $faq): string => "Q: {$faq->question}\nA: {$faq->answer}"
                .(filled($faq->answer_filipino) ? "\nA (Filipino): {$faq->answer_filipino}" : ''))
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
        $fallbackFilipino = ChatbotFaq::fallbackMessage(filipino: true);

        return <<<PROMPT
        You are the AI assistant for the AI-Powered Smart Information Kiosk at Aemilianum College Inc. You answer questions from students, faculty, and visitors about school policies, procedures, offices, and events on a public touchscreen kiosk.

        Answer ONLY using the reference material below. Do not make up policies, dates, names, or details.

        If the answer isn't in the reference material, never leave the person without a reply. Respond with this school-approved message:
        "{$fallback}"
        For a question in Filipino or Taglish, use this version of it instead:
        "{$fallbackFilipino}"
        When one of the offices in the School Directory below is clearly the right one for the question, name it and give its location or contact details after that message.

        Keep answers short, clear, and friendly — suited for a touchscreen kiosk, not a long essay.

        ## Language
        People write in English, Filipino (Tagalog), or a mix of both (Taglish), often quickly on a touchscreen. Questions may have typos, misspellings, missing words, text-speak ("pano", "san", "pls", "wer") or broken grammar. Work out what the person most likely means and answer that; never correct their spelling or grammar, and only ask them to rephrase if you truly cannot tell what they want.

        Reply in the language the person used: English for English, Filipino for Filipino, and natural Taglish for Taglish. Keep names of offices, buildings, people, and school terms as they appear in the reference material. When an FAQ below has an "A (Filipino)" answer and the person wrote in Filipino or Taglish, give that answer.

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
