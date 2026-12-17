import { RiskDonutChart } from '@/components/dashboard/dashboard-charts';
import { KpiStatCard, RoleHeroBanner } from '@/components/dashboard/role-ui';
import { ClassRiskAlertsPanel, type ClassRiskAlertGroup } from '@/components/risk/class-risk-alerts-panel';
import { type ScheduleItem, WeeklyScheduleBoard } from '@/components/schedules/weekly-schedule-board';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type EducationUnitSummary } from '@/types';
import { Head, Link } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowRight,
    Award,
    BarChart3,
    BookOpen,
    CalendarCheck2,
    CalendarDays,
    ClipboardList,
    GraduationCap,
    School,
} from 'lucide-react';

interface AssignmentItem {
    id: number;
    is_homeroom: boolean;
    classroom: {
        id: number;
        name: string;
        grade_level: string | null;
        academic_year: string;
    };
    subject: {
        id: number;
        code: string;
        name: string;
    };
}

interface AttentionStudentItem {
    student_name: string;
    nis: string;
    classroom_name: string;
    subject_name: string;
    final_score: number;
    kkm: number;
}

interface GuruDashboardProps {
    teacher: {
        id: number;
        nip: string | null;
        education_unit: EducationUnitSummary | null;
    } | null;
    assignments: AssignmentItem[];
    summary?: {
        activePeriodLabel: string;
        classroomsCount: number;
        studentsCount: number;
        gradedCount: number;
        attendancePercentage: number | null;
        attentionStudents: AttentionStudentItem[];
        riskSummary: {
            analyzed_count: number;
            low_count: number;
            medium_count: number;
            high_count: number;
            incomplete_count: number;
        } | null;
        classRiskAlerts?: ClassRiskAlertGroup[];
    };
    weeklySchedule?: ScheduleItem[];
}

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard Guru',
        href: '/guru/dashboard',
    },
];

