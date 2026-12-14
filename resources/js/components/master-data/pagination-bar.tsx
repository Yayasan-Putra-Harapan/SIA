import { Button } from '@/components/ui/button';
import { type PaginatedData } from '@/types';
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

export function PaginationBar<T>({ data }: { data: PaginatedData<T> }) {
    if (data.total === 0) {
        return null;
    }

    return (
        <div className="flex flex-col items-center justify-between gap-3 border-t border-border/70 pt-4 sm:flex-row">
            <p className="text-xs text-muted-foreground sm:text-sm">
                Menampilkan {data.from ?? 0}–{data.to ?? 0} dari {data.total} data
            </p>

            {data.last_page > 1 && (
                <div className="flex flex-wrap items-center gap-1.5">
                    {data.links.map((link, idx) => {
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
