import { Form, Head } from '@inertiajs/react';
import { MessageCircleQuestion, Pencil, Plus, Trash2 } from 'lucide-react';
import { useMemo, useState } from 'react';
import ChatbotFaqController from '@/actions/App/Http/Controllers/Admin/ChatbotFaqController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { index as chatbotFaqsIndex } from '@/routes/admin/chatbot-faqs';

type Faq = {
    id: number;
    category: string | null;
    question: string;
    answer: string;
    answer_filipino: string | null;
    keywords: string[] | null;
    is_active: boolean;
    logs_count: number;
};

type UnansweredQuestion = {
    id: number;
    question: string;
    created_at: string;
};

/** A blank FAQ, optionally pre-filled with a question visitors asked. */
type Draft = { question: string } | Faq;

export default function ChatbotFaqsIndex({
    faqs,
    fallbackMessage,
    defaultFallbackMessage,
    fallbackMessageFilipino,
    defaultFallbackMessageFilipino,
    unanswered,
}: {
    faqs: Faq[];
    fallbackMessage: string;
    defaultFallbackMessage: string;
    fallbackMessageFilipino: string;
    defaultFallbackMessageFilipino: string;
    unanswered: UnansweredQuestion[];
}) {
    const [draft, setDraft] = useState<Draft | null>(null);
    const [deleting, setDeleting] = useState<Faq | null>(null);
    const [search, setSearch] = useState('');

    const editing = draft && 'id' in draft ? draft : null;

    const shown = useMemo(() => {
        const q = search.trim().toLowerCase();

        if (q === '') {
            return faqs;
        }

        return faqs.filter((faq) =>
            [
                faq.question,
                faq.answer,
                faq.answer_filipino,
                faq.category,
                ...(faq.keywords ?? []),
            ]
                .filter(Boolean)
                .some((text) => text!.toLowerCase().includes(q)),
        );
    }, [faqs, search]);

    return (
        <>
            <Head title="Chatbot FAQs" />

            <div className="flex flex-1 flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Chatbot FAQs"
                        description="School-approved answers the kiosk chatbot gives word for word — even when the internet or AI service is down."
                    />

                    <Button onClick={() => setDraft({ question: '' })}>
                        <Plus /> New FAQ
                    </Button>
                </div>

                <section className="rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border">
                    <h3 className="font-medium">Fallback message</h3>
                    <p className="mb-3 text-sm text-muted-foreground">
                        Shown when the chatbot can&apos;t find an answer, so
                        visitors are never left without a reply. Leave empty to
                        use the default.
                    </p>
                    <Form
                        {...ChatbotFaqController.updateFallback.form()}
                        options={{ preserveScroll: true }}
                        className="space-y-3"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="fallback_message">
                                        English
                                    </Label>
                                    <Textarea
                                        id="fallback_message"
                                        name="fallback_message"
                                        rows={3}
                                        defaultValue={
                                            fallbackMessage ===
                                            defaultFallbackMessage
                                                ? ''
                                                : fallbackMessage
                                        }
                                        placeholder={defaultFallbackMessage}
                                    />
                                    <InputError
                                        message={errors.fallback_message}
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="fallback_message_filipino">
                                        Filipino
                                    </Label>
                                    <Textarea
                                        id="fallback_message_filipino"
                                        name="fallback_message_filipino"
                                        rows={3}
                                        defaultValue={fallbackMessageFilipino}
                                        placeholder={
                                            defaultFallbackMessageFilipino
                                        }
                                    />
                                    <p className="text-xs text-muted-foreground">
                                        For questions asked in Filipino or
                                        Taglish. If left empty, your English
                                        message is used when you&apos;ve written
                                        one; otherwise the default above.
                                    </p>
                                    <InputError
                                        message={
                                            errors.fallback_message_filipino
                                        }
                                    />
                                </div>
                                <Button
                                    type="submit"
                                    variant="secondary"
                                    disabled={processing}
                                >
                                    Save message
                                </Button>
                            </>
                        )}
                    </Form>
                </section>

                {unanswered.length > 0 && (
                    <section className="rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border">
                        <h3 className="font-medium">
                            Recently unanswered questions
                        </h3>
                        <p className="mb-3 text-sm text-muted-foreground">
                            Visitors got the fallback message for these. Turn
                            them into FAQs so the chatbot can answer next time.
                        </p>
                        <ul className="divide-y divide-sidebar-border/70 dark:divide-sidebar-border">
                            {unanswered.map((item) => (
                                <li
                                    key={item.id}
                                    className="flex items-center justify-between gap-3 py-2 text-sm"
                                >
                                    <span>
                                        {item.question}
                                        <span className="ml-2 text-xs text-muted-foreground">
                                            {new Date(
                                                item.created_at,
                                            ).toLocaleString()}
                                        </span>
                                    </span>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            setDraft({
                                                question: item.question,
                                            })
                                        }
                                    >
                                        <Plus /> Add as FAQ
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                <Input
                    type="search"
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                    placeholder="Search FAQs"
                    className="max-w-sm"
                />

                <div className="overflow-x-auto rounded-xl border border-sidebar-border/70 dark:border-sidebar-border">
                    <table className="w-full text-sm">
                        <thead className="border-b border-sidebar-border/70 bg-muted/50 text-left dark:border-sidebar-border">
                            <tr>
                                <th className="px-4 py-2 font-medium">
                                    Question &amp; answer
                                </th>
                                <th className="px-4 py-2 font-medium">
                                    Keywords
                                </th>
                                <th className="px-4 py-2 font-medium">
                                    Times used
                                </th>
                                <th className="px-4 py-2 font-medium">
                                    <span className="sr-only">Actions</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {shown.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={4}
                                        className="px-4 py-8 text-center text-muted-foreground"
                                    >
                                        <MessageCircleQuestion className="mx-auto mb-2 size-6" />
                                        {faqs.length === 0
                                            ? 'No FAQs yet. Add the questions visitors ask most.'
                                            : 'No FAQs match your search.'}
                                    </td>
                                </tr>
                            )}
                            {shown.map((faq) => (
                                <tr
                                    key={faq.id}
                                    className="border-b border-sidebar-border/70 align-top last:border-0 dark:border-sidebar-border"
                                >
                                    <td className="max-w-xl px-4 py-3">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="font-medium">
                                                {faq.question}
                                            </span>
                                            {faq.category && (
                                                <Badge variant="secondary">
                                                    {faq.category}
                                                </Badge>
                                            )}
                                            {!faq.is_active && (
                                                <Badge variant="outline">
                                                    Hidden
                                                </Badge>
                                            )}
                                            {faq.answer_filipino && (
                                                <Badge variant="outline">
                                                    Filipino
                                                </Badge>
                                            )}
                                        </div>
                                        <p className="mt-1 line-clamp-3 whitespace-pre-line text-muted-foreground">
                                            {/* Show **bold** the way the kiosk does. */}
                                            {faq.answer
                                                .split(/(\*\*[^*]+\*\*)/g)
                                                .map((part, i) =>
                                                    part.startsWith('**') &&
                                                    part.endsWith('**') &&
                                                    part.length > 4 ? (
                                                        <strong
                                                            key={i}
                                                            className="font-semibold text-foreground"
                                                        >
                                                            {part.slice(2, -2)}
                                                        </strong>
                                                    ) : (
                                                        part
                                                    ),
                                                )}
                                        </p>
                                    </td>
                                    <td className="px-4 py-3">
                                        <div className="flex max-w-xs flex-wrap gap-1">
                                            {(faq.keywords ?? []).map((k) => (
                                                <Badge
                                                    key={k}
                                                    variant="outline"
                                                >
                                                    {k}
                                                </Badge>
                                            ))}
                                        </div>
                                    </td>
                                    <td className="px-4 py-3">
                                        {faq.logs_count}
                                    </td>
                                    <td className="px-4 py-3">
                                        <div className="flex justify-end gap-2">
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                onClick={() => setDraft(faq)}
                                            >
                                                <Pencil />
                                                <span className="sr-only">
                                                    Edit
                                                </span>
                                            </Button>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                onClick={() => setDeleting(faq)}
                                            >
                                                <Trash2 />
                                                <span className="sr-only">
                                                    Delete
                                                </span>
                                            </Button>
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>

            <Dialog
                open={draft !== null}
                onOpenChange={(open) => !open && setDraft(null)}
            >
                <DialogContent className="sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>
                            {editing ? 'Edit FAQ' : 'New FAQ'}
                        </DialogTitle>
                    </DialogHeader>
                    {draft && (
                        <Form
                            key={editing?.id ?? 'new'}
                            {...(editing
                                ? ChatbotFaqController.update.form(editing.id)
                                : ChatbotFaqController.store.form())}
                            options={{ preserveScroll: true }}
                            onSuccess={() => setDraft(null)}
                            className="space-y-4"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="faq_question">
                                            Question
                                        </Label>
                                        <Input
                                            id="faq_question"
                                            name="question"
                                            required
                                            defaultValue={draft.question}
                                            placeholder="e.g. What are the registrar's office hours?"
                                        />
                                        <InputError message={errors.question} />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="faq_answer">
                                            Answer
                                        </Label>
                                        <Textarea
                                            id="faq_answer"
                                            name="answer"
                                            required
                                            rows={5}
                                            defaultValue={editing?.answer ?? ''}
                                        />
                                        <InputError message={errors.answer} />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="faq_answer_filipino">
                                            Answer in Filipino (optional)
                                        </Label>
                                        <Textarea
                                            id="faq_answer_filipino"
                                            name="answer_filipino"
                                            rows={5}
                                            defaultValue={
                                                editing?.answer_filipino ?? ''
                                            }
                                        />
                                        <p className="text-xs text-muted-foreground">
                                            Given instead of the answer above
                                            when the question is asked in
                                            Filipino or Taglish. If left empty,
                                            the answer above is used.
                                        </p>
                                        <InputError
                                            message={errors.answer_filipino}
                                        />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="faq_keywords">
                                            Keywords
                                        </Label>
                                        <Input
                                            id="faq_keywords"
                                            name="keywords"
                                            defaultValue={(
                                                editing?.keywords ?? []
                                            ).join(', ')}
                                            placeholder="e.g. registrar, office hours, open"
                                        />
                                        <p className="text-xs text-muted-foreground">
                                            Separate with commas. If a
                                            visitor&apos;s question contains any
                                            of these words, this answer is
                                            given.
                                        </p>
                                        <InputError message={errors.keywords} />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="faq_category">
                                            Category
                                        </Label>
                                        <Input
                                            id="faq_category"
                                            name="category"
                                            defaultValue={
                                                editing?.category ?? ''
                                            }
                                            placeholder="e.g. Enrollment (optional)"
                                        />
                                        <InputError message={errors.category} />
                                    </div>

                                    <label className="flex items-center gap-2">
                                        <Checkbox
                                            name="is_active"
                                            value="1"
                                            defaultChecked={
                                                editing?.is_active ?? true
                                            }
                                        />
                                        <span className="text-sm">
                                            Active (the chatbot uses this
                                            answer)
                                        </span>
                                    </label>

                                    <DialogFooter>
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                        >
                                            {editing ? 'Save' : 'Create'}
                                        </Button>
                                    </DialogFooter>
                                </>
                            )}
                        </Form>
                    )}
                </DialogContent>
            </Dialog>

            <Dialog
                open={deleting !== null}
                onOpenChange={(open) => !open && setDeleting(null)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Delete FAQ?</DialogTitle>
                    </DialogHeader>
                    <p className="text-sm text-muted-foreground">
                        This will permanently delete &quot;{deleting?.question}
                        &quot;.
                    </p>
                    {deleting && (
                        <Form
                            {...ChatbotFaqController.destroy.form(deleting.id)}
                            options={{ preserveScroll: true }}
                            onSuccess={() => setDeleting(null)}
                        >
                            {({ processing }) => (
                                <DialogFooter className="mt-4">
                                    <DialogClose asChild>
                                        <Button variant="secondary">
                                            Cancel
                                        </Button>
                                    </DialogClose>
                                    <Button
                                        type="submit"
                                        variant="destructive"
                                        disabled={processing}
                                    >
                                        Delete
                                    </Button>
                                </DialogFooter>
                            )}
                        </Form>
                    )}
                </DialogContent>
            </Dialog>
        </>
    );
}

ChatbotFaqsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Chatbot FAQs',
            href: chatbotFaqsIndex(),
        },
    ],
};
