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
                'relative overflow-hidden rounded-2xl bg-gradient-to-br from-[#0A3A5C] via-[#12618F] to-[#08A9E8] p-5 text-white shadow-[0_12px_32px_rgba(18,97,143,0.18)] sm:p-6 md:p-7',
                className,
            )}
        >
            <div
                aria-hidden="true"
                className="pointer-events-none absolute -top-16 -right-12 h-48 w-48 rounded-full bg-white/10 blur-2xl"
            />
            <div
                aria-hidden="true"
                className="pointer-events-none absolute -bottom-20 left-1/3 h-44 w-44 rounded-full bg-[#38C6FF]/20 blur-2xl"
            />

            <div className="relative z-10 flex flex-col justify-between gap-5 lg:flex-row lg:items-center">
                <div className="min-w-0 space-y-2">
                    {badges && <div className="flex flex-wrap items-center gap-2">{badges}</div>}
                    <h1 className="text-xl font-bold tracking-tight text-white sm:text-2xl lg:text-[26px]">
                        {title}
                    </h1>
                    <p className="max-w-2xl text-sm leading-relaxed text-sky-100/90">{description}</p>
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
                'group flex flex-col justify-between rounded-2xl border border-[#DDF4FF] bg-white p-4 shadow-[0_1px_2px_rgba(15,45,74,0.04),0_8px_20px_rgba(8,169,232,0.03)] transition-all duration-200 hover:-translate-y-0.5 hover:border-[#08A9E8]/40 hover:shadow-[0_10px_24px_rgba(8,169,232,0.09)] dark:border-sky-900/50 dark:bg-slate-900',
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
