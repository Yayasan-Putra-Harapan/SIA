interface BarItem {
    label: string;
    value: number;
    valueLabel?: string;
}

export function HorizontalBarChart({
    items,
    emptyText = 'Belum ada data tersedia untuk periode ini.',
    maxValue,
    barColorClass = 'bg-gradient-to-r from-[#12618F] to-[#08A9E8]',
}: {
    items: BarItem[];
    emptyText?: string;
    maxValue?: number;
    barColorClass?: string;
}) {
    if (items.length === 0) {
        return (
            <div className="rounded-xl border border-dashed border-[#DDF4FF] bg-[#F4FAFD] p-6 text-center text-xs text-[#5B738B] dark:border-sky-900/50 dark:bg-slate-900/50 dark:text-slate-400">
                {emptyText}
            </div>
        );
    }

    const peak = maxValue ?? Math.max(...items.map((i) => i.value), 1);

    return (
        <div className="space-y-3.5">
            {items.map((item, idx) => {
                const widthPct = peak > 0 ? Math.min(100, (item.value / peak) * 100) : 0;

                return (
                    <div key={`${item.label}-${idx}`} className="group space-y-1.5 text-xs">
                        <div className="flex items-center justify-between gap-2">
                            <span className="truncate font-semibold text-[#0F2D4A] dark:text-slate-200">{item.label}</span>
                            <span className="shrink-0 rounded-md bg-[#F4FAFD] px-2 py-0.5 font-mono font-semibold text-[#12618F] dark:bg-slate-800 dark:text-sky-300">
                                {item.valueLabel ?? item.value}
                            </span>
                        </div>
                        <div className="h-2.5 w-full overflow-hidden rounded-full bg-[#DDF4FF] dark:bg-slate-800">
                            <div
                                className={`h-full rounded-full ${barColorClass} transition-all duration-500`}
                                style={{ width: `${widthPct}%` }}
                            />
                        </div>
                    </div>
                );
            })}
        </div>
    );
}

export function RiskDonutChart({
    low,
    medium,
    high,
}: {
    low: number;
    medium: number;
    high: number;
}) {
    const total = low + medium + high;

    if (total === 0) {
        return (
            <div className="rounded-xl border border-dashed border-[#DDF4FF] bg-[#F4FAFD] p-6 text-center text-xs text-muted-foreground">
                Belum ada siswa dengan hasil analisis Risk Scoring valid pada periode ini.
            </div>
        );
    }

    const radius = 44;
    const circumference = 2 * Math.PI * radius;
    const lowLen = (low / total) * circumference;
    const medLen = (medium / total) * circumference;
    const highLen = (high / total) * circumference;

    return (
        <div className="flex flex-wrap items-center justify-center gap-6">
            <div className="relative h-32 w-32">
                <svg viewBox="0 0 120 120" className="h-full w-full -rotate-90">
                    <circle
                        cx="60"
                        cy="60"
                        r={radius}
                        fill="transparent"
                        stroke="#E2E8F0"
                        strokeWidth="16"
                    />
                    <circle
                        cx="60"
                        cy="60"
                        r={radius}
                        fill="transparent"
                        stroke="#10B981"
                        strokeWidth="16"
                        strokeDasharray={`${lowLen} ${circumference}`}
                        strokeDashoffset={0}
                    />
                    <circle
                        cx="60"
                        cy="60"
                        r={radius}
                        fill="transparent"
                        stroke="#F59E0B"
                        strokeWidth="16"
                        strokeDasharray={`${medLen} ${circumference}`}
                        strokeDashoffset={-lowLen}
                    />
                    <circle
                        cx="60"
                        cy="60"
                        r={radius}
                        fill="transparent"
                        stroke="#EF4444"
                        strokeWidth="16"
                        strokeDasharray={`${highLen} ${circumference}`}
                        strokeDashoffset={-(lowLen + medLen)}
                    />
                </svg>
                <div className="absolute inset-0 flex flex-col items-center justify-center text-center">
                    <span className="text-xl font-bold text-[#12618F] dark:text-slate-100">{total}</span>
                    <span className="text-[10px] text-muted-foreground">Dianalisis</span>
                </div>
            </div>

            <div className="space-y-2 text-xs">
                <div className="flex items-center gap-2">
                    <span className="h-3 w-3 rounded-full bg-emerald-500" />
                    <span>Risiko Rendah:</span>
                    <strong className="ml-auto">{low}</strong>
                </div>
                <div className="flex items-center gap-2">
                    <span className="h-3 w-3 rounded-full bg-amber-500" />
                    <span>Risiko Sedang:</span>
                    <strong className="ml-auto">{medium}</strong>
                </div>
                <div className="flex items-center gap-2">
                    <span className="h-3 w-3 rounded-full bg-rose-500" />
                    <span>Risiko Tinggi:</span>
                    <strong className="ml-auto">{high}</strong>
                </div>
            </div>
        </div>
    );
}
