import { HorizontalBarChart, RiskDonutChart } from '@/components/dashboard/dashboard-charts';
import { KpiStatCard, RoleHeroBanner } from '@/components/dashboard/role-ui';
import { ClassRiskAlertsPanel, type ClassRiskAlertGroup } from '@/components/risk/class-risk-alerts-panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type EducationUnitSummary } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { BarChart3, BookOpen, Building2, CalendarCheck2, GraduationCap, Users } from 'lucide-react';
import { useState } from 'react';

interface AdminSekolahDashboardProps {
    unit: EducationUnitSummary;
    academicSummary?: {
        active_students_count: number;
        subjects_count: number;
        active_year_name: string;
        active_semester_name: string;
        grades: { total_records: number; average_score: number | null; passed_percentage: number | null };
        attendance: { total_records: number; attendance_percentage: number | null };
    };
    classDistribution?: Array<{ classroom_name: string; students_count: number }>;
    riskSummary?: {
        analyzed_count: number;
        low_count: number;
        medium_count: number;
        high_count: number;
        incomplete_count: number;
    } | null;
    classRiskAlerts?: ClassRiskAlertGroup[];
    academicYears?: Array<{
        id: number;
        name: string;
        semesters: Array<{ id: number; name: string }>;
    }>;
    filters?: {
        academic_year_id: number | null;
        semester_id: number | null;
    };
}

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard Admin Sekolah',
        href: '/admin-sekolah/dashboard',
    },
];

