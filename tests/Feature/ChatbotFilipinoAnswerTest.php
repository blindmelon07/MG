<?php

use App\Models\ChatbotFaq;
use App\Models\ChatbotLog;
use App\Models\Manual;
use App\Models\Setting;
use App\Models\User;
use App\Services\ChatbotLanguage;
use App\Services\ChatbotService;
use Database\Seeders\ChatbotFaqSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['services.anthropic.enabled' => false]);
});

test('the language of a question is told apart', function (string $question, bool $filipino) {
    expect(ChatbotLanguage::isFilipino($question))->toBe($filipino);
})->with([
    ['How much is the tuition fee?', false],
    ['How much is the tuition po?', false],
    ['wer is the regstrar ofice', false],
    ['Where can I pay at the cashier?', false],
    ['Magkano po ang matrikula?', true],
    ['magkano ang tuition fee?', true],
    ['saan po pwede magbayad', true],
    ['pano mag-enroll', true],
    ['nasaan ang library', true],
    ['san po ung CR', true],
]);

test('a Filipino question gets the FAQ answer in Filipino, an English one in English', function () {
    $faq = ChatbotFaq::factory()->create([
        'question' => 'How much is the tuition fee?',
        'answer' => 'Tuition is posted at the Cashier.',
        'answer_filipino' => 'Nakapaskil ang matrikula sa Cashier.',
        'keywords' => ['tuition'],
    ]);
    $chatbot = app(ChatbotService::class);

    expect($chatbot->ask('How much is the tuition fee?'))
        ->answer->toBe('Tuition is posted at the Cashier.')
        ->faqId->toBe($faq->id);

    expect($chatbot->ask('Magkano po ang matrikula?'))
        ->answer->toBe('Nakapaskil ang matrikula sa Cashier.')
        ->faqId->toBe($faq->id);
});

test('a Filipino question gets the English answer when no Filipino one is written', function () {
    ChatbotFaq::factory()->create([
        'question' => 'How much is the tuition fee?',
        'answer' => 'Tuition is posted at the Cashier.',
        'answer_filipino' => null,
        'keywords' => ['tuition'],
    ]);

    expect(app(ChatbotService::class)->ask('Magkano po ang matrikula?')->answer)
        ->toBe('Tuition is posted at the Cashier.');
});

test('the fallback message follows the language of the question', function () {
    $chatbot = app(ChatbotService::class);

    expect($chatbot->ask('ano ang panahon sa Mars?')->answer)->toBe(ChatbotFaq::DEFAULT_FALLBACK_FILIPINO)
        ->and($chatbot->ask('What is the weather on Mars?')->answer)->toBe(ChatbotFaq::DEFAULT_FALLBACK);

    // The school's own English message beats the built-in Filipino one…
    Setting::put(ChatbotFaq::FALLBACK_SETTING, 'Please ask the Guidance Office.');
    expect($chatbot->ask('ano ang panahon sa Mars?')->answer)->toBe('Please ask the Guidance Office.');

    // …until the school writes a Filipino one.
    Setting::put(ChatbotFaq::FALLBACK_FILIPINO_SETTING, 'Magtanong po sa Guidance Office.');
    expect($chatbot->ask('ano ang panahon sa Mars?')->answer)->toBe('Magtanong po sa Guidance Office.')
        ->and($chatbot->ask('What is the weather on Mars?')->answer)->toBe('Please ask the Guidance Office.');
});

test('offline search answers a Filipino question with a Filipino pointer', function () {
    Manual::factory()->published()->create([
        'title' => 'Dress Code',
        'content' => 'Students must wear the prescribed uniform on regular school days.',
    ]);

    expect(app(ChatbotService::class)->ask('ano po ang tamang uniporme?')->answer)
        ->toContain('Dress Code')
        ->toContain('Tingnan ang School Manual');
});

test('admins can write Filipino FAQ answers and a Filipino fallback message', function () {
    $admin = User::factory()->withTwoFactor()->create(['role' => 'admin']);

    $this->actingAs($admin)->post(route('admin.chatbot-faqs.store'), [
        'question' => 'When does enrollment start?',
        'answer' => 'Enrollment starts in June.',
        'answer_filipino' => '  Magsisimula ang enrollment sa Hunyo.  ',
        'is_active' => '1',
    ])->assertRedirect(route('admin.chatbot-faqs.index'));

    $faq = ChatbotFaq::sole();
    expect($faq->answer_filipino)->toBe('Magsisimula ang enrollment sa Hunyo.');

    $this->actingAs($admin)->put(route('admin.chatbot-faqs.update', $faq), [
        'question' => 'When does enrollment start?',
        'answer' => 'Enrollment starts in June.',
        'answer_filipino' => ' ',
        'is_active' => '1',
    ])->assertRedirect();

    expect($faq->fresh()->answer_filipino)->toBeNull();

    $this->actingAs($admin)->put(route('admin.chatbot-fallback.update'), [
        'fallback_message' => '',
        'fallback_message_filipino' => 'Magtanong sa front desk.',
    ])->assertRedirect();

    expect(ChatbotFaq::fallbackMessage(filipino: true))->toBe('Magtanong sa front desk.')
        ->and(ChatbotFaq::fallbackMessage())->toBe(ChatbotFaq::DEFAULT_FALLBACK);

    $this->actingAs($admin)->put(route('admin.chatbot-fallback.update'), [
        'fallback_message_filipino' => '',
    ]);

    expect(ChatbotFaq::fallbackMessage(filipino: true))->toBe(ChatbotFaq::DEFAULT_FALLBACK_FILIPINO);
});

test('unanswered questions in Filipino are listed for admins too', function () {
    $admin = User::factory()->withTwoFactor()->create(['role' => 'admin']);

    $this->postJson(route('chatbot.ask'), ['session_id' => 'kiosk-1', 'message' => 'ano ang panahon sa Mars?'])->assertOk();

    expect(ChatbotLog::sole()->answer)->toBe(ChatbotFaq::DEFAULT_FALLBACK_FILIPINO);

    $this->actingAs($admin)->get(route('admin.chatbot-faqs.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('unanswered', 1)
            ->where('unanswered.0.question', 'ano ang panahon sa Mars?')
            ->where('defaultFallbackMessageFilipino', ChatbotFaq::DEFAULT_FALLBACK_FILIPINO));
});

test('the starter FAQs come with Filipino answers, without overwriting an admin edit', function () {
    ChatbotFaq::factory()->create([
        'question' => 'How do I check my grades?',
        'answer' => 'Edited by the school.',
        'answer_filipino' => 'Isinulat ng paaralan.',
    ]);

    $this->seed(ChatbotFaqSeeder::class);

    expect(ChatbotFaq::whereNull('answer_filipino')->count())->toBe(0)
        ->and(ChatbotFaq::where('question', 'How do I check my grades?')->sole()->answer_filipino)
        ->toBe('Isinulat ng paaralan.');

    expect(app(ChatbotService::class)->ask('paano ko makikita ang grades ko?')->answer)
        ->toBe('Isinulat ng paaralan.');
});
