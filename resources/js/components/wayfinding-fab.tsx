import { X } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export type FabAction<T extends string> = {
    id: T;
    label: string;
    icon: LucideIcon;
};

/**
 * Floating action buttons over the 3D map. Picking one hides the rest, so
 * only that feature can be used until it's finished or closed; then they
 * all come back.
 */
export function WayfindingFabs<T extends string>({
    actions,
    active,
    onSelect,
    onClose,
    className,
}: {
    actions: FabAction<T>[];
    active: T | null;
    onSelect: (id: T) => void;
    onClose: () => void;
    className?: string;
}) {
    const current = actions.find((a) => a.id === active) ?? null;

    return (
        <div
            role="toolbar"
            aria-label="Wayfinding"
            aria-orientation="vertical"
            className={cn('flex flex-col items-end gap-2.5', className)}
        >
            {current ? (
                <button
                    type="button"
                    onClick={onClose}
                    aria-label={`Close ${current.label}`}
                    className="group flex items-center gap-2"
                >
                    {/* Phones: the panel takes the width, so just the X. */}
                    <span className="hidden rounded-full bg-brand-950/90 px-3 py-1.5 text-sm font-semibold text-white shadow-lg backdrop-blur sm:inline">
                        Close {current.label}
                    </span>
                    <span className="flex size-14 items-center justify-center rounded-full border-2 border-white bg-gradient-to-b from-gold-300 to-gold-500 text-brand-950 shadow-xl transition-transform group-active:scale-95">
                        <X className="size-7" />
                    </span>
                </button>
            ) : (
                actions.map(({ id, label, icon: Icon }) => (
                    <button
                        key={id}
                        type="button"
                        onClick={() => onSelect(id)}
                        className="group flex items-center gap-2"
                    >
                        <span className="rounded-full bg-brand-950/90 px-3 py-1.5 text-sm font-semibold text-white shadow-lg backdrop-blur">
                            {label}
                        </span>
                        <span className="flex size-14 items-center justify-center rounded-full border-2 border-gold-400 bg-brand-800 text-gold-300 shadow-xl transition-transform group-hover:bg-brand-700 group-active:scale-95">
                            <Icon className="size-6" />
                        </span>
                    </button>
                ))
            )}
        </div>
    );
}

/** The panel a floating button opens, laid over the map beside the buttons. */
export function WayfindingPanel({
    title,
    icon: Icon,
    onClose,
    children,
    className,
}: {
    title: string;
    icon: LucideIcon;
    onClose: () => void;
    children: ReactNode;
    className?: string;
}) {
    return (
        <section
            role="dialog"
            aria-label={title}
            className={cn(
                'flex min-h-0 flex-col overflow-hidden rounded-2xl border border-gold-400/60 bg-brand-950/95 text-white shadow-2xl backdrop-blur',
                className,
            )}
        >
            <div className="flex items-center justify-between gap-2 border-b border-white/10 bg-brand-900/80 px-4 py-2.5">
                <h3 className="flex items-center gap-2 text-base font-bold">
                    <Icon className="size-5 text-gold-300" />
                    {title}
                </h3>
                <button
                    type="button"
                    onClick={onClose}
                    aria-label={`Close ${title}`}
                    className="rounded-full p-1.5 text-white/80 hover:bg-white/10 hover:text-white"
                >
                    <X className="size-5" />
                </button>
            </div>
            {children}
        </section>
    );
}
