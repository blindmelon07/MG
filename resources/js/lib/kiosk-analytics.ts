import { store as storeEvent } from '@/routes/analytics/events';

/**
 * Anonymous kiosk usage for Reports & Analytics: which pages are opened and
 * which buildings, offices and people visitors look for. Nothing personal is
 * sent; a "visit" is just a random id that changes once the screen sits idle.
 */

export type SearchCategory =
    'building' | 'office' | 'personnel' | 'manual' | 'announcement';

type KioskEvent =
    | { type: 'page_view'; path: string }
    | {
          type: 'search';
          category: SearchCategory;
          subject_id?: number | null;
          label?: string | null;
          term?: string | null;
      };

const VISIT_KEY = 'kiosk_visit';
// Untouched this long, the next touch is a new visitor.
const VISIT_IDLE_MS = 2 * 60_000;

let memoryVisit: { id: string; at: number } | null = null;

function readVisit(): { id: string; at: number } | null {
    try {
        const raw = localStorage.getItem(VISIT_KEY);

        return raw ? (JSON.parse(raw) as { id: string; at: number }) : null;
    } catch {
        return memoryVisit;
    }
}

function writeVisit(visit: { id: string; at: number }) {
    memoryVisit = visit;

    try {
        localStorage.setItem(VISIT_KEY, JSON.stringify(visit));
    } catch {
        // Private mode or blocked storage: the in-memory copy still works.
    }
}

/** The current visit's id, starting a new visit after a long idle. */
export function visitId(): string {
    const now = Date.now();
    const visit = readVisit();
    const id =
        visit && now - visit.at < VISIT_IDLE_MS
            ? visit.id
            : crypto.randomUUID();

    writeVisit({ id, at: now });

    return id;
}

/** The screen saver came on: whoever touches the screen next is someone new. */
export function endVisit() {
    memoryVisit = null;

    try {
        localStorage.removeItem(VISIT_KEY);
    } catch {
        // Nothing to clear.
    }
}

export function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : '';
}

/** Fire-and-forget: analytics must never get in a visitor's way. */
export function track(event: KioskEvent) {
    if (typeof window === 'undefined') {
        return;
    }

    if (event.type === 'search' && event.term) {
        event = { ...event, term: event.term.trim().slice(0, 100) || null };
    }

    try {
        void fetch(storeEvent().url, {
            method: 'POST',
            keepalive: true,
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-XSRF-TOKEN': xsrfToken(),
            },
            body: JSON.stringify({ ...event, session_id: visitId() }),
        }).catch(() => {});
    } catch {
        // Offline or blocked: skip it.
    }
}
