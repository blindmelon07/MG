<?php

use App\Models\Announcement;
use App\Models\ChatbotFaq;
use App\Models\Manual;
use App\Services\ChatbotLanguage;
use App\Services\ChatbotService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    // The FAQ matcher and offline search, without the AI service.
    config(['services.anthropic.enabled' => false]);
});

function chatbotAnswer(string $question): string
{
    return app(ChatbotService::class)->ask($question)->answer;
}

test('FAQs answer questions asked in Filipino', function (string $question) {
    ChatbotFaq::factory()->create([
        'question' => 'How much is the tuition fee?',
        'answer' => 'Tuition answer',
        'keywords' => ['tuition'],
    ]);

    expect(chatbotAnswer($question))->toBe('Tuition answer');
})->with([
    'Filipino' => 'Magkano po ang matrikula?',
    'Taglish' => 'magkano ang tuition fee dito?',
    'Filipino with a typo' => 'mgkano po ung matrikla',
]);

test('FAQs answer questions with typos, misspellings and text-speak', function (string $question) {
    ChatbotFaq::factory()->create([
        'question' => "Where is the Registrar's Office?",
        'answer' => 'Registrar answer',
        'keywords' => [],
    ]);

    expect(chatbotAnswer($question))->toBe('Registrar answer');
})->with([
    'typos' => 'wer is the regstrar ofice',
    'no grammar' => 'registrar office where??',
    'Filipino' => 'Saan po ang opisina ng rehistrar?',
    'Taglish text-speak' => 'san po ung registrar office pls',
]);

test('Filipino words and verb forms meet English FAQ keywords', function (string $question, string $keyword) {
    ChatbotFaq::factory()->create([
        'question' => 'Unrelated question text',
        'answer' => "{$keyword} answer",
        'keywords' => [$keyword],
    ]);

    expect(chatbotAnswer($question))->toBe("{$keyword} answer");
})->with([
    ['Saan po yung CR?', 'restroom'],
    ['pano mag-enroll?', 'enroll'],
    ['paano magpa-enroll sa college', 'enroll'],
    ['pano po mag paenrol sa kolehiyo', 'enroll'],
    ['kelan ang enrolment', 'enrollment'],
    ['saan po pwede magbayad?', 'payment'],
    ['nasaan ang silid-aklatan', 'library'],
    ['may klinika ba dito', 'clinic'],
]);

test('loosely related Filipino questions still do not match an FAQ', function () {
    ChatbotFaq::factory()->create([
        'question' => 'How much is the tuition fee for college?',
        'answer' => 'Tuition answer',
        'keywords' => [],
    ]);

    expect(chatbotAnswer('Saan po ang college library?'))->not->toBe('Tuition answer')
        ->and(chatbotAnswer('ano ang panahon sa Mars?'))->toBe(ChatbotFaq::DEFAULT_FALLBACK_FILIPINO);
});

test('offline search finds manuals and events from Filipino and misspelled questions', function () {
    Manual::factory()->published()->create([
        'title' => 'Dress Code',
        'content' => 'Students must wear the prescribed uniform on regular school days.',
    ]);
    Announcement::factory()->published()->create([
        'title' => 'Foundation Day',
        'type' => 'event',
        'content' => 'Join us for games, food, and performances.',
        'event_start_at' => now()->addWeek(),
    ]);

    expect(chatbotAnswer('ano po ang tamang uniporme?'))->toContain('Dress Code')
        ->and(chatbotAnswer('wats the dres code'))->toContain('Dress Code')
        ->and(chatbotAnswer('kelan po ang foundasyon day?'))->toContain('Foundation Day');
});

test('question words are read the same in English and Filipino', function () {
    $words = fn (string $q) => collect(ChatbotLanguage::concepts($q))->flatten()->all();

    expect($words('nagbabayad'))->toContain('bayad', 'payment')
        ->and($words('magkano po ba ang bayad?'))->not->toContain('po', 'ba', 'ang')
        ->and($words('helloooo pooo'))->toBe([])
        ->and($words('Mag-enroll'))->toContain('enroll', 'enrollment')
        ->and($words('punong-guro'))->toContain('principal');

    $vocabulary = ChatbotLanguage::vocabulary('Registrar office hours');

    expect($words('x'))->toBe([])
        ->and(collect(ChatbotLanguage::concepts('regstrar ofice', $vocabulary))->flatten()->all())
        ->toContain('registrar', 'office');
});
