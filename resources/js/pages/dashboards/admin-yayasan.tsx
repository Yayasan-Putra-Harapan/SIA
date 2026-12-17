import { HorizontalBarChart, RiskDonutChart } from '@/components/dashboard/dashboard-charts';
import { KpiStatCard, RoleHeroBanner } from '@/components/dashboard/role-ui';
import { ClassRiskAlertsPanel, type ClassRiskAlertGroup } from '@/components/risk/class-risk-alerts-panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type EducationUnitSummary, type RoleSummary } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    Award,
    BarChart3,
    Building2,
    CalendarCheck2,
    ClipboardList,
    FileCheck2,
    GraduationCap,
    School,
    UserCheck,
    Users,
} from 'lucide-react';
import { useState } from 'react';

interface AdminYayasanDashboardProps {
    units: EducationUnitSummary[];
    roleSummaries: RoleSummary[];
    overview: {
        units_count: number;
        active_students_count: number;
        teachers_count: number;
        classrooms_count: number;
        alumni_count: number;
        legalization_count: number;
        tracer_responses_count: number;
        active_year_name: string;
        active_semester_name: string;
    };
    academicSummary: {
        grades: { total_records: number; average_score: number | null; passed_percentage: number | null };
        attendance: { total_records: number; hadir_count: number; attendance_percentage: number | null };
    };
    charts: {
        students_by_level: Array<{ level: string; students_count: number }>;
        students_by_unit: Array<{ code: string; name: string; students_count: number }>;
        students_by_class: Array<{ classroom_name: string; unit_code: string; students_count: number }>;
    };
    riskSummary: {
        sd_analyzed: number;
        smp_analyzed: number;
        sma_analyzed: number;
        low_count: number;
        medium_count: number;
        high_count: number;
        incomplete_count: number;
    };
    classRiskAlerts?: ClassRiskAlertGroup[];
    ahpSummary: {
        evaluators: Array<{
            id: number;
            title: string;
            school_level: string;
            has_assessment: boolean;
            is_consistent: boolean | null;
            consistency_ratio: number | null;
            assessment_date: string | null;
            updated_at: string | null;
        }>;
        final_status: {
            ready: boolean;
            status: string;
            message: string;
        };
    };
    corePlatformStatus: {
        configured: boolean;
        status: string;
        label: string;
        message: string;
    };
    filterOptions: {
        units: EducationUnitSummary[];
        levels: string[];
        academicYears: Array<{
            id: number;
            name: string;
            semesters: Array<{ id: number; name: string }>;
        }>;
    };
    filters: {
        education_unit_id: string;
        level: string;
        academic_year_id: number | null;
        semester_id: number | null;
    };
}

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard Admin Yayasan',
        href: '/admin-yayasan/dashboard',
    },
];

