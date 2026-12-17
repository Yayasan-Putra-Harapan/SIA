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
    Award,
    BarChart3,
    ChevronDown,
    ChevronRight,
    ClipboardList,
    Download,
    Eye,
    Printer,
    Search,
} from 'lucide-react';
import { FormEvent, useState } from 'react';

interface StudentGradeItem {
    id: number;
    subject_id: number;
    subject_code: string;
    subject_name: string;
    final_score: number;
    kkm_snapshot: number;
    is_passed: boolean;
}

interface StudentGradeGroup {
    group_key: string;
    student_id: number;
    student_name: string;
    nis: string;
    unit_code: string;
    classroom_name: string;
    semester_name: string;
    academic_year_name: string;
    subjects_count: number;
    average_score: number;
    below_kkm_count: number;
    items: StudentGradeItem[];
}

interface AcademicYearWithSemesters {
    id: number;
    name: string;
    is_active: boolean;
    semesters: Array<{ id: number; type: string; name: string; is_active: boolean }>;
}

interface GradesIndexProps {
    studentGroups?: StudentGradeGroup[];
    units: EducationUnitSummary[];
    classrooms: Array<{ id: number; education_unit_id: number; name: string; academic_year: string }>;
    subjects: Array<{ id: number; education_unit_id: number; code: string; name: string }>;
    academicYears: AcademicYearWithSemesters[];
    filters: {
        search: string;
        education_unit_id: string;
        classroom_id: string;
        subject_id: string;
        academic_year_id: string;
        semester_id: string;
        pass_status: string;
        sort_by: string;
        sort_dir: string;
    };
    isFoundationAdmin: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Nilai Siswa', href: '/nilai' }];

export default function GradesIndex({
    studentGroups = [],
    units,
    classrooms,
    academicYears,
    filters,
    isFoundationAdmin,
}: GradesIndexProps) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [unitFilter, setUnitFilter] = useState(filters.education_unit_id || 'all');
    const [classroomFilter, setClassroomFilter] = useState(filters.classroom_id || 'all');
    const [yearFilter, setYearFilter] = useState(filters.academic_year_id || 'all');
    const [semesterFilter, setSemesterFilter] = useState(filters.semester_id || 'all');
    const [passStatus, setPassStatus] = useState(filters.pass_status || 'all');
    const gradePagination = useClientPagination(studentGroups, 12);
    const [expandedKeys, setExpandedKeys] = useState<Record<string, boolean>>(() =>
        Object.fromEntries(studentGroups.slice(0, 2).map((group) => [group.group_key, true])),
    );

    const toggleExpand = (key: string) => {
        setExpandedKeys((prev) => ({ ...prev, [key]: !prev[key] }));
    };

    const allExpanded =
        studentGroups.length > 0 && studentGroups.every((group) => Boolean(expandedKeys[group.group_key]));

    const toggleAllExpanded = () => {
        if (allExpanded) {
            setExpandedKeys({});
            return;
        }
        setExpandedKeys(Object.fromEntries(studentGroups.map((group) => [group.group_key, true])));
    };

    const buildParams = (overrides: Record<string, string | undefined> = {}) => {
        const next = {
            search,
            education_unit_id: unitFilter,
            classroom_id: classroomFilter,
            academic_year_id: yearFilter,
            semester_id: semesterFilter,
            pass_status: passStatus,
            ...overrides,
        };

        return {
            search: next.search || undefined,
            education_unit_id: next.education_unit_id !== 'all' ? next.education_unit_id : undefined,
            classroom_id: next.classroom_id !== 'all' ? next.classroom_id : undefined,
            academic_year_id: next.academic_year_id || 'all',
            semester_id: next.semester_id || 'all',
            pass_status: next.pass_status !== 'all' ? next.pass_status : undefined,
        };
    };

    const applyFilters = (overrides: Record<string, string | undefined> = {}) => {
        router.get(route('grades.index'), buildParams(overrides), {
            preserveState: true,
            replace: true,
        });
    };

    const handleSearch = (e: FormEvent) => {
        e.preventDefault();
        applyFilters();
    };

    const selectedYearObj = academicYears.find((y) => String(y.id) === yearFilter);
    const availableSemesters = selectedYearObj
        ? selectedYearObj.semesters
        : academicYears.flatMap((y) => y.semesters);

    const exportHref = route('grades.export', buildParams());

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Nilai Siswa" />

            <div className="flex flex-1 flex-col gap-5 p-4 sm:gap-6 md:p-6">
                <FlashBanner />

