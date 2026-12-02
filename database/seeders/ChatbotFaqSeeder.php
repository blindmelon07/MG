<?php

namespace Database\Seeders;

use App\Models\ChatbotFaq;
use Illuminate\Database\Seeder;

/**
 * Starter FAQs about using the kiosk itself, in English and Filipino.
 * School-specific answers (office hours, fees, requirements) are left for the
 * school to add in the admin.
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
                'answer_filipino' => 'I-tap ang **Directory** sa menu ng kiosk para makita ang bawat opisina at kung saan ito matatagpuan. I-tap ang **Show me the way** sa isang opisina para makita ang daan papunta roon sa mapa ng campus.',
                'keywords' => ['find an office', 'find a teacher', 'school directory'],
            ],
            [
                'category' => 'Using the kiosk',
                'question' => 'How do I check my grades?',
                'answer' => 'Tap **My Acads** in the kiosk menu and sign in with the student number and password given by the registrar. If you forgot your password, please visit the Registrar\'s Office.',
                'answer_filipino' => 'I-tap ang **My Acads** sa menu ng kiosk at mag-sign in gamit ang student number at password na ibinigay ng registrar. Kung nakalimutan mo ang iyong password, pumunta po sa Registrar\'s Office.',
                'keywords' => ['check my grades', 'see my grades', 'report card'],
            ],
            [
                'category' => 'Using the kiosk',
                'question' => 'Where can I see school announcements and events?',
                'answer' => 'Tap **Announcements & Events** in the kiosk menu for the latest news, reminders and upcoming school activities.',
                'answer_filipino' => 'I-tap ang **Announcements & Events** sa menu ng kiosk para sa mga pinakabagong balita, paalala, at mga paparating na aktibidad ng paaralan.',
                'keywords' => ['school announcements', 'upcoming events'],
            ],
            [
                'category' => 'Using the kiosk',
                'question' => 'Where can I read the school rules and policies?',
                'answer' => 'Tap **School Manual** in the kiosk menu to browse the student handbook and school policies by section.',
                'answer_filipino' => 'I-tap ang **School Manual** sa menu ng kiosk para mabasa ang student handbook at ang mga patakaran ng paaralan ayon sa seksyon.',
                'keywords' => ['student handbook', 'school rules'],
            ],
        ];

        foreach ($faqs as $faq) {
            $model = ChatbotFaq::firstOrCreate(['question' => $faq['question']], $faq + ['is_active' => true]);

            // FAQs seeded before Filipino answers existed get one, unless an
            // admin has written their own.
            if (blank($model->answer_filipino)) {
                $model->update(['answer_filipino' => $faq['answer_filipino']]);
            }
        }
    }
}
