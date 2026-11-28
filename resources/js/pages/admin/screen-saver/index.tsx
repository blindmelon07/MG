import { Form, Head } from '@inertiajs/react';
import {
    BellRing,
    Image as ImageIcon,
    Megaphone,
    Pencil,
    Plus,
    Sparkles,
    Trash2,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';
import ScreenSaverController from '@/actions/App/Http/Controllers/Admin/ScreenSaverController';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { index as screenSaverIndex } from '@/routes/admin/screen-saver-slides';

type Kind = 'announcement' | 'reminder' | 'inspiration' | 'image';

type Slide = {
    id: number;
    kind: Kind;
    title: string | null;
    body: string | null;
    image_url: string | null;
    is_active: boolean;
    sort_order: number;
};

type Settings = {
    enabled: boolean;
    idle_seconds: number;
    slide_seconds: number;
    include_announcements: boolean;
    show_campus_3d: boolean;
};

const KINDS: { value: Kind; label: string; icon: LucideIcon; hint: string }[] =
    [
        {
            value: 'image',
            label: 'Picture',
            icon: ImageIcon,
            hint: 'A full-screen picture, such as a 3D render or photo of the campus. A title and text are optional.',
        },
        {
            value: 'announcement',
            label: 'Announcement',
            icon: Megaphone,
            hint: 'School news. Published announcements for everyone are also shown automatically if that setting is on.',
        },
        {
            value: 'reminder',
            label: 'Reminder',
            icon: BellRing,
            hint: 'e.g. "Wear your school ID at all times."',
        },
        {
            value: 'inspiration',
            label: 'Inspirational message',
            icon: Sparkles,
            hint: 'A short quote or message. Put the quote in the title and who said it in the text.',
        },
    ];

const kindOf = (kind: Kind) => KINDS.find((k) => k.value === kind)!;

function SlideFields({
    slide,
    errors,
}: {
    slide: Slide | null;
    errors: Partial<Record<string, string>>;
}) {
    const [kind, setKind] = useState<Kind>(slide?.kind ?? 'reminder');
    const [preview, setPreview] = useState<string | null>(
        slide?.image_url ?? null,
    );
    const [removeImage, setRemoveImage] = useState(false);

    return (
        <>
            <input type="hidden" name="kind" value={kind} />
            {removeImage && (
                <input type="hidden" name="remove_image" value="1" />
            )}

            <div className="grid gap-2">
                <Label htmlFor="slide_kind">Type</Label>
                <Select
                    value={kind}
                    onValueChange={(value) => setKind(value as Kind)}
                >
                    <SelectTrigger id="slide_kind" className="w-full">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {KINDS.map((k) => (
                            <SelectItem key={k.value} value={k.value}>
                                {k.label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                <p className="text-xs text-muted-foreground">
                    {kindOf(kind).hint}
                </p>
                <InputError message={errors.kind} />
            </div>

            <div className="grid gap-2">
                <Label htmlFor="slide_title">
                    {kind === 'inspiration' ? 'Message' : 'Title'}
                    {kind === 'image' && ' (optional)'}
                </Label>
                <Input
                    id="slide_title"
                    name="title"
                    required={kind !== 'image'}
                    maxLength={120}
                    defaultValue={slide?.title ?? ''}
                    placeholder={
                        kind === 'inspiration'
                            ? 'Education is the key to success.'
                            : kind === 'reminder'
                              ? 'Always wear your school ID'
                              : ''
                    }
                />
                <InputError message={errors.title} />
            </div>

            <div className="grid gap-2">
                <Label htmlFor="slide_body">
                    {kind === 'inspiration'
                        ? 'Author (optional)'
                        : 'Text (optional)'}
                </Label>
                <Textarea
                    id="slide_body"
                    name="body"
                    rows={3}
                    maxLength={600}
                    defaultValue={slide?.body ?? ''}
                />
                <InputError message={errors.body} />
            </div>

            <div className="grid gap-2">
                <Label htmlFor="slide_image">
                    Picture {kind !== 'image' && '(optional background)'}
                </Label>
                {preview && !removeImage && (
                    <img
                        src={preview}
                        alt=""
                        className="aspect-video w-full rounded-lg border object-cover"
                    />
                )}
                <Input
                    id="slide_image"
                    name="image"
                    type="file"
                    accept="image/*"
                    required={
                        kind === 'image' && (!slide?.image_url || removeImage)
                    }
                    onChange={(e) => {
                        const file = e.target.files?.[0];
                        setRemoveImage(false);
                        setPreview(
                            file
                                ? URL.createObjectURL(file)
                                : (slide?.image_url ?? null),
                        );
                    }}
                />
                <p className="text-xs text-muted-foreground">
                    Landscape pictures look best (e.g. 1920 × 1080). Up to 10
                    MB.
                </p>
                {slide?.image_url && kind !== 'image' && !removeImage && (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        className="w-fit"
                        onClick={() => setRemoveImage(true)}
                    >
                        Remove picture
                    </Button>
                )}
                <InputError message={errors.image} />
            </div>

            <div className="flex items-end justify-between gap-4">
                <label className="flex items-center gap-2">
                    <Checkbox
                        name="is_active"
                        value="1"
                        defaultChecked={slide?.is_active ?? true}
                    />
                    <span className="text-sm">Show on the kiosk</span>
                </label>
                <div className="grid w-28 gap-2">
                    <Label htmlFor="slide_order">Order</Label>
                    <Input
                        id="slide_order"
                        name="sort_order"
                        type="number"
                        min={0}
                        defaultValue={slide?.sort_order ?? 0}
                    />
                </div>
            </div>
            <InputError message={errors.sort_order} />
        </>
    );
}

export default function ScreenSaverIndex({
    slides,
    settings,
}: {
    slides: Slide[];
    settings: Settings;
}) {
    // null: closed; 'new': adding; a slide: editing it.
    const [editing, setEditing] = useState<Slide | 'new' | null>(null);
    const [deleting, setDeleting] = useState<Slide | null>(null);
    const current = editing === 'new' ? null : editing;

    return (
        <>
            <Head title="Screen Saver" />

            <div className="flex flex-1 flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Screen Saver"
                        description="What the kiosk shows while nobody is using it: pictures, announcements, reminders and inspirational messages over the slowly turning 3D campus."
                    />
                    <Button onClick={() => setEditing('new')}>
                        <Plus /> New slide
                    </Button>
                </div>

                <section className="rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border">
                    <h3 className="mb-3 font-medium">Settings</h3>
                    <Form
                        {...ScreenSaverController.updateSettings.form()}
                        options={{ preserveScroll: true }}
                        className="grid gap-4 md:grid-cols-2"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="grid gap-3">
                                    <label className="flex items-center gap-2">
                                        <Checkbox
                                            name="enabled"
                                            value="1"
                                            defaultChecked={settings.enabled}
                                        />
                                        <span className="text-sm">
                                            Turn on the screen saver
                                        </span>
                                    </label>
                                    <label className="flex items-center gap-2">
                                        <Checkbox
                                            name="include_announcements"
                                            value="1"
                                            defaultChecked={
                                                settings.include_announcements
                                            }
                                        />
                                        <span className="text-sm">
                                            Also show the latest public
                                            announcements and upcoming events
                                        </span>
                                    </label>
                                    <label className="flex items-center gap-2">
                                        <Checkbox
                                            name="show_campus_3d"
                                            value="1"
                                            defaultChecked={
                                                settings.show_campus_3d
                                            }
                                        />
                                        <span className="text-sm">
                                            Show the 3D campus turning in the
                                            background
                                        </span>
                                    </label>
                                </div>
                                <div className="grid grid-cols-2 gap-4">
                                    <div className="grid gap-2">
                                        <Label htmlFor="idle_seconds">
                                            Start after (seconds idle)
                                        </Label>
                                        <Input
                                            id="idle_seconds"
                                            name="idle_seconds"
                                            type="number"
                                            min={15}
                                            max={900}
                                            required
                                            defaultValue={settings.idle_seconds}
                                        />
                                        <InputError
                                            message={errors.idle_seconds}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="slide_seconds">
                                            Each slide (seconds)
                                        </Label>
                                        <Input
                                            id="slide_seconds"
                                            name="slide_seconds"
                                            type="number"
                                            min={4}
                                            max={60}
                                            required
                                            defaultValue={
                                                settings.slide_seconds
                                            }
                                        />
                                        <InputError
                                            message={errors.slide_seconds}
                                        />
                                    </div>
                                </div>
                                <div className="md:col-span-2">
                                    <Button
                                        type="submit"
                                        variant="secondary"
                                        disabled={processing}
                                    >
                                        Save settings
                                    </Button>
                                </div>
                            </>
                        )}
                    </Form>
                </section>

                {slides.length === 0 ? (
                    <div className="rounded-xl border border-dashed border-sidebar-border/70 p-10 text-center text-sm text-muted-foreground dark:border-sidebar-border">
                        No slides yet. Until you add some, the kiosk shows a
                        welcome message
                        {settings.include_announcements &&
                            ' and the latest announcements'}
                        .
                    </div>
                ) : (
                    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        {slides.map((slide) => {
                            const kind = kindOf(slide.kind);

                            return (
                                <div
                                    key={slide.id}
                                    className="flex flex-col overflow-hidden rounded-xl border border-sidebar-border/70 dark:border-sidebar-border"
                                >
                                    <div className="relative aspect-video bg-gradient-to-br from-brand-800 to-brand-950 text-white">
                                        {slide.image_url && (
                                            <img
                                                src={slide.image_url}
                                                alt=""
                                                className="absolute inset-0 size-full object-cover"
                                            />
                                        )}
                                        <div className="absolute inset-0 flex flex-col justify-end bg-gradient-to-t from-black/70 to-transparent p-3">
                                            {slide.title && (
                                                <div className="line-clamp-2 font-bold">
                                                    {slide.kind ===
                                                    'inspiration'
                                                        ? `“${slide.title}”`
                                                        : slide.title}
                                                </div>
                                            )}
                                            {slide.body && (
                                                <div className="line-clamp-2 text-xs text-white/80">
                                                    {slide.body}
                                                </div>
                                            )}
                                        </div>
                                    </div>
                                    <div className="flex items-center justify-between gap-2 p-2 pl-3">
                                        <div className="flex flex-wrap items-center gap-1.5">
                                            <Badge variant="secondary">
                                                <kind.icon /> {kind.label}
                                            </Badge>
                                            {!slide.is_active && (
                                                <Badge variant="outline">
                                                    Hidden
                                                </Badge>
                                            )}
                                        </div>
                                        <div className="flex">
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                onClick={() =>
                                                    setEditing(slide)
                                                }
                                            >
                                                <Pencil />
                                                <span className="sr-only">
                                                    Edit
                                                </span>
                                            </Button>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                onClick={() =>
                                                    setDeleting(slide)
                                                }
                                            >
                                                <Trash2 />
                                                <span className="sr-only">
                                                    Delete
                                                </span>
                                            </Button>
                                        </div>
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                )}
            </div>

            <Dialog
                open={editing !== null}
                onOpenChange={(open) => !open && setEditing(null)}
            >
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>
                            {current ? 'Edit slide' : 'New slide'}
                        </DialogTitle>
                    </DialogHeader>
                    {editing !== null && (
                        <Form
                            key={current?.id ?? 'new'}
                            {...(current
                                ? ScreenSaverController.update.form(current.id)
                                : ScreenSaverController.store.form())}
                            options={{ preserveScroll: true }}
                            onSuccess={() => setEditing(null)}
                            className="space-y-4"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <SlideFields
                                        slide={current}
                                        errors={errors}
                                    />
                                    <DialogFooter>
                                        <DialogClose asChild>
                                            <Button variant="secondary">
                                                Cancel
                                            </Button>
                                        </DialogClose>
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                        >
                                            {current ? 'Save' : 'Add slide'}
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
                        <DialogTitle>Delete slide?</DialogTitle>
                    </DialogHeader>
                    <p className="text-sm text-muted-foreground">
                        It will no longer show on the kiosk.
                    </p>
                    {deleting && (
                        <Form
                            {...ScreenSaverController.destroy.form(deleting.id)}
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

ScreenSaverIndex.layout = {
    breadcrumbs: [{ title: 'Screen Saver', href: screenSaverIndex() }],
};
