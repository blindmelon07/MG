import { Form, Head, Link, router } from '@inertiajs/react';
import {
    Archive,
    ArchiveRestore,
    Pencil,
    Plus,
    Star,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import AnnouncementController from '@/actions/App/Http/Controllers/Admin/AnnouncementController';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import {
    archive,
    create,
    edit,
    index as announcementsIndex,
    restore,
} from '@/routes/admin/announcements';
import type { Paginated } from '@/types/pagination';

type Announcement = {
    id: number;
    title: string;
    type: 'announcement' | 'event';
    status: 'draft' | 'published' | 'archived';
    is_featured: boolean;
    event_start_at: string | null;
    creator: { id: number; name: string };
};

const STATUS_FILTERS = [
    { value: null, label: 'All' },
    { value: 'published', label: 'Published' },
    { value: 'draft', label: 'Drafts' },
    { value: 'archived', label: 'Archived' },
] as const;

export default function AnnouncementsIndex({
    announcements,
    status,
}: {
    announcements: Paginated<Announcement>;
    status: Announcement['status'] | null;
}) {
    const [deleting, setDeleting] = useState<Announcement | null>(null);

    return (
        <>
            <Head title="Announcements" />

            <div className="flex flex-1 flex-col gap-6 p-4">
                <div className="flex items-center justify-between">
                    <Heading
                        title="Announcements & Events"
                        description="Manage what's shown on the kiosk announcements board."
                    />

                    <Button asChild>
                        <Link href={create()}>
                            <Plus /> New Announcement
                        </Link>
                    </Button>
                </div>

                <div className="flex flex-wrap gap-1.5">
                    {STATUS_FILTERS.map((filter) => (
                        <Button
                            key={filter.label}
                            size="sm"
                            variant={
                                status === filter.value ? 'default' : 'outline'
                            }
                            asChild
                        >
                            <Link
                                href={announcementsIndex({
                                    query: filter.value
                                        ? { status: filter.value }
                                        : {},
                                })}
                            >
                                {filter.label}
                            </Link>
                        </Button>
                    ))}
                </div>

                <div className="overflow-x-auto rounded-xl border border-sidebar-border/70 dark:border-sidebar-border">
                    <table className="w-full text-sm">
                        <thead className="border-b border-sidebar-border/70 bg-muted/50 text-left dark:border-sidebar-border">
                            <tr>
                                <th className="px-4 py-2 font-medium">Title</th>
                                <th className="px-4 py-2 font-medium">Type</th>
                                <th className="px-4 py-2 font-medium">
                                    Status
                                </th>
                                <th className="px-4 py-2 font-medium">
                                    Created by
                                </th>
                                <th className="px-4 py-2 font-medium">
                                    <span className="sr-only">Actions</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {announcements.data.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={5}
                                        className="px-4 py-6 text-center text-muted-foreground"
                                    >
                                        {status
                                            ? 'No announcements with this status.'
                                            : 'No announcements yet.'}
                                    </td>
                                </tr>
                            )}
                            {announcements.data.map((announcement) => (
                                <tr
                                    key={announcement.id}
                                    className="border-b border-sidebar-border/70 last:border-0 dark:border-sidebar-border"
                                >
                                    <td className="px-4 py-2 font-medium">
                                        <span className="flex items-center gap-2">
                                            {announcement.title}
                                            {announcement.is_featured && (
                                                <Badge variant="outline">
                                                    <Star className="fill-current text-amber-500" />
                                                    Featured
                                                </Badge>
                                            )}
                                        </span>
                                    </td>
                                    <td className="px-4 py-2 capitalize">
                                        {announcement.type}
                                    </td>
                                    <td className="px-4 py-2">
                                        <Badge
                                            variant={
                                                announcement.status ===
                                                'published'
                                                    ? 'default'
                                                    : announcement.status ===
                                                        'archived'
                                                      ? 'outline'
                                                      : 'secondary'
                                            }
                                            className={cn(
                                                announcement.status ===
                                                    'archived' &&
                                                    'text-muted-foreground',
                                            )}
                                        >
                                            {announcement.status}
                                        </Badge>
                                    </td>
                                    <td className="px-4 py-2">
                                        {announcement.creator.name}
                                    </td>
                                    <td className="px-4 py-2">
                                        <div className="flex justify-end gap-2">
                                            {announcement.status ===
                                            'archived' ? (
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    title="Restore to the kiosk"
                                                    onClick={() =>
                                                        router.post(
                                                            restore(
                                                                announcement.id,
                                                            ).url,
                                                            {},
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        )
                                                    }
                                                >
                                                    <ArchiveRestore />
                                                    <span className="sr-only">
                                                        Restore
                                                    </span>
                                                </Button>
                                            ) : (
                                                announcement.status ===
                                                    'published' && (
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        title="Archive: hide from the kiosk but keep on record"
                                                        onClick={() =>
                                                            router.post(
                                                                archive(
                                                                    announcement.id,
                                                                ).url,
                                                                {},
                                                                {
                                                                    preserveScroll: true,
                                                                },
                                                            )
                                                        }
                                                    >
                                                        <Archive />
                                                        <span className="sr-only">
                                                            Archive
                                                        </span>
                                                    </Button>
                                                )
                                            )}
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                asChild
                                            >
                                                <Link
                                                    href={edit(announcement.id)}
                                                >
                                                    <Pencil />
                                                    <span className="sr-only">
                                                        Edit
                                                    </span>
                                                </Link>
                                            </Button>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                onClick={() =>
                                                    setDeleting(announcement)
                                                }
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

                {announcements.links.length > 3 && (
                    <div className="flex flex-wrap gap-1">
                        {announcements.links.map((link, i) => (
                            <Button
                                key={i}
                                variant={link.active ? 'default' : 'outline'}
                                size="sm"
                                disabled={!link.url}
                                asChild={!!link.url}
                            >
                                {link.url ? (
                                    <Link
                                        href={link.url}
                                        dangerouslySetInnerHTML={{
                                            __html: link.label,
                                        }}
                                    />
                                ) : (
                                    <span
                                        dangerouslySetInnerHTML={{
                                            __html: link.label,
                                        }}
                                    />
                                )}
                            </Button>
                        ))}
                    </div>
                )}
            </div>

            <Dialog
                open={deleting !== null}
                onOpenChange={(open) => !open && setDeleting(null)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Delete announcement?</DialogTitle>
                    </DialogHeader>
                    <p className="text-sm text-muted-foreground">
                        This will permanently delete &quot;{deleting?.title}
                        &quot;.
                    </p>
                    {deleting && (
                        <Form
                            {...AnnouncementController.destroy.form(
                                deleting.id,
                            )}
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

AnnouncementsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Announcements',
            href: announcementsIndex(),
        },
    ],
};
