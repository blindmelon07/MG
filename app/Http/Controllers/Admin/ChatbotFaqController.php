<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveChatbotFaqRequest;
use App\Models\ChatbotFaq;
use App\Models\ChatbotLog;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ChatbotFaqController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/chatbot-faqs/index', [
            'faqs' => ChatbotFaq::withCount('logs')
                ->orderBy('category')
                ->orderBy('question')
                ->get(['id', 'category', 'question', 'answer', 'keywords', 'is_active']),
            'fallbackMessage' => ChatbotFaq::fallbackMessage(),
            'defaultFallbackMessage' => ChatbotFaq::DEFAULT_FALLBACK,
            // Questions answered with the fallback lately — good candidates for new FAQs.
            'unanswered' => ChatbotLog::whereNull('matched_faq_id')
                ->where('answer', 'like', '%'.mb_substr(ChatbotFaq::fallbackMessage(), 0, 60).'%')
                ->latest('created_at')
                ->limit(10)
                ->get(['id', 'question', 'created_at']),
        ]);
    }

    public function store(SaveChatbotFaqRequest $request): RedirectResponse
    {
        ChatbotFaq::create($request->faq());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('FAQ added.')]);

        return to_route('admin.chatbot-faqs.index');
    }

    public function update(SaveChatbotFaqRequest $request, ChatbotFaq $chatbotFaq): RedirectResponse
    {
        $chatbotFaq->update($request->faq());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('FAQ updated.')]);

        return to_route('admin.chatbot-faqs.index');
    }

    public function destroy(ChatbotFaq $chatbotFaq): RedirectResponse
    {
        $chatbotFaq->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('FAQ deleted.')]);

        return to_route('admin.chatbot-faqs.index');
    }

    public function updateFallback(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'fallback_message' => ['nullable', 'string', 'max:1000'],
        ]);

        $message = trim((string) ($validated['fallback_message'] ?? ''));

        if ($message === '') {
            Setting::forget(ChatbotFaq::FALLBACK_SETTING);
        } else {
            Setting::put(ChatbotFaq::FALLBACK_SETTING, $message);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Fallback message saved.')]);

        return to_route('admin.chatbot-faqs.index');
    }
}
