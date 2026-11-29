<?php

namespace App\Support\Reports;

use App\Support\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet as Workbook;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The Reports & Analytics data as an Excel workbook, one sheet per module.
 */
class KioskReportWorkbook
{
    public static function download(KioskReport $report): StreamedResponse
    {
        return Spreadsheet::download(self::build($report), $report->filename('xlsx'));
    }

    public static function build(KioskReport $report): Workbook
    {
        $data = $report->toArray();
        $data['feedback'] = $report->feedback(1000);

        $workbook = new Workbook;
        $workbook->getProperties()->setTitle('Kiosk Reports & Analytics')->setCreator('ACI Smart Kiosk');

        self::summary($workbook->getActiveSheet(), $data);
        self::usage($workbook->createSheet(), $data['usage']);
        self::searches($workbook->createSheet(), $data['searches']);
        self::chatbot($workbook->createSheet(), $data['chatbot'], $data['faqs']);
        self::announcements($workbook->createSheet(), $data['announcements']);
        self::feedback($workbook->createSheet(), $data['feedback']);

        return $workbook;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function summary(Worksheet $sheet, array $data): void
    {
        $sheet->setTitle('Summary');
        $u = $data['usage'];
        $c = $data['chatbot'];
        $a = $data['announcements'];
        $f = $data['feedback'];

        $headings = ['Kiosk Reports & Analytics', 'Kiosk usage', 'Searches', 'Chatbot', 'Announcements', 'Visitor feedback'];

        self::write($sheet, [
            ['Kiosk Reports & Analytics'],
            ['Period', $data['range']['label']],
            ['Time zone', $data['range']['timezone']],
            [],
            ['Kiosk usage'],
            ['Visits (sessions)', $u['sessions']],
            ['Page views', $u['page_views']],
            ['Pages per visit', $u['pages_per_session']],
            ['Average visit length (seconds)', $u['average_seconds']],
            ['Busiest hour', $u['busiest_hour'] === null ? '—' : self::hour($u['busiest_hour'])],
            [],
            ['Searches'],
            ['Total searches', $data['searches']['total']],
            [],
            ['Chatbot'],
            ['Conversations', $c['conversations']],
            ['Inquiries', $c['inquiries']],
            ['Answered from FAQs', $c['answered_from_faq']],
            ['Marked helpful', $c['helpful']],
            ['Marked not helpful', $c['not_helpful']],
            ['Helpful rate (%)', $c['helpful_rate'] ?? '—'],
            [],
            ['Announcements'],
            ['Currently published', $a['published']],
            ['Archived', $a['archived']],
            ['Drafts', $a['draft']],
            ['Published in period', $a['published_in_range']],
            ['Archived in period', $a['archived_in_range']],
            [],
            ['Visitor feedback'],
            ['Responses', $f['total']],
            ['Average rating (1–5)', $f['average'] ?? '—'],
            ['Satisfied (4–5 stars, %)', $f['satisfaction'] ?? '—'],
        ], bold: $headings);

        $sheet->getStyle('A1')->getFont()->setSize(14);
    }

    /**
     * @param  array<string, mixed>  $usage
     */
    private static function usage(Worksheet $sheet, array $usage): void
    {
        $sheet->setTitle('Kiosk Usage');

        $rows = [['Date', 'Visits', 'Page views']];

        foreach ($usage['daily'] as $day) {
            $rows[] = [$day['date'], $day['sessions'], $day['page_views']];
        }

        $rows[] = [];
        $rows[] = ['Hour of day', 'Visits'];

        foreach ($usage['hourly'] as $hour) {
            $rows[] = [self::hour($hour['hour']), $hour['sessions']];
        }

        $rows = [...$rows, [], ['Kiosk page', 'Views'], ...self::pairs($usage['sections'])];
        $rows = [...$rows, [], ['Device', 'Visits'], ...self::pairs($usage['sources'])];

        if ($usage['kiosks'] !== []) {
            $rows = [...$rows, [], ['Kiosk PC', 'Visits'], ...self::pairs($usage['kiosks'])];
        }

        self::write($sheet, $rows, bold: ['Date', 'Hour of day', 'Kiosk page', 'Device', 'Kiosk PC']);
    }

    /**
     * @param  array<string, mixed>  $searches
     */
    private static function searches(Worksheet $sheet, array $searches): void
    {
        $sheet->setTitle('Popular Searches');

        self::write($sheet, [
            ['Category', 'Searches'], ...self::pairs($searches['by_category']), [],
            ['Building / facility', 'Searches'], ...self::pairs($searches['buildings']), [],
            ['Office', 'Searches'], ...self::pairs($searches['offices']), [],
            ['Personnel', 'Searches'], ...self::pairs($searches['personnel']), [],
            ['Typed search words', 'Times'], ...self::pairs($searches['terms']),
        ], bold: ['Category', 'Building / facility', 'Office', 'Personnel', 'Typed search words']);
    }

    /**
     * @param  array<string, mixed>  $chatbot
     * @param  array<string, mixed>  $faqs
     */
    private static function chatbot(Worksheet $sheet, array $chatbot, array $faqs): void
    {
        $sheet->setTitle('Chatbot & FAQs');

        $rows = [['Date', 'Inquiries']];

        foreach ($chatbot['daily'] as $day) {
            $rows[] = [$day['date'], $day['inquiries']];
        }

        self::write($sheet, [
            ...$rows, [],
            ['Most matched FAQ', 'Times'], ...self::pairs($faqs['top_faqs']), [],
            ['Most common question', 'Times'], ...self::pairs($faqs['top_questions']), [],
            ['Unanswered by FAQs', 'Times'], ...self::pairs($faqs['unmatched_questions']),
        ], bold: ['Date', 'Most matched FAQ', 'Most common question', 'Unanswered by FAQs']);
    }

    /**
     * @param  array<string, mixed>  $announcements
     */
    private static function announcements(Worksheet $sheet, array $announcements): void
    {
        $sheet->setTitle('Announcements');

        $rows = [['Title', 'Type', 'Status', 'Published', 'Archived']];

        foreach ($announcements['recent'] as $a) {
            $rows[] = [$a['title'], ucfirst($a['type']), ucfirst($a['status']), $a['published_at'] ?? '', $a['archived_at'] ?? ''];
        }

        self::write($sheet, $rows, bold: ['Title']);
    }

    /**
     * @param  array<string, mixed>  $feedback
     */
    private static function feedback(Worksheet $sheet, array $feedback): void
    {
        $sheet->setTitle('Feedback');

        $rows = [['Rating', 'Responses']];

        foreach ($feedback['distribution'] as $row) {
            $rows[] = [$row['rating'].' star'.($row['rating'] === 1 ? '' : 's'), $row['count']];
        }

        $rows[] = [];
        $rows[] = ['Topic', 'Responses', 'Average rating'];

        foreach ($feedback['topics'] as $row) {
            $rows[] = [$row['label'], $row['count'], $row['average']];
        }

        $rows[] = [];
        $rows[] = ['Date', 'Rating', 'Topic', 'Comment / suggestion', 'Device'];

        foreach ($feedback['recent'] as $row) {
            $rows[] = [$row['created_at'], $row['rating'], $row['topic'] ?? '', $row['comment'], $row['kiosk'] ?? $row['source']];
        }

        self::write($sheet, $rows, bold: ['Rating', 'Topic', 'Date']);
    }

    /**
     * Strings are always written as text, so a visitor's comment such as
     * "=HYPERLINK(...)" can never become a formula.
     *
     * @param  list<list<string|int|float|null>>  $rows
     * @param  list<string>  $bold  first-cell values of header rows
     */
    private static function write(Worksheet $sheet, array $rows, array $bold = []): void
    {
        $widest = 1;

        foreach ($rows as $r => $row) {
            $widest = max($widest, count($row));

            foreach ($row as $c => $value) {
                $cell = Spreadsheet::column($c + 1).($r + 1);

                if (is_int($value) || is_float($value)) {
                    $sheet->setCellValue($cell, $value);
                } else {
                    $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);
                }
            }

            if (isset($row[0]) && in_array($row[0], $bold, true)) {
                $sheet->getStyle('A'.($r + 1).':'.Spreadsheet::column(max(1, count($row))).($r + 1))->getFont()->setBold(true);
            }
        }

        for ($c = 2; $c <= $widest; $c++) {
            $sheet->getColumnDimension(Spreadsheet::column($c))->setAutoSize(true);
        }

        $sheet->getColumnDimension('A')->setWidth(60);
        $sheet->getStyle('A:A')->getAlignment()->setWrapText(true);
    }

    /**
     * @param  list<array{label: string, count: int}>  $items
     * @return list<list<string|int>>
     */
    private static function pairs(array $items): array
    {
        return $items === []
            ? [['No data for this period', '']]
            : array_map(fn (array $item) => [$item['label'], $item['count']], $items);
    }

    private static function hour(int $hour): string
    {
        return sprintf('%d %s', $hour % 12 === 0 ? 12 : $hour % 12, $hour < 12 ? 'AM' : 'PM');
    }
}
