import { AttendanceStatusBadge } from '@/components/attendance/attendance-status-badge';
import { RoleHeroBanner } from '@/components/dashboard/role-ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';
import { CalendarCheck2, Printer } from 'lucide-react';
import { useState } from 'react';

interface AttendanceRecordRow {
    id: number;
    attendance_date: string;
    status: string;
    notes: string | null;
    classroom?: { name: string };
    academic_year?: { name: string };
    semester?: { name: string };
    recorded_by_user?: { name: string } | null;
}

interface SiswaAttendanceProps {
    student: {
        nis: string | null;
        full_name: string;
        education_unit: { code: string; name: string } | null;
        classroom: { name: string; academic_year: string } | null;
    } | null;
    academicYears: Array<{
        id: number;
        name: string;
        semesters: Array<{ id: number; name: string }>;
    }>;
    selection: {
        academic_year_id: number | null;
        semester_id: number | null;
        period_type: string;
        date: string;
        month: string;
    };
    summary: {
        hadir_count: number;
        sakit_count: number;
        izin_count: number;
        alpa_count: number;
        valid_days_count: number;
        attendance_percentage: number | null;
        has_data: boolean;
    } | null;
    records: AttendanceRecordRow[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard Siswa', href: '/siswa/dashboard' },
    { title: 'Riwayat Absensi', href: '/siswa/absensi' },
];

const PERIOD_LABELS: Record<string, string> = {
    harian: 'Harian',
    mingguan: 'Mingguan',
    bulanan: 'Bulanan',
    semester: 'Per Semester',
    tahun_ajaran: 'Per Tahun Ajaran',
};

export default function SiswaAttendance({
    student,
    academicYears,
    selection,
    summary,
    records,
}: SiswaAttendanceProps) {
    const [yearId, setYearId] = useState(selection.academic_year_id ? String(selection.academic_year_id) : '');
    const [semesterId, setSemesterId] = useState(selection.semester_id ? String(selection.semester_id) : '');
    const [periodType, setPeriodType] = useState(selection.period_type || 'semester');
    const [date, setDate] = useState(selection.date || '');
    const [month, setMonth] = useState(selection.month || '');

    const semesters = academicYears.find((y) => String(y.id) === yearId)?.semesters ?? [];

    const applyFilter = (overrides: Record<string, string | undefined> = {}) => {
        const next = {
            academic_year_id: yearId,
            semester_id: semesterId,
            period_type: periodType,
            date,
            month,
            ...overrides,
        };

        router.get(
            route('siswa.attendance'),
            {
                academic_year_id: next.academic_year_id || undefined,
                semester_id: next.semester_id || undefined,
                period_type: next.period_type,
                date: next.period_type === 'harian' || next.period_type === 'mingguan' ? next.date || undefined : undefined,
                month: next.period_type === 'bulanan' ? next.month || undefined : undefined,
            },
            { preserveState: false }
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Riwayat Absensi Saya" />

            <div className="flex flex-1 flex-col gap-5 p-4 sm:gap-6 md:p-6">
                <RoleHeroBanner
                    className="print:hidden"
                    badges={
                        <Badge className="flex items-center gap-1.5 border-0 bg-white/20 text-white backdrop-blur-xs">
                            <CalendarCheck2 className="h-3.5 w-3.5" />
                            <span>Portal Absensi Siswa</span>
                        </Badge>
                    }
                    title="Riwayat & Rekap Absensi Pribadi"
                    description={
                        student
                            ? `${student.full_name} (NIS: ${student.nis || '-'}) • ${student.education_unit?.name ?? '-'} • Kelas ${student.classroom?.name ?? '-'}`
                            : 'Profil siswa belum tersedia.'
                    }
                    actions={
                        <Button
                            type="button"
                            variant="secondary"
                            className="w-full rounded-xl bg-white/95 text-[#0F2D4A] hover:bg-white sm:w-auto"
                            onClick={() => window.print()}
                        >
                            <Printer className="mr-2 h-4 w-4 text-[#08A9E8]" />
                            Cetak Rekap
                        </Button>
                    }
                />

                <Card className="print:hidden">
                    <CardHeader className="pb-3">
                        <CardTitle className="text-base">Filter Periode Kehadiran</CardTitle>
                        <CardDescription>Lihat catatan kehadiran harian atau ringkasan periode tertentu (hanya baca).</CardDescription>
                    </CardHeader>
                    <CardContent className="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-4">
                        <div className="space-y-1.5">
                            <Label>Periode</Label>
                            <Select
                                value={periodType}
                                onValueChange={(value) => {
                                    setPeriodType(value);
                                    applyFilter({ period_type: value });
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {Object.entries(PERIOD_LABELS).map(([key, label]) => (
                                        <SelectItem key={key} value={key}>
                                            {label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="space-y-1.5">
                            <Label>Tahun Ajaran</Label>
                            <Select
                                value={yearId}
                                onValueChange={(value) => {
                                    setYearId(value);
                                    const firstSem = academicYears.find((y) => String(y.id) === value)?.semesters[0]?.id;
                                    const nextSem = firstSem ? String(firstSem) : '';
                                    setSemesterId(nextSem);
                                    applyFilter({ academic_year_id: value, semester_id: nextSem });
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Pilih Tahun" />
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

                        {periodType === 'semester' && (
                            <div className="space-y-1.5">
                                <Label>Semester</Label>
                                <Select
                                    value={semesterId}
                                    onValueChange={(value) => {
                                        setSemesterId(value);
                                        applyFilter({ semester_id: value });
                                    }}
                                >
                                    <SelectTrigger>
                                        <SelectValue placeholder="Pilih Semester" />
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
                        )}

                        {(periodType === 'harian' || periodType === 'mingguan') && (
                            <div className="space-y-1.5">
                                <Label htmlFor="siswa-att-date">Tanggal</Label>
                                <Input
                                    id="siswa-att-date"
                                    type="date"
                                    value={date}
                                    onChange={(e) => {
                                        setDate(e.target.value);
                                        applyFilter({ date: e.target.value });
                                    }}
                                />
                            </div>
                        )}

                        {periodType === 'bulanan' && (
                            <div className="space-y-1.5">
                                <Label htmlFor="siswa-att-month">Bulan</Label>
                                <Input
                                    id="siswa-att-month"
                                    type="month"
                                    value={month}
                                    onChange={(e) => {
                                        setMonth(e.target.value);
                                        applyFilter({ month: e.target.value });
                                    }}
                                />
                            </div>
                        )}
                    </CardContent>
                </Card>

                {summary && (
                    <div className="grid grid-cols-2 gap-4 md:grid-cols-6">
                        <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                            <CardContent className="p-4">
                                <p className="text-xs text-muted-foreground">Persentase Kehadiran</p>
                                <p className="mt-1 text-2xl font-bold text-sky-700 dark:text-sky-300">
                                    {summary.attendance_percentage !== null
                                        ? `${summary.attendance_percentage}%`
                                        : 'Belum Tersedia'}
                                </p>
                            </CardContent>
                        </Card>
                        <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                            <CardContent className="p-4">
                                <p className="text-xs text-muted-foreground">Hari Tercatat</p>
                                <p className="mt-1 text-2xl font-bold">{summary.valid_days_count}</p>
                            </CardContent>
                        </Card>
                        <Card className="rounded-xl border-emerald-100 shadow-xs dark:border-emerald-900/40">
                            <CardContent className="p-4">
                                <p className="text-xs text-muted-foreground">Hadir</p>
                                <p className="mt-1 text-2xl font-bold text-emerald-700">{summary.hadir_count}</p>
                            </CardContent>
                        </Card>
                        <Card className="rounded-xl border-amber-100 shadow-xs dark:border-amber-900/40">
                            <CardContent className="p-4">
                                <p className="text-xs text-muted-foreground">Sakit</p>
                                <p className="mt-1 text-2xl font-bold text-amber-700">{summary.sakit_count}</p>
                            </CardContent>
                        </Card>
                        <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/40">
                            <CardContent className="p-4">
                                <p className="text-xs text-muted-foreground">Izin</p>
                                <p className="mt-1 text-2xl font-bold text-sky-700">{summary.izin_count}</p>
                            </CardContent>
                        </Card>
                        <Card className="rounded-xl border-rose-100 shadow-xs dark:border-rose-900/40">
                            <CardContent className="p-4">
                                <p className="text-xs text-muted-foreground">Alpa</p>
                                <p className="mt-1 text-2xl font-bold text-rose-700">{summary.alpa_count}</p>
                            </CardContent>
                        </Card>
                    </div>
                )}

                <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                    <CardHeader className="pb-3">
                        <div className="flex items-center justify-between">
                            <CardTitle className="text-base">Riwayat Kehadiran ({records.length} hari)</CardTitle>
                            <Badge variant="outline">Hanya Baca</Badge>
                        </div>
                    </CardHeader>
                    <CardContent>
                        {records.length === 0 ? (
                            <div className="rounded-xl border border-dashed border-sky-200 bg-sky-50/40 p-8 text-center text-sm text-muted-foreground">
                                Belum ada catatan absensi pada periode yang dipilih.
                            </div>
                        ) : (
                            <div className="overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow className="bg-sky-50/60 dark:bg-slate-900/60">
                                            <TableHead>Tanggal</TableHead>
                                            <TableHead>Kelas</TableHead>
                                            <TableHead>Periode</TableHead>
                                            <TableHead>Status</TableHead>
                                            <TableHead>Catatan</TableHead>
                                            <TableHead>Dicatat Oleh</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {records.map((row) => (
                                            <TableRow key={row.id}>
                                                <TableCell className="font-medium whitespace-nowrap">
                                                    {row.attendance_date}
                                                </TableCell>
                                                <TableCell>{row.classroom?.name ?? '-'}</TableCell>
                                                <TableCell className="text-xs text-muted-foreground">
                                                    {row.academic_year?.name} • {row.semester?.name}
                                                </TableCell>
                                                <TableCell>
                                                    <AttendanceStatusBadge status={row.status} />
                                                </TableCell>
                                                <TableCell className="text-xs text-muted-foreground">
                                                    {row.notes || '-'}
                                                </TableCell>
                                                <TableCell className="text-xs text-muted-foreground">
                                                    {row.recorded_by_user?.name ?? '-'}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
