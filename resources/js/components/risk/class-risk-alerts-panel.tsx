import { ClientPagination, useClientPagination } from '@/components/client-pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Link } from '@inertiajs/react';
import { Calculator, CheckCircle2, ClipboardCheck, ExternalLink, ShieldAlert, Users } from 'lucide-react';
import { useEffect, useState } from 'react';

export interface PreventiveActionInfo {
    priority: string;
    summary: string;
    steps: string[];
}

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
    n1_value?: number | null;
    n2_value?: number | null;
    n3_value?: number | null;
    n4_value?: number | null;
    w1_value?: number;
    w2_value?: number;
    w3_value?: number;
    w4_value?: number;
    contrib_c1?: number | null;
    contrib_c2?: number | null;
    contrib_c3?: number | null;
    contrib_c4?: number | null;
    normalization_bounds?: {
        c1_min?: number;
        c1_max?: number;
        c2_min?: number;
        c2_max?: number;
        c3_min?: number;
        c3_max?: number;
        c4_min?: number;
        c4_max?: number;
    } | null;
    explanation?: string | null;
    reason_text?: string;
    preventive_action?: PreventiveActionInfo;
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
    rowTint: string;
    badgeClass: string;
    preventiveBadgeClass: string;
} {
    if (student.analysis_status === 'data_incomplete' || !student.risk_category) {
        return {
            label: 'Belum Lengkap',
            rowTint: 'bg-slate-50/70 dark:bg-slate-900/40',
            badgeClass: 'bg-slate-500 text-white hover:bg-slate-500',
            preventiveBadgeClass: 'border-slate-300 bg-slate-100 text-slate-700',
        };
    }

    if (student.risk_category === 'tinggi') {
        return {
            label: 'Bahaya',
            rowTint: 'bg-red-50/70 hover:bg-red-50 dark:bg-red-950/25',
            badgeClass: 'bg-red-600 text-white hover:bg-red-600',
            preventiveBadgeClass: 'border-red-200 bg-red-100/80 text-red-800',
        };
    }

    if (student.risk_category === 'sedang') {
        return {
            label: 'Warning',
            rowTint: 'bg-amber-50/65 hover:bg-amber-50 dark:bg-amber-950/25',
            badgeClass: 'bg-amber-500 text-white hover:bg-amber-500',
            preventiveBadgeClass: 'border-amber-200 bg-amber-100/80 text-amber-800',
        };
    }

    return {
        label: 'Aman',
        rowTint: 'bg-emerald-50/45 hover:bg-emerald-50/70 dark:bg-emerald-950/15',
        badgeClass: 'bg-emerald-600 text-white hover:bg-emerald-600',
        preventiveBadgeClass: 'border-emerald-200 bg-emerald-100/75 text-emerald-800',
    };
}

function groupKeyOf(group: ClassRiskAlertGroup): string {
    return `${group.unit_code}-${group.classroom_id ?? 'none'}`;
}

