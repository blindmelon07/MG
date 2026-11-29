import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';
import { Card, CardContent } from '@/components/ui/card';
import { cn } from '@/lib/utils';

export type RankedItem = { label: string; count: number };

/** A headline number with its label. */
export function StatTile({
    label,
    value,
    hint,
    icon: Icon,
}: {
    label: string;
    value: string | number;
    hint?: string;
    icon?: LucideIcon;
}) {
    return (
        <Card className="gap-0 py-4">
            <CardContent className="px-4">
                <div className="flex items-center justify-between gap-2">
                    <span className="text-sm text-muted-foreground">
                        {label}
                    </span>
                    {Icon && <Icon className="size-4 text-muted-foreground" />}
                </div>
                <div className="mt-1 text-2xl font-bold tabular-nums">
                    {typeof value === 'number' ? value.toLocaleString() : value}
                </div>
                {hint && (
                    <p className="mt-0.5 text-xs text-muted-foreground">
                        {hint}
                    </p>
                )}
            </CardContent>
        </Card>
    );
}

/**
 * Vertical columns for a series over time (days, hours). Hover or tap a
 * column for its exact value.
 */
export function ColumnChart({
    data,
    valueLabel,
    height = 180,
    labelEvery,
}: {
    data: { key: string; label: string; value: number; detail?: string }[];
    valueLabel: string;
    height?: number;
    /** Show every nth axis label; defaults to about eight labels. */
    labelEvery?: number;
}) {
    const [active, setActive] = useState<number | null>(null);
    const max = Math.max(1, ...data.map((d) => d.value));
    const every = labelEvery ?? Math.max(1, Math.ceil(data.length / 8));
    const total = data.reduce((sum, d) => sum + d.value, 0);
    const shown = active !== null ? data[active] : null;
    const gap = data.length > 60 ? 0 : 2;

    if (total === 0) {
        return (
            <div
                className="flex items-center justify-center rounded-lg border border-dashed text-sm text-muted-foreground"
                style={{ height }}
            >
                No activity in this period yet.
            </div>
        );
    }

    return (
        <div>
            <div className="mb-2 h-5 text-sm">
                {shown ? (
                    <>
                        <span className="font-medium">{shown.label}</span>
                        <span className="text-muted-foreground">
                            {' '}
                            · {shown.value.toLocaleString()} {valueLabel}
                            {shown.detail ? ` · ${shown.detail}` : ''}
                        </span>
                    </>
                ) : (
                    <span className="text-muted-foreground">
                        Highest: {max.toLocaleString()} {valueLabel}. Hover a
                        column for details.
                    </span>
                )}
            </div>
            <div
                className="relative flex items-end border-b border-border"
                style={{ height, gap }}
                onMouseLeave={() => setActive(null)}
                role="img"
                aria-label={`${valueLabel} chart, highest ${max}`}
            >
                {/* Recessive guide lines at half and full height. */}
                <div className="pointer-events-none absolute inset-x-0 top-0 border-t border-dashed border-border/70" />
                <div className="pointer-events-none absolute inset-x-0 top-1/2 border-t border-dashed border-border/50" />
                {data.map((d, i) => (
                    <button
                        key={d.key}
                        type="button"
                        className="group relative flex h-full min-w-0 flex-1 items-end focus:outline-none"
                        onMouseEnter={() => setActive(i)}
                        onFocus={() => setActive(i)}
                        onClick={() => setActive(i)}
                        aria-label={`${d.label}: ${d.value} ${valueLabel}`}
                    >
                        <span
                            className={cn(
                                'block w-full rounded-t-[3px] bg-blue-600 transition-opacity dark:bg-blue-400',
                                active !== null && active !== i && 'opacity-40',
                            )}
                            style={{
                                height: `${(d.value / max) * 100}%`,
                                minHeight: d.value > 0 ? 2 : 0,
                            }}
                        />
                    </button>
                ))}
            </div>
            <div className="mt-1 flex text-[11px] text-muted-foreground">
                {data.map((d, i) => (
                    <span
                        key={d.key}
                        className="min-w-0 flex-1 overflow-visible text-center whitespace-nowrap"
                    >
                        {i % every === 0 ? d.label : ''}
                    </span>
                ))}
            </div>
        </div>
    );
}

/** A ranked list with proportional bars: "top N" tables. */
export function RankedBars({
    items,
    unit,
    empty = 'No data for this period yet.',
}: {
    items: RankedItem[];
    unit: string;
    empty?: string;
}) {
    if (items.length === 0) {
        return <p className="py-4 text-sm text-muted-foreground">{empty}</p>;
    }

    const max = Math.max(1, ...items.map((i) => i.count));

    return (
        <ol className="flex flex-col gap-2.5">
            {items.map((item, index) => (
                <li
                    key={`${item.label}-${index}`}
                    title={`${item.label}: ${item.count.toLocaleString()} ${unit}`}
                >
                    <div className="flex items-baseline justify-between gap-3 text-sm">
                        <span className="min-w-0 truncate">
                            <span className="mr-2 text-muted-foreground tabular-nums">
                                {index + 1}.
                            </span>
                            {item.label}
                        </span>
                        <span className="shrink-0 font-medium tabular-nums">
                            {item.count.toLocaleString()}
                        </span>
                    </div>
                    <div className="mt-1 h-1.5 rounded-full bg-muted">
                        <div
                            className="h-full rounded-full bg-blue-600 dark:bg-blue-400"
                            style={{
                                width: `${Math.max(2, (item.count / max) * 100)}%`,
                            }}
                        />
                    </div>
                </li>
            ))}
        </ol>
    );
}
