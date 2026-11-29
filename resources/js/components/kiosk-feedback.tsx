import { CheckCircle2, MessageSquareHeart, Star } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { SCREEN_SAVER_EVENT } from '@/components/kiosk-screen-saver';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Textarea } from '@/components/ui/textarea';
import { visitId, xsrfToken } from '@/lib/kiosk-analytics';
import { cn } from '@/lib/utils';
import { store as storeFeedback } from '@/routes/feedback';

const TOPICS = [
    { value: 'navigation', label: 'Campus map & directions' },
    { value: 'directory', label: 'Directory' },
    { value: 'announcements', label: 'Announcements' },
    { value: 'manual', label: 'School manual' },
    { value: 'chatbot', label: 'Chatbot' },
    { value: 'general', label: 'General' },
] as const;

const RATING_WORDS = ['', 'Poor', 'Fair', 'Good', 'Very good', 'Excellent'];

// The thank-you note closes itself on a shared screen.
const THANK_YOU_MS = 4000;

type Status = 'idle' | 'sending' | 'sent' | 'error';

export function KioskFeedback({
    className,
    compact = false,
}: {
    className?: string;
    /** Icon only, for the phone app bar. */
    compact?: boolean;
}) {
    const [open, setOpen] = useState(false);
    const [rating, setRating] = useState(0);
    const [topic, setTopic] = useState<string | null>(null);
    const [comment, setComment] = useState('');
    const [status, setStatus] = useState<Status>('idle');

    const reset = useCallback(() => {
        setRating(0);
        setTopic(null);
        setComment('');
        setStatus('idle');
    }, []);

    const close = useCallback(() => {
        setOpen(false);
        // Let the closing animation finish before the form empties.
        window.setTimeout(reset, 200);
    }, [reset]);

    // The next visitor shouldn't find someone else's half-written note.
    useEffect(() => {
        const clear = () => {
            setOpen(false);
            reset();
        };

        window.addEventListener(SCREEN_SAVER_EVENT, clear);

        return () => window.removeEventListener(SCREEN_SAVER_EVENT, clear);
    }, [reset]);

    useEffect(() => {
        if (status !== 'sent') {
            return;
        }

        const timer = window.setTimeout(close, THANK_YOU_MS);

        return () => window.clearTimeout(timer);
    }, [status, close]);

    async function submit(e: React.FormEvent) {
        e.preventDefault();

        if (rating === 0 || status === 'sending') {
            return;
        }

        setStatus('sending');

        try {
            const response = await fetch(storeFeedback().url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': xsrfToken(),
                },
                body: JSON.stringify({
                    session_id: visitId(),
                    rating,
                    topic,
                    comment: comment.trim() || null,
                }),
            });

            setStatus(response.ok ? 'sent' : 'error');
        } catch {
            setStatus('error');
        }
    }

    return (
        <>
            <Button
                size={compact ? 'icon' : 'sm'}
                variant="outline"
                className={className}
                onClick={() => setOpen(true)}
                aria-label={compact ? 'Send feedback' : undefined}
            >
                <MessageSquareHeart />
                {!compact && 'Feedback'}
            </Button>

            <Dialog
                open={open}
                onOpenChange={(next) => (next ? setOpen(true) : close())}
            >
                <DialogContent className="sm:max-w-lg">
                    {status === 'sent' ? (
                        <div className="flex flex-col items-center gap-3 py-6 text-center">
                            <CheckCircle2 className="size-14 text-emerald-500" />
                            <DialogTitle className="text-xl">
                                Thank you for your feedback!
                            </DialogTitle>
                            <DialogDescription>
                                It helps us make the kiosk better for everyone.
                            </DialogDescription>
                            <Button className="mt-2" onClick={close}>
                                Done
                            </Button>
                        </div>
                    ) : (
                        <form onSubmit={submit} className="flex flex-col gap-5">
                            <DialogHeader>
                                <DialogTitle className="text-xl">
                                    How was your experience?
                                </DialogTitle>
                                <DialogDescription>
                                    Rate the kiosk and tell us how we can
                                    improve. Your feedback is anonymous.
                                </DialogDescription>
                            </DialogHeader>

                            <div className="flex flex-col items-center gap-1">
                                <div
                                    role="radiogroup"
                                    aria-label="Rating"
                                    className="flex gap-1"
                                >
                                    {[1, 2, 3, 4, 5].map((value) => (
                                        <button
                                            key={value}
                                            type="button"
                                            role="radio"
                                            aria-checked={rating === value}
                                            aria-label={`${value} star${value === 1 ? '' : 's'}: ${RATING_WORDS[value]}`}
                                            onClick={() => setRating(value)}
                                            className="rounded-lg p-1.5 transition-transform active:scale-90"
                                        >
                                            <Star
                                                className={cn(
                                                    'size-11 transition-colors',
                                                    value <= rating
                                                        ? 'fill-amber-400 text-amber-400'
                                                        : 'text-muted-foreground/40',
                                                )}
                                            />
                                        </button>
                                    ))}
                                </div>
                                <span className="h-5 text-sm font-medium text-muted-foreground">
                                    {RATING_WORDS[rating]}
                                </span>
                            </div>

                            <div className="flex flex-col gap-2">
                                <span className="text-sm font-medium">
                                    What is it about?{' '}
                                    <span className="font-normal text-muted-foreground">
                                        (optional)
                                    </span>
                                </span>
                                <div className="flex flex-wrap gap-2">
                                    {TOPICS.map((t) => (
                                        <button
                                            key={t.value}
                                            type="button"
                                            aria-pressed={topic === t.value}
                                            onClick={() =>
                                                setTopic(
                                                    topic === t.value
                                                        ? null
                                                        : t.value,
                                                )
                                            }
                                            className={cn(
                                                'rounded-full border px-3.5 py-2 text-sm font-medium transition-colors',
                                                topic === t.value
                                                    ? 'border-primary bg-primary text-primary-foreground'
                                                    : 'border-input hover:bg-accent',
                                            )}
                                        >
                                            {t.label}
                                        </button>
                                    ))}
                                </div>
                            </div>

                            <div className="flex flex-col gap-2">
                                <label
                                    htmlFor="kiosk-feedback-comment"
                                    className="text-sm font-medium"
                                >
                                    Suggestions or comments{' '}
                                    <span className="font-normal text-muted-foreground">
                                        (optional)
                                    </span>
                                </label>
                                <Textarea
                                    id="kiosk-feedback-comment"
                                    value={comment}
                                    onChange={(e) => setComment(e.target.value)}
                                    maxLength={1000}
                                    rows={3}
                                    placeholder="What did you like? What could be better?"
                                />
                            </div>

                            {status === 'error' && (
                                <p className="text-sm text-destructive">
                                    We couldn&rsquo;t send your feedback. Please
                                    try again.
                                </p>
                            )}

                            <div className="flex justify-end gap-2">
                                <Button
                                    type="button"
                                    variant="secondary"
                                    onClick={close}
                                >
                                    Cancel
                                </Button>
                                <Button
                                    type="submit"
                                    disabled={
                                        rating === 0 || status === 'sending'
                                    }
                                >
                                    {status === 'sending'
                                        ? 'Sending…'
                                        : 'Send feedback'}
                                </Button>
                            </div>
                        </form>
                    )}
                </DialogContent>
            </Dialog>
        </>
    );
}
