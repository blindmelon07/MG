import { Head, Link, router } from '@inertiajs/react';
import {
    Bot,
    CalendarRange,
    Clock,
    FileSpreadsheet,
    FileText,
    Megaphone,
    MessageSquareHeart,
    MonitorSmartphone,
    MousePointerClick,
    Search,
    Star,
} from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { ColumnChart, RankedBars, StatTile } from '@/components/report-charts';
import type { RankedItem } from '@/components/report-charts';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import { index as announcementsIndex } from '@/routes/admin/announcements';
import { index as chatbotFaqsIndex } from '@/routes/admin/chatbot-faqs';
import { exportMethod, index as reportsIndex } from '@/routes/admin/reports';

type Report = {
    range: {
        from: string;
        to: string;
        days: number;
        label: string;
        timezone: string;
    };
    usage: {
        sessions: number;
        page_views: number;
        pages_per_session: number;
        average_seconds: number;
        busiest_hour: number | null;
        daily: { date: string; sessions: number; page_views: number }[];
        hourly: { hour: number; sessions: number }[];
        sections: RankedItem[];
        sources: RankedItem[];
        kiosks: RankedItem[];
    };
    searches: {
        total: number;
        buildings: RankedItem[];
        offices: RankedItem[];
        personnel: RankedItem[];
        terms: RankedItem[];
        by_category: RankedItem[];
    };
    chatbot: {
        inquiries: number;
        conversations: number;
        answered_from_faq: number;
        faq_match_rate: number;
        helpful: number;
        not_helpful: number;
        unrated: number;
        helpful_rate: number | null;
        daily: { date: string; inquiries: number }[];
    };
    faqs: {
        top_faqs: RankedItem[];
        top_questions: RankedItem[];
        unmatched_questions: RankedItem[];
    };
    announcements: {
        published: number;
        archived: number;
        draft: number;
        published_in_range: number;
        archived_in_range: number;
        events_in_range: number;
        recent: {
            id: number;
            title: string;
            type: 'announcement' | 'event';
            status: 'draft' | 'published' | 'archived';
            published_at: string | null;
            archived_at: string | null;
        }[];
    };
    feedback: {
        total: number;
        average: number | null;
        satisfaction: number | null;
        with_comments: number;
        distribution: { rating: number; count: number }[];
        topics: { label: string; count: number; average: number }[];
        recent: {
            id: number;
            rating: number;
            topic: string | null;
            comment: string;
            source: string;
            kiosk: string | null;
            created_at: string;
        }[];
    };
};

const SECTIONS = [
    { id: 'usage', label: 'Kiosk usage' },
    { id: 'searches', label: 'Popular searches' },
    { id: 'chatbot', label: 'Chatbot' },
    { id: 'faqs', label: 'FAQ analytics' },
    { id: 'announcements', label: 'Announcements' },
    { id: 'feedback', label: 'Feedback' },
];

function hourLabel(hour: number) {
    return `${hour % 12 === 0 ? 12 : hour % 12} ${hour < 12 ? 'AM' : 'PM'}`;
}

function shortDate(date: string, withYear = false) {
    return new Date(`${date}T00:00:00`).toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
        ...(withYear ? { year: 'numeric' } : {}),
    });
}

function duration(seconds: number) {
    if (seconds < 60) {
        return `${seconds}s`;
    }

    return `${Math.floor(seconds / 60)}m ${seconds % 60}s`;
}

function Section({
    id,
    title,
    description,
    children,
}: {
    id: string;
    title: string;
    description: string;
    children: React.ReactNode;
}) {
    return (
        <section id={id} className="flex scroll-mt-20 flex-col gap-4">
            <div>
                <h2 className="text-lg font-semibold">{title}</h2>
                <p className="text-sm text-muted-foreground">{description}</p>
            </div>
            {children}
        </section>
    );
}

function Panel({
    title,
    description,
    children,
    className,
}: {
    title: string;
    description?: string;
    children: React.ReactNode;
    className?: string;
}) {
    return (
        <Card className={cn('gap-4', className)}>
            <CardHeader>
                <CardTitle className="text-base">{title}</CardTitle>
                {description && (
                    <CardDescription>{description}</CardDescription>
                )}
            </CardHeader>
            <CardContent>{children}</CardContent>
        </Card>
    );
}

