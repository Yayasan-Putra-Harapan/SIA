import { Badge } from '@/components/ui/badge';

export type LegalizationStatusCode = 'diajukan' | 'diproses' | 'disetujui' | 'ditolak' | 'selesai';

const STATUS_META: Record<LegalizationStatusCode, { label: string; className: string }> = {
    diajukan: {
        label: 'Diajukan',
        className: 'border-sky-200 bg-sky-50 text-sky-700 dark:border-sky-800 dark:bg-sky-950/60 dark:text-sky-300',
    },
    diproses: {
        label: 'Diproses',
        className: 'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-800 dark:bg-amber-950/60 dark:text-amber-300',
    },
    disetujui: {
        label: 'Disetujui',
        className: 'border-indigo-200 bg-indigo-50 text-indigo-700 dark:border-indigo-800 dark:bg-indigo-950/60 dark:text-indigo-300',
    },
    ditolak: {
        label: 'Ditolak',
        className: 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-800 dark:bg-rose-950/60 dark:text-rose-300',
    },
    selesai: {
        label: 'Selesai',
        className: 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300',
    },
};

export function LegalizationStatusBadge({ status }: { status: string | null | undefined }) {
    if (!status || !(status in STATUS_META)) {
        return <Badge variant="outline">{status || '-'}</Badge>;
    }

    const meta = STATUS_META[status as LegalizationStatusCode];

    return (
        <Badge variant="outline" className={meta.className}>
            {meta.label}
        </Badge>
    );
}
