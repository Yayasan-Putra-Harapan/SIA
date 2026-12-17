import { ClientPagination, useClientPagination } from '@/components/client-pagination';
import { FlashBanner } from '@/components/master-data/flash-banner';
import { RiskCategoryBadge } from '@/components/risk/risk-category-badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type EducationUnitSummary } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Eye, Play, Users } from 'lucide-react';
import { useState } from 'react';

interface StudentRiskRow {
    student_id: number;
    nis: string | null;
    full_name: string;
    unit_code: string | null;
    classroom_name: string | null;
    analysis_status: 'not_analyzed' | 'data_incomplete' | 'completed';
    assessment_id: number | null;
    risk_score: number | null;
    risk_category: string | null;
    missing_criteria: string[];
    analyzed_at: string | null;
}

interface RiskStudentsProps {
    academicYears: Array<{
        id: number;
        name: string;
        semesters: Array<{ id: number; name: string }>;
    }>;
    units: EducationUnitSummary[];
    classrooms: Array<{ id: number; education_unit_id: number; name: string }>;
    rows: StudentRiskRow[];
    filters: {
        academic_year_id: number | null;
        semester_id: number | null;
        education_unit_id: string;
        classroom_id: string;
        status: string;
    };
    canRunAnalysis: boolean;
    isFoundationAdmin: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard Risk Scoring', href: '/risiko' },
    { title: 'Daftar Siswa & Status Analisis', href: '/risiko/siswa' },
];

