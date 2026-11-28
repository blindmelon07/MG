<?php

namespace App\Support\Sync;

use App\Models\ChatbotFaq;
use App\Models\ChatbotLog;
use App\Models\Student;
use App\Models\Subject;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * On the main server: applies what happened on a kiosk while it may have
 * been offline. Every event is safe to receive twice.
 */
class SyncPushHandler
{
    /**
     * @param  array{uuid: string, type: string, payload: array<string, mixed>, occurred_at: string}  $event
     * @return bool whether it was applied (false: skipped, e.g. outdated)
     */
    public function apply(array $event, string $kiosk): bool
    {
        $payload = $event['payload'];
        $at = Carbon::parse($event['occurred_at']);

        return match ($event['type']) {
            'student.password' => $this->password($payload, $at),
            'student.subjects' => $this->subjects($payload),
            'student.login' => $this->login($payload, $at),
            'chatbot.log' => $this->chatbotLog($payload),
            'chatbot.feedback' => $this->chatbotFeedback($payload),
            default => $this->unknown($event['type'], $kiosk),
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function password(array $payload, Carbon $at): bool
    {
        $student = Student::find((int) ($payload['student_id'] ?? 0));

        // A reset by the registrar after the kiosk change wins.
        if (! $student || ($student->updated_at && $student->updated_at->gt($at))) {
            return false;
        }

        // Already hashed on the kiosk: write it as-is, never hash it again.
        DB::table('students')->where('id', $student->id)->update([
            'password' => (string) $payload['password'],
            'must_change_password' => (bool) ($payload['must_change_password'] ?? false),
            'updated_at' => now(),
        ]);

        return true;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function subjects(array $payload): bool
    {
        $student = Student::find((int) ($payload['student_id'] ?? 0));

        if (! $student) {
            return false;
        }

        $subjectIds = Subject::whereIn('id', (array) ($payload['subject_ids'] ?? []))->pluck('id');

        DB::transaction(function () use ($student, $payload, $subjectIds): void {
            $student->subjects()
                ->wherePivot('school_year', $payload['school_year'])
                ->wherePivot('semester', $payload['semester'])
                ->detach();

            $student->subjects()->attach(
                $subjectIds->mapWithKeys(fn (int $id) => [
                    $id => ['school_year' => $payload['school_year'], 'semester' => $payload['semester']],
                ])->all(),
            );
        });

        return true;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function login(array $payload, Carbon $at): bool
    {
        // Doesn't touch updated_at, so kiosks don't re-download every
        // student after each sign-in.
        return DB::table('students')
            ->where('id', $payload['student_id'] ?? null)
            ->where(fn ($query) => $query->whereNull('last_login_at')->orWhere('last_login_at', '<', $at))
            ->update(['last_login_at' => $at]) > 0;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function chatbotLog(array $payload): bool
    {
        $faqId = $payload['matched_faq_id'] ?? null;

        ChatbotLog::firstOrCreate(['uuid' => $payload['uuid']], [
            'session_id' => (string) $payload['session_id'],
            'question' => (string) $payload['question'],
            'answer' => (string) $payload['answer'],
            'matched_faq_id' => $faqId && ChatbotFaq::whereKey($faqId)->exists() ? $faqId : null,
        ])->forceFill(['created_at' => Carbon::parse($payload['created_at'] ?? now())])->save();

        return true;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function chatbotFeedback(array $payload): bool
    {
        return ChatbotLog::where('uuid', $payload['uuid'] ?? null)
            ->update(['was_helpful' => (bool) ($payload['helpful'] ?? false)]) > 0;
    }

    private function unknown(string $type, string $kiosk): bool
    {
        Log::warning("Sync: kiosk {$kiosk} sent an unknown event type \"{$type}\".");

        return false;
    }
}
