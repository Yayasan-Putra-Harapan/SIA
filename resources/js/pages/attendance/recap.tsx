import { FlashBanner } from '@/components/master-data/flash-banner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type EducationUnitSummary } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, BarChart3, Download, Info, Printer, Search } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface StudentRecapRow {
    student_id: number;
    nis: string | null;
    full_name: string;
    unit_code: string | null;
    unit_name: string | null;
    unit_level: string | null;
    classroom_id: number | null;
    classroom_name: string | null;
    hadir_count: number;
    sakit_count: number;
    izin_count: number;
    alpa_count: number;
    absent_count: number;
    valid_days_count: number;
    attendance_percentage: number | null;
    has_data: boolean;
    data_status: 'available' | 'unavailable';
    risk_analysis_eligible: boolean;
}

interface ClassroomRecapRow {
    classroom_id: number;
    classroom_name: string;
    unit_code: string | null;
    student_count: number;
    students_with_data_count: number;
    hadir_count: number;
    sakit_count: number;
    izin_count: number;
    alpa_count: number;
    valid_days_count: number;
    attendance_percentage: number | null;
    has_data: boolean;
    data_status: 'available' | 'unavailable';
}

interface AttendanceRecapProps {
    units: EducationUnitSummary[];
    classrooms: Array<{ id: number; education_unit_id: number; name: string; academic_year: string }>;
    academicYears: Array<{
        id: number;
        name: string;
        is_active: boolean;
        semesters: Array<{ id: number; type: string; name: string; is_active: boolean }>;
    }>;
    studentRecaps: StudentRecapRow[];
    classroomRecaps: ClassroomRecapRow[];
    riskEligibleLevels: string[];
    filters: {
        search: string;
        education_unit_id: string;
        classroom_id: string;
        academic_year_id: number | null;
        semester_id: number | null;
        period_type: string;
        date: string;
        month: string;
    };
    isFoundationAdmin: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Daftar Absensi Siswa', href: '/absensi' },
    { title: 'Rekap Kehadiran', href: '/absensi/rekap' },
];

const PERIOD_LABELS: Record<string, string> = {
    harian: 'Harian',
    mingguan: 'Mingguan',
    bulanan: 'Bulanan',
    semester: 'Per Semester',
    tahun_ajaran: 'Per Tahun Ajaran',
};

