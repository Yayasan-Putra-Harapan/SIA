import { Button } from '@/components/ui/button';
import { type PaginatedData, type PaginationLink } from '@/types';
import { Link } from '@inertiajs/react';

function normalizePaginationLabel(label: string): string {
    if (label.includes('Previous')) {
        return 'Sebelumnya';
    }

    if (label.includes('Next')) {
        return 'Berikutnya';
    }

    return label.replace(/&laquo;|&raquo;/g, '').trim();
}

export interface PaginationBarProps<T> {
    data?: PaginatedData<T>;
    links?: PaginationLink[];
    from?: number | null;
    to?: number | null;
    total?: number;
    last_page?: number;
}

export function PaginationBar<T>({
    data,
    links: directLinks,
    from: directFrom,
    to: directTo,
    total: directTotal,
    last_page: directLastPage,
}: PaginationBarProps<T>) {
    const links = data?.links ?? directLinks ?? [];
    const from = data?.from ?? directFrom ?? 0;
    const to = data?.to ?? directTo ?? 0;
    const total = data?.total ?? directTotal ?? 0;
    const lastPage = data?.last_page ?? directLastPage ?? (links.length > 3 ? 2 : 1);

    if (total === 0 && links.length === 0) {
        return null;
    }

    return (
        <div className="flex flex-col items-center justify-between gap-3 border-t border-border/70 pt-4 sm:flex-row">
            <p className="text-xs text-muted-foreground sm:text-sm">
                Menampilkan {from ?? 0}–{to ?? 0} dari {total} data
            </p>

            {lastPage > 1 && links.length > 0 && (
                <div className="flex flex-wrap items-center gap-1.5">
                    {links.map((link, idx) => {
                        const text = normalizePaginationLabel(link.label);

                        if (!link.url) {
                            return (
                                <Button key={`${idx}-${text}`} variant="outline" size="sm" disabled>
                                    {text}
                                </Button>
                            );
                        }

                        return (
                            <Button
                                key={`${idx}-${text}`}
                                asChild
                                variant={link.active ? 'default' : 'outline'}
                                size="sm"
                                className={link.active ? 'bg-sky-600 text-white hover:bg-sky-700' : ''}
                            >
                                <Link href={link.url} preserveScroll>
                                    {text}
                                </Link>
                            </Button>
                        );
                    })}
                </div>
            )}
        </div>
    );
}
