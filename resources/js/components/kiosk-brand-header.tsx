import type { UrlMethodPair } from '@inertiajs/core';
import { Link } from '@inertiajs/react';
import { CalendarDays, MapPin } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { cn } from '@/lib/utils';
import { home } from '@/routes';

export type KioskNavItem = {
    title: string;
    icon: LucideIcon;
    href: UrlMethodPair;
    active: boolean;
};

function useClock() {
    const [now, setNow] = useState(() => new Date());

    useEffect(() => {
        const timer = setInterval(() => setNow(new Date()), 1000);

        return () => clearInterval(timer);
    }, []);

    return now;
}

// The slim header's height before it has been measured.
const SLIM_ESTIMATE = 150;

/**
 * Folds the pinned header to its slim version once the page has scrolled
 * far enough that the folded part would be out of view anyway. A spacer
 * keeps the page the same length, so nothing jumps and short pages don't
 * bounce between the two sizes.
 */
function useFoldOnScroll(header: React.RefObject<HTMLElement | null>) {
    const [compact, setCompact] = useState(false);
    const [heights, setHeights] = useState({ full: 0, slim: SLIM_ESTIMATE });

    useEffect(() => {
        const el = header.current;

        if (!el) {
            return;
        }

        // Which size was measured comes from the element itself, so a
        // measurement is never filed under the other size mid-switch.
        const observer = new ResizeObserver(() => {
            const height = el.getBoundingClientRect().height;
            const slim = el.dataset.compact === 'true';

            if (height > 0) {
                setHeights((h) =>
                    slim ? { ...h, slim: height } : { ...h, full: height },
                );
            }
        });
        observer.observe(el);

        return () => observer.disconnect();
    }, [header]);

    useEffect(() => {
        if (heights.full === 0) {
            return;
        }

        // Lets pages scroll things into view below the pinned header.
        document.documentElement.style.setProperty(
            '--kiosk-header-height',
            `${heights.full}px`,
        );

        const foldAt = Math.max(120, heights.full - heights.slim);
        const update = () =>
            setCompact((was) =>
                was ? window.scrollY > foldAt - 60 : window.scrollY > foldAt,
            );

        update();
        window.addEventListener('scroll', update, { passive: true });

        return () => window.removeEventListener('scroll', update);
    }, [heights]);

    return {
        compact,
        spacer: compact ? Math.max(0, heights.full - heights.slim) : 0,
    };
}

/**
 * The kiosk's branded header on tablets and kiosk screens: school seal and
 * name, the "Campus Information Kiosk" title, date and time, and the main
 * navigation as gold pills. It stays pinned to the top; once the page is
 * scrolled it folds down to the seal, name, buttons, clock and navigation.
 */
