import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Link } from '@inertiajs/react';
import { CheckCircle2, ChevronDown, ChevronRight, Eye, Users } from 'lucide-react';
import { useState } from 'react';

export interface ClassRiskAlertStudent {
    assessment_id: number;
    student_id: number;
    nis: string;
    full_name: string;
    classroom_name?: string;
    unit_code?: string;
    analysis_status?: string;
    risk_score: number | null;
    risk_category: string | null;
    c1_value: number | null;
    c2_value: number | null;
    c3_value: number | null;
    c4_value: number | null;
    reason_text?: string;
}

export interface ClassRiskAlertGroup {
    classroom_id: number | null;
    classroom_name: string;
    unit_code: string;
    unit_name: string;
    danger_students: ClassRiskAlertStudent[];
    warning_students: ClassRiskAlertStudent[];
    safe_students?: ClassRiskAlertStudent[];
    incomplete_students?: ClassRiskAlertStudent[];
    all_students?: ClassRiskAlertStudent[];
    danger_count: number;
    warning_count: number;
    safe_count: number;
    incomplete_count: number;
    total_analyzed: number;
    total_students?: number;
}

function getStudentStatusStyle(student: ClassRiskAlertStudent): {
    label: string;
    rowClass: string;
    badgeClass: string;
} {
    if (student.analysis_status === 'data_incomplete' || !student.risk_category) {
        return {
            label: 'Data Kurang',
            rowClass: 'border-l-4 border-l-slate-400 bg-slate-50/90 dark:bg-slate-900/60',
            badgeClass: 'bg-slate-500 text-white hover:bg-slate-500',
        };
    }

    if (student.risk_category === 'tinggi') {
        return {
            label: 'Bahaya',
            rowClass: 'border-l-4 border-l-red-500 bg-red-50/75 dark:bg-red-950/30',
            badgeClass: 'bg-red-600 text-white hover:bg-red-600',
        };
    }

    if (student.risk_category === 'sedang') {
        return {
            label: 'Warning',
            rowClass: 'border-l-4 border-l-amber-400 bg-amber-50/80 dark:bg-amber-950/30',
            badgeClass: 'bg-amber-500 text-white hover:bg-amber-500',
        };
    }

    return {
        label: 'Aman',
        rowClass: 'border-l-4 border-l-emerald-500 bg-emerald-50/75 dark:bg-emerald-950/30',
        badgeClass: 'bg-emerald-600 text-white hover:bg-emerald-600',
    };
}