export default function AdminSekolahDashboard({
    unit,
    academicSummary,
    classDistribution = [],
    riskSummary = null,
    classRiskAlerts = [],
    academicYears = [],
    filters,
}: AdminSekolahDashboardProps) {
    const [yearId, setYearId] = useState(filters?.academic_year_id ? String(filters.academic_year_id) : '');
    const [semesterId, setSemesterId] = useState(filters?.semester_id ? String(filters.semester_id) : '');
    const semesters = academicYears.find((y) => String(y.id) === yearId)?.semesters ?? [];

    const applyFilter = (nextYear: string, nextSem: string) => {
        router.get(
            route('admin-sekolah.dashboard'),
            {
                academic_year_id: nextYear || undefined,
                semester_id: nextSem || undefined,
            },
            { preserveState: true, replace: true }
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Dashboard Admin Sekolah - ${unit.code}`} />

            <div className="flex flex-1 flex-col gap-5 p-4 sm:gap-6 md:p-6">
                <RoleHeroBanner
                    badges={
                        <>
                            <Badge className="border-0 bg-white/20 text-white backdrop-blur-xs hover:bg-white/25">
                                Admin Sekolah
                            </Badge>
                            <Badge variant="outline" className="border-white/30 bg-white/10 text-white">
                                {unit.code}
                            </Badge>
                            {academicSummary && (
                                <Badge variant="outline" className="border-white/30 bg-white/10 text-white">
                                    {academicSummary.active_year_name} • {academicSummary.active_semester_name}
                                </Badge>
                            )}
                        </>
                    }
                    title={unit.name}
                    description="Ringkasan data akademik, kehadiran, dan kelas khusus untuk unit pendidikan yang Anda kelola."
                    actions={
                        <>
                            <Button
                                asChild
                                variant="secondary"
                                className="w-full rounded-xl bg-white/95 text-[#0F2D4A] hover:bg-white sm:w-auto"
                            >
                                <Link href={route('admin-sekolah.academic')}>
                                    <BookOpen className="mr-2 h-4 w-4 text-[#08A9E8]" />
                                    Pengelolaan Akademik
                                </Link>
                            </Button>
                            {unit.has_risk_analysis && (
                                <Button
                                    asChild
                                    className="w-full rounded-xl border border-white/25 bg-[#08A9E8] text-white shadow-sm hover:bg-[#0694cc] sm:w-auto"
                                >
                                    <Link href={route('admin-sekolah.risk-analysis')}>
                                        <BarChart3 className="mr-2 h-4 w-4" />
                                        Analisis Risiko Unit
                                    </Link>
                                </Button>
                            )}
                        </>
                    }
                />

                {academicYears.length > 0 && (
                    <Card>
                        <CardContent className="grid grid-cols-1 gap-3.5 pt-5 sm:grid-cols-2 lg:max-w-xl">
                            <div className="space-y-1.5">
                                <Label>Tahun Akademik</Label>
                                <Select
                                    value={yearId}
                                    onValueChange={(v) => {
                                        setYearId(v);
                                        const firstSem = academicYears.find((y) => String(y.id) === v)?.semesters[0]?.id;
                                        const nextSem = firstSem ? String(firstSem) : '';
                                        setSemesterId(nextSem);
                                        applyFilter(v, nextSem);
                                    }}
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {academicYears.map((y) => (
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
                                        applyFilter(yearId, v);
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
                )}

                <div className="grid grid-cols-2 gap-3.5 lg:grid-cols-4">
                    <KpiStatCard
                        label="Siswa Aktif Unit"
                        value={academicSummary?.active_students_count ?? unit.students_count ?? 0}
                        icon={GraduationCap}
                        tone="navy"
                    />
                    <KpiStatCard label="Guru Unit" value={unit.teachers_count ?? 0} icon={Users} tone="sky" />
                    <KpiStatCard label="Kelas Unit" value={unit.classrooms_count ?? 0} icon={Building2} tone="navy" />
                    <KpiStatCard
                        label="Mata Pelajaran"
                        value={academicSummary?.subjects_count ?? 0}
                        icon={BookOpen}
                        tone="sky"
                    />
                </div>

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900">
                        <CardHeader>
                            <CardTitle className="text-base text-[#12618F] dark:text-sky-300">
                                Nilai &amp; Absensi Unit
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div className="rounded-xl bg-[#F4FAFD] p-3.5 dark:bg-slate-800/70">
                                <p className="text-xs text-muted-foreground">Rata-rata Nilai Unit</p>
                                <p className="text-2xl font-bold text-[#12618F] dark:text-sky-300">
                                    {academicSummary?.grades.average_score !== null &&
                                    academicSummary?.grades.average_score !== undefined
                                        ? academicSummary.grades.average_score
                                        : 'Belum Tersedia'}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {academicSummary?.grades.total_records ?? 0} nilai tercatat
                                    {academicSummary?.grades.passed_percentage !== null &&
                                    academicSummary?.grades.passed_percentage !== undefined
                                        ? ` • ${academicSummary.grades.passed_percentage}% tuntas`
                                        : ''}
                                </p>
                            </div>

                            <div className="rounded-xl bg-[#F4FAFD] p-3.5 dark:bg-slate-800/70">
                                <p className="flex items-center gap-1 text-xs text-muted-foreground">
                                    <CalendarCheck2 className="h-3.5 w-3.5 text-[#08A9E8]" /> Tingkat Kehadiran Unit
                                </p>
                                <p className="text-2xl font-bold text-[#08A9E8]">
                                    {academicSummary?.attendance.attendance_percentage !== null &&
                                    academicSummary?.attendance.attendance_percentage !== undefined
                                        ? `${academicSummary.attendance.attendance_percentage}%`
                                        : 'Belum Tersedia'}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {academicSummary?.attendance.total_records ?? 0} catatan absensi valid
                                </p>
                            </div>
                        </CardContent>
                    </Card>

                    <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs">
                        <CardHeader>
                            <CardTitle className="text-base text-[#12618F]">Distribusi Siswa per Kelas</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <HorizontalBarChart
                                items={classDistribution.map((c) => ({
                                    label: c.classroom_name,
                                    value: c.students_count,
                                }))}
                                emptyText="Belum ada siswa aktif pada kelas di unit ini."
                            />
                        </CardContent>
                    </Card>

                    {unit.has_risk_analysis && riskSummary ? (
                        <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs">
                            <CardHeader>
                                <CardTitle className="text-base text-[#12618F]">
                                    Ringkasan Risk Scoring ({unit.code})
                                </CardTitle>
                                <CardDescription>
                                    Data Belum Lengkap: {riskSummary.incomplete_count} siswa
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
                    ) : (
                        <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs">
                            <CardHeader>
                                <CardTitle className="text-base text-[#12618F]">Cakupan Modul Jenjang</CardTitle>
                            </CardHeader>
                            <CardContent className="text-xs text-muted-foreground">
                                Unit <strong>{unit.name}</strong> tidak menggunakan modul analisis risiko penurunan
                                prestasi (modul Risk Scoring khusus jenjang SD, SMP, dan SMA).
                            </CardContent>
                        </Card>
                    )}
                </div>

                {unit.has_risk_analysis && riskSummary && (
                    <ClassRiskAlertsPanel
                        groups={classRiskAlerts}
                        compact
                        title={`Pantauan Otomatis Bahaya & Warning per Kelas (${unit.code})`}
                    />
                )}
            </div>
        </AppLayout>
    );
}
