import { ClientPagination, useClientPagination } from '@/components/client-pagination';
import { RoleHeroBanner } from '@/components/dashboard/role-ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { Award, BookOpenCheck, CheckCircle2, Eye, FileSpreadsheet, GraduationCap } from 'lucide-react';
import { useMemo, useState } from 'react';

interface GroupGradeRow {
    id: number;
    subject_code: string;
    subject_name: string;
    final_score: number | null;
    kkm_snapshot: number;
    is_passed: boolean;
    notes: string | null;
}

interface GradeGroup {
    group_key: string;
    academic_year_id: number;
    academic_year_name: string;
    classroom_id: number;
    classroom_name: string;
    semester_id: number;
    semester_name: string;
    semester_type: string | null;
    subject_count: number;
    graded_count: number;
    passed_count: number;
    below_kkm_count: number;
    average_score: number | null;
    grades: GroupGradeRow[];
}

interface SiswaGradesProps {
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
    };
    summary: {
        graded_count: number;
        average_score: number | null;
        below_kkm_count: number;
        below_kkm_percentage: number | null;
    } | null;
    gradeGroups: GradeGroup[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard Siswa', href: '/siswa/dashboard' },
    { title: 'Nilai Akademik', href: '/siswa/nilai' },
];

export default function SiswaGrades({
    student,
    academicYears,
    summary,
    gradeGroups = [],
}: SiswaGradesProps) {
    const [yearFilter, setYearFilter] = useState<string>('all');
    const [classroomFilter, setClassroomFilter] = useState<string>('all');
    const [activeGroup, setActiveGroup] = useState<GradeGroup | null>(null);

    const classroomOptions = useMemo(() => {
        const seen = new Map<string, string>();
        for (const group of gradeGroups) {
            if (!seen.has(String(group.classroom_id))) {
                seen.set(String(group.classroom_id), group.classroom_name);
            }
        }
        return Array.from(seen.entries()).map(([id, name]) => ({ id, name }));
    }, [gradeGroups]);

    const filteredGroups = useMemo(() => {
        return gradeGroups.filter((group) => {
            if (yearFilter !== 'all' && String(group.academic_year_id) !== yearFilter) {
                return false;
            }
            if (classroomFilter !== 'all' && String(group.classroom_id) !== classroomFilter) {
                return false;
            }
            return true;
        });
    }, [gradeGroups, yearFilter, classroomFilter]);

    const groupPagination = useClientPagination(filteredGroups, 8);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Nilai Akademik Saya" />

            <div className="flex flex-1 flex-col gap-5 p-4 sm:gap-6 md:p-6">
                <RoleHeroBanner
                    className="print:hidden"
                    badges={
                        <Badge className="flex items-center gap-1.5 border-0 bg-white/20 text-white backdrop-blur-xs">
                            <Award className="h-3.5 w-3.5" />
                            <span>Portal Nilai Siswa</span>
                        </Badge>
                    }
                    title="Riwayat Nilai Akademik Per Kelas & Semester"
                    description={
                        student
                            ? `${student.full_name} (NIS: ${student.nis || '-'}) • ${student.education_unit?.name ?? '-'} • Kelas Saat Ini: ${student.classroom?.name ?? '-'}`
                            : 'Profil siswa belum tersedia.'
                    }
                    actions={
                        <Button
                            asChild
                            variant="secondary"
                            className="w-full rounded-xl bg-white/95 text-[#0F2D4A] hover:bg-white sm:w-auto"
                        >
                            <Link href={route('siswa.report-card')}>
                                <FileSpreadsheet className="mr-2 h-4 w-4 text-[#08A9E8]" />
                                Rapor &amp; Cetak
                            </Link>
                        </Button>
                    }
                />

                {summary && (
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-3 print:hidden">
                        <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                            <CardContent className="p-4">
                                <p className="text-xs text-muted-foreground">Rata-rata Semester Aktif</p>
                                <p className="mt-1 text-2xl font-bold text-[#12618F] dark:text-sky-300">
                                    {summary.average_score !== null ? summary.average_score.toFixed(2) : '-'}
                                </p>
                            </CardContent>
                        </Card>
                        <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                            <CardContent className="p-4">
                                <p className="text-xs text-muted-foreground">Total Periode / Kelas Tercatat</p>
                                <p className="mt-1 text-2xl font-bold">{gradeGroups.length} Periode</p>
                            </CardContent>
                        </Card>
                        <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                            <CardContent className="p-4">
                                <p className="text-xs text-muted-foreground">Mapel Di Bawah KKM (Aktif)</p>
                                <p className="mt-1 text-2xl font-bold text-rose-600">{summary.below_kkm_count}</p>
                            </CardContent>
                        </Card>
                    </div>
                )}

                <Card className="print:hidden">
                    <CardHeader className="pb-3">
                        <CardTitle className="text-base">Pilih Kelas &amp; Tahun Ajaran</CardTitle>
                        <CardDescription>
                            Nilai dikelompokkan per kelas dan semester. Klik tombol <strong>Preview Nilai</strong> untuk membuka rincian nilai mata pelajaran.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <div className="space-y-1.5">
                            <Label>Filter Tahun Ajaran</Label>
                            <Select value={yearFilter} onValueChange={setYearFilter}>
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
                        </div>
                        <div className="space-y-1.5">
                            <Label>Filter Kelas</Label>
                            <Select value={classroomFilter} onValueChange={setClassroomFilter}>
                                <SelectTrigger>
                                    <SelectValue placeholder="Semua Kelas" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Semua Kelas</SelectItem>
                                    {classroomOptions.map((c) => (
                                        <SelectItem key={c.id} value={c.id}>
                                            {c.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="flex items-end">
                            <Button
                                type="button"
                                variant="outline"
                                className="w-full sm:w-auto"
                                onClick={() => {
                                    setYearFilter('all');
                                    setClassroomFilter('all');
                                }}
                            >
                                Reset Filter
                            </Button>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="pb-3">
                        <CardTitle className="flex items-center gap-2 text-base">
                            <GraduationCap className="h-4 w-4 text-[#08A9E8]" />
                            <span>Daftar Nilai Per Kelas &amp; Semester ({filteredGroups.length})</span>
                        </CardTitle>
                        <CardDescription>
                            Riwayat kelas sebelumnya maupun kelas berjalan dapat dipratinjau satu per satu agar tetap rapi.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        {filteredGroups.length === 0 ? (
                            <div className="rounded-xl border border-dashed py-12 text-center text-sm text-muted-foreground">
                                Belum ada nilai akademik yang tercatat untuk filter yang dipilih.
                            </div>
                        ) : (
                            <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                                {groupPagination.pageItems.map((group) => (
                                    <div
                                        key={group.group_key}
                                        className="flex flex-col justify-between gap-4 rounded-xl border border-sky-100 bg-white p-4 shadow-xs transition hover:border-[#08A9E8]/60 dark:border-slate-800 dark:bg-slate-900/60"
                                    >
                                        <div className="space-y-2">
                                            <div className="flex flex-wrap items-start justify-between gap-2">
                                                <div>
                                                    <h3 className="text-base font-bold text-[#0F2D4A] dark:text-slate-100">
                                                        {group.classroom_name}
                                                    </h3>
                                                    <p className="text-xs text-muted-foreground">
                                                        Tahun Ajaran {group.academic_year_name} • {group.semester_name}
                                                    </p>
                                                </div>
                                                {group.average_score !== null ? (
                                                    <Badge className="bg-[#08A9E8] text-white">
                                                        Rata-rata: {group.average_score.toFixed(2)}
                                                    </Badge>
                                                ) : (
                                                    <Badge variant="outline">Belum Dinilai</Badge>
                                                )}
                                            </div>

                                            <div className="flex flex-wrap items-center gap-2 pt-1 text-xs">
                                                <Badge variant="secondary" className="gap-1">
                                                    <BookOpenCheck className="h-3 w-3" />
                                                    {group.subject_count} Mapel
                                                </Badge>
                                                <Badge className="bg-emerald-600 text-white">
                                                    {group.passed_count} Tuntas
                                                </Badge>
                                                {group.below_kkm_count > 0 && (
                                                    <Badge variant="destructive">
                                                        {group.below_kkm_count} &lt; KKM
                                                    </Badge>
                                                )}
                                            </div>
                                        </div>

                                        <div className="flex items-center justify-between border-t border-slate-100 pt-3 dark:border-slate-800">
                                            <span className="text-xs text-muted-foreground">
                                                {group.graded_count} dari {group.subject_count} nilai terisi
                                            </span>
                                            <Button
                                                type="button"
                                                size="sm"
                                                className="bg-[#12618F] text-white hover:bg-[#0F2D4A]"
                                                onClick={() => setActiveGroup(group)}
                                            >
                                                <Eye className="mr-1.5 h-3.5 w-3.5" />
                                                Preview Nilai
                                            </Button>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}

                        <ClientPagination
                            page={groupPagination.page}
                            totalPages={groupPagination.totalPages}
                            totalItems={groupPagination.totalItems}
                            startItem={groupPagination.startItem}
                            endItem={groupPagination.endItem}
                            pageSize={groupPagination.pageSize}
                            onPageChange={groupPagination.setPage}
                            onPageSizeChange={groupPagination.setPageSize}
                            unitLabel="periode nilai"
                        />
                    </CardContent>
                </Card>
            </div>

            <Dialog open={activeGroup !== null} onOpenChange={(open) => !open && setActiveGroup(null)}>
                <DialogContent className="max-h-[88vh] max-w-3xl overflow-y-auto">
                    {activeGroup && (
                        <>
                            <DialogHeader>
                                <DialogTitle className="flex flex-wrap items-center gap-2 text-lg">
                                    <span>
                                        Preview Nilai — {activeGroup.classroom_name}
                                    </span>
                                    <Badge variant="secondary">{activeGroup.semester_name}</Badge>
                                </DialogTitle>
                                <DialogDescription>
                                    Tahun Ajaran {activeGroup.academic_year_name} • Rata-rata:{' '}
                                    <strong>
                                        {activeGroup.average_score !== null
                                            ? activeGroup.average_score.toFixed(2)
                                            : '-'}
                                    </strong>{' '}
                                    ({activeGroup.passed_count} tuntas, {activeGroup.below_kkm_count} di bawah KKM)
                                </DialogDescription>
                            </DialogHeader>

                            <div className="overflow-x-auto rounded-lg border">
                                <Table>
                                    <TableHeader>
                                        <TableRow className="bg-slate-50 dark:bg-slate-900">
                                            <TableHead className="w-12 text-center">No.</TableHead>
                                            <TableHead>Mata Pelajaran</TableHead>
                                            <TableHead className="text-center">KKM</TableHead>
                                            <TableHead className="text-center">Nilai Akhir</TableHead>
                                            <TableHead className="text-center">Status</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {activeGroup.grades.map((grade, idx) => (
                                            <TableRow key={grade.id}>
                                                <TableCell className="text-center">{idx + 1}</TableCell>
                                                <TableCell>
                                                    <p className="font-medium">{grade.subject_name}</p>
                                                    <p className="text-xs text-muted-foreground">
                                                        {grade.subject_code}
                                                        {grade.notes ? ` • ${grade.notes}` : ''}
                                                    </p>
                                                </TableCell>
                                                <TableCell className="text-center">
                                                    {Number(grade.kkm_snapshot).toFixed(0)}
                                                </TableCell>
                                                <TableCell className="text-center font-bold">
                                                    {grade.final_score !== null
                                                        ? Number(grade.final_score).toFixed(2)
                                                        : '-'}
                                                </TableCell>
                                                <TableCell className="text-center">
                                                    {grade.final_score === null ? (
                                                        <Badge variant="outline">Belum Diinput</Badge>
                                                    ) : grade.is_passed ? (
                                                        <Badge className="gap-1 bg-emerald-600 text-white">
                                                            <CheckCircle2 className="h-3 w-3" />
                                                            Tuntas
                                                        </Badge>
                                                    ) : (
                                                        <Badge variant="destructive">Belum Tuntas</Badge>
                                                    )}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                        </>
                    )}
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