export function ClassRiskAlertsPanel({
    groups = [],
    title = 'Daftar Risiko Siswa per Kelas',
    description = 'Klik nama kelas untuk melihat semua siswa beserta warna status: Merah (Bahaya), Kuning (Warning), dan Hijau (Aman).',
}: {
    groups?: ClassRiskAlertGroup[];
    title?: string;
    description?: string;
    compact?: boolean;
}) {
    const [onlyAlerts, setOnlyAlerts] = useState(false);
    const [expandedKeys, setExpandedKeys] = useState<Record<string, boolean>>({});

    const visibleGroups = onlyAlerts
        ? groups.filter((g) => g.danger_count > 0 || g.warning_count > 0)
        : groups;

    const totalDanger = groups.reduce((sum, g) => sum + g.danger_count, 0);
    const totalWarning = groups.reduce((sum, g) => sum + g.warning_count, 0);
    const totalSafe = groups.reduce((sum, g) => sum + g.safe_count, 0);
    const anyExpanded = visibleGroups.some((g) => expandedKeys[`${g.unit_code}-${g.classroom_id ?? 'none'}`]);

    const toggleClass = (key: string) => {
        setExpandedKeys((prev) => ({ ...prev, [key]: !prev[key] }));
    };

    const toggleExpandAll = () => {
        if (anyExpanded) {
            setExpandedKeys({});
            return;
        }
        const next: Record<string, boolean> = {};
        visibleGroups.forEach((g) => {
            next[`${g.unit_code}-${g.classroom_id ?? 'none'}`] = true;
        });
        setExpandedKeys(next);
    };

    return (
        <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs dark:border-sky-900/60 dark:bg-slate-900">
            <CardHeader className="flex flex-col gap-3 border-b border-[#DDF4FF]/80 pb-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <CardTitle className="flex items-center gap-2 text-base text-[#12618F] dark:text-sky-200">
                        <Users className="h-5 w-5 text-[#08A9E8]" />
                        <span>{title}</span>
                    </CardTitle>
                    <CardDescription className="mt-0.5">{description}</CardDescription>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <Badge className="bg-red-600 text-white hover:bg-red-600">Bahaya: {totalDanger}</Badge>
                    <Badge className="bg-amber-500 text-white hover:bg-amber-500">Warning: {totalWarning}</Badge>
                    <Badge className="bg-emerald-600 text-white hover:bg-emerald-600">Aman: {totalSafe}</Badge>
                    {groups.length > 0 && (
                        <>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => setOnlyAlerts((v) => !v)}
                                className="h-7 text-xs"
                            >
                                {onlyAlerts ? `Semua Kelas (${groups.length})` : 'Hanya Bahaya/Warning'}
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={toggleExpandAll}
                                className="h-7 text-xs"
                            >
                                {anyExpanded ? 'Tutup Semua' : 'Buka Semua'}
                            </Button>
                        </>
                    )}
                </div>
            </CardHeader>
            <CardContent className="pt-4">
                {groups.length === 0 ? (
                    <div className="rounded-xl border border-dashed border-[#DDF4FF] bg-[#F4FAFD] p-6 text-center text-xs text-muted-foreground">
                        Belum ada hasil analisis pada pilihan ini. Klik <strong>Jalankan Analisis</strong> untuk memproses
                        data siswa.
                    </div>
                ) : visibleGroups.length === 0 ? (
                    <div className="flex items-center justify-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50/70 p-6 text-xs text-emerald-800">
                        <CheckCircle2 className="h-4 w-4 text-emerald-600" />
                        <span>Tidak ada siswa berstatus Bahaya maupun Warning pada filter ini.</span>
                    </div>
                ) : (
                    <div className="space-y-2.5">
                        {visibleGroups.map((group) => {
                            const key = `${group.unit_code}-${group.classroom_id ?? 'none'}`;
                            const isOpen = Boolean(expandedKeys[key]);
                            const students =
                                group.all_students ??
                                [
                                    ...group.danger_students,
                                    ...group.warning_students,
                                    ...(group.safe_students ?? []),
                                    ...(group.incomplete_students ?? []),
                                ];
                            const studentTotal = group.total_students ?? students.length;

                            return (
                                <div
                                    key={key}
                                    className="overflow-hidden rounded-xl border border-[#DDF4FF] bg-white dark:border-sky-900/50 dark:bg-slate-950/40"
                                >
                                    <button
                                        type="button"
                                        onClick={() => toggleClass(key)}
                                        className="flex w-full flex-wrap items-center justify-between gap-2 bg-[#F4FAFD]/80 px-4 py-3 text-left transition hover:bg-[#DDF4FF]/50"
                                    >
                                        <div className="flex items-center gap-2.5">
                                            {isOpen ? (
                                                <ChevronDown className="h-4 w-4 shrink-0 text-[#08A9E8]" />
                                            ) : (
                                                <ChevronRight className="h-4 w-4 shrink-0 text-[#12618F]" />
                                            )}
                                            <div>
                                                <p className="text-sm font-semibold text-[#12618F] dark:text-sky-200">
                                                    {group.classroom_name}
                                                </p>
                                                <p className="text-[11px] text-muted-foreground">
                                                    {group.unit_code} • {studentTotal} siswa di kelas
                                                </p>
                                            </div>
                                        </div>

                                        <div className="flex flex-wrap items-center gap-1.5 text-[11px]">
                                            {group.danger_count > 0 && (
                                                <Badge className="bg-red-600 text-white hover:bg-red-600">
                                                    {group.danger_count} Bahaya
                                                </Badge>
                                            )}
                                            {group.warning_count > 0 && (
                                                <Badge className="bg-amber-500 text-white hover:bg-amber-500">
                                                    {group.warning_count} Warning
                                                </Badge>
                                            )}
                                            <Badge className="bg-emerald-600 text-white hover:bg-emerald-600">
                                                {group.safe_count} Aman
                                            </Badge>
                                            {group.incomplete_count > 0 && (
                                                <Badge variant="outline" className="border-slate-300 text-slate-600">
                                                    {group.incomplete_count} Belum Lengkap
                                                </Badge>
                                            )}
                                        </div>
                                    </button>

                                    {isOpen && (
                                        <div className="divide-y divide-slate-100 border-t border-[#DDF4FF] dark:divide-slate-800">
                                            {students.map((st, idx) => {
                                                const style = getStudentStatusStyle(st);
                                                return (
                                                    <div
                                                        key={st.assessment_id}
                                                        className={`flex flex-col gap-2 px-4 py-3 text-xs sm:flex-row sm:items-center sm:justify-between ${style.rowClass}`}
                                                    >
                                                        <div className="min-w-0 space-y-1">
                                                            <div className="flex flex-wrap items-center gap-2">
                                                                <span className="font-mono text-[11px] text-muted-foreground">
                                                                    {idx + 1}.
                                                                </span>
                                                                <span className="text-sm font-semibold text-[#0F2D4A] dark:text-slate-100">
                                                                    {st.full_name}
                                                                </span>
                                                                <span className="text-[11px] text-muted-foreground">
                                                                    ({st.nis})
                                                                </span>
                                                                <Badge className={`${style.badgeClass} text-[11px]`}>
                                                                    {style.label}
                                                                </Badge>
                                                            </div>

                                                            {st.analysis_status !== 'data_incomplete' && (
                                                                <div className="flex flex-wrap gap-x-3 gap-y-0.5 text-[11px] text-slate-700 dark:text-slate-300">
                                                                    <span>
                                                                        Rata-rata:{' '}
                                                                        <strong>
                                                                            {st.c1_value !== null ? st.c1_value.toFixed(1) : '-'}
                                                                        </strong>
                                                                    </span>
                                                                    <span>
                                                                        Turun:{' '}
                                                                        <strong>
                                                                            {st.c2_value !== null
                                                                                ? `${st.c2_value.toFixed(1)} poin`
                                                                                : '-'}
                                                                        </strong>
                                                                    </span>
                                                                    <span>
                                                                        &lt; KKM:{' '}
                                                                        <strong>
                                                                            {st.c3_value !== null ? `${st.c3_value.toFixed(0)}%` : '-'}
                                                                        </strong>
                                                                    </span>
                                                                    <span>
                                                                        Presensi:{' '}
                                                                        <strong>
                                                                            {st.c4_value !== null ? `${st.c4_value.toFixed(1)}%` : '-'}
                                                                        </strong>
                                                                    </span>
                                                                </div>
                                                            )}

                                                            {st.reason_text && (
                                                                <p className="text-[11px] leading-relaxed text-slate-600 dark:text-slate-400">
                                                                    {st.reason_text}
                                                                </p>
                                                            )}
                                                        </div>

                                                        <div className="flex shrink-0 items-center gap-2 self-end sm:self-center">
                                                            {st.risk_score !== null && (
                                                                <span className="rounded-md border border-slate-200 bg-white px-2 py-1 font-mono text-[11px] font-semibold text-[#0F2D4A]">
                                                                    Skor {st.risk_score.toFixed(3)}
                                                                </span>
                                                            )}
                                                            <Button
                                                                asChild
                                                                size="sm"
                                                                variant="outline"
                                                                className="h-7 bg-white px-2 text-xs"
                                                            >
                                                                <Link href={route('risk.show', st.assessment_id)}>
                                                                    <Eye className="mr-1 h-3.5 w-3.5 text-[#08A9E8]" />
                                                                    Detail
                                                                </Link>
                                                            </Button>
                                                        </div>
                                                    </div>
                                                );
                                            })}
                                        </div>
                                    )}
                                </div>
                            );
                        })}
                    </div>
                )}
            </CardContent>
        </Card>
    );
}
