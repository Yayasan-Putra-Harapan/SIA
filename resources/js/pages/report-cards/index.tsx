import { RoleHeroBanner } from '@/components/dashboard/role-ui';
import { FlashBanner } from '@/components/master-data/flash-banner';
import { PaginationBar } from '@/components/master-data/pagination-bar';
import { ReportCardStatusBadge } from '@/components/report-cards/report-card-status-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type EducationUnitSummary, type PaginatedData } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import {
    AlertCircle,
    Award,
    CheckCircle2,
    Download,
    Eye,
    FileArchive,
    FileSpreadsheet,
    Printer,
    Search,
    Send,
    Settings,
    Sparkles,
} from 'lucide-react';
import { FormEvent, useState } from 'react';

interface ReportCardRow {
    student: {
        id: number;
        nis: string | null;
        nisn: string | null;
        full_name: string;
        education_unit: { id: number; code: string; name: string } | null;
        classroom: { id: number; name: string; academic_year: string } | null;
    };
    report_card: {
        id: number | null;
        status: string;
        status_label: string;
        version: number;
        is_test_data: boolean;
        published_at: string | null;
        published_by: string | null;
    };
    completeness: {
        total_subjects: number;
        graded_subjects: number;
        grades_complete: boolean;
        attendance_available: boolean;
        homeroom_notes_filled: boolean;
        is_ready_to_publish: boolean;
    };
}

interface ReportCardsIndexProps {
    rows: PaginatedData<ReportCardRow>;
    units: EducationUnitSummary[];
    classrooms: Array<{ id: number; education_unit_id: number; name: string; academic_year: string; students_count?: number }>;
    academicYears: Array<{
        id: number;
        name: string;
        is_active: boolean;
        semesters: Array<{ id: number; name: string; is_active: boolean }>;
    }>;
    statuses: Array<{ value: string; label: string }>;
    filters: {
        search: string;
        education_unit_id: string;
        classroom_id: string;
        academic_year_id: string;
        semester_id: string;
        status: string;
    };
    isFoundationAdmin: boolean;
    canManageTemplate: boolean;
    canPublish?: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Rapor Peserta Didik', href: '/rapor' }];

export default function ReportCardsIndex({
    rows,
    units,
    classrooms,
    academicYears,
    statuses,
    filters,
    isFoundationAdmin,
    canManageTemplate,
    canPublish = false,
}: ReportCardsIndexProps) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [unitFilter, setUnitFilter] = useState(filters.education_unit_id || 'all');
    const [classroomFilter, setClassroomFilter] = useState(filters.classroom_id || 'all');
    const [yearFilter, setYearFilter] = useState(filters.academic_year_id || '');
    const [semesterFilter, setSemesterFilter] = useState(filters.semester_id || '');
    const [statusFilter, setStatusFilter] = useState(filters.status || 'all');

    const selectedYear = academicYears.find((y) => String(y.id) === yearFilter);
    const semesters = selectedYear?.semesters ?? [];

    const filteredClassrooms = classrooms.filter(
        (c) => unitFilter === 'all' || !unitFilter || String(c.education_unit_id) === unitFilter
    );

    const applyFilters = (overrides: Record<string, string | undefined> = {}) => {
        const next = {
            search,
            education_unit_id: unitFilter,
            classroom_id: classroomFilter,
            academic_year_id: yearFilter,
            semester_id: semesterFilter,
            status: statusFilter,
            ...overrides,
        };

        router.get(
            route('report-cards.index'),
            {
                search: next.search || undefined,
                education_unit_id: next.education_unit_id && next.education_unit_id !== 'all' ? next.education_unit_id : undefined,
                classroom_id: next.classroom_id && next.classroom_id !== 'all' ? next.classroom_id : undefined,
                academic_year_id: next.academic_year_id || undefined,
                semester_id: next.semester_id || undefined,
                status: next.status && next.status !== 'all' ? next.status : undefined,
            },
            { preserveState: true, replace: true }
        );
    };

    const selectedClassroomObj =
        classroomFilter !== 'all' ? classrooms.find((c) => String(c.id) === classroomFilter) : undefined;
    const classZipUrl =
        selectedClassroomObj && yearFilter && semesterFilter
            ? route('report-cards.class.zip', {
                  classroom: selectedClassroomObj.id,
                  academic_year_id: Number(yearFilter),
                  semester_id: Number(semesterFilter),
              })
            : null;
    const [publishingClass, setPublishingClass] = useState(false);

