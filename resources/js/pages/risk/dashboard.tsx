import { RoleHeroBanner } from '@/components/dashboard/role-ui';
import { FlashBanner } from '@/components/master-data/flash-banner';
import { ClassRiskAlertsPanel, type ClassRiskAlertGroup } from '@/components/risk/class-risk-alerts-panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type EducationUnitSummary } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, BarChart3, Play, Printer } from 'lucide-react';
import { useState } from 'react';

interface RiskDashboardProps {
    academicYears: Array<{
        id: number;
        name: string;
        semesters: Array<{ id: number; name: string; type: string }>;
    }>;
    units: EducationUnitSummary[];
    filters: {
        academic_year_id: number | null;
        semester_id: number | null;
        education_unit_id: string;
    };
    summary: {
        analyzed_count: number;
        low_count: number;
        medium_count: number;
        high_count: number;
        incomplete_count: number;
    };
    unitDistribution: Array<{
        unit_code: string;
        unit_name: string;
        total: number;
        rendah: number;
        sedang: number;
        tinggi: number;
    }>;
    classRiskAlerts: ClassRiskAlertGroup[];
    ahpStatus: {
        ready: boolean;
        message: string;
    };
    canRunAnalysis: boolean;
    isFoundationAdmin: boolean;
    isGuru?: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Analisis Risiko Siswa', href: '/risiko' }];

export default function RiskDashboard({
    academicYears,
    units,
    filters,
    summary,
    unitDistribution,
    classRiskAlerts,
    ahpStatus,
    canRunAnalysis,
    isFoundationAdmin,
    isGuru = false,
}: RiskDashboardProps) {
    const [yearId, setYearId] = useState(filters.academic_year_id ? String(filters.academic_year_id) : '');
    const [semesterId, setSemesterId] = useState(filters.semester_id ? String(filters.semester_id) : '');
    const [unitFilter, setUnitFilter] = useState(filters.education_unit_id || 'all');
    const [running, setRunning] = useState(false);

    const selectedYear = academicYears.find((y) => String(y.id) === yearId);
    const semesters = selectedYear?.semesters ?? [];
    const selectedSemester = semesters.find((s) => String(s.id) === semesterId);
    const selectedUnit = unitFilter !== 'all' ? units.find((u) => String(u.id) === unitFilter) : null;

    const applyFilter = (overrides: Record<string, string | undefined> = {}) => {
        const next = {
            academic_year_id: yearId,
            semester_id: semesterId,
            education_unit_id: unitFilter,
            ...overrides,
        };

        router.get(
            route('risk.dashboard'),
            {
                academic_year_id: next.academic_year_id || undefined,
                semester_id: next.semester_id || undefined,
                education_unit_id: next.education_unit_id !== 'all' ? next.education_unit_id : undefined,
            },
            { preserveState: true, replace: true }
        );
    };

    const handleRunAnalysis = () => {
        if (!ahpStatus.ready || !yearId || !semesterId) return;
        setRunning(true);

        const scopeType = isGuru
            ? 'teacher_assigned'
            : !isFoundationAdmin || (unitFilter !== 'all' && unitFilter !== '')
              ? 'unit'
              : 'foundation';

        router.post(
            route('risk.analyze.execute'),
            {
                scope_type: scopeType,
                academic_year_id: Number(yearId),
                semester_id: Number(semesterId),
                education_unit_id: !isGuru && unitFilter !== 'all' ? Number(unitFilter) : undefined,
            },
            {
                preserveScroll: true,
                onFinish: () => setRunning(false),
            }
        );
    };

    const printableRows = classRiskAlerts.flatMap((group) => {
        const list =
            group.all_students ??
            [
                ...group.danger_students,
                ...group.warning_students,
                ...(group.safe_students ?? []),
                ...(group.incomplete_students ?? []),
            ];

        return list.map((st) => ({
            ...st,
            classroom_name: st.classroom_name ?? group.classroom_name,
            unit_code: st.unit_code ?? group.unit_code,
        }));
    });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Analisis Risiko Siswa" />

            {/* Tampilan Layar Interaktif (Disembunyikan saat print) */}
            <div className="flex flex-1 flex-col gap-5 p-4 sm:gap-6 md:p-6 print:hidden">
                <FlashBanner />

                <RoleHeroBanner
                    badges={
                        <Badge className="flex items-center gap-1.5 border-0 bg-white/20 text-white backdrop-blur-xs">
                            <BarChart3 className="h-3.5 w-3.5" />
                            <span>{isGuru ? 'Analisis Risiko Kelas Ampuan' : 'Pemantauan Risiko Akademik'}</span>
                        </Badge>
                    }
                    title={isGuru ? 'Analisis Risiko Siswa Kelas Ampuan' : 'Analisis Risiko Penurunan Prestasi'}
                    description={
                        isGuru
                            ? 'Jalankan dan pantau status risiko khusus siswa pada kelas yang Anda ampu: Merah (Bahaya), Kuning (Warning), dan Hijau (Aman).'
                            : 'Pilih jenjang SD, SMP, atau SMA, jalankan analisis otomatis, dan pantau status setiap siswa di masing-masing kelas.'
                    }
                    actions={
                        <>
                            {canRunAnalysis && (
                                <Button
                                    type="button"
                                    disabled={!ahpStatus.ready || running}
                                    onClick={handleRunAnalysis}
                                    className="w-full rounded-xl border border-white/25 bg-[#08A9E8] text-white shadow-sm hover:bg-[#0694cc] sm:w-auto"
                                >
                                    <Play className="mr-2 h-4 w-4" />
                                    {running
                                        ? 'Menjalankan...'
                                        : isGuru
                                          ? 'Analisis Kelas Ampuan'
                                          : 'Jalankan Analisis'}
                                </Button>
                            )}
                            <Button
                                type="button"
                                variant="secondary"
                                onClick={() => window.print()}
                                className="w-full rounded-xl bg-white/95 text-[#0F2D4A] hover:bg-white sm:w-auto"
                            >
                                <Printer className="mr-2 h-4 w-4 text-[#08A9E8]" />
                                Cetak Rekap
                            </Button>
                        </>
                    }
                />

                {!ahpStatus.ready && (
                    <Card className="rounded-xl border-amber-300 bg-amber-50/80 shadow-xs">
                        <CardContent className="flex flex-wrap items-center justify-between gap-3 p-4 text-sm text-amber-900">
                            <div className="flex items-center gap-2.5">
                                <AlertTriangle className="h-5 w-5 shrink-0 text-amber-600" />
                                <span className="text-xs font-medium">
                                    Penilaian kriteria Kepala Sekolah belum siap digunakan untuk menjalankan analisis.
                                </span>
                            </div>
                            {isFoundationAdmin && (
                                <Button asChild size="sm" className="bg-amber-600 text-white hover:bg-amber-700">
                                    <Link href={route('ahp.index')}>Atur Kriteria Risiko</Link>
                                </Button>
                            )}
                        </CardContent>
                    </Card>
                )}

                {/* Filter Jenjang & Periode */}
                <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs dark:border-sky-900/60 dark:bg-slate-900">
                    <CardContent className="flex flex-wrap items-center justify-between gap-3 pt-5">
                        {isFoundationAdmin ? (
                            <div className="flex flex-wrap items-center gap-2">
                                <Button
                                    type="button"
                                    size="sm"
                                    variant={unitFilter === 'all' ? 'default' : 'outline'}
                                    className={unitFilter === 'all' ? 'bg-[#12618F] text-white hover:bg-[#0F2D4A]' : ''}
                                    onClick={() => {
                                        setUnitFilter('all');
                                        applyFilter({ education_unit_id: 'all' });
                                    }}
                                >
                                    Semua Jenjang
                                </Button>
                                {units.map((u) => {
                                    const active = unitFilter === String(u.id);
                                    return (
                                        <Button
                                            key={u.id}
                                            type="button"
                                            size="sm"
                                            variant={active ? 'default' : 'outline'}
                                            className={active ? 'bg-[#08A9E8] text-white hover:bg-[#12618F]' : ''}
                                            onClick={() => {
                                                const val = String(u.id);
                                                setUnitFilter(val);
                                                applyFilter({ education_unit_id: val });
                                            }}
                                        >
                                            {u.code}
                                        </Button>
                                    );
                                })}
                            </div>
                        ) : (
                            <p className="text-xs font-medium text-[#12618F]">
                                {isGuru
                                    ? 'Menampilkan khusus siswa pada kelas yang Anda ampu.'
                                    : `Unit Sekolah: ${units[0]?.code ?? '-'} — ${units[0]?.name ?? ''}`}
                            </p>
                        )}

                        <div className="flex flex-wrap items-center gap-2">
                            <Select
                                value={yearId}
                                onValueChange={(val) => {
                                    setYearId(val);
                                    const firstSem = academicYears.find((y) => String(y.id) === val)?.semesters[0]?.id;
                                    const nextSem = firstSem ? String(firstSem) : '';
                                    setSemesterId(nextSem);
                                    applyFilter({ academic_year_id: val, semester_id: nextSem });
                                }}
                            >
                                <SelectTrigger className="h-9 w-36 text-xs">
                                    <SelectValue placeholder="Tahun" />
                                </SelectTrigger>
                                <SelectContent>
                                    {academicYears.map((y) => (
                                        <SelectItem key={y.id} value={String(y.id)}>
                                            {y.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>

                            <Select
                                value={semesterId}
                                onValueChange={(val) => {
                                    setSemesterId(val);
                                    applyFilter({ semester_id: val });
                                }}
                            >
                                <SelectTrigger className="h-9 w-56 text-xs">
                                    <SelectValue placeholder="Semester" />
                                </SelectTrigger>
                                <SelectContent>
                                    {semesters.map((sem) => (
                                        <SelectItem key={sem.id} value={String(sem.id)}>
                                            {sem.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    </CardContent>
                </Card>

                {/* Ringkasan Angka Sederhana Berwarna */}
                <div className="grid grid-cols-2 gap-3.5 sm:grid-cols-4">
                    <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs">
                        <CardContent className="p-4">
                            <p className="text-xs font-medium text-muted-foreground">Siswa Dianalisis</p>
                            <p className="mt-1 text-2xl font-bold text-[#12618F]">{summary.analyzed_count}</p>
                            {summary.incomplete_count > 0 && (
                                <p className="text-[11px] text-slate-500">
                                    + {summary.incomplete_count} data belum lengkap
                                </p>
                            )}
                        </CardContent>
                    </Card>
                    <Card className="rounded-xl border-red-200 bg-red-50/70 shadow-xs">
                        <CardContent className="p-4">
                            <p className="text-xs font-semibold text-red-700">Bahaya (Merah)</p>
                            <p className="mt-1 text-2xl font-bold text-red-700">{summary.high_count}</p>
                        </CardContent>
                    </Card>
                    <Card className="rounded-xl border-amber-200 bg-amber-50/80 shadow-xs">
                        <CardContent className="p-4">
                            <p className="text-xs font-semibold text-amber-800">Warning (Kuning)</p>
                            <p className="mt-1 text-2xl font-bold text-amber-700">{summary.medium_count}</p>
                        </CardContent>
                    </Card>
                    <Card className="rounded-xl border-emerald-200 bg-emerald-50/70 shadow-xs">
                        <CardContent className="p-4">
                            <p className="text-xs font-semibold text-emerald-800">Aman (Hijau)</p>
                            <p className="mt-1 text-2xl font-bold text-emerald-700">{summary.low_count}</p>
                        </CardContent>
                    </Card>
                </div>

                {/* Grafik Ringkasan per Jenjang (SD, SMP, SMA) */}
                <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs dark:border-sky-900/60 dark:bg-slate-900">
                    <CardHeader className="pb-3">
                        <CardTitle className="text-base text-[#12618F]">
                            Grafik Perbandingan Risiko {isFoundationAdmin ? 'per Jenjang (SD, SMP, SMA)' : 'Siswa'}
                        </CardTitle>
                        <CardDescription>
                            {isFoundationAdmin
                                ? 'Klik jenjang pada grafik untuk memfokuskan daftar kelas di bawah.'
                                : 'Proporsi jumlah siswa kategori Bahaya (Merah), Warning (Kuning), dan Aman (Hijau).'}
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        {unitDistribution.length === 0 ? (
                            <p className="py-4 text-center text-xs text-muted-foreground">
                                Belum ada hasil grafik pada periode yang dipilih.
                            </p>
                        ) : (
                            <div
                                className={
                                    unitDistribution.length === 1
                                        ? 'grid grid-cols-1 gap-3'
                                        : 'grid grid-cols-1 gap-3 md:grid-cols-3'
                                }
                            >
                                {unitDistribution.map((row, idx) => {
                                    const matchingUnit = units.find((u) => u.code === row.unit_code);
                                    const isSelected = matchingUnit && unitFilter === String(matchingUnit.id);
                                    return (
                                        <div
                                            key={idx}
                                            onClick={() => {
                                                if (isFoundationAdmin && matchingUnit) {
                                                    const nextVal =
                                                        unitFilter === String(matchingUnit.id)
                                                            ? 'all'
                                                            : String(matchingUnit.id);
                                                    setUnitFilter(nextVal);
                                                    applyFilter({ education_unit_id: nextVal });
                                                }
                                            }}
                                            className={`space-y-2 rounded-xl border p-3.5 text-xs transition ${
                                                isSelected
                                                    ? 'border-[#08A9E8] bg-[#F4FAFD] ring-2 ring-[#08A9E8]/20'
                                                    : 'border-[#DDF4FF]'
                                            } ${isFoundationAdmin ? 'cursor-pointer hover:bg-[#F4FAFD]' : ''}`}
                                        >
                                            <div className="flex items-center justify-between gap-2">
                                                <span className="text-sm font-bold text-[#12618F]">
                                                    {row.unit_code}
                                                </span>
                                                <Badge variant="outline" className="text-[11px]">
                                                    {row.total} siswa
                                                </Badge>
                                            </div>
                                            <p className="truncate text-[11px] text-muted-foreground">{row.unit_name}</p>
                                            <div className="flex h-3.5 w-full overflow-hidden rounded-full bg-slate-100">
                                                <div
                                                    className="bg-red-500 transition-all"
                                                    title={`Bahaya: ${row.tinggi}`}
                                                    style={{ width: `${row.total ? (row.tinggi / row.total) * 100 : 0}%` }}
                                                />
                                                <div
                                                    className="bg-amber-400 transition-all"
                                                    title={`Warning: ${row.sedang}`}
                                                    style={{ width: `${row.total ? (row.sedang / row.total) * 100 : 0}%` }}
                                                />
                                                <div
                                                    className="bg-emerald-500 transition-all"
                                                    title={`Aman: ${row.rendah}`}
                                                    style={{ width: `${row.total ? (row.rendah / row.total) * 100 : 0}%` }}
                                                />
                                            </div>
                                            <div className="flex items-center justify-between text-[11px] text-muted-foreground">
                                                <span>
                                                    Bahaya: <strong className="text-red-700">{row.tinggi}</strong>
                                                </span>
                                                <span>
                                                    Warning: <strong className="text-amber-700">{row.sedang}</strong>
                                                </span>
                                                <span>
                                                    Aman: <strong className="text-emerald-700">{row.rendah}</strong>
                                                </span>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        )}
                    </CardContent>
                </Card>

                {/* Pengelompokan Otomatis per Kelas (Semua Siswa: Merah / Kuning / Hijau) */}
                <ClassRiskAlertsPanel groups={classRiskAlerts} />
            </div>

            {/* Tampilan Khusus Cetak Rekap (Print-Only) */}
            <div className="hidden bg-white p-2 text-[#0F2D4A] print:block">
                <div className="border-b-2 border-[#12618F] pb-3">
                    <p className="text-[11px] font-bold tracking-wider text-[#12618F] uppercase">
                        Yayasan Pendidikan Putra Harapan Purwokerto
                    </p>
                    <h1 className="text-lg font-bold text-[#0F2D4A]">
                        Laporan Rekap Analisis Risiko Akademik Siswa
                    </h1>
                    <p className="text-xs text-slate-600">
                        Periode: {selectedYear?.name ?? '-'} ({selectedSemester?.name ?? '-'}) • Cakupan:{' '}
                        {isGuru
                            ? 'Kelas Ampuan Guru'
                            : selectedUnit
                              ? `${selectedUnit.code} — ${selectedUnit.name}`
                              : 'Semua Jenjang (SD, SMP, SMA)'}{' '}
                        • Dicetak pada {new Date().toLocaleDateString('id-ID', { dateStyle: 'long' })}
                    </p>
                </div>

                <div className="my-3 flex flex-wrap gap-4 text-xs">
                    <span>
                        Total Siswa: <strong>{printableRows.length}</strong>
                    </span>
                    <span className="text-red-700">
                        Bahaya (Merah): <strong>{summary.high_count}</strong>
                    </span>
                    <span className="text-amber-700">
                        Warning (Kuning): <strong>{summary.medium_count}</strong>
                    </span>
                    <span className="text-emerald-700">
                        Aman (Hijau): <strong>{summary.low_count}</strong>
                    </span>
                    {summary.incomplete_count > 0 && (
                        <span className="text-slate-600">
                            Data Belum Lengkap: <strong>{summary.incomplete_count}</strong>
                        </span>
                    )}
                </div>

                <table className="w-full border-collapse text-xs">
                    <thead>
                        <tr className="bg-[#DDF4FF] text-left text-[#12618F]">
                            <th className="w-8 border border-slate-400 px-2 py-1.5 text-center">No</th>
                            <th className="w-40 border border-slate-400 px-2 py-1.5">Nama Siswa</th>
                            <th className="w-24 border border-slate-400 px-2 py-1.5">Kelas</th>
                            <th className="w-20 border border-slate-400 px-2 py-1.5 text-center">Status</th>
                            <th className="border border-slate-400 px-2 py-1.5">
                                Rincian Akademik &amp; Alasan
                            </th>
                            <th className="w-56 border border-slate-400 px-2 py-1.5">Tindakan Preventif</th>
                        </tr>
                    </thead>
                    <tbody>
                        {printableRows.length === 0 ? (
                            <tr>
                                <td colSpan={6} className="border border-slate-400 px-3 py-4 text-center text-slate-500">
                                    Belum ada data analisis risiko pada periode ini.
                                </td>
                            </tr>
                        ) : (
                            printableRows.map((row, idx) => {
                                const isIncomplete = row.analysis_status === 'data_incomplete' || !row.risk_category;
                                const statusLabel = isIncomplete
                                    ? 'Belum Lengkap'
                                    : row.risk_category === 'tinggi'
                                      ? 'Bahaya'
                                      : row.risk_category === 'sedang'
                                        ? 'Warning'
                                        : 'Aman';
                                const statusStyle = isIncomplete
                                    ? 'bg-slate-100 text-slate-700'
                                    : row.risk_category === 'tinggi'
                                      ? 'bg-red-100 font-bold text-red-800'
                                      : row.risk_category === 'sedang'
                                        ? 'bg-amber-100 font-bold text-amber-800'
                                        : 'bg-emerald-100 font-bold text-emerald-800';

                                return (
                                    <tr key={row.assessment_id} className="break-inside-avoid">
                                        <td className="border border-slate-400 px-2 py-1.5 text-center align-top">
                                            {idx + 1}
                                        </td>
                                        <td className="border border-slate-400 px-2 py-1.5 align-top">
                                            <div className="font-semibold text-[#0F2D4A]">{row.full_name}</div>
                                            <div className="text-[10px] text-slate-500">NIS: {row.nis}</div>
                                        </td>
                                        <td className="border border-slate-400 px-2 py-1.5 align-top">
                                            <div className="font-medium">{row.classroom_name}</div>
                                            <div className="text-[10px] text-slate-500">{row.unit_code}</div>
                                        </td>
                                        <td className={`border border-slate-400 px-2 py-1.5 text-center align-top ${statusStyle}`}>
                                            {statusLabel}
                                        </td>
                                        <td className="border border-slate-400 px-2 py-1.5 align-top">
                                            {!isIncomplete && (
                                                <div className="mb-0.5 text-[11px] font-medium text-[#0F2D4A]">
                                                    Rata-rata: {row.c1_value !== null ? row.c1_value.toFixed(1) : '-'} •{' '}
                                                    {row.c2_value !== null && row.c2_value > 0
                                                        ? `Turun ${row.c2_value.toFixed(1)} poin`
                                                        : 'Tidak turun (0 poin)'}{' '}
                                                    • Mapel &lt; KKM:{' '}
                                                    {row.c3_value !== null ? `${row.c3_value.toFixed(0)}%` : '-'} • Presensi:{' '}
                                                    {row.c4_value !== null ? `${row.c4_value.toFixed(1)}%` : '-'}
                                                </div>
                                            )}
                                            <div className="text-[11px] leading-snug text-slate-700">
                                                {row.reason_text || '-'}
                                            </div>
                                        </td>
                                        <td className="border border-slate-400 px-2 py-1.5 align-top text-[11px] leading-snug text-slate-800">
                                            {row.preventive_action ? (
                                                <>
                                                    <div className="font-semibold text-[#12618F]">
                                                        {row.preventive_action.priority}
                                                    </div>
                                                    <div>{row.preventive_action.summary}</div>
                                                </>
                                            ) : (
                                                '-'
                                            )}
                                        </td>
                                    </tr>
                                );
                            })
                        )}
                    </tbody>
                </table>
            </div>
        </AppLayout>
    );
}