export default function AdminYayasanDashboard({
    overview,
    academicSummary,
    charts,
    riskSummary,
    classRiskAlerts = [],
    ahpSummary,
    corePlatformStatus,
    filterOptions,
    filters,
}: AdminYayasanDashboardProps) {
    const [unitFilter, setUnitFilter] = useState(filters.education_unit_id || 'all');
    const [levelFilter, setLevelFilter] = useState(filters.level || 'all');
    const [yearId, setYearId] = useState(filters.academic_year_id ? String(filters.academic_year_id) : '');
    const [semesterId, setSemesterId] = useState(filters.semester_id ? String(filters.semester_id) : '');

    const semesters = filterOptions.academicYears.find((y) => String(y.id) === yearId)?.semesters ?? [];

    const applyFilter = (overrides: Record<string, string | undefined> = {}) => {
        const next = {
            education_unit_id: unitFilter,
            level: levelFilter,
            academic_year_id: yearId,
            semester_id: semesterId,
            ...overrides,
        };

        router.get(
            route('admin-yayasan.dashboard'),
            {
                education_unit_id: next.education_unit_id !== 'all' ? next.education_unit_id : undefined,
                level: next.level !== 'all' ? next.level : undefined,
                academic_year_id: next.academic_year_id || undefined,
                semester_id: next.semester_id || undefined,
            },
            { preserveState: true, replace: true }
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard Admin Yayasan" />

            <div className="flex flex-1 flex-col gap-5 p-4 sm:gap-6 md:p-6">
                <RoleHeroBanner
                    badges={
                        <>
                            <Badge className="border-0 bg-white/20 text-white backdrop-blur-xs hover:bg-white/25">
                                Admin Yayasan
                            </Badge>
                            <Badge variant="outline" className="border-white/30 bg-white/10 text-white">
                                {overview.active_year_name} • {overview.active_semester_name}
                            </Badge>
                        </>
                    }
                    title="Dashboard Yayasan Putra Harapan"
                    description="Pemantauan ringkas lintas unit pendidikan (KB, TK, SD, SMP, SMA, Boarding School), data akademik, alumni, dan risiko siswa."
                    actions={
                        <>
                            <Button
                                asChild
                                variant="secondary"
                                className="w-full rounded-xl bg-white/95 text-[#0F2D4A] hover:bg-white sm:w-auto"
                            >
                                <Link href={route('ahp.index')}>
                                    <Award className="mr-2 h-4 w-4 text-[#08A9E8]" />
                                    Kriteria Risiko
                                </Link>
                            </Button>
                            <Button
                                asChild
                                className="w-full rounded-xl border border-white/25 bg-[#08A9E8] text-white shadow-sm hover:bg-[#0694cc] sm:w-auto"
                            >
                                <Link href={route('risk.dashboard')}>
                                    <BarChart3 className="mr-2 h-4 w-4" />
                                    Analisis Risiko
                                </Link>
                            </Button>
                        </>
                    }
                />

                {/* Filter Periode & Unit */}
                <Card>
                    <CardContent className="grid grid-cols-1 gap-3.5 pt-5 sm:grid-cols-2 lg:grid-cols-4">
                        <div className="space-y-1.5">
                            <Label>Unit Pendidikan</Label>
                            <Select
                                value={unitFilter}
                                onValueChange={(v) => {
                                    setUnitFilter(v);
                                    applyFilter({ education_unit_id: v });
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Semua Unit Yayasan</SelectItem>
                                    {filterOptions.units.map((u) => (
                                        <SelectItem key={u.id} value={String(u.id)}>
                                            {u.code} - {u.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="space-y-1.5">
                            <Label>Jenjang</Label>
                            <Select
                                value={levelFilter}
                                onValueChange={(v) => {
                                    setLevelFilter(v);
                                    applyFilter({ level: v });
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Semua Jenjang</SelectItem>
                                    {filterOptions.levels.map((lvl) => (
                                        <SelectItem key={lvl} value={lvl}>
                                            {lvl.toUpperCase()}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="space-y-1.5">
                            <Label>Tahun Akademik</Label>
                            <Select
                                value={yearId}
                                onValueChange={(v) => {
                                    setYearId(v);
                                    const firstSem = filterOptions.academicYears.find((y) => String(y.id) === v)
                                        ?.semesters[0]?.id;
                                    const nextSem = firstSem ? String(firstSem) : '';
                                    setSemesterId(nextSem);
                                    applyFilter({ academic_year_id: v, semester_id: nextSem });
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {filterOptions.academicYears.map((y) => (
                                        <SelectItem key={y.id} value={String(y.id)}>
                                            {y.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="space-y-1.5">
                            <Label>Semester</Label>
                            <Select
                                value={semesterId}
                                onValueChange={(v) => {
                                    setSemesterId(v);
                                    applyFilter({ semester_id: v });
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {semesters.map((s) => (
                                        <SelectItem key={s.id} value={String(s.id)}>
                                            {s.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    </CardContent>
                </Card>

                {/* Ringkasan Utama Database */}
                <div className="grid grid-cols-2 gap-3.5 sm:grid-cols-3 lg:grid-cols-4">
                    <KpiStatCard label="Unit Pendidikan" value={overview.units_count} icon={Building2} tone="sky" />
                    <KpiStatCard
                        label="Siswa Aktif"
                        value={overview.active_students_count}
                        icon={GraduationCap}
                        tone="navy"
                    />
                    <KpiStatCard label="Guru" value={overview.teachers_count} icon={UserCheck} tone="sky" />
                    <KpiStatCard label="Kelas" value={overview.classrooms_count} icon={School} tone="navy" />
                    <KpiStatCard label="Alumni" value={overview.alumni_count} icon={Users} tone="emerald" />
                    <KpiStatCard
                        label="Legalisasi"
                        value={overview.legalization_count}
                        icon={FileCheck2}
                        tone="amber"
                    />
                    <KpiStatCard
                        label="Tracer Study"
                        value={overview.tracer_responses_count}
                        icon={ClipboardList}
                        tone="violet"
                    />
                    <KpiStatCard
                        label="Perlu Perhatian"
                        value={riskSummary.high_count + riskSummary.medium_count}
                        icon={AlertTriangle}
                        tone="amber"
                    />
                </div>

                {/* Akademik, Distribusi Siswa, & Risk Scoring */}
                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900">
                        <CardHeader>
                            <CardTitle className="text-base text-[#12618F] dark:text-sky-300">
                                Siswa Aktif per Jenjang
                            </CardTitle>
                            <CardDescription>Cakupan enam jenjang pendidikan yayasan</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <HorizontalBarChart
                                items={charts.students_by_level.map((r) => ({
                                    label: r.level,
                                    value: r.students_count,
                                }))}
                                emptyText="Belum ada siswa aktif pada filter ini."
                            />
                        </CardContent>
                    </Card>

                    <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900">
                        <CardHeader className="flex flex-row items-start justify-between gap-2 space-y-0">
                            <div>
                                <CardTitle className="text-base text-[#12618F] dark:text-sky-300">
                                    Ringkasan Nilai &amp; Kehadiran
                                </CardTitle>
                                <CardDescription>
                                    Periode {overview.active_year_name} ({overview.active_semester_name})
                                </CardDescription>
                            </div>
                            <Button asChild size="sm" variant="ghost" className="h-8 px-2 text-xs text-[#08A9E8]">
                                <Link href={route('grades.index')}>Lihat Nilai</Link>
                            </Button>
                        </CardHeader>
                        <CardContent className="space-y-4 text-sm">
                            <div className="rounded-xl bg-[#F4FAFD] p-3.5 dark:bg-slate-800/70">
                                <p className="text-xs text-muted-foreground">Rata-rata Nilai Akademik</p>
                                <p className="text-2xl font-bold text-[#12618F] dark:text-sky-300">
                                    {academicSummary.grades.average_score !== null
                                        ? academicSummary.grades.average_score
                                        : 'Belum Tersedia'}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {academicSummary.grades.total_records} nilai tercatat
                                    {academicSummary.grades.passed_percentage !== null
                                        ? ` • ${academicSummary.grades.passed_percentage}% tuntas KKM`
                                        : ''}
                                </p>
                            </div>

                            <div className="rounded-xl bg-[#F4FAFD] p-3.5 dark:bg-slate-800/70">
                                <p className="flex items-center gap-1 text-xs text-muted-foreground">
                                    <CalendarCheck2 className="h-3.5 w-3.5 text-[#08A9E8]" /> Tingkat Kehadiran Valid
                                </p>
                                <p className="text-2xl font-bold text-[#08A9E8]">
                                    {academicSummary.attendance.attendance_percentage !== null
                                        ? `${academicSummary.attendance.attendance_percentage}%`
                                        : 'Belum Tersedia'}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {academicSummary.attendance.total_records} catatan absensi valid
                                </p>
                            </div>
                        </CardContent>
                    </Card>

                    <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900">
                        <CardHeader>
                            <CardTitle className="text-base text-[#12618F] dark:text-sky-300">
                                Distribusi Risk Scoring (SD, SMP, SMA)
                            </CardTitle>
                            <CardDescription>
                                SD: {riskSummary.sd_analyzed} | SMP: {riskSummary.smp_analyzed} | SMA:{' '}
                                {riskSummary.sma_analyzed} • Data Belum Lengkap: {riskSummary.incomplete_count}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <RiskDonutChart
                                low={riskSummary.low_count}
                                medium={riskSummary.medium_count}
                                high={riskSummary.high_count}
                            />
                        </CardContent>
                    </Card>
                </div>

                {/* Status Pembobotan AHP & 3 Kepala Sekolah */}
                <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900">
                    <CardHeader className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <CardTitle className="text-base text-[#12618F] dark:text-sky-300">
                                Kriteria &amp; Pembobotan AHP (3 Kepala Sekolah)
                            </CardTitle>
                            <CardDescription>{ahpSummary.final_status.message}</CardDescription>
                        </div>
                        <div className="flex items-center gap-2">
                            <Badge
                                className={
                                    ahpSummary.final_status.ready
                                        ? 'bg-emerald-600 text-white'
                                        : 'bg-amber-500 text-white'
                                }
                            >
                                {ahpSummary.final_status.ready ? 'Bobot AHP Aktif' : 'Menunggu Penetapan'}
                            </Badge>
                            <Button
                                asChild
                                size="sm"
                                variant="outline"
                                className="rounded-lg border-[#DDF4FF] text-[#12618F] dark:border-slate-700 dark:text-sky-300"
                            >
                                <Link href={route('ahp.index')}>Kelola Kriteria &amp; AHP</Link>
                            </Button>
                        </div>
                    </CardHeader>
                    <CardContent className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        {ahpSummary.evaluators.map((ev) => (
                            <div
                                key={ev.id}
                                className="flex items-center justify-between gap-2 rounded-xl border border-[#DDF4FF] bg-[#F4FAFD]/70 px-3.5 py-2.5 text-sm dark:border-slate-800 dark:bg-slate-800/60"
                            >
                                <div className="min-w-0">
                                    <p className="truncate font-semibold text-[#0F2D4A] dark:text-slate-100">
                                        {ev.title}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        Jenjang {ev.school_level.toUpperCase()}
                                        {ev.consistency_ratio !== null
                                            ? ` • CR: ${Number(ev.consistency_ratio).toFixed(4)}`
                                            : ''}
                                    </p>
                                </div>
                                <Badge
                                    variant="outline"
                                    className={
                                        ev.has_assessment && ev.is_consistent
                                            ? 'border-emerald-300 bg-emerald-50 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300'
                                            : 'border-amber-300 bg-amber-50 text-amber-700 dark:border-amber-800 dark:bg-amber-950/60 dark:text-amber-300'
                                    }
                                >
                                    {ev.has_assessment ? (ev.is_consistent ? 'Konsisten' : 'Perlu Revisi') : 'Belum Diisi'}
                                </Badge>
                            </div>
                        ))}
                    </CardContent>
                </Card>

                {/* Pemantauan Otomatis Bahaya & Warning per Kelas */}
                <ClassRiskAlertsPanel
                    groups={classRiskAlerts}
                    compact
                    title="Pantauan Otomatis Siswa Bahaya & Warning per Kelas (SD, SMP, SMA)"
                    description="Siswa kategori Tinggi (Bahaya) dan Sedang (Warning) dikelompokkan otomatis berdasarkan kelas agar mudah dipantau dan ditindaklanjuti."
                />

                <div className="grid grid-cols-1 gap-6">
                    <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900">
                        <CardHeader>
                            <CardTitle className="text-base text-[#12618F] dark:text-sky-300">
                                Distribusi Siswa per Kelas (Top 12)
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <HorizontalBarChart
                                items={charts.students_by_class.map((c) => ({
                                    label: `${c.classroom_name} (${c.unit_code})`,
                                    value: c.students_count,
                                }))}
                                emptyText="Belum ada distribusi kelas aktif."
                            />
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