export default function AttendanceRecap({
    units,
    classrooms,
    academicYears,
    studentRecaps,
    classroomRecaps,
    riskEligibleLevels,
    filters,
    isFoundationAdmin,
}: AttendanceRecapProps) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [unitFilter, setUnitFilter] = useState(filters.education_unit_id || 'all');
    const [classroomFilter, setClassroomFilter] = useState(filters.classroom_id || 'all');
    const [yearFilter, setYearFilter] = useState(filters.academic_year_id ? String(filters.academic_year_id) : '');
    const [semesterFilter, setSemesterFilter] = useState(filters.semester_id ? String(filters.semester_id) : '');
    const [periodType, setPeriodType] = useState(filters.period_type || 'semester');
    const [date, setDate] = useState(filters.date || '');
    const [month, setMonth] = useState(filters.month || '');

    const selectedYear = academicYears.find((y) => String(y.id) === yearFilter);
    const semesters = selectedYear?.semesters ?? [];
    const filteredClassrooms = classrooms.filter(
        (c) => unitFilter === 'all' || String(c.education_unit_id) === unitFilter
    );

    const buildParams = (overrides: Record<string, string | undefined> = {}) => {
        const next = {
            search,
            education_unit_id: unitFilter,
            classroom_id: classroomFilter,
            academic_year_id: yearFilter,
            semester_id: semesterFilter,
            period_type: periodType,
            date,
            month,
            ...overrides,
        };

        return {
            search: next.search || undefined,
            education_unit_id: next.education_unit_id !== 'all' ? next.education_unit_id : undefined,
            classroom_id: next.classroom_id !== 'all' ? next.classroom_id : undefined,
            academic_year_id: next.academic_year_id || undefined,
            semester_id: next.semester_id || undefined,
            period_type: next.period_type,
            date: next.period_type === 'harian' || next.period_type === 'mingguan' ? next.date || undefined : undefined,
            month: next.period_type === 'bulanan' ? next.month || undefined : undefined,
        };
    };

    const applyFilters = (overrides: Record<string, string | undefined> = {}) => {
        router.get(route('attendance.recap'), buildParams(overrides), { preserveState: true, replace: true });
    };

    const handleSubmit = (e: FormEvent) => {
        e.preventDefault();
        applyFilters();
    };

    const exportHref = route('attendance.recap', { ...buildParams(), export: 'csv' });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Rekap Kehadiran Siswa" />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <FlashBanner />

                <div className="flex flex-col justify-between gap-4 rounded-2xl border border-sky-100 bg-gradient-to-r from-sky-50 via-white to-sky-50/70 p-6 shadow-xs md:flex-row md:items-center dark:border-sky-900/50 dark:from-slate-900 dark:via-slate-900 dark:to-sky-950/30">
                    <div className="space-y-1">
                        <div className="flex items-center gap-2 text-sky-700 dark:text-sky-300">
                            <BarChart3 className="h-5 w-5" />
                            <span className="text-xs font-semibold uppercase tracking-wider">Rekapitulasi Kehadiran</span>
                        </div>
                        <h1 className="text-2xl font-bold tracking-tight text-slate-900 dark:text-slate-100">
                            Rekap Absensi Per Kelas &amp; Per Siswa
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Formula resmi: <strong>(Jumlah Hadir / Hari Efektif Tercatat) × 100%</strong>. Periode
                            tanpa data ditandai <em>Belum Tersedia</em>.
                        </p>
                    </div>

                    <div className="flex flex-wrap gap-2 print:hidden">
                        <Button asChild variant="outline" className="border-sky-200 bg-white hover:bg-sky-50 dark:border-sky-800 dark:bg-slate-900">
                            <Link href={route('attendance.index')}>
                                <ArrowLeft className="mr-2 h-4 w-4" />
                                Daftar Absensi
                            </Link>
                        </Button>
                        <Button asChild variant="outline" className="border-sky-200 bg-white hover:bg-sky-50 dark:border-sky-800 dark:bg-slate-900">
                            <a href={exportHref}>
                                <Download className="mr-2 h-4 w-4 text-sky-600" />
                                Export CSV
                            </a>
                        </Button>
                        <Button type="button" variant="outline" onClick={() => window.print()}>
                            <Printer className="mr-2 h-4 w-4 text-sky-600" />
                            Cetak Laporan
                        </Button>
                    </div>
                </div>

                <Card className="rounded-xl border-sky-100 shadow-xs print:hidden dark:border-sky-900/50">
                    <CardHeader className="pb-3">
                        <CardTitle className="text-base">Periode &amp; Cakupan Rekapitulasi</CardTitle>
                        <CardDescription>
                            Pilih jenis periode (Harian, Mingguan, Bulanan, Semester, Tahun Ajaran) untuk menghitung
                            statistik secara terisolasi.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={handleSubmit} className="grid grid-cols-1 gap-3 md:grid-cols-2 lg:grid-cols-4">
                            <div className="space-y-1.5">
                                <Label>Jenis Periode</Label>
                                <Select
                                    value={periodType}
                                    onValueChange={(value) => {
                                        setPeriodType(value);
                                        applyFilters({ period_type: value });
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
                                    value={yearFilter}
                                    onValueChange={(value) => {
                                        setYearFilter(value);
                                        const firstSem = academicYears.find((y) => String(y.id) === value)?.semesters[0]?.id;
                                        const nextSemStr = firstSem ? String(firstSem) : '';
                                        setSemesterFilter(nextSemStr);
                                        applyFilters({ academic_year_id: value, semester_id: nextSemStr });
                                    }}
                                >
                                    <SelectTrigger>
                                        <SelectValue placeholder="Pilih Tahun" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {academicYears.map((year) => (
                                            <SelectItem key={year.id} value={String(year.id)}>
                                                {year.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            {periodType === 'semester' && (
                                <div className="space-y-1.5">
                                    <Label>Semester</Label>
                                    <Select
                                        value={semesterFilter}
                                        onValueChange={(value) => {
                                            setSemesterFilter(value);
                                            applyFilters({ semester_id: value });
                                        }}
                                    >
                                        <SelectTrigger>
                                            <SelectValue placeholder="Pilih Semester" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {semesters.map((semester) => (
                                                <SelectItem key={semester.id} value={String(semester.id)}>
                                                    {semester.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                            )}

                            {(periodType === 'harian' || periodType === 'mingguan') && (
                                <div className="space-y-1.5">
                                    <Label htmlFor="recap-date">
                                        {periodType === 'harian' ? 'Tanggal' : 'Tanggal dalam Minggu'}
                                    </Label>
                                    <Input
                                        id="recap-date"
                                        type="date"
                                        value={date}
                                        onChange={(e) => setDate(e.target.value)}
                                    />
                                </div>
                            )}

                            {periodType === 'bulanan' && (
                                <div className="space-y-1.5">
                                    <Label htmlFor="recap-month">Bulan</Label>
                                    <Input
                                        id="recap-month"
                                        type="month"
                                        value={month}
                                        onChange={(e) => setMonth(e.target.value)}
                                    />
                                </div>
                            )}

                            {isFoundationAdmin && (
                                <div className="space-y-1.5">
                                    <Label>Unit Pendidikan</Label>
                                    <Select
                                        value={unitFilter}
                                        onValueChange={(value) => {
                                            setUnitFilter(value);
                                            setClassroomFilter('all');
                                            applyFilters({ education_unit_id: value, classroom_id: 'all' });
                                        }}
                                    >
                                        <SelectTrigger>
                                            <SelectValue placeholder="Semua Unit" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="all">Semua Unit</SelectItem>
                                            {units.map((unit) => (
                                                <SelectItem key={unit.id} value={String(unit.id)}>
                                                    {unit.code} - {unit.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                            )}

                            <div className="space-y-1.5">
                                <Label>Kelas</Label>
                                <Select
                                    value={classroomFilter}
                                    onValueChange={(value) => {
                                        setClassroomFilter(value);
                                        applyFilters({ classroom_id: value });
                                    }}
                                >
                                    <SelectTrigger>
                                        <SelectValue placeholder="Semua Kelas" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">Semua Kelas</SelectItem>
                                        {filteredClassrooms.map((classroom) => (
                                            <SelectItem key={classroom.id} value={String(classroom.id)}>
                                                {classroom.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="recap-search">Cari Siswa (Nama / NIS)</Label>
                                <div className="relative">
                                    <Search className="absolute top-2.5 left-2.5 h-4 w-4 text-muted-foreground" />
                                    <Input
                                        id="recap-search"
                                        placeholder="Cari nama atau NIS..."
                                        value={search}
                                        onChange={(e) => setSearch(e.target.value)}
                                        className="pl-8"
                                    />
                                </div>
                            </div>

                            <div className="flex items-end">
                                <Button type="submit" className="bg-sky-600 text-white hover:bg-sky-700">
                                    Tampilkan Rekap
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>

                <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                    <CardHeader className="pb-3">
                        <CardTitle className="text-base">
                            Rekap Per Kelas — Periode {PERIOD_LABELS[periodType] ?? periodType}
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        {classroomRecaps.length === 0 ? (
                            <p className="text-sm text-muted-foreground">Belum ada data kelas yang sesuai dengan filter.</p>
                        ) : (
                            <div className="overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow className="bg-sky-50/60 dark:bg-slate-900/60">
                                            <TableHead>Kelas</TableHead>
                                            <TableHead>Unit</TableHead>
                                            <TableHead className="text-right">Siswa</TableHead>
                                            <TableHead className="text-right">Hadir</TableHead>
                                            <TableHead className="text-right">Sakit</TableHead>
                                            <TableHead className="text-right">Izin</TableHead>
                                            <TableHead className="text-right">Alpa</TableHead>
                                            <TableHead className="text-right">Hari Tercatat</TableHead>
                                            <TableHead className="text-right">Persentase Kehadiran</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {classroomRecaps.map((row) => (
                                            <TableRow key={row.classroom_id}>
                                                <TableCell className="font-medium">{row.classroom_name}</TableCell>
                                                <TableCell>{row.unit_code ?? '-'}</TableCell>
                                                <TableCell className="text-right">
                                                    {row.students_with_data_count}/{row.student_count}
                                                </TableCell>
                                                <TableCell className="text-right text-emerald-700">{row.hadir_count}</TableCell>
                                                <TableCell className="text-right text-amber-700">{row.sakit_count}</TableCell>
                                                <TableCell className="text-right text-sky-700">{row.izin_count}</TableCell>
                                                <TableCell className="text-right text-rose-700">{row.alpa_count}</TableCell>
                                                <TableCell className="text-right">{row.valid_days_count}</TableCell>
                                                <TableCell className="text-right font-semibold">
                                                    {row.attendance_percentage !== null ? (
                                                        <Badge className="bg-sky-600 text-white">
                                                            {row.attendance_percentage}%
                                                        </Badge>
                                                    ) : (
                                                        <Badge variant="outline">Belum Tersedia</Badge>
                                                    )}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                        )}
                    </CardContent>
                </Card>

                <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                    <CardHeader className="pb-3">
                        <CardTitle className="text-base">Rekap Per Siswa ({studentRecaps.length} siswa aktif)</CardTitle>
                        <CardDescription className="flex items-center gap-1.5 text-xs">
                            <Info className="h-4 w-4 text-sky-600" />
                            Jenjang siap analisis risiko AHP &amp; Risk Scoring berikutnya:{' '}
                            <strong>{riskEligibleLevels.map((l) => l.toUpperCase()).join(', ')}</strong>.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        {studentRecaps.length === 0 ? (
                            <p className="text-sm text-muted-foreground">Tidak ada siswa yang sesuai dengan filter.</p>
                        ) : (
                            <div className="overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow className="bg-sky-50/60 dark:bg-slate-900/60">
                                            <TableHead>Siswa</TableHead>
                                            <TableHead>Unit / Kelas</TableHead>
                                            <TableHead className="text-right">Hadir</TableHead>
                                            <TableHead className="text-right">Sakit</TableHead>
                                            <TableHead className="text-right">Izin</TableHead>
                                            <TableHead className="text-right">Alpa</TableHead>
                                            <TableHead className="text-right">Hari Valid</TableHead>
                                            <TableHead className="text-right">Persentase</TableHead>
                                            <TableHead className="text-right">Risk Scoring</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {studentRecaps.map((row) => (
                                            <TableRow key={row.student_id}>
                                                <TableCell>
                                                    <div className="font-medium">{row.full_name}</div>
                                                    <div className="text-xs text-muted-foreground">NIS: {row.nis ?? '-'}</div>
                                                </TableCell>
                                                <TableCell>
                                                    <div className="text-sm">{row.classroom_name ?? '-'}</div>
                                                    <div className="text-xs text-muted-foreground">{row.unit_code ?? '-'}</div>
                                                </TableCell>
                                                <TableCell className="text-right text-emerald-700">{row.hadir_count}</TableCell>
                                                <TableCell className="text-right text-amber-700">{row.sakit_count}</TableCell>
                                                <TableCell className="text-right text-sky-700">{row.izin_count}</TableCell>
                                                <TableCell className="text-right text-rose-700">{row.alpa_count}</TableCell>
                                                <TableCell className="text-right">{row.valid_days_count}</TableCell>
                                                <TableCell className="text-right font-semibold">
                                                    {row.attendance_percentage !== null ? (
                                                        <Badge className="bg-sky-600 text-white">
                                                            {row.attendance_percentage}%
                                                        </Badge>
                                                    ) : (
                                                        <Badge variant="outline">Belum Tersedia</Badge>
                                                    )}
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    {row.risk_analysis_eligible ? (
                                                        <Badge variant="outline" className="border-sky-200 bg-sky-50 text-sky-700">
                                                            Siap Dianalisis
                                                        </Badge>
                                                    ) : (
                                                        <Badge variant="outline" className="text-muted-foreground">
                                                            Non-Skor
                                                        </Badge>
                                                    )}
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
