import { CalendarDays, Clock } from 'lucide-react';
import { useEffect, useState } from 'react';

export interface RealtimeState {
    now: Date;
    dayOfWeek: number; // 0=Minggu, 1=Senin .. 6=Sabtu
    dayName: string;
    dateLabel: string;
    shortDateLabel: string;
    timeLabel: string;
    currentMinutes: number;
}

function buildRealtimeState(date: Date): RealtimeState {
    const dayOfWeek = date.getDay();
    const dayNames = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    const dayName = dayNames[dayOfWeek] ?? 'Senin';

    const dateLabel = new Intl.DateTimeFormat('id-ID', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    }).format(date);

    const shortDateLabel = new Intl.DateTimeFormat('id-ID', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    }).format(date);

    const hh = String(date.getHours()).padStart(2, '0');
    const mm = String(date.getMinutes()).padStart(2, '0');
    const ss = String(date.getSeconds()).padStart(2, '0');

    return {
        now: date,
        dayOfWeek,
        dayName,
        dateLabel,
        shortDateLabel,
        timeLabel: `${hh}:${mm}:${ss}`,
        currentMinutes: date.getHours() * 60 + date.getMinutes(),
    };
}

export function useRealtimeClock(): RealtimeState {
    const [state, setState] = useState<RealtimeState>(() => buildRealtimeState(new Date()));

    useEffect(() => {
        const update = () => setState(buildRealtimeState(new Date()));
        update();
        const timer = window.setInterval(update, 1000);
        return () => window.clearInterval(timer);
    }, []);

    return state;
}

export function RealtimeClock({ variant = 'header' }: { variant?: 'header' | 'banner' }) {
    const { dateLabel, shortDateLabel, timeLabel } = useRealtimeClock();

    if (variant === 'banner') {
        return (
            <div className="inline-flex flex-wrap items-center gap-2.5 rounded-xl border border-[#DDF4FF] bg-[#F4FAFD] px-3.5 py-2 text-xs shadow-2xs dark:border-sky-900/60 dark:bg-slate-900">
                <span className="inline-flex items-center gap-1.5 font-medium text-[#12618F] dark:text-sky-200">
                    <CalendarDays className="h-3.5 w-3.5 text-[#08A9E8]" />
                    <span>{dateLabel}</span>
                </span>
                <span className="text-slate-300 dark:text-slate-700">|</span>
                <span className="inline-flex items-center gap-1.5 font-mono font-bold text-[#0F2D4A] tabular-nums dark:text-sky-100">
                    <Clock className="h-3.5 w-3.5 text-[#08A9E8]" />
                    <span>{timeLabel} WIB</span>
                </span>
            </div>
        );
    }

    return (
        <div
            className="hidden items-center gap-2 rounded-xl border border-[#DDF4FF] bg-[#F4FAFD]/90 px-2.5 py-1 text-xs text-[#0F2D4A] shadow-2xs sm:flex dark:border-sky-900/60 dark:bg-slate-900/90 dark:text-slate-100"
            title={dateLabel}
        >
            <CalendarDays className="hidden h-3.5 w-3.5 shrink-0 text-[#08A9E8] lg:block" />
            <span className="hidden truncate font-medium text-[#12618F] lg:inline dark:text-sky-200">
                {shortDateLabel}
            </span>
            <span className="hidden text-slate-300 lg:inline dark:text-slate-700">•</span>
            <Clock className="h-3.5 w-3.5 shrink-0 text-[#08A9E8]" />
            <span className="font-mono font-semibold tabular-nums">{timeLabel}</span>
            <span className="text-[10px] font-medium text-[#5B738B] dark:text-slate-400">WIB</span>
        </div>
    );
}
