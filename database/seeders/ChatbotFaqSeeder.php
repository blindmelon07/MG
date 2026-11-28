<?php

namespace Database\Seeders;

use App\Models\ChatbotFaq;
use Illuminate\Database\Seeder;

/**
 * Starter FAQs about using the kiosk itself. School-specific answers (office
 * hours, fees, requirements) are left for the school to add in the admin.
 */
class ChatbotFaqSeeder extends Seeder
{
    public function run(): void
    {
        $faqs = [
            [
                'category' => 'Using the kiosk',
                'question' => 'How do I find an office or a teacher?',
                'answer' => 'Tap **Directory** in the kiosk menu to see every office and its location. Tap **Show me the way** on an office to get directions on the campus map.',
                'keywords' => ['find an office', 'find a teacher', 'school directory'],
            ],
            [
                'category' => 'Using the kiosk',
                'question' => 'How do I check my grades?',
                'answer' => 'Tap **My Acads** in the kiosk menu and sign in with the student number and password given by the registrar. If you forgot your password, please visit the Registrar\'s Office.',
                'keywords' => ['check my grades', 'see my grades', 'report card'],
            ],
            [
                'category' => 'Using the kiosk',
                'question' => 'Where can I see school announcements and events?',
                'answer' => 'Tap **Announcements & Events** in the kiosk menu for the latest news, reminders and upcoming school activities.',
                'keywords' => ['school announcements', 'upcoming events'],
            ],
            [
                'category' => 'Using the kiosk',
                'question' => 'Where can I read the school rules and policies?',
                'answer' => 'Tap **School Manual** in the kiosk menu to browse the student handbook and school policies by section.',
                'keywords' => ['student handbook', 'school rules'],
            ],
        ];

        foreach ($faqs as $faq) {
            ChatbotFaq::firstOrCreate(['question' => $faq['question']], $faq + ['is_active' => true]);
        }
    }
}