                <RoleHeroBanner
                    className="print:hidden"
                    badges={
                        <Badge className="flex items-center gap-1.5 border-0 bg-white/20 text-white backdrop-blur-xs">
                            <Award className="h-3.5 w-3.5" />
                            <span>Akademik &amp; Nilai</span>
                        </Badge>
                    }
                    title="Nilai Siswa"
                    description="Klik nama siswa untuk melihat rincian seluruh nilai mata pelajarannya. Input, rekap, dan cetak tergabung dalam satu tempat."
                    actions={
                        <>
                            <Button
                                asChild
                                className="w-full rounded-xl border border-white/25 bg-[#08A9E8] text-white shadow-sm hover:bg-[#0694cc] sm:w-auto"
                            >
                                <Link href={route('grades.input')}>
                                    <ClipboardList className="mr-2 h-4 w-4" />
                                    Input Nilai
                                </Link>
                            </Button>
                            <Button
                                asChild
                                variant="secondary"
                                className="w-full rounded-xl bg-white/95 text-[#0F2D4A] hover:bg-white sm:w-auto"
                            >
                                <Link href={route('grades.recap')}>
                                    <BarChart3 className="mr-2 h-4 w-4 text-[#08A9E8]" />
                                    Rekap Nilai
                                </Link>
                            </Button>
                            <Button
                                asChild
                                variant="secondary"
                                className="w-full rounded-xl border border-white/25 bg-white/15 text-white hover:bg-white/25 sm:w-auto"
                            >
                                <a href={exportHref}>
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

                <Card className="border-[#DDF4FF] bg-white dark:border-slate-800 dark:bg-slate-900">
                    <CardHeader className="pb-4">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <CardTitle className="text-lg text-[#0F2D4A] dark:text-slate-100">
                                    Daftar Nilai per Siswa ({studentGroups.length} Siswa)
                                </CardTitle>
                                <CardDescription>
                                    Klik nama siswa atau tombol Buka Semua untuk melihat nilai tiap mata pelajaran.
                                </CardDescription>
                            </div>
                            {studentGroups.length > 0 && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={toggleAllExpanded}
                                    className="rounded-lg border-[#DDF4FF] text-[#12618F] hover:bg-[#F4FAFD] dark:border-slate-700 dark:text-sky-300 dark:hover:bg-slate-800 print:hidden"
                                >
                                    {allExpanded ? 'Tutup Semua' : 'Buka Semua'}
                                </Button>
                            )}
                        </div>

                        <form onSubmit={handleSearch} className="mt-3 grid grid-cols-1 gap-3 md:grid-cols-4 print:hidden">
                            <div className="relative md:col-span-2">
                                <Search className="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="Cari nama siswa atau NIS..."
                                    className="pl-9"
                                />
                            </div>

