import { AttendanceStatusBadge } from '@/components/attendance/attendance-status-badge';
import { ClientPagination, useClientPagination } from '@/components/client-pagination';
import { RoleHeroBanner } from '@/components/dashboard/role-ui';
import { FlashBanner } from '@/components/master-data/flash-banner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type EducationUnitSummary } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import {
    BarChart3,
    CalendarCheck2,
    CalendarRange,
    ChevronDown,
    ChevronRight,
    ClipboardList,
    Download,
    Eye,
    Printer,
    Search,
} from 'lucide-react';
import { FormEvent, useState } from 'react';

interface StudentAttendanceItem {
    id: number;
    attendance_date: string;
    status: string;
    notes: string | null;
}

interface StudentAttendanceGroup {
    student_id: number;
    student_name: string;
    nis: string;
    unit_code: string;
    classroom_name: string;
    hadir: number;
    sakit: number;
    izin: number;
    alpa: number;
    total: number;
    percentage: number;
    items: StudentAttendanceItem[];
}

interface AcademicYearWithSemesters {
    id: number;
    name: string;
    is_active: boolean;
    semesters: Array<{ id: number; type: string; name: string; is_active: boolean }>;
}

interface AttendanceIndexProps {
    studentGroups?: StudentAttendanceGroup[];
    units: EducationUnitSummary[];
    classrooms: Array<{ id: number; education_unit_id: number; name: string; academic_year: string }>;
    academicYears: AcademicYearWithSemesters[];
    statusOptions: Array<{ value: string; label: string }>;
    filters: {
        search: string;
        education_unit_id: string;
        classroom_id: string;
        academic_year_id: string;
        semester_id: string;
        status: string;
    };
    isFoundationAdmin: boolean;
    canManageHolidays: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Absensi Siswa', href: '/absensi' }];

export default function AttendanceIndex({
    studentGroups = [],
    units,
    classrooms,
    academicYears,
    statusOptions,
    filters,
    isFoundationAdmin,
    canManageHolidays,
}: AttendanceIndexProps) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [unitFilter, setUnitFilter] = useState(filters.education_unit_id || 'all');
    const [classroomFilter, setClassroomFilter] = useState(filters.classroom_id || 'all');
    const [yearFilter, setYearFilter] = useState(filters.academic_year_id || 'all');
    const [semesterFilter, setSemesterFilter] = useState(filters.semester_id || 'all');
    const [statusFilter, setStatusFilter] = useState(filters.status || 'all');
    const attendancePagination = useClientPagination(studentGroups, 12);
    const [expandedIds, setExpandedIds] = useState<Record<number, boolean>>(() =>
        Object.fromEntries(studentGroups.slice(0, 2).map((group) => [group.student_id, true])),
    );

    const toggleExpand = (studentId: number) => {
        setExpandedIds((prev) => ({ ...prev, [studentId]: !prev[studentId] }));
    };

