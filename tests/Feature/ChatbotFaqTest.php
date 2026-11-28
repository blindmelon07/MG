<?php

use App\Models\ChatbotFaq;
use App\Models\ChatbotLog;
use App\Models\Setting;
use App\Models\User;
use App\Services\ChatbotService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['services.anthropic.enabled' => false]);
});

test('a predefined FAQ is answered word for word when a keyword matches', function () {
    $faq = ChatbotFaq::factory()->create([
        'question' => 'What are the registrar office hours?',
        'answer' => 'The Registrar is open Monday to Friday, 8 AM to 5 PM.',
        'keywords' => ['office hours'],
    ]);

    $reply = app(ChatbotService::class)->ask('Hi! What are your office hours po?');

    expect($reply->answer)->toBe('The Registrar is open Monday to Friday, 8 AM to 5 PM.')
        ->and($reply->faqId)->toBe($faq->id);
});

test('an FAQ matches when most of its question words are asked', function () {
    ChatbotFaq::factory()->create([
        'question' => 'How much is the tuition fee?',
        'answer' => 'Please see the Accounting Office for the current tuition.',
    ]);

    $reply = app(ChatbotService::class)->ask('how much tuition fee for grade 7');

    expect($reply->answer)->toContain('Accounting Office');
});

test('FAQs are not matched by a single loosely related word', function () {
    ChatbotFaq::factory()->create([
        'question' => 'How much is the tuition fee for college?',
        'answer' => 'Tuition answer',
    ]);

    $reply = app(ChatbotService::class)->ask('Where is the college library?');

    expect($reply->answer)->not->toBe('Tuition answer')
        ->and($reply->faqId)->toBeNull();
});

test('inactive FAQs are ignored', function () {
    ChatbotFaq::factory()->inactive()->create([
        'question' => 'When is enrollment?',
        'answer' => 'Hidden answer',
        'keywords' => ['enrollment'],
    ]);

    expect(app(ChatbotService::class)->ask('When is enrollment?')->answer)->not->toBe('Hidden answer');
});

test('unknown questions get the fallback message set by the school', function () {
    expect(app(ChatbotService::class)->ask('xylophone quantum zebra')->answer)
        ->toBe(ChatbotFaq::DEFAULT_FALLBACK);

    Setting::put(ChatbotFaq::FALLBACK_SETTING, 'Please visit the Guidance Office for help.');

    expect(app(ChatbotService::class)->ask('xylophone quantum zebra')->answer)
        ->toBe('Please visit the Guidance Office for help.');
});

test('the kiosk logs which FAQ answered a question', function () {
    $faq = ChatbotFaq::factory()->create(['keywords' => ['uniform']]);

    $this->postJson(route('chatbot.ask'), [
        'session_id' => 'kiosk-1',
        'message' => 'What is the uniform?',
    ])->assertOk()->assertJson(['answer' => $faq->answer]);

    expect(ChatbotLog::first()->matched_faq_id)->toBe($faq->id);
});

test('admins can manage FAQs and the fallback message', function () {
    $admin = User::factory()->withTwoFactor()->create(['role' => 'admin']);

    $this->actingAs($admin)->get(route('admin.chatbot-faqs.index'))->assertOk();

    $this->actingAs($admin)->post(route('admin.chatbot-faqs.store'), [
        'category' => 'Enrollment',
        'question' => ' When does enrollment start? ',
        'answer' => 'Enrollment starts in June.',
        'keywords' => 'Enrollment, enroll , ,enrollment',
        'is_active' => '1',
    ])->assertRedirect(route('admin.chatbot-faqs.index'));

    $faq = ChatbotFaq::firstOrFail();
    expect($faq->question)->toBe('When does enrollment start?')
        ->and($faq->keywords)->toBe(['enrollment', 'enroll'])
        ->and($faq->is_active)->toBeTrue();

    $this->actingAs($admin)->put(route('admin.chatbot-faqs.update', $faq), [
        'question' => 'When does enrollment start?',
        'answer' => 'Enrollment starts in May.',
    ])->assertRedirect(route('admin.chatbot-faqs.index'));

    expect($faq->fresh())
        ->answer->toBe('Enrollment starts in May.')
        ->is_active->toBeFalse()
        ->keywords->toBe([]);

    $this->actingAs($admin)->put(route('admin.chatbot-fallback.update'), [
        'fallback_message' => 'Ask the front desk.',
    ]);
    expect(ChatbotFaq::fallbackMessage())->toBe('Ask the front desk.');

    $this->actingAs($admin)->put(route('admin.chatbot-fallback.update'), ['fallback_message' => '']);
    expect(ChatbotFaq::fallbackMessage())->toBe(ChatbotFaq::DEFAULT_FALLBACK);

    $this->actingAs($admin)->delete(route('admin.chatbot-faqs.destroy', $faq));
    expect(ChatbotFaq::count())->toBe(0);
});

test('non-admins cannot manage FAQs', function () {
    $teacher = User::factory()->withTwoFactor()->create(['role' => 'teacher']);

    $this->actingAs($teacher)->get(route('admin.chatbot-faqs.index'))->assertForbidden();
});