export default function RiskStudents({
    academicYears,
    units,
    classrooms,
    rows,
    filters,
    canRunAnalysis,
    isFoundationAdmin,
}: RiskStudentsProps) {
    const [yearId, setYearId] = useState(filters.academic_year_id ? String(filters.academic_year_id) : '');
    const [semesterId, setSemesterId] = useState(filters.semester_id ? String(filters.semester_id) : '');
    const [unitFilter, setUnitFilter] = useState(filters.education_unit_id || 'all');
    const [classroomFilter, setClassroomFilter] = useState(filters.classroom_id || 'all');
    const [statusFilter, setStatusFilter] = useState(filters.status || 'all');
    const studentPagination = useClientPagination(rows, 15);

    const semesters = academicYears.find((y) => String(y.id) === yearId)?.semesters ?? [];
    const filteredClassrooms = classrooms.filter(
        (c) => unitFilter === 'all' || String(c.education_unit_id) === unitFilter
    );

    const applyFilter = (overrides: Record<string, string | undefined> = {}) => {
        const next = {
            academic_year_id: yearId,
            semester_id: semesterId,
            education_unit_id: unitFilter,
            classroom_id: classroomFilter,
            status: statusFilter,
            ...overrides,
        };

        router.get(
            route('risk.students'),
            {
                academic_year_id: next.academic_year_id || undefined,
                semester_id: next.semester_id || undefined,
                education_unit_id: next.education_unit_id !== 'all' ? next.education_unit_id : undefined,
                classroom_id: next.classroom_id !== 'all' ? next.classroom_id : undefined,
                status: next.status !== 'all' ? next.status : undefined,
            },
            { preserveState: true, replace: true }
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Status Analisis Risiko Siswa" />

            <div className="flex flex-1 flex-col gap-6 bg-[#F4FAFD] p-4 md:p-6 dark:bg-slate-950">
                <FlashBanner />

                <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-[#DDF4FF] bg-white p-6 shadow-xs dark:border-sky-900/60 dark:bg-slate-900">
                    <div>
                        <div className="flex items-center gap-2 text-[#12618F]">
                            <Users className="h-5 w-5 text-[#08A9E8]" />
                            <span className="text-xs font-semibold uppercase tracking-wider">Kelengkapan Data Siswa</span>
                        </div>
                        <h1 className="mt-1 text-2xl font-bold text-[#12618F] dark:text-slate-100">
                            Daftar Siswa Aktif (SD, SMP, SMA) &amp; Status Analisis
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Membedakan status Belum Dianalisis, Data Belum Lengkap, dan Berhasil Dianalisis.
                        </p>
                    </div>
                    <div className="flex gap-2">
                        {canRunAnalysis && (
                            <Button asChild className="bg-[#08A9E8] text-white hover:bg-[#12618F]">
                                <Link href={route('risk.analyze.form')}>
                                    <Play className="mr-2 h-4 w-4" />
                                    Jalankan Analisis
                                </Link>
                            </Button>
                        )}
                        <Button asChild variant="outline">
                            <Link href={route('risk.dashboard')}>
                                <ArrowLeft className="mr-2 h-4 w-4" />
                                Dashboard
                            </Link>
                        </Button>
                    </div>
                </div>

                <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs">
                    <CardContent className="grid grid-cols-1 gap-3 pt-5 md:grid-cols-2 lg:grid-cols-5">
                        <div className="space-y-1.5">
                            <Label>Tahun Akademik</Label>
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
                                onValueChange={(val) => {
                                    setSemesterId(val);
                                    applyFilter({ semester_id: val });
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue />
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

                        {isFoundationAdmin && (
                            <div className="space-y-1.5">
                                <Label>Unit / Jenjang</Label>
                                <Select
                                    value={unitFilter}
                                    onValueChange={(val) => {
                                        setUnitFilter(val);
                                        setClassroomFilter('all');
                                        applyFilter({ education_unit_id: val, classroom_id: 'all' });
                                    }}
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">Semua Unit SD/SMP/SMA</SelectItem>
                                        {units.map((u) => (
                                            <SelectItem key={u.id} value={String(u.id)}>
                                                {u.code} - {u.name}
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
                                onValueChange={(val) => {
                                    setClassroomFilter(val);
                                    applyFilter({ classroom_id: val });
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Semua Kelas</SelectItem>
                                    {filteredClassrooms.map((c) => (
                                        <SelectItem key={c.id} value={String(c.id)}>
                                            {c.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="space-y-1.5">
                            <Label>Status Analisis</Label>
                            <Select
                                value={statusFilter}
                                onValueChange={(val) => {
                                    setStatusFilter(val);
                                    applyFilter({ status: val });
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Semua Status</SelectItem>
                                    <SelectItem value="not_analyzed">Belum Dianalisis</SelectItem>
                                    <SelectItem value="data_incomplete">Data Belum Lengkap</SelectItem>
                                    <SelectItem value="completed">Berhasil Dianalisis</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </CardContent>
                </Card>

                <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs">
                    <CardHeader className="pb-3">
                        <CardTitle className="text-base text-[#12618F]">Daftar Siswa ({rows.length})</CardTitle>
                        <CardDescription>
                            Siswa KB, TK, Boarding School, Alumni, dan non-aktif tidak masuk daftar analisis risiko.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="overflow-x-auto">
                        {rows.length === 0 ? (
                            <p className="py-8 text-center text-sm text-muted-foreground">
                                Tidak ada siswa yang sesuai filter.
                            </p>
                        ) : (
                            <>
                            <Table>
                                <TableHeader>
                                    <TableRow className="bg-[#DDF4FF]/70">
                                        <TableHead>Siswa</TableHead>
                                        <TableHead>Unit / Kelas</TableHead>
                                        <TableHead>Status Analisis &amp; Kategori</TableHead>
                                        <TableHead>Keterangan</TableHead>
                                        <TableHead className="text-right">Skor</TableHead>
                                        <TableHead className="text-right">Aksi</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {studentPagination.pageItems.map((row) => (
                                        <TableRow key={row.student_id}>
                                            <TableCell>
                                                <div className="font-medium text-[#12618F]">{row.full_name}</div>
                                                <div className="text-xs text-muted-foreground">NIS: {row.nis ?? '-'}</div>
                                            </TableCell>
                                            <TableCell className="text-xs">
                                                {row.unit_code} • {row.classroom_name ?? '-'}
                                            </TableCell>
                                            <TableCell>
                                                <RiskCategoryBadge
                                                    category={row.risk_category}
                                                    analysisStatus={row.analysis_status}
                                                />
                                            </TableCell>
                                            <TableCell className="text-xs text-muted-foreground">
                                                {row.analysis_status === 'not_analyzed'
                                                    ? 'Belum pernah dijalankan analisis pada semester ini'
                                                    : row.analysis_status === 'data_incomplete'
                                                      ? `Kriteria belum lengkap: ${row.missing_criteria.join(', ')}`
                                                      : `Dianalisis: ${row.analyzed_at}`}
                                            </TableCell>
                                            <TableCell className="text-right font-mono text-xs font-bold">
                                                {row.risk_score !== null ? row.risk_score.toFixed(4) : '-'}
                                            </TableCell>
                                            <TableCell className="text-right">
                                                {row.assessment_id && (
                                                    <Button asChild size="sm" variant="ghost">
                                                        <Link href={route('risk.show', row.assessment_id)}>
                                                            <Eye className="mr-1 h-4 w-4 text-[#08A9E8]" />
                                                            Detail
                                                        </Link>
                                                    </Button>
                                                )}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                            <ClientPagination
                                page={studentPagination.page}
                                totalPages={studentPagination.totalPages}
                                totalItems={studentPagination.totalItems}
                                startItem={studentPagination.startItem}
                                endItem={studentPagination.endItem}
                                pageSize={studentPagination.pageSize}
                                onPageChange={studentPagination.setPage}
                                onPageSizeChange={studentPagination.setPageSize}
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