export function ClassRiskAlertsPanel({
    groups = [],
    title = 'Hasil Analisis & Preventif per Kelas',
    description = 'Pilih kelas untuk melihat tabel status risiko siswa (Bahaya, Warning, Aman) beserta tindakan preventifnya. Klik Preview Perhitungan untuk meninjau rincian angka AHP.',
}: {
    groups?: ClassRiskAlertGroup[];
    title?: string;
    description?: string;
    compact?: boolean;
}) {
    const [onlyAlerts, setOnlyAlerts] = useState(false);
    const [selectedClassKey, setSelectedClassKey] = useState<string>(() =>
        groups[0] ? groupKeyOf(groups[0]) : ''
    );
    const [previewStudent, setPreviewStudent] = useState<ClassRiskAlertStudent | null>(null);

    const visibleGroups = onlyAlerts
        ? groups.filter((g) => g.danger_count > 0 || g.warning_count > 0)
        : groups;

    useEffect(() => {
        if (visibleGroups.length === 0) {
            setSelectedClassKey('');
            return;
        }
        const stillExists = visibleGroups.some((g) => groupKeyOf(g) === selectedClassKey);
        if (!stillExists) {
            setSelectedClassKey(groupKeyOf(visibleGroups[0]));
        }
    }, [visibleGroups, selectedClassKey]);

    const activeGroup = visibleGroups.find((g) => groupKeyOf(g) === selectedClassKey) ?? visibleGroups[0] ?? null;

    const totalDanger = groups.reduce((sum, g) => sum + g.danger_count, 0);
    const totalWarning = groups.reduce((sum, g) => sum + g.warning_count, 0);
    const totalSafe = groups.reduce((sum, g) => sum + g.safe_count, 0);

    const activeStudents = activeGroup
        ? activeGroup.all_students ?? [
              ...activeGroup.danger_students,
              ...activeGroup.warning_students,
              ...(activeGroup.safe_students ?? []),
              ...(activeGroup.incomplete_students ?? []),
          ]
        : [];

    const classGridPagination = useClientPagination(visibleGroups, 8);
    const studentTablePagination = useClientPagination(activeStudents, 10);

    const previewSteps = previewStudent
        ? [
              {
                  code: 'C1',
                  name: 'Rata-rata Nilai Akademik',
                  raw: previewStudent.c1_value !== null ? previewStudent.c1_value.toFixed(2) : '-',
                  norm: previewStudent.n1_value ?? null,
                  weight: previewStudent.w1_value ?? 0,
                  contrib: previewStudent.contrib_c1 ?? null,
              },
              {
                  code: 'C2',
                  name: 'Penurunan Nilai Semester',
                  raw: previewStudent.c2_value !== null ? `${previewStudent.c2_value.toFixed(2)} poin` : '-',
                  norm: previewStudent.n2_value ?? null,
                  weight: previewStudent.w2_value ?? 0,
                  contrib: previewStudent.contrib_c2 ?? null,
              },
              {
                  code: 'C3',
                  name: 'Mapel di Bawah KKM',
                  raw: previewStudent.c3_value !== null ? `${previewStudent.c3_value.toFixed(1)}%` : '-',
                  norm: previewStudent.n3_value ?? null,
                  weight: previewStudent.w3_value ?? 0,
                  contrib: previewStudent.contrib_c3 ?? null,
              },
              {
                  code: 'C4',
                  name: 'Persentase Kehadiran',
                  raw: previewStudent.c4_value !== null ? `${previewStudent.c4_value.toFixed(1)}%` : '-',
                  norm: previewStudent.n4_value ?? null,
                  weight: previewStudent.w4_value ?? 0,
                  contrib: previewStudent.contrib_c4 ?? null,
              },
          ]
        : [];

    return (
        <>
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
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => setOnlyAlerts((v) => !v)}
                                className="h-7 text-xs"
                            >
                                {onlyAlerts ? `Semua Kelas (${groups.length})` : 'Fokus Bahaya/Warning'}
                            </Button>
                        )}
                    </div>
                </CardHeader>

                <CardContent className="space-y-4 pt-4">
                    {groups.length === 0 ? (
                        <div className="rounded-xl border border-dashed border-[#DDF4FF] bg-[#F4FAFD] p-6 text-center text-xs text-muted-foreground">
                            Belum ada hasil analisis pada pilihan ini. Klik <strong>Jalankan Analisis</strong> untuk memproses
                            data siswa.
                        </div>
                    ) : visibleGroups.length === 0 ? (
                        <div className="flex items-center justify-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50/70 p-6 text-xs text-emerald-800">
                            <CheckCircle2 className="h-4 w-4 text-emerald-600" />
                            <span>Tidak ada kelas dengan siswa berstatus Bahaya maupun Warning pada filter ini.</span>
                        </div>
                    ) : (
                        <>
                            {/* Selector Kelas Horizontal dalam Grid Rapi */}
                            <div className="grid grid-cols-1 gap-2 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4">
                                {classGridPagination.pageItems.map((group) => {
                                    const key = groupKeyOf(group);
                                    const isSelected = activeGroup && groupKeyOf(activeGroup) === key;
                                    return (
                                        <button
                                            key={key}
                                            type="button"
                                            onClick={() => setSelectedClassKey(key)}
                                            className={`flex flex-col justify-between gap-1.5 rounded-xl border p-3 text-left transition ${
                                                isSelected
                                                    ? 'border-[#08A9E8] bg-[#F4FAFD] ring-2 ring-[#08A9E8]/25'
                                                    : 'border-[#DDF4FF] bg-white hover:border-[#08A9E8]/40 hover:bg-[#F4FAFD]/50 dark:bg-slate-950/30'
                                            }`}
                                        >
                                            <div className="flex items-start justify-between gap-1.5">
                                                <div className="min-w-0">
                                                    <p className="truncate text-xs font-bold text-[#12618F] dark:text-sky-200">
                                                        {group.classroom_name}
                                                    </p>
                                                    <p className="text-[11px] text-muted-foreground">
                                                        {group.unit_code} • {group.total_students ?? group.total_analyzed} siswa
                                                    </p>
                                                </div>
                                            </div>
                                            <div className="flex flex-wrap gap-1 text-[10px]">
                                                {group.danger_count > 0 && (
                                                    <span className="rounded bg-red-600 px-1.5 py-0.5 font-semibold text-white">
                                                        {group.danger_count} Bahaya
                                                    </span>
                                                )}
                                                {group.warning_count > 0 && (
                                                    <span className="rounded bg-amber-500 px-1.5 py-0.5 font-semibold text-white">
                                                        {group.warning_count} Warning
                                                    </span>
                                                )}
                                                <span className="rounded bg-emerald-600 px-1.5 py-0.5 font-semibold text-white">
                                                    {group.safe_count} Aman
                                                </span>
                                            </div>
                                        </button>
                                    );
                                })}
                            </div>
                            {visibleGroups.length > 8 && (
                                <ClientPagination
                                    page={classGridPagination.page}
                                    totalPages={classGridPagination.totalPages}
                                    totalItems={classGridPagination.totalItems}
                                    startItem={classGridPagination.startItem}
                                    endItem={classGridPagination.endItem}
                                    onPageChange={classGridPagination.setPage}
                                    unitLabel="kelas"
                                />
                            )}

                            {/* Tabel Siswa Kelas Terpilih (Perhitungan Disembunyikan, Langsung Status + Preventif) */}
                            {activeGroup && (
                                <div className="space-y-2">
                                    <div className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-[#DDF4FF] bg-[#F4FAFD]/80 px-4 py-2.5 text-xs">
                                        <div>
                                            <span className="font-bold text-[#12618F]">{activeGroup.classroom_name}</span>
                                            <span className="ml-2 text-muted-foreground">
                                                ({activeGroup.unit_code} — {activeStudents.length} siswa)
                                            </span>
                                        </div>
                                        <span className="text-[11px] text-muted-foreground">
                                            Angka perhitungan disembunyikan agar mudah dibaca; klik <strong>Preview Perhitungan</strong> untuk rincian.
                                        </span>
                                    </div>

                                    <Table>
                                        <TableHeader>
                                            <TableRow className="bg-[#DDF4FF]/70">
                                                <TableHead className="w-10 text-center">No</TableHead>
                                                <TableHead>Nama Siswa</TableHead>
                                                <TableHead className="w-28 text-center">Status</TableHead>
                                                <TableHead>Ringkasan Akademik &amp; Presensi</TableHead>
                                                <TableHead>Tindakan Preventif</TableHead>
                                                <TableHead className="w-40 text-right">Perhitungan</TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {studentTablePagination.pageItems.map((st, idx) => {
                                                const style = getStudentStatusStyle(st);
                                                return (
                                                    <TableRow key={st.assessment_id} className={style.rowTint}>
                                                        <TableCell className="text-center font-mono text-xs text-muted-foreground">
                                                            {studentTablePagination.startItem + idx}
                                                        </TableCell>
                                                        <TableCell>
                                                            <div className="font-semibold text-[#0F2D4A] dark:text-slate-100">
                                                                {st.full_name}
                                                            </div>
                                                            <div className="font-mono text-[11px] text-muted-foreground">
                                                                NIS: {st.nis}
                                                            </div>
                                                        </TableCell>
                                                        <TableCell className="text-center">
                                                            <Badge className={`${style.badgeClass} text-[11px]`}>
                                                                {style.label}
                                                            </Badge>
                                                        </TableCell>
                                                        <TableCell className="max-w-xs text-xs">
                                                            {st.analysis_status !== 'data_incomplete' ? (
                                                                <div className="space-y-0.5 text-slate-700 dark:text-slate-300">
                                                                    <div>
                                                                        Rata-rata:{' '}
                                                                        <strong>
                                                                            {st.c1_value !== null ? st.c1_value.toFixed(1) : '-'}
                                                                        </strong>{' '}
                                                                        •{' '}
                                                                        {st.c2_value !== null && st.c2_value > 0 ? (
                                                                            <span className="text-rose-700">
                                                                                Turun {st.c2_value.toFixed(1)} poin
                                                                            </span>
                                                                        ) : (
                                                                            'Nilai stabil'
                                                                        )}
                                                                    </div>
                                                                    <div className="text-[11px] text-muted-foreground">
                                                                        &lt; KKM:{' '}
                                                                        <strong>
                                                                            {st.c3_value !== null ? `${st.c3_value.toFixed(0)}%` : '-'}
                                                                        </strong>{' '}
                                                                        • Hadir:{' '}
                                                                        <strong>
                                                                            {st.c4_value !== null ? `${st.c4_value.toFixed(1)}%` : '-'}
                                                                        </strong>
                                                                    </div>
                                                                </div>
                                                            ) : (
                                                                <span className="text-[11px] text-amber-800">{st.reason_text}</span>
                                                            )}
                                                        </TableCell>
                                                        <TableCell className="max-w-sm text-xs">
                                                            {st.preventive_action ? (
                                                                <div className="space-y-1">
                                                                    <Badge
                                                                        variant="outline"
                                                                        className={`${style.preventiveBadgeClass} text-[10px] font-semibold`}
                                                                    >
                                                                        {st.preventive_action.priority}
                                                                    </Badge>
                                                                    <p className="leading-snug text-slate-700 dark:text-slate-300">
                                                                        {st.preventive_action.summary}
                                                                    </p>
                                                                </div>
                                                            ) : (
                                                                <span className="text-muted-foreground">{st.reason_text || '-'}</span>
                                                            )}
                                                        </TableCell>
                                                        <TableCell className="text-right">
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="outline"
                                                                onClick={() => setPreviewStudent(st)}
                                                                className="h-8 border-[#08A9E8]/40 bg-white text-xs text-[#12618F] hover:bg-[#DDF4FF]/50"
                                                            >
                                                                <Calculator className="mr-1.5 h-3.5 w-3.5 text-[#08A9E8]" />
                                                                Preview Perhitungan
                                                            </Button>
                                                        </TableCell>
                                                    </TableRow>
                                                );
                                            })}
                                        </TableBody>
                                    </Table>
                                    <ClientPagination
                                        page={studentTablePagination.page}
                                        totalPages={studentTablePagination.totalPages}
                                        totalItems={studentTablePagination.totalItems}
                                        startItem={studentTablePagination.startItem}
                                        endItem={studentTablePagination.endItem}
                                        pageSize={studentTablePagination.pageSize}
                                        onPageChange={studentTablePagination.setPage}
                                        onPageSizeChange={studentTablePagination.setPageSize}
                                        unitLabel="siswa"
                                    />
                                </div>
                            )}
                        </>
                    )}
                </CardContent>
            </Card>

            {/* Modal Preview Perhitungan Matematis & Langkah Preventif */}
            <Dialog open={previewStudent !== null} onOpenChange={(open) => !open && setPreviewStudent(null)}>
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                    {previewStudent && (() => {
                        const style = getStudentStatusStyle(previewStudent);
                        return (
                            <>
                                <DialogHeader>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Badge className={style.badgeClass}>{style.label}</Badge>
                                        {previewStudent.risk_score !== null && (
                                            <Badge variant="outline" className="font-mono text-xs text-[#12618F]">
                                                Skor Akhir: {previewStudent.risk_score.toFixed(4)}
                                            </Badge>
                                        )}
                                    </div>
                                    <DialogTitle className="pt-1 text-[#0F2D4A]">
                                        Preview Perhitungan — {previewStudent.full_name}
                                    </DialogTitle>
                                    <DialogDescription>
                                        NIS: {previewStudent.nis} • {previewStudent.unit_code} • {previewStudent.classroom_name}
                                    </DialogDescription>
                                </DialogHeader>

                                <div className="space-y-4">
                                    {/* Rincian Perhitungan Matematis */}
                                    <div className="space-y-2">
                                        <h4 className="flex items-center gap-1.5 text-xs font-bold tracking-wider text-[#12618F] uppercase">
                                            <Calculator className="h-3.5 w-3.5 text-[#08A9E8]" />
                                            Rincian Perhitungan AHP &amp; Normalisasi
                                        </h4>
                                        {previewStudent.analysis_status === 'data_incomplete' ? (
                                            <div className="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">
                                                {previewStudent.reason_text}
                                            </div>
                                        ) : (
                                            <div className="overflow-x-auto">
                                                <Table>
                                                    <TableHeader>
                                                        <TableRow className="bg-[#DDF4FF]/60">
                                                            <TableHead>Kriteria</TableHead>
                                                            <TableHead className="text-right">Nilai Asli</TableHead>
                                                            <TableHead className="text-right">Normalisasi (0–1)</TableHead>
                                                            <TableHead className="text-right">Bobot AHP</TableHead>
                                                            <TableHead className="text-right">Kontribusi</TableHead>
                                                        </TableRow>
                                                    </TableHeader>
                                                    <TableBody>
                                                        {previewSteps.map((step) => (
                                                            <TableRow key={step.code}>
                                                                <TableCell className="text-xs">
                                                                    <span className="font-bold text-[#12618F]">{step.code}</span>{' '}
                                                                    — {step.name}
                                                                </TableCell>
                                                                <TableCell className="text-right font-mono text-xs font-semibold">
                                                                    {step.raw}
                                                                </TableCell>
                                                                <TableCell className="text-right font-mono text-xs">
                                                                    {step.norm !== null ? step.norm.toFixed(4) : '-'}
                                                                </TableCell>
                                                                <TableCell className="text-right font-mono text-xs text-muted-foreground">
                                                                    {(step.weight * 100).toFixed(1)}% ({step.weight.toFixed(4)})
                                                                </TableCell>
                                                                <TableCell className="text-right font-mono text-xs font-semibold text-[#0F2D4A]">
                                                                    {step.contrib !== null ? step.contrib.toFixed(4) : '-'}
                                                                </TableCell>
                                                            </TableRow>
                                                        ))}
                                                        <TableRow className="bg-[#F4FAFD] font-bold">
                                                            <TableCell colSpan={4} className="text-right text-xs text-[#12618F]">
                                                                Total Skor Risiko (Jumlah Kontribusi)
                                                            </TableCell>
                                                            <TableCell className="text-right font-mono text-sm text-[#0F2D4A]">
                                                                {previewStudent.risk_score !== null
                                                                    ? previewStudent.risk_score.toFixed(4)
                                                                    : '-'}
                                                            </TableCell>
                                                        </TableRow>
                                                    </TableBody>
                                                </Table>
                                            </div>
                                        )}
                                        <p className="text-[11px] text-muted-foreground">
                                            Kategori: <strong>Aman</strong> (0,0000 – 0,3333) •{' '}
                                            <strong>Warning</strong> (0,3334 – 0,6667) •{' '}
                                            <strong>Bahaya</strong> (0,6668 – 1,0000)
                                        </p>
                                    </div>

                                    {/* Tindakan Preventif Terstruktur */}
                                    {previewStudent.preventive_action && (
                                        <div className="space-y-2 rounded-xl border border-[#DDF4FF] bg-[#F4FAFD] p-3.5">
                                            <div className="flex items-center justify-between gap-2">
                                                <h4 className="flex items-center gap-1.5 text-xs font-bold tracking-wider text-[#12618F] uppercase">
                                                    {previewStudent.risk_category === 'tinggi' ? (
                                                        <ShieldAlert className="h-4 w-4 text-red-600" />
                                                    ) : (
                                                        <ClipboardCheck className="h-4 w-4 text-[#08A9E8]" />
                                                    )}
                                                    Tindakan Preventif Disarankan
                                                </h4>
                                                <Badge variant="outline" className={style.preventiveBadgeClass}>
                                                    {previewStudent.preventive_action.priority}
                                                </Badge>
                                            </div>
                                            <p className="text-xs font-medium text-[#0F2D4A]">
                                                {previewStudent.preventive_action.summary}
                                            </p>
                                            <ol className="list-decimal space-y-1 pl-4 text-xs text-slate-700">
                                                {previewStudent.preventive_action.steps.map((s, i) => (
                                                    <li key={i}>{s}</li>
                                                ))}
                                            </ol>
                                        </div>
                                    )}
                                </div>

                                <DialogFooter className="gap-2 sm:justify-between">
                                    <Button asChild size="sm" variant="outline">
                                        <Link href={route('risk.show', previewStudent.assessment_id)}>
                                            <ExternalLink className="mr-1.5 h-3.5 w-3.5 text-[#08A9E8]" />
                                            Halaman Detail &amp; Cetak
                                        </Link>
                                    </Button>
                                    <Button type="button" size="sm" onClick={() => setPreviewStudent(null)}>
                                        Tutup
                                    </Button>
                                </DialogFooter>
                            </>
                        );
                    })()}
                </DialogContent>
            </Dialog>
        </>
    );
}
