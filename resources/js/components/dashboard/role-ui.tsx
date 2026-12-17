import { cn } from '@/lib/utils';
import { type LucideIcon } from 'lucide-react';
import { type ReactNode } from 'react';

interface RoleHeroBannerProps {
    badges?: ReactNode;
    title: string;
    description: string;
    actions?: ReactNode;
    className?: string;
}

/**
 * Reusable Yayasan Pendidikan Putra Harapan gradient hero banner for role dashboards and hubs.
 */
export function RoleHeroBanner({ badges, title, description, actions, className }: RoleHeroBannerProps) {
    return (
        <section
            className={cn(
                'relative overflow-hidden rounded-2xl border border-[#12618F]/30 border-l-4 border-l-[#08A9E8] bg-[#0F2D4A] p-4 text-white shadow-sm sm:p-5 md:px-6 md:py-5 dark:border-slate-800 dark:border-l-[#08A9E8] dark:bg-slate-900',
                className,
            )}
        >
            <div className="flex flex-col justify-between gap-4 lg:flex-row lg:items-center">
                <div className="min-w-0 space-y-1.5">
                    {badges && <div className="flex flex-wrap items-center gap-2">{badges}</div>}
                    <h1 className="text-lg font-bold tracking-tight text-white sm:text-xl lg:text-2xl">
                        {title}
                    </h1>
                    <p className="max-w-2xl text-xs leading-relaxed text-sky-100/85 sm:text-sm">{description}</p>
                </div>

                {actions && <div className="flex flex-col gap-2 sm:flex-row sm:flex-wrap lg:shrink-0">{actions}</div>}
            </div>
        </section>
    );
}

interface KpiStatCardProps {
    label: string;
    value: string | number;
    hint?: string;
    icon: LucideIcon;
    tone?: 'sky' | 'navy' | 'emerald' | 'amber' | 'violet';
    className?: string;
}

const TONE_CLASSES: Record<NonNullable<KpiStatCardProps['tone']>, { iconBox: string; valueText: string }> = {
    sky: {
        iconBox: 'bg-[#DDF4FF] text-[#08A9E8] dark:bg-sky-950/70 dark:text-sky-300',
        valueText: 'text-[#08A9E8] dark:text-sky-300',
    },
    navy: {
        iconBox: 'bg-sky-100 text-[#12618F] dark:bg-slate-800 dark:text-sky-200',
        valueText: 'text-[#0F2D4A] dark:text-slate-100',
    },
    emerald: {
        iconBox: 'bg-emerald-50 text-emerald-600 dark:bg-emerald-950/60 dark:text-emerald-300',
        valueText: 'text-emerald-700 dark:text-emerald-300',
    },
    amber: {
        iconBox: 'bg-amber-50 text-amber-600 dark:bg-amber-950/60 dark:text-amber-300',
        valueText: 'text-amber-700 dark:text-amber-300',
    },
    violet: {
        iconBox: 'bg-indigo-50 text-indigo-600 dark:bg-indigo-950/60 dark:text-indigo-300',
        valueText: 'text-indigo-700 dark:text-indigo-300',
    },
};

/**
 * Responsive KPI summary card with balanced mobile/desktop proportions.
 */
export function KpiStatCard({ label, value, hint, icon: Icon, tone = 'navy', className }: KpiStatCardProps) {
    const palette = TONE_CLASSES[tone];

    return (
        <div
            className={cn(
                'flex flex-col justify-between rounded-xl border border-[#DDF4FF] bg-white p-4 shadow-xs transition-colors hover:border-[#08A9E8]/50 dark:border-slate-800 dark:bg-slate-900 dark:hover:border-sky-700',
                className,
            )}
        >
            <div className="flex items-start justify-between gap-2">
                <p className="text-xs font-medium text-[#5B738B] dark:text-slate-400">{label}</p>
                <span className={cn('flex h-8 w-8 shrink-0 items-center justify-center rounded-xl', palette.iconBox)}>
                    <Icon className="h-4 w-4" />
                </span>
            </div>
            <div className="mt-3">
                <p className={cn('text-2xl font-bold tracking-tight', palette.valueText)}>{value}</p>
                {hint && <p className="mt-0.5 truncate text-[11px] text-[#5B738B] dark:text-slate-400">{hint}</p>}
            </div>
        </div>
    );
}