function Stars({ rating }: { rating: number }) {
    return (
        <span
            className="inline-flex"
            aria-label={`${rating} out of 5 stars`}
            role="img"
        >
            {[1, 2, 3, 4, 5].map((n) => (
                <Star
                    key={n}
                    className={cn(
                        'size-3.5',
                        n <= rating
                            ? 'fill-amber-400 text-amber-400'
                            : 'text-muted-foreground/30',
                    )}
                />
            ))}
        </span>
    );
}

export default function ReportsIndex({
    report,
    presets,
    selectedDays,
}: {
    report: Report;
    presets: number[];
    selectedDays: number | null;
}) {
    const { range, usage, searches, chatbot, faqs, announcements, feedback } =
        report;
    const [from, setFrom] = useState(range.from);
    const [to, setTo] = useState(range.to);

    // The same range goes to the downloads.
    const rangeQuery =
        selectedDays !== null
            ? { days: selectedDays }
            : { from: range.from, to: range.to };

    const dayLabels = range.days > 31;

    return (
        <>
            <Head title="Reports & Analytics" />

            <div className="flex flex-1 flex-col gap-8 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Reports & Analytics"
                        description={`How the kiosk is used, what visitors look for, and what they think. ${range.label}.`}
                    />

                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" asChild>
                            <a
                                href={
                                    exportMethod('pdf', { query: rangeQuery })
                                        .url
                                }
                            >
                                <FileText /> Download PDF
                            </a>
                        </Button>
                        <Button variant="outline" asChild>
                            <a
                                href={
                                    exportMethod('xlsx', { query: rangeQuery })
                                        .url
                                }
                            >
                                <FileSpreadsheet /> Download Excel
                            </a>
                        </Button>
                    </div>
                </div>

                {/* Date range: one row of controls above everything else. */}
                <div className="flex flex-wrap items-end gap-3 rounded-xl border border-sidebar-border/70 p-3 dark:border-sidebar-border">
                    <div className="flex flex-wrap gap-1.5">
                        {presets.map((days) => (
                            <Button
                                key={days}
                                size="sm"
                                variant={
                                    selectedDays === days
                                        ? 'default'
                                        : 'outline'
                                }
                                asChild
                            >
                                <Link
                                    href={reportsIndex({ query: { days } })}
                                    preserveScroll
                                >
                                    {days === 365
                                        ? 'Last 12 months'
                                        : `Last ${days} days`}
                                </Link>
                            </Button>
                        ))}
                    </div>

                    <form
                        className="flex flex-wrap items-end gap-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.get(
                                reportsIndex().url,
                                { from, to },
                                { preserveScroll: true },
                            );
                        }}
                    >
                        <label className="flex flex-col gap-1 text-xs text-muted-foreground">
                            From
                            <Input
                                type="date"
                                value={from}
                                max={to}
                                onChange={(e) => setFrom(e.target.value)}
                                className="h-8 w-40"
                                required
                            />
                        </label>
                        <label className="flex flex-col gap-1 text-xs text-muted-foreground">
                            To
                            <Input
                                type="date"
                                value={to}
                                min={from}
                                onChange={(e) => setTo(e.target.value)}
                                className="h-8 w-40"
                                required
                            />
                        </label>
                        <Button
                            type="submit"
                            size="sm"
                            variant={
                                selectedDays === null ? 'default' : 'secondary'
                            }
                        >
                            <CalendarRange /> Apply
                        </Button>
                    </form>
                </div>

                {/* Usage Statistics Dashboard: the headline numbers. */}
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <StatTile
                        label="Kiosk visits"
                        value={usage.sessions}
                        hint={`${(usage.sessions / Math.max(1, range.days)).toFixed(1)} per day on average`}
                        icon={MonitorSmartphone}
                    />
                    <StatTile
                        label="Searches"
                        value={searches.total}
                        hint="Places, offices and people looked up"
                        icon={Search}
                    />
                    <StatTile
                        label="Chatbot inquiries"
                        value={chatbot.inquiries}
                        hint={`${chatbot.conversations.toLocaleString()} conversations`}
                        icon={Bot}
                    />
                    <StatTile
                        label="Feedback rating"
                        value={
                            feedback.average !== null
                                ? `${feedback.average.toFixed(1)} / 5`
                                : '—'
                        }
                        hint={`${feedback.total.toLocaleString()} responses`}
                        icon={MessageSquareHeart}
                    />
                </div>

                <nav
                    aria-label="Report sections"
                    className="sticky top-0 z-10 -mx-4 flex gap-1 overflow-x-auto border-b border-sidebar-border/70 bg-background/95 px-4 py-2 backdrop-blur dark:border-sidebar-border"
                >
                    {SECTIONS.map((s) => (
                        <a
                            key={s.id}
                            href={`#${s.id}`}
                            className="shrink-0 rounded-full px-3 py-1 text-sm text-muted-foreground transition-colors hover:bg-accent hover:text-foreground"
                        >
                            {s.label}
                        </a>
                    ))}
                </nav>

                <Section
                    id="usage"
                    title="Kiosk Usage Monitoring"
                    description="How often the kiosk is used. A visit starts at the first touch and ends once the screen sits idle."
                >
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <StatTile
                            label="Page views"
                            value={usage.page_views}
                            icon={MousePointerClick}
                        />
                        <StatTile
                            label="Pages per visit"
                            value={usage.pages_per_session}
                        />
                        <StatTile
                            label="Average visit length"
                            value={duration(usage.average_seconds)}
                            icon={Clock}
                        />
                        <StatTile
                            label="Busiest hour"
                            value={
                                usage.busiest_hour !== null
                                    ? hourLabel(usage.busiest_hour)
                                    : '—'
                            }
                        />
                    </div>

                    <Panel
                        title="Visits per day"
                        description="Number of kiosk visits each day in the selected period."
                    >
                        <ColumnChart
                            valueLabel="visits"
                            data={usage.daily.map((d) => ({
                                key: d.date,
                                label: shortDate(d.date, dayLabels),
                                value: d.sessions,
                                detail: `${d.page_views.toLocaleString()} page views`,
                            }))}
                        />
                    </Panel>

                    <div className="grid gap-4 lg:grid-cols-3">
                        <Panel
                            title="Visits by hour of day"
                            description="When visitors use the kiosk."
                            className="lg:col-span-2"
                        >
                            <ColumnChart
                                valueLabel="visits"
                                labelEvery={3}
                                height={150}
                                data={usage.hourly.map((h) => ({
                                    key: String(h.hour),
                                    label: hourLabel(h.hour),
                                    value: h.sessions,
                                }))}
                            />
                        </Panel>
                        <Panel title="Most used pages">
                            <RankedBars items={usage.sections} unit="views" />
                        </Panel>
                    </div>

                    <div className="grid gap-4 lg:grid-cols-2">
                        <Panel title="Visits by device">
                            <RankedBars items={usage.sources} unit="visits" />
                        </Panel>
                        <Panel
                            title="Visits by kiosk PC"
                            description="Kiosk PCs report their visits the next time they sync with the main server."
                        >
                            <RankedBars
                                items={usage.kiosks}
                                unit="visits"
                                empty="No kiosk PC visits recorded in this period."
                            />
                        </Panel>
                    </div>
                </Section>

                <Section
                    id="searches"
                    title="Popular Search Tracking"
                    description="The buildings, offices, facilities and people visitors looked up on the kiosk."
                >
                    <Panel title="What visitors search for">
                        <RankedBars
                            items={searches.by_category.filter(
                                (c) => c.count > 0,
                            )}
                            unit="searches"
                        />
                    </Panel>
                    <div className="grid gap-4 lg:grid-cols-2">
                        <Panel title="Top buildings & facilities">
                            <RankedBars
                                items={searches.buildings}
                                unit="searches"
                            />
                        </Panel>
                        <Panel title="Top offices">
                            <RankedBars
                                items={searches.offices}
                                unit="searches"
                            />
                        </Panel>
                        <Panel title="Top personnel">
                            <RankedBars
                                items={searches.personnel}
                                unit="searches"
                            />
                        </Panel>
                        <Panel
                            title="Most typed search words"
                            description="What visitors typed before picking a result, plus manual and announcement searches."
                        >
                            <RankedBars items={searches.terms} unit="times" />
                        </Panel>
                    </div>
                </Section>

                <Section
                    id="chatbot"
                    title="Chatbot Interaction Reports"
                    description="Conversations and questions handled by the kiosk assistant."
                >
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <StatTile
                            label="Conversations"
                            value={chatbot.conversations}
                        />
                        <StatTile label="Inquiries" value={chatbot.inquiries} />
                        <StatTile
                            label="Answered from FAQs"
                            value={chatbot.answered_from_faq}
                            hint={`${chatbot.faq_match_rate}% of inquiries`}
                        />
                        <StatTile
                            label="Helpful rate"
                            value={
                                chatbot.helpful_rate !== null
                                    ? `${chatbot.helpful_rate}%`
                                    : '—'
                            }
                            hint={`${chatbot.helpful} helpful · ${chatbot.not_helpful} not helpful · ${chatbot.unrated} unrated`}
                        />
                    </div>
                    <Panel title="Inquiries per day">
                        <ColumnChart
                            valueLabel="inquiries"
                            data={chatbot.daily.map((d) => ({
                                key: d.date,
                                label: shortDate(d.date, dayLabels),
                                value: d.inquiries,
                            }))}
                        />
                    </Panel>
                </Section>

                <Section
                    id="faqs"
                    title="Frequently Asked Questions Analytics"
                    description="The most common questions visitors ask the chatbot."
                >
                    <div className="grid gap-4 lg:grid-cols-2">
                        <Panel
                            title="FAQs answered most often"
                            description="Which saved FAQ answers the chatbot gave."
                        >
                            <RankedBars items={faqs.top_faqs} unit="times" />
                        </Panel>
                        <Panel
                            title="Most common questions"
                            description="Exact questions typed, grouped together."
                        >
                            <RankedBars
                                items={faqs.top_questions}
                                unit="times"
                            />
                        </Panel>
                    </div>
                    <Panel
                        title="Questions no FAQ answered"
                        description="Good candidates for new FAQs."
                    >
                        <RankedBars
                            items={faqs.unmatched_questions}
                            unit="times"
                            empty="Every question in this period matched an FAQ."
                        />
                        <Button
                            variant="outline"
                            size="sm"
                            className="mt-4"
                            asChild
                        >
                            <Link href={chatbotFaqsIndex()}>
                                Manage chatbot FAQs
                            </Link>
                        </Button>
                    </Panel>
                </Section>

                <Section
                    id="announcements"
                    title="Announcement Monitoring"
                    description="Published and archived announcements and events."
                >
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <StatTile
                            label="Published now"
                            value={announcements.published}
                            icon={Megaphone}
                            hint={`${announcements.draft} drafts`}
                        />
                        <StatTile
                            label="Archived (all time)"
                            value={announcements.archived}
                        />
                        <StatTile
                            label="Published in period"
                            value={announcements.published_in_range}
                            hint={`${announcements.events_in_range} of them events`}
                        />
                        <StatTile
                            label="Archived in period"
                            value={announcements.archived_in_range}
                        />
                    </div>
                    <Panel
                        title="Activity in this period"
                        description="Announcements published, archived or created in the selected period."
                    >
                        {announcements.recent.length === 0 ? (
                            <p className="py-4 text-sm text-muted-foreground">
                                No announcement activity in this period.
                            </p>
                        ) : (
                            <div className="-mx-6 overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead className="border-b text-left text-muted-foreground">
                                        <tr>
                                            <th className="px-6 py-2 font-medium">
                                                Title
                                            </th>
                                            <th className="px-3 py-2 font-medium">
                                                Type
                                            </th>
                                            <th className="px-3 py-2 font-medium">
                                                Status
                                            </th>
                                            <th className="px-3 py-2 font-medium">
                                                Published
                                            </th>
                                            <th className="px-6 py-2 font-medium">
                                                Archived
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {announcements.recent.map((a) => (
                                            <tr
                                                key={a.id}
                                                className="border-b last:border-0"
                                            >
                                                <td className="px-6 py-2 font-medium">
                                                    {a.title}
                                                </td>
                                                <td className="px-3 py-2 capitalize">
                                                    {a.type}
                                                </td>
                                                <td className="px-3 py-2">
                                                    <Badge
                                                        variant={
                                                            a.status ===
                                                            'published'
                                                                ? 'default'
                                                                : a.status ===
                                                                    'archived'
                                                                  ? 'outline'
                                                                  : 'secondary'
                                                        }
                                                        className="capitalize"
                                                    >
                                                        {a.status}
                                                    </Badge>
                                                </td>
                                                <td className="px-3 py-2 whitespace-nowrap text-muted-foreground">
                                                    {a.published_at ?? '—'}
                                                </td>
                                                <td className="px-6 py-2 whitespace-nowrap text-muted-foreground">
                                                    {a.archived_at ?? '—'}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                        <Button
                            variant="outline"
                            size="sm"
                            className="mt-4"
                            asChild
                        >
                            <Link href={announcementsIndex()}>
                                Manage announcements
                            </Link>
                        </Button>
                    </Panel>
                </Section>

                <Section
                    id="feedback"
                    title="User Feedback Reports"
                    description="Ratings and suggestions visitors left using the kiosk's Feedback button."
                >
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <StatTile label="Responses" value={feedback.total} />
                        <StatTile
                            label="Average rating"
                            value={
                                feedback.average !== null
                                    ? `${feedback.average.toFixed(1)} / 5`
                                    : '—'
                            }
                            icon={Star}
                        />
                        <StatTile
                            label="Satisfied"
                            value={
                                feedback.satisfaction !== null
                                    ? `${feedback.satisfaction}%`
                                    : '—'
                            }
                            hint="Rated 4 or 5 stars"
                        />
                        <StatTile
                            label="With suggestions"
                            value={feedback.with_comments}
                        />
                    </div>

                    <div className="grid gap-4 lg:grid-cols-2">
                        <Panel title="Ratings">
                            {feedback.total === 0 ? (
                                <p className="py-4 text-sm text-muted-foreground">
                                    No feedback in this period yet.
                                </p>
                            ) : (
                                <RankedBars
                                    unit="responses"
                                    items={feedback.distribution.map((d) => ({
                                        label: `${d.rating} star${d.rating === 1 ? '' : 's'}`,
                                        count: d.count,
                                    }))}
                                />
                            )}
                        </Panel>
                        <Panel title="By topic">
                            {feedback.topics.length === 0 ? (
                                <p className="py-4 text-sm text-muted-foreground">
                                    No feedback in this period yet.
                                </p>
                            ) : (
                                <table className="w-full text-sm">
                                    <thead className="text-left text-muted-foreground">
                                        <tr>
                                            <th className="py-1.5 font-medium">
                                                Topic
                                            </th>
                                            <th className="py-1.5 text-right font-medium">
                                                Responses
                                            </th>
                                            <th className="py-1.5 text-right font-medium">
                                                Avg. rating
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {feedback.topics.map((t) => (
                                            <tr
                                                key={t.label}
                                                className="border-t"
                                            >
                                                <td className="py-1.5">
                                                    {t.label}
                                                </td>
                                                <td className="py-1.5 text-right tabular-nums">
                                                    {t.count}
                                                </td>
                                                <td className="py-1.5 text-right tabular-nums">
                                                    {t.average.toFixed(1)}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            )}
                        </Panel>
                    </div>

                    <Panel
                        title="Latest suggestions & comments"
                        description="The 20 most recent written comments. Download the report for all of them."
                    >
                        {feedback.recent.length === 0 ? (
                            <p className="py-4 text-sm text-muted-foreground">
                                No written feedback in this period yet.
                            </p>
                        ) : (
                            <ul className="flex flex-col divide-y">
                                {feedback.recent.map((f) => (
                                    <li
                                        key={f.id}
                                        className="flex flex-col gap-1 py-3 first:pt-0 last:pb-0"
                                    >
                                        <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                            <Stars rating={f.rating} />
                                            {f.topic && (
                                                <Badge variant="secondary">
                                                    {f.topic}
                                                </Badge>
                                            )}
                                            <span>{f.created_at}</span>
                                            <span>· {f.kiosk ?? f.source}</span>
                                        </div>
                                        <p className="text-sm whitespace-pre-line">
                                            {f.comment}
                                        </p>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>
                </Section>

                <p className="text-xs text-muted-foreground">
                    Days and hours are counted in {range.timezone} time. Kiosk
                    usage and feedback are anonymous.
                </p>
            </div>
        </>
    );
}

ReportsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Reports & Analytics',
            href: reportsIndex(),
        },
    ],
};
