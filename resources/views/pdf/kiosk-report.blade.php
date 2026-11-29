<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Kiosk Reports &amp; Analytics</title>
    <style>
        @page { margin: 36pt 36pt 44pt; }
        body { font-family: DejaVu Sans, sans-serif; color: #1a1a1a; font-size: 8.5pt; line-height: 1.35; }

        .header { width: 100%; border-collapse: collapse; border-bottom: 1.5pt solid #7a1f1f; margin-bottom: 10pt; }
        .header td { vertical-align: middle; padding-bottom: 6pt; }
        .logo { width: 40pt; height: 40pt; }
        .school { font-size: 13pt; font-weight: bold; text-transform: uppercase; letter-spacing: .5pt; color: #7a1f1f; }
        .address { font-size: 7.5pt; color: #555; }
        .title { text-align: right; }
        .title .main { font-size: 12pt; font-weight: bold; }
        .title .period { font-size: 8pt; color: #555; }

        h2 { font-size: 10.5pt; color: #7a1f1f; margin: 14pt 0 5pt; padding-bottom: 2pt; border-bottom: .5pt solid #d9c4c4; }
        h3 { font-size: 8.5pt; margin: 8pt 0 3pt; color: #333; }
        .note { color: #666; font-size: 7.5pt; margin: 0 0 4pt; }

        .kpis { width: 100%; border-collapse: separate; border-spacing: 4pt 0; margin: 0 -4pt; }
        .kpis td { width: 25%; border: .5pt solid #ddd; padding: 5pt 7pt; vertical-align: top; }
        .kpi-label { font-size: 7pt; color: #666; text-transform: uppercase; letter-spacing: .3pt; }
        .kpi-value { font-size: 14pt; font-weight: bold; color: #111; }

        table.data { width: 100%; border-collapse: collapse; margin-bottom: 4pt; }
        table.data th { text-align: left; font-size: 7.5pt; color: #555; border-bottom: .75pt solid #999; padding: 3pt 4pt; }
        table.data td { border-bottom: .25pt solid #e2e2e2; padding: 2.5pt 4pt; vertical-align: top; }
        table.data .num { text-align: right; width: 48pt; white-space: nowrap; }
        .bar-cell { width: 120pt; }
        .bar { height: 6pt; background: #a84343; }
        .empty { color: #888; font-style: italic; padding: 4pt; }

        .cols { width: 100%; border-collapse: collapse; }
        .cols > tbody > tr > td { width: 50%; vertical-align: top; padding: 0; }
        .cols > tbody > tr > td:first-child { padding-right: 8pt; }
        .cols > tbody > tr > td:last-child { padding-left: 8pt; }

        .page-break { page-break-before: always; }
        .footer { position: fixed; bottom: -30pt; left: 0; right: 0; font-size: 7pt; color: #777; border-top: .5pt solid #ccc; padding-top: 3pt; }
    </style>
</head>
<body>
@php
    $u = $report['usage'];
    $s = $report['searches'];
    $c = $report['chatbot'];
    $faqs = $report['faqs'];
    $a = $report['announcements'];
    $f = $report['feedback'];
    $hour = fn (int $h) => ($h % 12 === 0 ? 12 : $h % 12).' '.($h < 12 ? 'AM' : 'PM');
    $duration = fn (int $seconds) => $seconds >= 60 ? intdiv($seconds, 60).'m '.($seconds % 60).'s' : $seconds.'s';
@endphp

<div class="footer">
    {{ $school['name'] }} · Smart Information Kiosk · Generated {{ $generatedAt }} by {{ $generatedBy }}
</div>

<table class="header">
    <tr>
        @if ($logo)
            <td style="width: 48pt;"><img class="logo" src="{{ $logo }}" alt=""></td>
        @endif
        <td>
            <div class="school">{{ $school['name'] }}</div>
            <div class="address">{{ $school['address'] }}</div>
        </td>
        <td class="title">
            <div class="main">Reports &amp; Analytics</div>
            <div class="period">{{ $report['range']['label'] }} ({{ $report['range']['days'] }} {{ \Illuminate\Support\Str::plural('day', $report['range']['days']) }})</div>
        </td>
    </tr>
</table>

@php
    /** Ranked rows with a proportional bar. */
    $ranked = function (array $rows, string $label, string $countLabel = 'Count') {
        if ($rows === []) {
            return '<div class="empty">No data for this period.</div>';
        }

        $max = max(array_column($rows, 'count')) ?: 1;
        $html = '<table class="data"><tr><th>'.e($label).'</th><th class="bar-cell"></th><th class="num">'.e($countLabel).'</th></tr>';

        foreach ($rows as $row) {
            $width = max(1, (int) round($row['count'] / $max * 100));
            $html .= '<tr><td>'.e($row['label']).'</td><td class="bar-cell"><div class="bar" style="width: '.$width.'%;"></div></td><td class="num">'.number_format($row['count']).'</td></tr>';
        }

        return $html.'</table>';
    };
@endphp

<h2>Summary</h2>
<table class="kpis">
    <tr>
        <td><div class="kpi-label">Kiosk visits</div><div class="kpi-value">{{ number_format($u['sessions']) }}</div></td>
        <td><div class="kpi-label">Searches</div><div class="kpi-value">{{ number_format($s['total']) }}</div></td>
        <td><div class="kpi-label">Chatbot inquiries</div><div class="kpi-value">{{ number_format($c['inquiries']) }}</div></td>
        <td><div class="kpi-label">Avg. feedback rating</div><div class="kpi-value">{{ $f['average'] !== null ? number_format($f['average'], 1).' / 5' : '—' }}</div></td>
    </tr>
</table>

<h2>1. Kiosk Usage Monitoring</h2>
<table class="data">
    <tr><th>Measure</th><th class="num">Value</th></tr>
    <tr><td>Visits (a visit ends after the kiosk sits idle)</td><td class="num">{{ number_format($u['sessions']) }}</td></tr>
    <tr><td>Page views</td><td class="num">{{ number_format($u['page_views']) }}</td></tr>
    <tr><td>Pages per visit</td><td class="num">{{ $u['pages_per_session'] }}</td></tr>
    <tr><td>Average visit length</td><td class="num">{{ $duration($u['average_seconds']) }}</td></tr>
    <tr><td>Average visits per day</td><td class="num">{{ number_format($u['sessions'] / max(1, $report['range']['days']), 1) }}</td></tr>
    <tr><td>Busiest hour</td><td class="num">{{ $u['busiest_hour'] !== null ? $hour($u['busiest_hour']) : '—' }}</td></tr>
</table>

<table class="cols"><tr>
    <td>
        <h3>Most used kiosk pages</h3>
        {!! $ranked($u['sections'], 'Page', 'Views') !!}
    </td>
    <td>
        <h3>Visits by device</h3>
        {!! $ranked($u['sources'], 'Device', 'Visits') !!}
        @if ($u['kiosks'] !== [])
            <h3>Visits by kiosk PC</h3>
            {!! $ranked($u['kiosks'], 'Kiosk', 'Visits') !!}
        @endif
    </td>
</tr></table>

<h3>Visits by hour of day</h3>
{!! $ranked(array_values(array_map(fn ($h) => ['label' => $hour($h['hour']), 'count' => $h['sessions']], array_filter($u['hourly'], fn ($h) => $h['sessions'] > 0))), 'Hour', 'Visits') !!}

<div class="page-break"></div>
<h2>2. Popular Search Tracking</h2>
<p class="note">Counts the buildings, offices and people visitors picked on the kiosk, and the words typed into its search boxes.</p>
{!! $ranked($s['by_category'], 'Searched for', 'Searches') !!}
<table class="cols"><tr>
    <td>
        <h3>Top buildings &amp; facilities</h3>
        {!! $ranked($s['buildings'], 'Building / facility', 'Searches') !!}
        <h3>Top personnel</h3>
        {!! $ranked($s['personnel'], 'Name', 'Searches') !!}
    </td>
    <td>
        <h3>Top offices</h3>
        {!! $ranked($s['offices'], 'Office', 'Searches') !!}
        <h3>Most typed search words</h3>
        {!! $ranked($s['terms'], 'Words', 'Times') !!}
    </td>
</tr></table>

<h2>3. Chatbot Interaction Reports</h2>
<table class="data">
    <tr><th>Measure</th><th class="num">Value</th></tr>
    <tr><td>Conversations</td><td class="num">{{ number_format($c['conversations']) }}</td></tr>
    <tr><td>Inquiries (questions asked)</td><td class="num">{{ number_format($c['inquiries']) }}</td></tr>
    <tr><td>Answered from the FAQ list</td><td class="num">{{ number_format($c['answered_from_faq']) }} ({{ $c['faq_match_rate'] }}%)</td></tr>
    <tr><td>Marked helpful / not helpful</td><td class="num">{{ number_format($c['helpful']) }} / {{ number_format($c['not_helpful']) }}</td></tr>
    <tr><td>Helpful rate (of rated answers)</td><td class="num">{{ $c['helpful_rate'] !== null ? $c['helpful_rate'].'%' : '—' }}</td></tr>
</table>

<h2>4. Frequently Asked Questions Analytics</h2>
<h3>FAQs answered most often</h3>
{!! $ranked($faqs['top_faqs'], 'FAQ', 'Times') !!}
<h3>Most common questions asked</h3>
{!! $ranked($faqs['top_questions'], 'Question', 'Times') !!}
<h3>Questions no FAQ answered (consider adding these)</h3>
{!! $ranked($faqs['unmatched_questions'], 'Question', 'Times') !!}

<div class="page-break"></div>
<h2>5. Announcement Monitoring</h2>
<table class="kpis">
    <tr>
        <td><div class="kpi-label">Published now</div><div class="kpi-value">{{ number_format($a['published']) }}</div></td>
        <td><div class="kpi-label">Archived</div><div class="kpi-value">{{ number_format($a['archived']) }}</div></td>
        <td><div class="kpi-label">Published in period</div><div class="kpi-value">{{ number_format($a['published_in_range']) }}</div></td>
        <td><div class="kpi-label">Archived in period</div><div class="kpi-value">{{ number_format($a['archived_in_range']) }}</div></td>
    </tr>
</table>
<h3>Announcements published, archived or created in this period</h3>
@if ($a['recent'] === [])
    <div class="empty">No announcement activity in this period.</div>
@else
    <table class="data">
        <tr><th>Title</th><th>Type</th><th>Status</th><th>Published</th><th>Archived</th></tr>
        @foreach ($a['recent'] as $row)
            <tr>
                <td>{{ $row['title'] }}</td>
                <td>{{ ucfirst($row['type']) }}</td>
                <td>{{ ucfirst($row['status']) }}</td>
                <td style="white-space: nowrap;">{{ $row['published_at'] ?? '—' }}</td>
                <td style="white-space: nowrap;">{{ $row['archived_at'] ?? '—' }}</td>
            </tr>
        @endforeach
    </table>
@endif

<h2>6. User Feedback Reports</h2>
<table class="kpis">
    <tr>
        <td><div class="kpi-label">Responses</div><div class="kpi-value">{{ number_format($f['total']) }}</div></td>
        <td><div class="kpi-label">Average rating</div><div class="kpi-value">{{ $f['average'] !== null ? number_format($f['average'], 1).' / 5' : '—' }}</div></td>
        <td><div class="kpi-label">Satisfied (4–5 stars)</div><div class="kpi-value">{{ $f['satisfaction'] !== null ? $f['satisfaction'].'%' : '—' }}</div></td>
        <td><div class="kpi-label">With suggestions</div><div class="kpi-value">{{ number_format($f['with_comments']) }}</div></td>
    </tr>
</table>
<table class="cols"><tr>
    <td>
        <h3>Ratings</h3>
        {!! $f['total'] > 0 ? $ranked(array_map(fn ($r) => ['label' => str_repeat('★', $r['rating']).str_repeat('☆', 5 - $r['rating']), 'count' => $r['count']], $f['distribution']), 'Rating', 'Responses') : '<div class="empty">No feedback in this period.</div>' !!}
    </td>
    <td>
        <h3>By topic</h3>
        @if ($f['topics'] === [])
            <div class="empty">No feedback in this period.</div>
        @else
            <table class="data">
                <tr><th>Topic</th><th class="num">Responses</th><th class="num">Avg.</th></tr>
                @foreach ($f['topics'] as $row)
                    <tr><td>{{ $row['label'] }}</td><td class="num">{{ number_format($row['count']) }}</td><td class="num">{{ number_format($row['average'], 1) }}</td></tr>
                @endforeach
            </table>
        @endif
    </td>
</tr></table>

<h3>Suggestions and comments</h3>
@if ($f['recent'] === [])
    <div class="empty">No written feedback in this period.</div>
@else
    <table class="data">
        <tr><th style="width: 70pt;">Date</th><th style="width: 40pt;">Rating</th><th style="width: 90pt;">Topic</th><th>Comment</th></tr>
        @foreach ($f['recent'] as $row)
            <tr>
                <td style="white-space: nowrap;">{{ $row['created_at'] }}</td>
                <td>{{ $row['rating'] }} / 5</td>
                <td>{{ $row['topic'] ?? '—' }}</td>
                <td>{{ $row['comment'] }}</td>
            </tr>
        @endforeach
    </table>
@endif

</body>
</html>
