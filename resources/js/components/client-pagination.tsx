import { Button } from '@/components/ui/button';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';

export function useClientPagination<T>(items: T[], defaultPageSize = 12) {
    const [page, setPage] = useState(1);
    const [pageSize, setPageSize] = useState(defaultPageSize);

    const totalItems = items.length;
    const totalPages = Math.max(1, Math.ceil(totalItems / pageSize));
    const safePage = Math.min(page, totalPages);

    useEffect(() => {
        if (page > totalPages) {
            setPage(1);
        }
    }, [page, totalPages]);

    const pageItems = useMemo(() => {
        const start = (safePage - 1) * pageSize;
        return items.slice(start, start + pageSize);
    }, [items, safePage, pageSize]);

    const startItem = totalItems === 0 ? 0 : (safePage - 1) * pageSize + 1;
    const endItem = Math.min(safePage * pageSize, totalItems);

    return {
        pageItems,
        page: safePage,
        setPage,
        pageSize,
        setPageSize: (nextSize: number) => {
            setPageSize(nextSize);
            setPage(1);
        },
        totalPages,
        totalItems,
        startItem,
        endItem,
    };
}

interface ClientPaginationProps {
    page: number;
    totalPages: number;
    totalItems: number;
    startItem: number;
    endItem: number;
    pageSize?: number;
    onPageChange: (page: number) => void;
    onPageSizeChange?: (pageSize: number) => void;
    pageSizeOptions?: number[];
    unitLabel?: string;
}

export function ClientPagination({
    page,
    totalPages,
    totalItems,
    startItem,
    endItem,
    pageSize,
    onPageChange,
    onPageSizeChange,
    pageSizeOptions = [10, 12, 25, 50],
    unitLabel = 'data',
}: ClientPaginationProps) {
    if (totalItems === 0) {
        return null;
    }

    const pages: Array<number | 'ellipsis'> = [];
    if (totalPages <= 7) {
        for (let i = 1; i <= totalPages; i++) {
            pages.push(i);
        }
    } else {
        pages.push(1);
        if (page > 3) pages.push('ellipsis');
        const start = Math.max(2, page - 1);
        const end = Math.min(totalPages - 1, page + 1);
        for (let i = start; i <= end; i++) {
            pages.push(i);
        }
        if (page < totalPages - 2) pages.push('ellipsis');
        pages.push(totalPages);
    }

    return (
        <div className="mt-4 flex flex-col gap-3 border-t border-[#DDF4FF] pt-3 text-xs text-muted-foreground sm:flex-row sm:items-center sm:justify-between dark:border-slate-800 print:hidden">
            <div className="flex flex-wrap items-center gap-2.5">
                <span>
                    Menampilkan <strong className="text-[#0F2D4A] dark:text-slate-200">{startItem}–{endItem}</strong> dari{' '}
                    <strong className="text-[#0F2D4A] dark:text-slate-200">{totalItems}</strong> {unitLabel}
                </span>
                {onPageSizeChange && pageSize !== undefined && (
                    <Select
                        value={String(pageSize)}
                        onValueChange={(val) => onPageSizeChange(Number(val))}
                    >
                        <SelectTrigger className="h-7 w-[110px] border-[#DDF4FF] bg-white text-xs dark:border-slate-700 dark:bg-slate-900">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {pageSizeOptions.map((opt) => (
                                <SelectItem key={opt} value={String(opt)}>
                                    {opt} / hal
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                )}
            </div>

            {totalPages > 1 && (
                <div className="flex flex-wrap items-center gap-1">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={page <= 1}
                        onClick={() => onPageChange(page - 1)}
                        className="h-7 border-[#DDF4FF] px-2 text-xs text-[#12618F] dark:border-slate-700 dark:text-sky-300"
                    >
                        <ChevronLeft className="h-3.5 w-3.5" />
                    </Button>

                    {pages.map((p, idx) =>
                        p === 'ellipsis' ? (
                            <span key={`e-${idx}`} className="px-1.5 text-muted-foreground">
                                ...
                            </span>
                        ) : (
                            <Button
                                key={p}
                                type="button"
                                size="sm"
                                variant={p === page ? 'default' : 'outline'}
                                onClick={() => onPageChange(p)}
                                className={
                                    p === page
                                        ? 'h-7 min-w-7 bg-[#08A9E8] px-2 text-xs text-white hover:bg-[#12618F]'
                                        : 'h-7 min-w-7 border-[#DDF4FF] px-2 text-xs text-[#12618F] dark:border-slate-700 dark:text-sky-300'
                                }
                            >
                                {p}
                            </Button>
                        ),
                    )}

                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={page >= totalPages}
                        onClick={() => onPageChange(page + 1)}
                        className="h-7 border-[#DDF4FF] px-2 text-xs text-[#12618F] dark:border-slate-700 dark:text-sky-300"
                    >
                        <ChevronRight className="h-3.5 w-3.5" />
                    </Button>
                </div>
            )}
        </div>
    );
}
