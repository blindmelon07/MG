import { router, usePage } from '@inertiajs/react';
import {
    BellRing,
    CalendarDays,
    Hand,
    Megaphone,
    Sparkles,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { CampusMap } from '@/components/campus-map';
import { isHandheld } from '@/lib/device';
import { cn } from '@/lib/utils';
import { home } from '@/routes';
import { feed } from '@/routes/screen-saver';

type SlideKind =
    'announcement' | 'event' | 'reminder' | 'inspiration' | 'image';

type Slide = {
    key: string;
    kind: SlideKind;
    title: string | null;
    body: string | null;
    image_url: string | null;
    meta: string | null;
};

type Settings = {
    enabled: boolean;
    idle_seconds: number;
    slide_seconds: number;
    include_announcements: boolean;
    show_campus_3d: boolean;
};

type Feed = { settings: Settings; slides: Slide[] };

/** Fired when the screen saver starts, so open panels can clear themselves. */
export const SCREEN_SAVER_EVENT = 'kiosk:screen-saver';

const DEFAULT_SETTINGS: Settings = {
    enabled: true,
    idle_seconds: 60,
    slide_seconds: 8,
    include_announcements: true,
    show_campus_3d: true,
};

// Shown when the school hasn't added any slides yet.
const WELCOME_SLIDE: Slide = {
    key: 'welcome',
    kind: 'inspiration',
    title: 'Welcome to Aemilianum College',
    body: 'Find your way around campus, read the latest announcements, or ask our AI assistant. Touch the screen to begin.',
    image_url: null,
    meta: null,
};

const ACTIVITY_EVENTS = [
    'pointerdown',
    'pointermove',
    'keydown',
    'wheel',
    'touchstart',
] as const;

const BADGES: Record<SlideKind, { label: string; icon: LucideIcon } | null> = {
    announcement: { label: 'Announcement', icon: Megaphone },
    event: { label: 'Upcoming Event', icon: CalendarDays },
    reminder: { label: 'Reminder', icon: BellRing },
    inspiration: { label: 'Inspiration', icon: Sparkles },
    image: null,
};

async function loadFeed(): Promise<Feed | null> {
    try {
        const response = await fetch(feed().url, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });

        return response.ok ? ((await response.json()) as Feed) : null;
    } catch {
        // Offline: keep showing the last slides we had.
        return null;
    }
}

/** Big time and date; only mounted while the screen saver is up. */
function ScreenSaverClock() {
    const [now, setNow] = useState(() => new Date());

    useEffect(() => {
        const timer = setInterval(() => setNow(new Date()), 1000);

        return () => clearInterval(timer);
    }, []);

    return (
        <div className="text-right">
            <div className="text-5xl font-extrabold tabular-nums lg:text-7xl">
                {now.toLocaleTimeString(undefined, {
                    hour: 'numeric',
                    minute: '2-digit',
                })}
            </div>
            <div className="mt-1 text-lg font-semibold text-white/80 lg:text-xl">
                {now.toLocaleDateString(undefined, {
                    weekday: 'long',
                    month: 'long',
                    day: 'numeric',
                })}
            </div>
        </div>
    );
}

/**
 * The kiosk's idle screen: after a while untouched it shows announcements,
 * reminders, inspirational messages and pictures over the slowly turning 3D
 * campus. Any touch brings the kiosk back, starting from the home screen.
 * Phones never get it; they belong to one person.
 */