    const selectedYear = academicYears.find((y) => String(y.id) === yearFilter);
    const availableSemesters = selectedYear?.semesters ?? [];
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
            status: statusFilter,
            ...overrides,
        };

        return {
            search: next.search || undefined,
            education_unit_id: next.education_unit_id !== 'all' ? next.education_unit_id : undefined,
            classroom_id: next.classroom_id !== 'all' ? next.classroom_id : undefined,
            academic_year_id: next.academic_year_id || 'all',
            semester_id: next.semester_id || 'all',
            status: next.status !== 'all' ? next.status : undefined,
        };
    };

    const handleSearch = (e: FormEvent) => {
        e.preventDefault();
        router.get(route('attendance.index'), buildParams(), { preserveState: true, replace: true });
    };

    const applyFilters = (overrides: Record<string, string | undefined>) => {
        router.get(route('attendance.index'), buildParams(overrides), { preserveState: true, replace: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Absensi Siswa" />

            <div className="flex flex-1 flex-col gap-5 p-4 sm:gap-6 md:p-6">
                <FlashBanner />

                <RoleHeroBanner
                    className="print:hidden"
                    badges={
                        <Badge className="flex items-center gap-1.5 border-0 bg-white/20 text-white backdrop-blur-xs">
                            <CalendarCheck2 className="h-3.5 w-3.5" />
                            <span>Akademik &amp; Kehadiran</span>
                        </Badge>
                    }
                    title="Absensi &amp; Rekap Kehadiran Siswa"
                    description="Klik nama siswa untuk melihat rincian tanggal absensinya. Input harian, rekap, dan kalender libur tergabung dalam satu halaman."
                    actions={
                        <>
                            <Button
                                asChild
                                className="w-full rounded-xl border border-white/25 bg-[#08A9E8] text-white shadow-sm hover:bg-[#0694cc] sm:w-auto"
                            >
                                <Link href={route('attendance.input')}>
                                    <ClipboardList className="mr-2 h-4 w-4" />
                                    Input Absensi
                                </Link>
                            </Button>
                            <Button
                                asChild
                                variant="secondary"
                                className="w-full rounded-xl bg-white/95 text-[#0F2D4A] hover:bg-white sm:w-auto"
                            >
                                <Link href={route('attendance.recap')}>
                                    <BarChart3 className="mr-2 h-4 w-4 text-[#08A9E8]" />
                                    Rekap Detail
                                </Link>
                            </Button>
                            {canManageHolidays && (
                                <Button
                                    asChild
                                    variant="secondary"
                                    className="w-full rounded-xl border border-white/25 bg-white/15 text-white hover:bg-white/25 sm:w-auto"
                                >
                                    <Link href={route('attendance.holidays.index')}>
                                        <CalendarRange className="mr-2 h-4 w-4" />
                                        Kalender Libur
                                    </Link>
                                </Button>
                            )}
                            <Button
                                asChild
                                variant="secondary"
                                className="w-full rounded-xl border border-white/25 bg-white/15 text-white hover:bg-white/25 sm:w-auto"
                            >
                                <a href={route('attendance.export', buildParams())}>
                                    <Download className="mr-2 h-4 w-4" />
                                    Export
                                </a>
                            </Button>
                            <Button
                                type="button"
                                variant="secondary"
                                className="w-full rounded-xl border border-white/25 bg-white/15 text-white hover:bg-white/25 sm:w-auto"
                                onClick={() => window.print()}
                            >
                                <Printer className="mr-2 h-4 w-4" />
                                Cetak
                            </Button>
                        </>
                    }
                />

                <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                    <CardHeader className="pb-3">
                        <CardTitle className="text-base">Ringkasan Kehadiran per Siswa ({studentGroups.length} Siswa)</CardTitle>
                        <CardDescription className="print:hidden">
                            Klik baris siswa untuk membuka riwayat tanggal kehadiran harian.
                        </CardDescription>

                        <form onSubmit={handleSearch} className="mt-3 grid grid-cols-1 gap-3 md:grid-cols-3 lg:grid-cols-6 print:hidden">
                            <div className="relative md:col-span-2">
                                <Search className="absolute top-2.5 left-2.5 h-4 w-4 text-muted-foreground" />
                                <Input
                                    placeholder="Cari nama atau NIS..."
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    className="pl-8"
                                />
                            </div>

                            {isFoundationAdmin && (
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
                            )}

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
                                            {classroom.name} ({classroom.academic_year})
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>

                            <Select
                                value={yearFilter}
                                onValueChange={(value) => {
                                    setYearFilter(value);
                                    setSemesterFilter('all');
                                    applyFilters({ academic_year_id: value, semester_id: 'all' });
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Semua Tahun" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Semua Tahun</SelectItem>
                                    {academicYears.map((year) => (
                                        <SelectItem key={year.id} value={String(year.id)}>
                                            {year.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>

                            <div className="flex gap-2">
                                <Select
                                    value={semesterFilter}
                                    onValueChange={(value) => {
                                        setSemesterFilter(value);
                                        applyFilters({ semester_id: value });
                                    }}
                                    disabled={availableSemesters.length === 0}
                                >
                                    <SelectTrigger>
                                        <SelectValue placeholder="Semester" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">Semua Semester</SelectItem>
                                        {availableSemesters.map((semester) => (
                                            <SelectItem key={semester.id} value={String(semester.id)}>
                                                {semester.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <Button type="submit" variant="outline">
                                    Cari
                                </Button>
                            </div>
                        </form>
                    </CardHeader>
                    <CardContent>
                        {studentGroups.length === 0 ? (
                            <div className="rounded-xl border border-dashed border-sky-200 bg-sky-50/40 p-10 text-center text-sm text-muted-foreground dark:border-sky-900 dark:bg-slate-900/40">
                                Belum ada catatan absensi yang sesuai dengan filter saat ini.
                            </div>
                        ) : (
                            <>
                                <div className="grid grid-cols-1 gap-2.5 lg:grid-cols-2">
                                    {attendancePagination.pageItems.map((group) => {
                                    const isOpen = Boolean(expandedIds[group.student_id]);
                                    return (
                                        <div
                                            key={group.student_id}
                                            className={`overflow-hidden rounded-xl border border-[#DDF4FF] bg-white transition dark:border-sky-900/50 dark:bg-slate-950/30 ${
                                                isOpen ? 'col-span-full ring-2 ring-[#08A9E8]/25' : ''
                                            }`}
                                        >
                                            <button
                                                type="button"
                                                onClick={() => toggleExpand(group.student_id)}
                                                className="flex w-full flex-wrap items-center justify-between gap-2 bg-[#F4FAFD]/70 px-4 py-3 text-left transition hover:bg-[#DDF4FF]/40"
                                            >
                                                <div className="flex items-center gap-2.5">
                                                    {isOpen ? (
                                                        <ChevronDown className="h-4 w-4 shrink-0 text-[#08A9E8] print:hidden" />
                                                    ) : (
                                                        <ChevronRight className="h-4 w-4 shrink-0 text-[#12618F] print:hidden" />
                                                    )}
                                                    <div>
                                                        <p className="text-sm font-semibold text-[#12618F]">
                                                            {group.student_name}{' '}
                                                            <span className="font-mono text-xs font-normal text-muted-foreground">
                                                                (NIS: {group.nis})
                                                            </span>
                                                        </p>
                                                        <p className="text-xs text-muted-foreground">
                                                            {group.unit_code} • {group.classroom_name} • {group.total} hari tercatat
                                                        </p>
                                                    </div>
                                                </div>

                                                <div className="flex flex-wrap items-center gap-1.5 text-xs">
                                                    <Badge className="bg-emerald-600 text-white">H: {group.hadir}</Badge>
                                                    <Badge variant="outline">S: {group.sakit}</Badge>
                                                    <Badge variant="outline">I: {group.izin}</Badge>
                                                    <Badge
                                                        className={group.alpa > 0 ? 'bg-rose-600 text-white' : ''}
                                                        variant={group.alpa > 0 ? 'default' : 'outline'}
                                                    >
                                                        A: {group.alpa}
                                                    </Badge>
                                                    <Badge className="bg-[#12618F] font-mono text-white">
                                                        {group.percentage.toFixed(1)}%
                                                    </Badge>
                                                </div>
                                            </button>

                                            <div
                                                className={`${
                                                    isOpen ? 'block' : 'hidden print:block'
                                                } overflow-x-auto border-t border-[#DDF4FF] p-3`}
                                            >
                                                <Table>
                                                    <TableHeader>
                                                        <TableRow>
                                                            <TableHead>Tanggal</TableHead>
                                                            <TableHead>Status</TableHead>
                                                            <TableHead>Catatan</TableHead>
                                                            <TableHead className="text-right print:hidden">Aksi</TableHead>
                                                        </TableRow>
                                                    </TableHeader>
                                                    <TableBody>
                                                        {group.items.map((item) => (
                                                            <TableRow key={item.id}>
                                                                <TableCell className="text-xs font-medium">
                                                                    {item.attendance_date}
                                                                </TableCell>
                                                                <TableCell>
                                                                    <AttendanceStatusBadge status={item.status} />
                                                                </TableCell>
                                                                <TableCell className="text-xs text-muted-foreground">
                                                                    {item.notes || '-'}
                                                                </TableCell>
                                                                <TableCell className="text-right print:hidden">
                                                                    <Button asChild size="sm" variant="ghost" className="h-7 px-2">
                                                                        <Link href={route('attendance.show', item.id)}>
                                                                            <Eye className="mr-1 h-3.5 w-3.5 text-[#08A9E8]" />
                                                                            Edit
                                                                        </Link>
                                                                    </Button>
                                                                </TableCell>
                                                            </TableRow>
                                                        ))}
                                                    </TableBody>
                                                </Table>
                                            </div>
                                        </div>
                                    );
                                    })}
                                </div>
                                <ClientPagination
                                    page={attendancePagination.page}
                                    totalPages={attendancePagination.totalPages}
                                    totalItems={attendancePagination.totalItems}
                                    startItem={attendancePagination.startItem}
                                    endItem={attendancePagination.endItem}
                                    pageSize={attendancePagination.pageSize}
                                    onPageChange={attendancePagination.setPage}
                                    onPageSizeChange={attendancePagination.setPageSize}
                                    unitLabel="siswa"
                                />
                            </>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