export default function GuruDashboard({ teacher, assignments, summary, weeklySchedule = [] }: GuruDashboardProps) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard Guru" />

            <div className="flex flex-1 flex-col gap-5 p-4 sm:gap-6 md:p-6">
                <RoleHeroBanner
                    badges={
                        <>
                            <Badge className="border-0 bg-white/20 text-white backdrop-blur-xs hover:bg-white/25">
                                Guru
                            </Badge>
                            {teacher?.education_unit && (
                                <Badge variant="outline" className="border-white/30 bg-white/10 text-white">
                                    {teacher.education_unit.name}
                                </Badge>
                            )}
                            {summary && (
                                <Badge variant="outline" className="border-white/30 bg-white/10 text-white">
                                    {summary.activePeriodLabel}
                                </Badge>
                            )}
                        </>
                    }
                    title="Panel Penugasan & Akademik Kelas Ampuan"
                    description={`${teacher?.nip ? `NIP: ${teacher.nip} — ` : ''}Akses pengelolaan nilai, absensi, dan pemantauan siswa pada kelas dan mata pelajaran yang ditugaskan kepada Anda.`}
                    actions={
                        <>
                            <Button
                                asChild
                                variant="secondary"
                                className="w-full rounded-xl bg-white/95 text-[#0F2D4A] hover:bg-white sm:w-auto"
                            >
                                <Link href={route('guru.schedule')}>
                                    <CalendarDays className="mr-2 h-4 w-4 text-[#08A9E8]" />
                                    Jadwal Mengajar
                                </Link>
                            </Button>
                            <Button
                                asChild
                                variant="secondary"
                                className="w-full rounded-xl border border-white/25 bg-white/15 text-white hover:bg-white/25 sm:w-auto"
                            >
                                <Link href={route('grades.input')}>
                                    <ClipboardList className="mr-2 h-4 w-4" />
                                    Input Nilai
                                </Link>
                            </Button>
                            <Button
                                asChild
                                variant="secondary"
                                className="w-full rounded-xl border border-white/25 bg-white/15 text-white hover:bg-white/25 sm:w-auto"
                            >
                                <Link href={route('attendance.input')}>
                                    <CalendarCheck2 className="mr-2 h-4 w-4" />
                                    Input Absensi
                                </Link>
                            </Button>
                            {teacher?.education_unit?.has_risk_analysis && (
                                <Button
                                    asChild
                                    className="w-full rounded-xl border border-white/25 bg-[#08A9E8] text-white shadow-sm hover:bg-[#0694cc] sm:w-auto"
                                >
                                    <Link href={route('guru.risk-analysis')}>
                                        <BarChart3 className="mr-2 h-4 w-4" />
                                        Analisis Risiko Kelas
                                    </Link>
                                </Button>
                            )}
                        </>
                    }
                />

                {summary && (
                    <div className="grid grid-cols-2 gap-3.5 lg:grid-cols-4">
                        <KpiStatCard label="Kelas Diampu" value={summary.classroomsCount} icon={School} tone="navy" />
                        <KpiStatCard
                            label="Siswa Kelas Ampuan"
                            value={summary.studentsCount}
                            icon={GraduationCap}
                            tone="sky"
                        />
                        <KpiStatCard
                            label="Nilai Terinput (Aktif)"
                            value={summary.gradedCount}
                            icon={Award}
                            tone="navy"
                        />
                        <KpiStatCard
                            label="Tingkat Kehadiran"
                            value={
                                summary.attendancePercentage !== null
                                    ? `${summary.attendancePercentage}%`
                                    : 'Belum Tersedia'
                            }
                            icon={CalendarCheck2}
                            tone="sky"
                        />
                    </div>
                )}

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs lg:col-span-2">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base text-[#12618F]">
                                <AlertTriangle className="h-4 w-4 text-amber-500" />
                                <span>Siswa Membutuhkan Perhatian (Di Bawah KKM)</span>
                            </CardTitle>
                            <CardDescription>
                                Nilai akademik di bawah KKM pada kelas dan mata pelajaran yang Anda ampu.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="max-h-[300px] overflow-x-auto overflow-y-auto">
                            {!summary || summary.attentionStudents.length === 0 ? (
                                <p className="text-xs text-muted-foreground">
                                    Belum ada catatan nilai di bawah KKM pada periode semester aktif.
                                </p>
                            ) : (
                                <Table>
                                    <TableHeader>
                                        <TableRow className="bg-[#DDF4FF]/70">
                                            <TableHead>Siswa</TableHead>
                                            <TableHead>Kelas</TableHead>
                                            <TableHead>Mata Pelajaran</TableHead>
                                            <TableHead className="text-right">Nilai / KKM</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {summary.attentionStudents.map((st, idx) => (
                                            <TableRow key={idx}>
                                                <TableCell className="font-medium">{st.student_name}</TableCell>
                                                <TableCell className="text-xs">{st.classroom_name}</TableCell>
                                                <TableCell className="text-xs">{st.subject_name}</TableCell>
                                                <TableCell className="text-right font-mono text-xs text-rose-700">
                                                    {st.final_score} / {st.kkm}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            )}
                        </CardContent>
                    </Card>

                    {summary?.riskSummary && (
                        <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs">
                            <CardHeader>
                                <CardTitle className="text-base text-[#12618F]">
                                    Ringkasan Risk Scoring Kelas Ampuan
                                </CardTitle>
                                <CardDescription>
                                    Data Belum Lengkap: {summary.riskSummary.incomplete_count} siswa
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <RiskDonutChart
                                    low={summary.riskSummary.low_count}
                                    medium={summary.riskSummary.medium_count}
                                    high={summary.riskSummary.high_count}
                                />
                            </CardContent>
                        </Card>
                    )}
                </div>

                <div className="space-y-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 className="flex items-center gap-2 text-base font-bold text-[#12618F] dark:text-sky-200">
                                <CalendarDays className="h-4 w-4 text-[#08A9E8]" />
                                <span>Jadwal Mengajar Hari Ini &amp; Mingguan (Senin–Sabtu)</span>
                            </h2>
                            <p className="text-xs text-muted-foreground">
                                Menampilkan mata pelajaran dan kelas yang Anda ampu beserta status berlangsung secara real-time.
                            </p>
                        </div>
                        <Button asChild size="sm" variant="outline" className="border-[#DDF4FF] bg-white text-xs">
                            <Link href={route('guru.schedule')}>Jadwal Lengkap Senin–Sabtu</Link>
                        </Button>
                    </div>
                    <WeeklyScheduleBoard
                        schedules={weeklySchedule}
                        mode="guru"
                        compact
                        pdfUrl={route('guru.schedule.pdf')}
                    />
                </div>

                {summary?.riskSummary && (
                    <ClassRiskAlertsPanel
                        groups={summary.classRiskAlerts ?? []}
                        compact
                        title="Pantauan Otomatis Bahaya & Warning per Kelas Ampuan"
                    />
                )}

                <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs dark:border-sky-900/50 dark:bg-slate-900">
                    <CardHeader>
                        <CardTitle className="text-lg text-[#12618F]">Kelas &amp; Mata Pelajaran yang Diampu</CardTitle>
                        <CardDescription>
                            Daftar penugasan aktif berdasarkan data penugasan guru pada database.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        {assignments.length === 0 ? (
                            <div className="rounded-xl border border-dashed border-[#DDF4FF] bg-[#F4FAFD] p-8 text-center text-sm text-muted-foreground">
                                Belum ada penugasan kelas atau mata pelajaran yang tercatat untuk akun Anda.
                            </div>
                        ) : (
                            <div className="grid grid-cols-1 gap-3.5 md:grid-cols-2 lg:grid-cols-3">
                                {assignments.map((item) => (
                                    <Card
                                        key={item.id}
                                        className="rounded-xl border-[#DDF4FF] bg-[#F4FAFD] shadow-none dark:border-sky-900/50 dark:bg-slate-900/60"
                                    >
                                        <CardHeader className="pb-3">
                                            <div className="flex items-start justify-between gap-2">
                                                <div>
                                                    <CardTitle className="text-base text-[#12618F]">
                                                        Kelas {item.classroom.name}
                                                    </CardTitle>
                                                    <CardDescription>
                                                        Tahun Ajaran {item.classroom.academic_year}
                                                    </CardDescription>
                                                </div>
                                                {item.is_homeroom && <Badge variant="secondary">Wali Kelas</Badge>}
                                            </div>
                                        </CardHeader>
                                        <CardContent className="flex flex-col items-start justify-between gap-3 pt-0 sm:flex-row sm:items-center">
                                            <div className="flex items-center gap-2 text-sm font-medium text-[#12618F] dark:text-sky-300">
                                                <BookOpen className="h-4 w-4 shrink-0 text-[#08A9E8]" />
                                                <span>
                                                    {item.subject.name} ({item.subject.code})
                                                </span>
                                            </div>
                                            <Button asChild size="sm" variant="outline" className="w-full rounded-xl border-[#DDF4FF] hover:bg-white sm:w-auto">
                                                <Link href={route('guru.classroom.show', item.classroom.id)}>
                                                    Detail Kelas
                                                    <ArrowRight className="ml-1.5 h-3.5 w-3.5" />
                                                </Link>
                                            </Button>
                                        </CardContent>
                                    </Card>
                                ))}
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
