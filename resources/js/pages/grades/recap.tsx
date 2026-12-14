import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, BarChart3, Printer } from 'lucide-react';
import { useState } from 'react';

interface GradeEntry {
    id: number;
    final_score: number;
    kkm_snapshot: number;
    is_passed: boolean;
    subject: { code: string; name: string };
    classroom?: { name: string };
    academic_year?: { name: string };
    semester?: { name: string };
}

interface SemesterSummary {
    grades: GradeEntry[];
    graded_count: number;
    expected_subjects_count: number;
    passed_count: number;
    failed_count: number;
    average_score: number | null;
    is_complete: boolean;
    completeness_status: 'empty' | 'incomplete' | 'complete';
}

interface RecapProps {
    students: Array<{
        id: number;
        nis: string | null;
        full_name: string;
        status: string;
        education_unit: { code: string; name: string };
        classroom: { name: string } | null;
    }>;
    academicYears: Array<{
        id: number;
        name: string;
        semesters: Array<{ id: number; name: string; type: string }>;
    }>;
    selectedStudent: {
        id: number;
        nis: string | null;
        nisn: string | null;
        full_name: string;
        status: string;
        education_unit: { code: string; name: string };
        classroom: { name: string; academic_year: string } | null;
    } | null;
    selection: {
        student_id: number | null;
        academic_year_id: number | null;
        semester_id: number | null;
        previous_academic_year_id: number | null;
        previous_semester_id: number | null;
    };
    comparison: {
        current: SemesterSummary;
        previous: SemesterSummary | null;
        is_comparable: boolean;
        data_status: string;
        decline_amount: number | null;
        delta: number | null;
        risk_analysis_eligible: boolean;
    } | null;
    historicalGrades: GradeEntry[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Daftar Nilai Akademik', href: '/nilai' },
    { title: 'Rekap Nilai Siswa', href: '/nilai/rekap' },
];

export default function GradeRecap({
    students,
    academicYears,
    selectedStudent,
    selection,
    comparison,
    historicalGrades,
}: RecapProps) {
    const [studentId, setStudentId] = useState(selection.student_id ? String(selection.student_id) : '');
    const [yearId, setYearId] = useState(selection.academic_year_id ? String(selection.academic_year_id) : '');
    const [semesterId, setSemesterId] = useState(selection.semester_id ? String(selection.semester_id) : '');
    const [prevYearId, setPrevYearId] = useState(
        selection.previous_academic_year_id ? String(selection.previous_academic_year_id) : 'none'
    );
    const [prevSemesterId, setPrevSemesterId] = useState(
        selection.previous_semester_id ? String(selection.previous_semester_id) : 'none'
    );

    const currentSemesters = academicYears.find((y) => String(y.id) === yearId)?.semesters ?? [];
    const prevSemesters = academicYears.find((y) => String(y.id) === prevYearId)?.semesters ?? [];

    const applyFilter = () => {
        router.get(
            route('grades.recap'),
            {
                student_id: studentId || undefined,
                academic_year_id: yearId || undefined,
                semester_id: semesterId || undefined,
                previous_academic_year_id: prevYearId !== 'none' ? prevYearId : undefined,
                previous_semester_id: prevSemesterId !== 'none' ? prevSemesterId : undefined,
            },
            { preserveState: false }
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Rekap & Perbandingan Nilai Siswa" />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="flex items-center gap-2 text-2xl font-bold text-slate-900 dark:text-slate-100">
                            <BarChart3 className="h-6 w-6 text-sky-600" />
                            <span>Rekap &amp; Riwayat Nilai Siswa</span>
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Rekap semester, status kelengkapan nilai, dan perbandingan rata-rata antarsemester.
                        </p>
                    </div>

                    <div className="flex gap-2 print:hidden">
                        <Button type="button" variant="outline" onClick={() => window.print()}>
                            <Printer className="mr-2 h-4 w-4 text-sky-600" />
                            Cetak Rekap
                        </Button>
                        <Button asChild variant="outline">
                            <Link href={route('grades.index')}>
                                <ArrowLeft className="mr-2 h-4 w-4" />
                                Kembali
                            </Link>
                        </Button>
                    </div>
                </div>

                {/* Filter Rekap & Pembanding Semester */}
                <Card className="rounded-xl border-sky-100 shadow-xs print:hidden dark:border-sky-900/50">
                    <CardHeader className="pb-3">
                        <CardTitle className="text-base">Pilih Siswa &amp; Periode</CardTitle>
                    </CardHeader>
                    <CardContent className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-6">
                        <div className="space-y-1.5 lg:col-span-2">
                            <Label>Siswa</Label>
                            <Select value={studentId} onValueChange={setStudentId}>
                                <SelectTrigger>
                                    <SelectValue placeholder="Pilih siswa" />
                                </SelectTrigger>
                                <SelectContent>
                                    {students.map((s) => (
                                        <SelectItem key={s.id} value={String(s.id)}>
                                            {s.full_name} ({s.nis || '-'}) — {s.education_unit.code}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="space-y-1.5">
                            <Label>Tahun Ajaran</Label>
                            <Select
                                value={yearId}
                                onValueChange={(v) => {
                                    setYearId(v);
                                    const sems = academicYears.find((y) => String(y.id) === v)?.semesters ?? [];
                                    setSemesterId(sems[0] ? String(sems[0].id) : '');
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
                            <Label>Semester Berjalan</Label>
                            <Select value={semesterId} onValueChange={setSemesterId}>
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {currentSemesters.map((s) => (
                                        <SelectItem key={s.id} value={String(s.id)}>
                                            {s.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="space-y-1.5">
                            <Label>Pembanding (Opsional)</Label>
                            <Select
                                value={prevYearId}
                                onValueChange={(v) => {
                                    setPrevYearId(v);
                                    const sems = academicYears.find((y) => String(y.id) === v)?.semesters ?? [];
                                    setPrevSemesterId(sems[0] ? String(sems[0].id) : 'none');
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">Tidak dibandingkan</SelectItem>
                                    {academicYears.map((y) => (
                                        <SelectItem key={y.id} value={String(y.id)}>
                                            {y.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="flex items-end gap-2">
                            {prevYearId !== 'none' && (
                                <Select value={prevSemesterId} onValueChange={setPrevSemesterId}>
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {prevSemesters.map((s) => (
                                            <SelectItem key={s.id} value={String(s.id)}>
                                                {s.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            )}
                            <Button
                                type="button"
                                className="w-full bg-sky-600 text-white hover:bg-sky-700"
                                onClick={applyFilter}
                            >
                                Tampilkan
                            </Button>
                        </div>
                    </CardContent>
                </Card>

                {selectedStudent && comparison && (
                    <>
                        {/* Identitas & Ringkasan Kriteria 1 & 2 */}
                        <div className="grid grid-cols-1 gap-4 md:grid-cols-4">
                            <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                                <CardHeader className="pb-2">
                                    <CardDescription>Siswa &amp; Kelas</CardDescription>
                                    <CardTitle className="text-base">{selectedStudent.full_name}</CardTitle>
                                </CardHeader>
                                <CardContent className="text-xs text-muted-foreground">
                                    NIS: {selectedStudent.nis || '-'} • {selectedStudent.education_unit.code} (
                                    {selectedStudent.classroom?.name ?? '-'})
                                </CardContent>
                            </Card>

                            <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                                <CardHeader className="pb-2">
                                    <CardDescription>Rata-rata Semester (Kriteria 1)</CardDescription>
                                    <CardTitle className="text-2xl text-sky-700 dark:text-sky-300">
                                        {comparison.current.average_score !== null
                                            ? comparison.current.average_score
                                            : 'Belum Ada Nilai'}
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="text-xs text-muted-foreground">
                                    Nilai belum diinput tidak dihitung sebagai nol
                                </CardContent>
                            </Card>

                            <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                                <CardHeader className="pb-2">
                                    <CardDescription>Kelengkapan Nilai</CardDescription>
                                    <CardTitle className="text-lg">
                                        {comparison.current.is_complete ? 'Lengkap' : 'Belum Lengkap'}
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="text-xs text-muted-foreground">
                                    {comparison.current.graded_count} dari {comparison.current.expected_subjects_count}{' '}
                                    mata pelajaran
                                </CardContent>
                            </Card>

                            <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                                <CardHeader className="pb-2">
                                    <CardDescription>Penurunan Antarsemester (Kriteria 2)</CardDescription>
                                    <CardTitle className="text-2xl">
                                        {comparison.is_comparable
                                            ? `${comparison.decline_amount} poin`
                                            : 'Belum Dapat Dibandingkan'}
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="text-xs text-muted-foreground">
                                    {comparison.is_comparable
                                        ? `Selisih terhadap semester sebelumnya: ${comparison.delta}`
                                        : 'Data semester pembanding belum dipilih atau belum lengkap'}
                                </CardContent>
                            </Card>
                        </div>

                        {/* Daftar Nilai Semester Terpilih */}
                        <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                            <CardHeader>
                                <CardTitle className="text-lg">Nilai Mata Pelajaran Periode Terpilih</CardTitle>
                            </CardHeader>
                            <CardContent>
                                {comparison.current.grades.length === 0 ? (
                                    <div className="rounded-xl border border-dashed border-sky-200 bg-sky-50/40 p-8 text-center text-sm text-muted-foreground">
                                        Belum ada nilai akhir pada semester ini.
                                    </div>
                                ) : (
                                    <Table>
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead>Kode</TableHead>
                                                <TableHead>Mata Pelajaran</TableHead>
                                                <TableHead className="text-right">Nilai Akhir</TableHead>
                                                <TableHead className="text-right">KKM</TableHead>
                                                <TableHead>Status Ketuntasan</TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {comparison.current.grades.map((g) => (
                                                <TableRow key={g.id}>
                                                    <TableCell className="font-mono text-xs">{g.subject.code}</TableCell>
                                                    <TableCell className="font-medium">{g.subject.name}</TableCell>
                                                    <TableCell className="text-right font-semibold">
                                                        {g.final_score}
                                                    </TableCell>
                                                    <TableCell className="text-right text-muted-foreground">
                                                        {g.kkm_snapshot}
                                                    </TableCell>
                                                    <TableCell>
                                                        <Badge
                                                            className={
                                                                g.is_passed
                                                                    ? 'bg-sky-600 text-white'
                                                                    : 'bg-red-600 text-white'
                                                            }
                                                        >
                                                            {g.is_passed ? 'Tuntas' : 'Belum Tuntas'}
                                                        </Badge>
                                                    </TableCell>
                                                </TableRow>
                                            ))}
                                        </TableBody>
                                    </Table>
                                )}
                            </CardContent>
                        </Card>

                        {/* Riwayat Nilai Lintas Periode */}
                        <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                            <CardHeader>
                                <CardTitle className="text-lg">Riwayat Nilai Seluruh Periode</CardTitle>
                                <CardDescription>
                                    Tetap terjaga meskipun siswa naik kelas, pindah kelas, atau berubah status.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                {historicalGrades.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">Belum ada riwayat nilai.</p>
                                ) : (
                                    <Table>
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead>Tahun Ajaran</TableHead>
                                                <TableHead>Semester</TableHead>
                                                <TableHead>Kelas Saat Itu</TableHead>
                                                <TableHead>Mata Pelajaran</TableHead>
                                                <TableHead className="text-right">Nilai Akhir</TableHead>
                                                <TableHead className="text-right">KKM</TableHead>
                                                <TableHead>Ketuntasan</TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {historicalGrades.map((g) => (
                                                <TableRow key={g.id}>
                                                    <TableCell>{g.academic_year?.name ?? '-'}</TableCell>
                                                    <TableCell>{g.semester?.name ?? '-'}</TableCell>
                                                    <TableCell>{g.classroom?.name ?? '-'}</TableCell>
                                                    <TableCell className="font-medium">{g.subject.name}</TableCell>
                                                    <TableCell className="text-right font-semibold">
                                                        {g.final_score}
                                                    </TableCell>
                                                    <TableCell className="text-right text-muted-foreground">
                                                        {g.kkm_snapshot}
                                                    </TableCell>
                                                    <TableCell>
                                                        <Badge
                                                            className={
                                                                g.is_passed
                                                                    ? 'bg-sky-600 text-white'
                                                                    : 'bg-red-600 text-white'
                                                            }
                                                        >
                                                            {g.is_passed ? 'Tuntas' : 'Belum Tuntas'}
                                                        </Badge>
                                                    </TableCell>
                                                </TableRow>
                                            ))}
                                        </TableBody>
                                    </Table>
                                )}
                            </CardContent>
                        </Card>
                    </>
                )}
            </div>
        </AppLayout>
    );
}