                            {isFoundationAdmin && (
                                <Select
                                    value={unitFilter}
                                    onValueChange={(val) => {
                                        setUnitFilter(val);
                                        applyFilters({ education_unit_id: val });
                                    }}
                                >
                                    <SelectTrigger>
                                        <SelectValue placeholder="Semua Unit" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">Semua Unit</SelectItem>
                                        {units.map((u) => (
                                            <SelectItem key={u.id} value={String(u.id)}>
                                                {u.code} — {u.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            )}

                            <Select
                                value={classroomFilter}
                                onValueChange={(val) => {
                                    setClassroomFilter(val);
                                    applyFilters({ classroom_id: val });
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Semua Kelas" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Semua Kelas</SelectItem>
                                    {classrooms.map((c) => (
                                        <SelectItem key={c.id} value={String(c.id)}>
                                            {c.name} ({c.academic_year})
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>

                            <Select
                                value={yearFilter}
                                onValueChange={(val) => {
                                    setYearFilter(val);
                                    setSemesterFilter('all');
                                    applyFilters({ academic_year_id: val, semester_id: 'all' });
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Semua Tahun Ajaran" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Semua Tahun Ajaran</SelectItem>
                                    {academicYears.map((y) => (
                                        <SelectItem key={y.id} value={String(y.id)}>
                                            {y.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>

                            <Select
                                value={semesterFilter}
                                onValueChange={(val) => {
                                    setSemesterFilter(val);
                                    applyFilters({ semester_id: val });
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Semua Semester" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Semua Semester</SelectItem>
                                    {availableSemesters.map((s) => (
                                        <SelectItem key={s.id} value={String(s.id)}>
                                            {s.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>

                            <div className="flex gap-2">
                                <Select
                                    value={passStatus}
                                    onValueChange={(val) => {
                                        setPassStatus(val);
                                        applyFilters({ pass_status: val });
                                    }}
                                >
                                    <SelectTrigger>
                                        <SelectValue placeholder="Ketuntasan" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">Semua Ketuntasan</SelectItem>
                                        <SelectItem value="passed">Tuntas (&ge; KKM)</SelectItem>
                                        <SelectItem value="failed">Belum Tuntas (&lt; KKM)</SelectItem>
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
                                Belum ada nilai akademik yang tercatat sesuai filter yang dipilih.
                            </div>
                        ) : (
                            <>
                                <div className="grid grid-cols-1 gap-2.5 lg:grid-cols-2">
                                    {gradePagination.pageItems.map((group) => {
                                    const isOpen = Boolean(expandedKeys[group.group_key]);
                                    return (
                                        <div
                                            key={group.group_key}
                                            className={`overflow-hidden rounded-xl border border-[#DDF4FF] bg-white transition dark:border-sky-900/50 dark:bg-slate-950/30 ${
                                                isOpen ? 'col-span-full ring-2 ring-[#08A9E8]/25' : ''
                                            }`}
                                        >
                                            <button
                                                type="button"
                                                onClick={() => toggleExpand(group.group_key)}
                                                className="flex w-full flex-wrap items-center justify-between gap-2 bg-[#F4FAFD]/80 px-4 py-3 text-left transition hover:bg-[#DDF4FF]/50 dark:bg-slate-900/70 dark:hover:bg-slate-800/80"
                                            >
                                                <div className="flex items-center gap-2.5">
                                                    {isOpen ? (
                                                        <ChevronDown className="h-4 w-4 shrink-0 text-[#08A9E8] print:hidden" />
                                                    ) : (
                                                        <ChevronRight className="h-4 w-4 shrink-0 text-[#12618F] dark:text-sky-300 print:hidden" />
                                                    )}
                                                    <div>
                                                        <p className="text-sm font-semibold text-[#12618F] dark:text-sky-200">
                                                            {group.student_name}{' '}
                                                            <span className="font-mono text-xs font-normal text-muted-foreground">
                                                                (NIS: {group.nis})
                                                            </span>
                                                        </p>
                                                        <p className="text-xs text-muted-foreground">
                                                            {group.unit_code} • {group.classroom_name} • {group.semester_name}
                                                        </p>
                                                    </div>
                                                </div>
                                                <div className="flex flex-wrap items-center gap-2 text-xs">
                                                    <Badge variant="outline">{group.subjects_count} Mapel</Badge>
                                                    <Badge className="bg-[#12618F] font-mono text-white">
                                                        Rata-rata: {group.average_score.toFixed(1)}
                                                    </Badge>
                                                    {group.below_kkm_count > 0 ? (
                                                        <Badge className="bg-rose-600 text-white">
                                                            {group.below_kkm_count} Mapel &lt; KKM
                                                        </Badge>
                                                    ) : (
                                                        <Badge className="bg-emerald-600 text-white">Tuntas Semua</Badge>
                                                    )}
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
                                                            <TableHead>Mata Pelajaran</TableHead>
                                                            <TableHead className="text-right">Nilai Akhir</TableHead>
                                                            <TableHead className="text-right">KKM</TableHead>
                                                            <TableHead>Status</TableHead>
                                                            <TableHead className="text-right print:hidden">Aksi</TableHead>
                                                        </TableRow>
                                                    </TableHeader>
                                                    <TableBody>
                                                        {group.items.map((item) => (
                                                            <TableRow key={item.id}>
                                                                <TableCell className="text-xs font-medium">
                                                                    {item.subject_name}{' '}
                                                                    <span className="text-muted-foreground">
                                                                        ({item.subject_code})
                                                                    </span>
                                                                </TableCell>
                                                                <TableCell className="text-right font-mono text-xs font-semibold">
                                                                    {item.final_score}
                                                                </TableCell>
                                                                <TableCell className="text-right font-mono text-xs text-muted-foreground">
                                                                    {item.kkm_snapshot}
                                                                </TableCell>
                                                                <TableCell>
                                                                    <Badge
                                                                        className={
                                                                            item.is_passed
                                                                                ? 'bg-emerald-600 text-white'
                                                                                : 'bg-rose-600 text-white'
                                                                        }
                                                                    >
                                                                        {item.is_passed ? 'Tuntas' : 'Belum Tuntas'}
                                                                    </Badge>
                                                                </TableCell>
                                                                <TableCell className="text-right print:hidden">
                                                                    <Button asChild size="sm" variant="ghost" className="h-7 px-2">
                                                                        <Link href={route('grades.show', item.id)}>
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
                                    page={gradePagination.page}
                                    totalPages={gradePagination.totalPages}
                                    totalItems={gradePagination.totalItems}
                                    startItem={gradePagination.startItem}
                                    endItem={gradePagination.endItem}
                                    pageSize={gradePagination.pageSize}
                                    onPageChange={gradePagination.setPage}
                                    onPageSizeChange={gradePagination.setPageSize}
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