export function KioskBrandHeader({
    navItems,
    actions,
}: {
    navItems: KioskNavItem[];
    /** Small round buttons in the top-right corner (theme, install). */
    actions?: React.ReactNode;
}) {
    const now = useClock();
    const headerRef = useRef<HTMLElement>(null);
    const { compact, spacer } = useFoldOnScroll(headerRef);

    return (
        <>
            <header
                ref={headerRef}
                data-compact={compact}
                className="sticky top-0 z-30 hidden shrink-0 overflow-hidden bg-gradient-to-br from-brand-950 via-brand-900 to-brand-800 text-white [overflow-anchor:none] md:block"
            >
                {/* Gold sweep behind the title, like the printed tarpaulins. */}
                <svg
                    aria-hidden
                    className="pointer-events-none absolute inset-0 h-full w-full"
                    preserveAspectRatio="none"
                    viewBox="0 0 1200 260"
                >
                    <defs>
                        <linearGradient id="kiosk-gold" x1="0" x2="1">
                            <stop
                                offset="0"
                                stopColor="#f9cf4d"
                                stopOpacity="0"
                            />
                            <stop offset="0.35" stopColor="#f9cf4d" />
                            <stop
                                offset="1"
                                stopColor="#f0b62a"
                                stopOpacity="0.15"
                            />
                        </linearGradient>
                        <radialGradient
                            id="kiosk-glow"
                            cx="0.78"
                            cy="0.2"
                            r="0.6"
                        >
                            <stop
                                offset="0"
                                stopColor="#3b6fe0"
                                stopOpacity="0.45"
                            />
                            <stop
                                offset="1"
                                stopColor="#3b6fe0"
                                stopOpacity="0"
                            />
                        </radialGradient>
                    </defs>
                    <rect width="1200" height="260" fill="url(#kiosk-glow)" />
                    <path
                        d="M0 118 C 300 70, 620 70, 1200 30"
                        stroke="url(#kiosk-gold)"
                        strokeWidth="3"
                        fill="none"
                    />
                    <path
                        d="M0 128 C 320 86, 640 86, 1200 46"
                        stroke="url(#kiosk-gold)"
                        strokeWidth="1"
                        fill="none"
                        opacity="0.6"
                    />
                </svg>

                <div
                    className={cn(
                        'relative flex flex-col px-6 xl:px-8',
                        compact
                            ? 'gap-1.5 py-2'
                            : 'gap-2 pt-3 pb-3 short:gap-1.5 short:py-2',
                    )}
                >
                    {/* School */}
                    <div className="flex items-center justify-between gap-6">
                        <Link
                            href={home()}
                            className="flex min-w-0 items-center gap-4"
                        >
                            <img
                                src="/logo.png"
                                alt="Aemilianum College Inc. seal"
                                className={cn(
                                    'shrink-0 rounded-full bg-white p-0.5 shadow-lg ring-2 ring-gold-400',
                                    compact
                                        ? 'size-11'
                                        : 'size-16 xl:size-20 short:size-12',
                                )}
                            />
                            <div className="min-w-0">
                                <div
                                    className={cn(
                                        'font-brand leading-none font-bold tracking-wide whitespace-nowrap drop-shadow',
                                        compact
                                            ? 'text-xl xl:text-2xl'
                                            : 'text-2xl lg:text-3xl xl:text-4xl short:text-2xl',
                                    )}
                                >
                                    AEMILIANUM COLLEGE INC.
                                </div>
                                <div
                                    className={cn(
                                        'mt-1.5 items-center gap-3 text-xs tracking-[0.55em] text-white/80 xl:text-sm short:mt-1 short:text-[0.65rem]',
                                        compact ? 'hidden' : 'flex',
                                    )}
                                >
                                    SORSOGON CITY
                                    <span className="h-px w-24 bg-gradient-to-r from-gold-400 to-transparent" />
                                </div>
                            </div>
                        </Link>

                        <div
                            className={cn(
                                'flex shrink-0 gap-4',
                                compact ? 'items-center' : 'items-start',
                            )}
                        >
                            {compact && (
                                <div
                                    className="flex items-center gap-2 rounded-full border border-gold-400/50 bg-brand-950/60 px-4 py-1.5 font-display text-xl font-bold tabular-nums"
                                    suppressHydrationWarning
                                >
                                    <CalendarDays className="size-5 text-gold-300" />
                                    {now.toLocaleTimeString(undefined, {
                                        hour: '2-digit',
                                        minute: '2-digit',
                                    })}
                                </div>
                            )}
                            <p
                                className={cn(
                                    'hidden text-right font-script text-2xl leading-tight text-gold-200 drop-shadow xl:text-3xl short:text-xl',
                                    !compact && 'min-[1400px]:block',
                                )}
                            >
                                A Catholic Institution
                                <br />
                                in the Tradition of St. Jerome Emiliani
                            </p>
                            {actions && (
                                <div className="flex gap-2">{actions}</div>
                            )}
                        </div>
                    </div>

                    {/* Kiosk title and clock */}
                    <div
                        className={cn(
                            'items-center justify-between gap-6',
                            compact ? 'hidden' : 'flex',
                        )}
                    >
                        <div className="flex min-w-0 items-center gap-3">
                            <span className="relative flex size-12 shrink-0 items-center justify-center xl:size-14 short:size-10">
                                <span className="absolute bottom-0 h-3 w-10 rounded-[50%] bg-sky-300/40 blur-[2px]" />
                                <MapPin className="relative size-11 fill-gold-400 text-brand-950 drop-shadow-lg xl:size-12 short:size-9" />
                            </span>
                            <div className="min-w-0">
                                <h1 className="font-display text-2xl leading-none font-extrabold tracking-tight whitespace-nowrap lg:text-3xl xl:text-4xl 2xl:text-[2.6rem] short:text-[1.75rem]">
                                    CAMPUS INFORMATION{' '}
                                    <span className="text-gold-400">KIOSK</span>
                                </h1>
                                <p className="mt-1 truncate text-sm text-white/85 xl:text-lg short:mt-0.5 short:text-sm">
                                    with 3D Wayfinding and Real-Time
                                    Announcement System
                                </p>
                            </div>
                        </div>

                        <div className="flex shrink-0 items-center gap-4 rounded-2xl border border-gold-400/50 bg-brand-950/60 px-4 py-2 shadow-lg backdrop-blur short:py-1">
                            <CalendarDays className="size-8 text-gold-300 short:size-6" />
                            <div
                                className="text-sm leading-tight"
                                suppressHydrationWarning
                            >
                                {now.toLocaleDateString(undefined, {
                                    weekday: 'long',
                                })}
                                <br />
                                {now.toLocaleDateString(undefined, {
                                    month: 'short',
                                    day: 'numeric',
                                    year: 'numeric',
                                })}
                            </div>
                            <span className="h-10 w-px bg-white/25 short:h-8" />
                            <div
                                className="font-display text-3xl font-bold tabular-nums xl:text-4xl short:text-2xl"
                                suppressHydrationWarning
                            >
                                {now.toLocaleTimeString(undefined, {
                                    hour: '2-digit',
                                    minute: '2-digit',
                                    second: '2-digit',
                                })}
                            </div>
                        </div>
                    </div>

                    {/* Navigation */}
                    <nav aria-label="Main" className="overflow-x-auto">
                        <div className="inline-flex items-center gap-1 rounded-full border border-white/15 bg-brand-950/50 p-1 shadow-inner">
                            {navItems.map((item, i) => (
                                <div
                                    key={item.title}
                                    className="flex items-center"
                                >
                                    {i > 0 &&
                                        !item.active &&
                                        !navItems[i - 1].active && (
                                            <span className="h-6 w-px bg-white/20" />
                                        )}
                                    <Link
                                        href={item.href}
                                        aria-current={
                                            item.active ? 'page' : undefined
                                        }
                                        className={cn(
                                            'flex shrink-0 items-center gap-2 rounded-full px-4 text-base font-semibold whitespace-nowrap transition-colors 2xl:px-5 2xl:text-lg',
                                            compact
                                                ? 'py-1.5'
                                                : 'py-2 short:py-1.5',
                                            item.active
                                                ? 'bg-gradient-to-b from-gold-300 to-gold-500 text-brand-950 shadow-md'
                                                : 'text-white hover:bg-white/10',
                                        )}
                                    >
                                        <item.icon className="size-5 2xl:size-6" />
                                        {item.title}
                                    </Link>
                                </div>
                            ))}
                        </div>
                    </nav>
                </div>
                <div className="h-1 bg-gradient-to-r from-gold-600 via-gold-300 to-gold-600" />
            </header>
            {spacer > 0 && (
                <div
                    aria-hidden
                    className="hidden [overflow-anchor:none] md:block"
                    style={{ height: spacer }}
                />
            )}
        </>
    );
}
