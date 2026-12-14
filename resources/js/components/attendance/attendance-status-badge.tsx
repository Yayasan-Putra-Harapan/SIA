import { Badge } from '@/components/ui/badge';

export type AttendanceStatusCode = 'hadir' | 'sakit' | 'izin' | 'alpa';

const STATUS_META: Record<AttendanceStatusCode, { label: string; className: string }> = {
    hadir: {
        label: 'Hadir',
        className: 'border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300',
    },
    sakit: {
        label: 'Sakit',
        className: 'border-amber-200 bg-amber-50 text-amber-700 dark:border-amber-800 dark:bg-amber-950/60 dark:text-amber-300',
    },
    izin: {
        label: 'Izin',
        className: 'border-sky-200 bg-sky-50 text-sky-700 dark:border-sky-800 dark:bg-sky-950/60 dark:text-sky-300',
    },
    alpa: {
        label: 'Alpa',
        className: 'border-rose-200 bg-rose-50 text-rose-700 dark:border-rose-800 dark:bg-rose-950/60 dark:text-rose-300',
    },
};

export function AttendanceStatusBadge({ status }: { status: string | null | undefined }) {
    if (!status || !(status in STATUS_META)) {
        return (
            <Badge variant="outline" className="border-slate-200 bg-slate-50 text-slate-600 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300">
                Belum Diisi
            </Badge>
        );
    }

    const meta = STATUS_META[status as AttendanceStatusCode];

    return (
        <Badge variant="outline" className={meta.className}>
            {meta.label}
        </Badge>
    );
}

export function attendanceStatusLabel(status: string | null | undefined): string {
    if (!status || !(status in STATUS_META)) {
        return 'Belum Diisi';
    }

    return STATUS_META[status as AttendanceStatusCode].label;
}
