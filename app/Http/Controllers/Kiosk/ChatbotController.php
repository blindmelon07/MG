<?php

namespace App\Http\Controllers\Kiosk;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreChatbotFeedbackRequest;
use App\Http\Requests\StoreChatbotMessageRequest;
use App\Models\ChatbotLog;
use App\Services\ChatbotService;
use App\Support\Sync\KioskSync;
use Illuminate\Http\JsonResponse;

class ChatbotController extends Controller
{
    public function __construct(private readonly ChatbotService $chatbot) {}

    public function ask(StoreChatbotMessageRequest $request): JsonResponse
    {
        $reply = $this->chatbot->ask(
            $request->string('message')->toString(),
            $request->array('history'),
        );

        $log = ChatbotLog::create([
            'session_id' => $request->string('session_id')->toString(),
            'question' => $request->string('message')->toString(),
            'matched_faq_id' => $reply->faqId,
            'answer' => $reply->answer,
        ]);

        KioskSync::record('chatbot.log', [
            'uuid' => $log->uuid,
            'session_id' => $log->session_id,
            'question' => $log->question,
            'matched_faq_id' => $log->matched_faq_id,
            'answer' => $log->answer,
            'created_at' => $log->created_at?->toIso8601String(),
        ]);

        return response()->json([
            'answer' => $reply->answer,
            'log_id' => $log->id,
        ]);
    }

    public function feedback(StoreChatbotFeedbackRequest $request, ChatbotLog $chatbotLog): JsonResponse
    {
        $chatbotLog->update(['was_helpful' => $request->boolean('helpful')]);
        KioskSync::record('chatbot.feedback', ['uuid' => $chatbotLog->uuid, 'helpful' => $chatbotLog->was_helpful]);

        return response()->json(['status' => 'ok']);
    }
}
