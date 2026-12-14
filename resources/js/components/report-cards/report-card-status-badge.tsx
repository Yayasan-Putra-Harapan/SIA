import { Badge } from '@/components/ui/badge';

export function ReportCardStatusBadge({ status, label }: { status: string; label?: string }) {
    const fallbackLabels: Record<string, string> = {
        belum_lengkap: 'Belum Lengkap',
        draft: 'Draft',
        siap_diterbitkan: 'Siap Diterbitkan',
        diterbitkan: 'Diterbitkan',
    };

    const classMap: Record<string, string> = {
        belum_lengkap: 'border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-800 dark:bg-amber-950/60 dark:text-amber-200',
        draft: 'border-slate-300 bg-slate-100 text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200',
        siap_diterbitkan: 'border-[#08A9E8]/40 bg-[#DDF4FF] text-[#12618F] dark:border-sky-800 dark:bg-sky-950 dark:text-sky-200',
        diterbitkan: 'border-emerald-300 bg-emerald-50 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200',
    };

    return (
        <Badge variant="outline" className={classMap[status] ?? ''}>
            {label ?? fallbackLabels[status] ?? status}
        </Badge>
    );
}