    const handlePublishClassroom = () => {
        if (!selectedClassroomObj || !yearFilter || !semesterFilter) return;
        setPublishingClass(true);
        router.post(
            route('report-cards.class.publish', selectedClassroomObj.id),
            {
                academic_year_id: Number(yearFilter),
                semester_id: Number(semesterFilter),
            },
            {
                preserveScroll: true,
                onFinish: () => setPublishingClass(false),
            }
        );
    };

    const handleSearch = (e: FormEvent) => {
        e.preventDefault();
        applyFilters();
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Rapor Peserta Didik" />

            <div className="flex flex-1 flex-col gap-5 p-4 sm:gap-6 md:p-6">
                <FlashBanner />

                <RoleHeroBanner
                    badges={
                        <Badge className="flex items-center gap-1.5 border-0 bg-white/20 text-white backdrop-blur-xs">
                            <FileSpreadsheet className="h-3.5 w-3.5" />
                            <span>Dokumen Rapor Resmi Sekolah</span>
                        </Badge>
                    }
                    title="Modul Rapor Peserta Didik"
                    description="Pratinjau dokumen rapor A4 lengkap (Identitas, Nilai, Ekstrakurikuler, Kehadiran, Catatan Wali Kelas, Pengesahan), penerbitan resmi, dan ekspor PDF."
                    actions={
                        <>
                            <Button
                                asChild
                                variant="secondary"
                                className="w-full rounded-xl bg-white/95 text-[#0F2D4A] hover:bg-white sm:w-auto"
                            >
                                <Link
                                    href={route('report-cards.preview', {
                                        academic_year_id: yearFilter || undefined,
                                        semester_id: semesterFilter || undefined,
                                    })}
                                >
                                    <Eye className="mr-2 h-4 w-4 text-[#08A9E8]" />
                                    Halaman Pratinjau Rapor
                                </Link>
                            </Button>
                            <Button
                                asChild
                                variant="secondary"
                                className="w-full rounded-xl border border-white/25 bg-white/15 text-white hover:bg-white/25 sm:w-auto"
                            >
                                <Link href={route('extracurriculars.index')}>
                                    <Sparkles className="mr-2 h-4 w-4" />
                                    Ekstrakurikuler
                                </Link>
                            </Button>
                            {canManageTemplate && (
                                <Button
                                    asChild
                                    className="w-full rounded-xl border border-white/25 bg-[#08A9E8] text-white shadow-sm hover:bg-[#0694cc] sm:w-auto"
                                >
                                    <Link href={route('report-cards.template.index')}>
                                        <Settings className="mr-2 h-4 w-4" />
                                        Pengaturan Template
                                    </Link>
                                </Button>
                            )}
                        </>
                    }
                />

                <Card>
                    <CardHeader className="pb-4">
                        <CardTitle className="text-lg text-[#12618F] dark:text-sky-200">
                            Daftar Rapor Siswa per Periode
                        </CardTitle>
                        <CardDescription>
                            Pilih tahun akademik, semester, unit pendidikan, dan kelas untuk memantau kelengkapan rapor
                            atau membuka pratinjau cetak.
                        </CardDescription>

                        <form onSubmit={handleSearch} className="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-6">
                            <div className="relative lg:col-span-2">
                                <Search className="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="Cari nama siswa, NIS, atau NISN..."
                                    className="pl-9"
                                />
                            </div>

                            {isFoundationAdmin && (
                                <Select
                                    value={unitFilter}
                                    onValueChange={(val) => {
                                        setUnitFilter(val);
                                        setClassroomFilter('all');
                                        applyFilters({ education_unit_id: val, classroom_id: 'all' });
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
                                    <SelectValue placeholder="Pilih Kelas" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Semua Kelas</SelectItem>
                                    {filteredClassrooms.map((c) => (
                                        <SelectItem key={c.id} value={String(c.id)}>
                                            {c.name}
                                            {typeof c.students_count === 'number' ? ` (${c.students_count} siswa)` : ''}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>

                            <Select
                                value={yearFilter}
                                onValueChange={(val) => {
                                    setYearFilter(val);
                                    const firstSem = academicYears.find((y) => String(y.id) === val)?.semesters[0]?.id;
                                    const nextSem = firstSem ? String(firstSem) : '';
                                    setSemesterFilter(nextSem);
                                    applyFilters({ academic_year_id: val, semester_id: nextSem });
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Tahun Ajaran" />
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
                                value={semesterFilter}
                                onValueChange={(val) => {
                                    setSemesterFilter(val);
                                    applyFilters({ semester_id: val });
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Semester" />
                                </SelectTrigger>
                                <SelectContent>
                                    {semesters.map((s) => (
                                        <SelectItem key={s.id} value={String(s.id)}>
                                            {s.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>

                            <Select
                                value={statusFilter}
                                onValueChange={(val) => {
                                    setStatusFilter(val);
                                    applyFilters({ status: val });
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Semua Status" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Semua Status Rapor</SelectItem>
                                    {statuses.map((st) => (
                                        <SelectItem key={st.value} value={st.value}>
                                            {st.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>

                            <Button type="submit" variant="outline" className="border-[#DDF4FF] hover:bg-[#F4FAFD]">
                                Cari
                            </Button>
                        </form>

                        {selectedClassroomObj && (
                            <div className="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-[#08A9E8]/30 bg-[#F4FAFD] p-3 text-xs">
                                <div>
                                    <p className="font-semibold text-[#12618F]">
                                        Kelas Terpilih: {selectedClassroomObj.name}
                                    </p>
                                    <p className="text-muted-foreground">
                                        Klik nama siswa di bawah untuk langsung membuka &amp; mencetak rapor, atau unduh rapor seluruh kelas sekaligus dalam 1 file ZIP.
                                    </p>
                                </div>
                                <div className="flex flex-wrap items-center gap-2">
                                    {canPublish && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            disabled={publishingClass}
                                            onClick={handlePublishClassroom}
                                            className="border-emerald-300 bg-white text-emerald-700 hover:bg-emerald-50"
                                        >
                                            <Send className="mr-1.5 h-3.5 w-3.5" />
                                            {publishingClass ? 'Menerbitkan...' : 'Terbitkan Rapor Kelas'}
                                        </Button>
                                    )}
                                    {classZipUrl && (
                                        <Button
                                            asChild
                                            size="sm"
                                            className="bg-[#08A9E8] text-white hover:bg-[#12618F]"
                                        >
                                            <a href={classZipUrl}>
                                                <FileArchive className="mr-1.5 h-3.5 w-3.5" />
                                                Unduh Rapor Kelas (.ZIP)
                                            </a>
                                        </Button>
                                    )}
                                </div>
                            </div>
                        )}
                    </CardHeader>

                    <CardContent className="space-y-4">
                        {rows.data.length === 0 ? (
                            <div className="rounded-xl border border-dashed border-[#DDF4FF] bg-[#F4FAFD] p-10 text-center text-sm text-muted-foreground">
                                Tidak ada data siswa aktif yang sesuai filter pencarian.
                            </div>
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>No.</TableHead>
                                        <TableHead>Siswa</TableHead>
                                        <TableHead>Unit &amp; Kelas</TableHead>
                                        <TableHead>Kelengkapan Data</TableHead>
                                        <TableHead>Status Rapor</TableHead>
                                        <TableHead className="text-right">Aksi</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {rows.data.map((row, idx) => {
                                        const rowNum = (rows.from ?? 1) + idx;
                                        const previewUrl = route('report-cards.show', {
                                            student: row.student.id,
                                            academic_year_id: yearFilter || undefined,
                                            semester_id: semesterFilter || undefined,
                                        });
                                        const pdfUrl = route('report-cards.pdf', {
                                            student: row.student.id,
                                            academic_year_id: yearFilter || undefined,
                                            semester_id: semesterFilter || undefined,
                                        });
                                        const printPdfUrl = route('report-cards.pdf', {
                                            student: row.student.id,
                                            academic_year_id: yearFilter || undefined,
                                            semester_id: semesterFilter || undefined,
                                            inline: 1,
                                        });

                                        return (
                                            <TableRow key={row.student.id}>
                                                <TableCell className="text-muted-foreground">{rowNum}</TableCell>
                                                <TableCell>
                                                    <div className="space-y-0.5">
                                                        <Link
                                                            href={previewUrl}
                                                            className="font-semibold text-[#12618F] hover:text-[#08A9E8] hover:underline dark:text-sky-200"
                                                        >
                                                            {row.student.full_name}
                                                        </Link>
                                                        <p className="text-xs text-muted-foreground">
                                                            NIS: {row.student.nis || '-'} • NISN:{' '}
                                                            {row.student.nisn || '-'}
                                                        </p>
                                                    </div>
                                                </TableCell>
                                                <TableCell>
                                                    <div className="space-y-0.5 text-xs">
                                                        <span className="font-semibold text-[#12618F]">
                                                            {row.student.education_unit?.code ?? '-'}
                                                        </span>
                                                        <p className="text-muted-foreground">
                                                            Kelas {row.student.classroom?.name ?? '-'}
                                                        </p>
                                                    </div>
                                                </TableCell>
                                                <TableCell>
                                                    <div className="flex flex-wrap items-center gap-1.5 text-xs">
                                                        <Badge
                                                            variant="outline"
                                                            className={
                                                                row.completeness.grades_complete
                                                                    ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                                                                    : 'border-amber-200 bg-amber-50 text-amber-800'
                                                            }
                                                        >
                                                            <Award className="mr-1 h-3 w-3" />
                                                            Nilai {row.completeness.graded_subjects}/
                                                            {row.completeness.total_subjects}
                                                        </Badge>
                                                        {row.completeness.is_ready_to_publish ? (
                                                            <span className="inline-flex items-center gap-1 text-emerald-700">
                                                                <CheckCircle2 className="h-3.5 w-3.5" />
                                                                Lengkap
                                                            </span>
                                                        ) : (
                                                            <span className="inline-flex items-center gap-1 text-amber-700">
                                                                <AlertCircle className="h-3.5 w-3.5" />
                                                                Perlu Dilengkapi
                                                            </span>
                                                        )}
                                                    </div>
                                                </TableCell>
                                                <TableCell>
                                                    <div className="flex flex-wrap items-center gap-1.5">
                                                        <ReportCardStatusBadge
                                                            status={row.report_card.status}
                                                            label={row.report_card.status_label}
                                                        />
                                                    </div>
                                                    {row.report_card.published_at && (
                                                        <p className="mt-0.5 text-[11px] text-muted-foreground">
                                                            v{row.report_card.version} • {row.report_card.published_at}
                                                        </p>
                                                    )}
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    <div className="flex justify-end gap-1.5">
                                                        <Button
                                                            asChild
                                                            size="sm"
                                                            variant="outline"
                                                            className="border-[#DDF4FF] hover:bg-[#F4FAFD]"
                                                        >
                                                            <Link href={previewUrl}>
                                                                <Eye className="mr-1.5 h-3.5 w-3.5 text-[#08A9E8]" />
                                                                Pratinjau
                                                            </Link>
                                                        </Button>
                                                        {yearFilter && semesterFilter && (
                                                            <>
                                                                <Button
                                                                    asChild
                                                                    size="sm"
                                                                    variant="outline"
                                                                    className="border-[#DDF4FF] hover:bg-[#F4FAFD]"
                                                                >
                                                                    <a href={printPdfUrl} target="_blank" rel="noopener noreferrer">
                                                                        <Printer className="mr-1.5 h-3.5 w-3.5 text-[#08A9E8]" />
                                                                        Cetak
                                                                    </a>
                                                                </Button>
                                                                <Button
                                                                    asChild
                                                                    size="sm"
                                                                    variant="outline"
                                                                    className="border-[#DDF4FF] hover:bg-[#F4FAFD]"
                                                                >
                                                                    <a href={pdfUrl}>
                                                                        <Download className="mr-1.5 h-3.5 w-3.5 text-[#12618F]" />
                                                                        PDF
                                                                    </a>
                                                                </Button>
                                                            </>
                                                        )}
                                                    </div>
                                                </TableCell>
                                            </TableRow>
                                        );
                                    })}
                                </TableBody>
                            </Table>
                        )}

                        <PaginationBar links={rows.links} from={rows.from} to={rows.to} total={rows.total} />
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