export function KioskScreenSaver() {
    const { url } = usePage();
    const [data, setData] = useState<Feed>({
        settings: DEFAULT_SETTINGS,
        slides: [],
    });
    const [active, setActive] = useState(false);
    const [index, setIndex] = useState(0);
    const urlRef = useRef(url);
    const enabled = data.settings.enabled && !isHandheld();

    useEffect(() => {
        urlRef.current = url;
    }, [url]);

    // Settings decide whether (and when) it starts at all.
    useEffect(() => {
        void loadFeed().then((loaded) => loaded && setData(loaded));
    }, []);

    const start = useCallback(() => {
        setIndex(0);
        setActive(true);
        window.dispatchEvent(new Event(SCREEN_SAVER_EVENT));
        // Fresh slides each time, so new announcements show up.
        void loadFeed().then((loaded) => loaded && setData(loaded));

        // The next visitor starts from the beginning.
        if (urlRef.current !== '/' && !urlRef.current.startsWith('/?')) {
            router.visit(home(), { replace: true });
        }
    }, []);

    // Idle timer.
    useEffect(() => {
        if (!enabled || active) {
            return;
        }

        const wait = data.settings.idle_seconds * 1000;
        let timer = window.setTimeout(start, wait);
        const reset = () => {
            window.clearTimeout(timer);
            timer = window.setTimeout(start, wait);
        };

        ACTIVITY_EVENTS.forEach((e) =>
            window.addEventListener(e, reset, { passive: true }),
        );

        return () => {
            window.clearTimeout(timer);
            ACTIVITY_EVENTS.forEach((e) =>
                window.removeEventListener(e, reset),
            );
        };
    }, [enabled, active, data.settings.idle_seconds, start]);

    const slides = data.slides.length > 0 ? data.slides : [WELCOME_SLIDE];
    const slide = slides[index % slides.length];

    // Slideshow.
    useEffect(() => {
        if (!active || slides.length < 1) {
            return;
        }

        const timer = window.setInterval(
            () => setIndex((i) => i + 1),
            data.settings.slide_seconds * 1000,
        );

        return () => window.clearInterval(timer);
    }, [active, slides.length, data.settings.slide_seconds]);

    // A key press wakes it too.
    useEffect(() => {
        if (!active) {
            return;
        }

        const wake = () => setActive(false);
        window.addEventListener('keydown', wake);

        return () => window.removeEventListener('keydown', wake);
    }, [active]);

    if (!enabled || !active) {
        return null;
    }

    const badge = BADGES[slide.kind];
    const hasText = Boolean(slide.title || slide.body);

    return (
        <div
            role="dialog"
            aria-modal="true"
            aria-label="Screen saver. Touch anywhere to start."
            // Wake on click (after the finger lifts) so the touch doesn't
            // also land on whatever is underneath.
            onClick={(e) => {
                e.stopPropagation();
                setActive(false);
            }}
            className="fixed inset-0 z-[200] cursor-pointer overflow-hidden bg-gradient-to-br from-brand-800 via-brand-900 to-brand-950 text-white select-none"
        >
            {data.settings.show_campus_3d && (
                <div className="pointer-events-none absolute inset-0 opacity-60">
                    <CampusMap
                        points={[]}
                        autoRotate
                        className="absolute inset-0 aspect-auto rounded-none border-0"
                    />
                </div>
            )}

            {slide.image_url && (
                <img
                    key={slide.key}
                    src={slide.image_url}
                    alt=""
                    className="screensaver-drift absolute inset-0 size-full object-cover"
                />
            )}

            {/* Keeps text readable over any picture or the 3D campus. */}
            <div
                className={cn(
                    'pointer-events-none absolute inset-0',
                    slide.image_url
                        ? 'bg-gradient-to-t from-brand-950/95 via-brand-950/40 to-brand-950/60'
                        : 'bg-gradient-to-t from-brand-950/90 via-brand-950/30 to-brand-950/70',
                )}
            />

            <header className="absolute inset-x-0 top-0 flex items-start justify-between gap-6 p-8 lg:p-12">
                <div className="flex items-center gap-4">
                    <img
                        src="/logo.png"
                        alt=""
                        className="size-16 rounded-full bg-white/90 p-1 shadow-xl lg:size-20"
                    />
                    <div className="leading-tight">
                        <div className="text-2xl font-extrabold tracking-wide lg:text-3xl">
                            AEMILIANUM COLLEGE INC.
                        </div>
                        <div className="text-sm font-semibold tracking-[0.3em] text-gold-300 lg:text-base">
                            SORSOGON CITY
                        </div>
                    </div>
                </div>
                <ScreenSaverClock />
            </header>

            {hasText && (
                <div
                    key={slide.key + index}
                    className={cn(
                        'screensaver-rise absolute inset-x-8 lg:inset-x-12',
                        slide.image_url
                            ? 'bottom-36 max-w-4xl'
                            : 'top-1/2 mx-auto max-w-5xl -translate-y-1/2 text-center',
                    )}
                >
                    {badge && (
                        <span
                            className={cn(
                                'inline-flex items-center gap-2 rounded-full border border-gold-400/70 bg-brand-950/70 px-4 py-1.5 text-base font-bold tracking-wide text-gold-300 uppercase shadow-lg backdrop-blur',
                            )}
                        >
                            <badge.icon className="size-5" />
                            {badge.label}
                        </span>
                    )}
                    {slide.title && (
                        <h2
                            className={cn(
                                'mt-4 leading-tight font-extrabold drop-shadow-lg',
                                slide.kind === 'inspiration'
                                    ? 'font-serif text-5xl italic lg:text-7xl'
                                    : 'text-5xl lg:text-6xl',
                            )}
                        >
                            {slide.kind === 'inspiration' && !slide.image_url
                                ? `“${slide.title}”`
                                : slide.title}
                        </h2>
                    )}
                    {slide.meta && (
                        <p className="mt-3 flex items-center gap-2 text-xl font-semibold text-gold-300 lg:text-2xl">
                            <CalendarDays className="size-6 shrink-0" />
                            {slide.meta}
                        </p>
                    )}
                    {slide.body && (
                        <p className="mt-4 text-xl leading-relaxed text-white/90 drop-shadow lg:text-2xl">
                            {slide.body}
                        </p>
                    )}
                </div>
            )}

            <footer className="absolute inset-x-0 bottom-0 flex flex-col items-center gap-5 p-8 lg:p-10">
                {slides.length > 1 && (
                    <div className="flex gap-2" aria-hidden>
                        {slides.map((s, i) => (
                            <span
                                key={s.key}
                                className={cn(
                                    'h-2 rounded-full transition-all duration-500',
                                    i === index % slides.length
                                        ? 'w-10 bg-gold-400'
                                        : 'w-2 bg-white/40',
                                )}
                            />
                        ))}
                    </div>
                )}
                <div className="flex animate-pulse items-center gap-3 rounded-full bg-gradient-to-b from-gold-300 to-gold-500 px-8 py-4 text-xl font-extrabold text-brand-950 shadow-2xl lg:text-2xl">
                    <Hand className="size-7" />
                    Touch anywhere to start
                </div>
            </footer>
        </div>
    );
}
