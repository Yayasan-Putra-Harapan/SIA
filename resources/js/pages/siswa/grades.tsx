import { RoleHeroBanner } from '@/components/dashboard/role-ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { Award, FileSpreadsheet, Printer } from 'lucide-react';
import { useState } from 'react';

interface GradeRow {
    id: number;
    final_score: number;
    kkm_snapshot: number;
    is_passed: boolean;
    subject: { code: string; name: string };
    classroom?: { name: string };
    academic_year?: { name: string };
    semester?: { name: string };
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
        grades: GradeRow[];
        graded_count: number;
        expected_subjects_count: number;
        average_score: number | null;
        is_complete: boolean;
    } | null;
    historicalGrades: GradeRow[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard Siswa', href: '/siswa/dashboard' },
    { title: 'Nilai Akademik', href: '/siswa/nilai' },
];

export default function SiswaGrades({
    student,
    academicYears,
    selection,
    summary,
    historicalGrades,
}: SiswaGradesProps) {
    const [yearId, setYearId] = useState(selection.academic_year_id ? String(selection.academic_year_id) : '');
    const [semesterId, setSemesterId] = useState(selection.semester_id ? String(selection.semester_id) : '');

    const semesters = academicYears.find((y) => String(y.id) === yearId)?.semesters ?? [];

    const applyFilter = (nextYear: string, nextSem: string) => {
        router.get(
            route('siswa.grades'),
            {
                academic_year_id: nextYear || undefined,
                semester_id: nextSem || undefined,
            },
            { preserveState: false }
        );
    };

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
                    title="Rekap Nilai Akademik Pribadi"
                    description={
                        student
                            ? `${student.full_name} (NIS: ${student.nis || '-'}) • ${student.education_unit?.name ?? '-'} • Kelas ${student.classroom?.name ?? '-'}`
                            : 'Profil siswa belum tersedia.'
                    }
                    actions={
                        <>
                            <Button
                                asChild
                                variant="secondary"
                                className="w-full rounded-xl border border-white/25 bg-white/15 text-white hover:bg-white/25 sm:w-auto"
                            >
                                <Link href={route('siswa.report-card')}>
                                    <FileSpreadsheet className="mr-2 h-4 w-4" />
                                    Lihat &amp; Cetak Rapor Resmi
                                </Link>
                            </Button>
                            <Button
                                type="button"
                                variant="secondary"
                                className="w-full rounded-xl bg-white/95 text-[#0F2D4A] hover:bg-white sm:w-auto"
                                onClick={() => window.print()}
                            >
                                <Printer className="mr-2 h-4 w-4 text-[#08A9E8]" />
                                Cetak Nilai
                            </Button>
                        </>
                    }
                />

                <Card className="print:hidden">
                    <CardContent className="grid grid-cols-1 gap-4 pt-6 sm:grid-cols-2">
                        <div className="space-y-1.5">
                            <Label>Tahun Ajaran</Label>
                            <Select
                                value={yearId}
                                onValueChange={(v) => {
                                    setYearId(v);
                                    const sems = academicYears.find((y) => String(y.id) === v)?.semesters ?? [];
                                    const nextSem = sems[0] ? String(sems[0].id) : '';
                                    setSemesterId(nextSem);
                                    applyFilter(v, nextSem);
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Pilih tahun ajaran" />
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
                                    <SelectValue placeholder="Pilih semester" />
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

                {summary && (
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                            <CardHeader className="pb-2">
                                <CardDescription>Rata-rata Nilai Semester</CardDescription>
                                <CardTitle className="text-3xl text-sky-700 dark:text-sky-300">
                                    {summary.average_score !== null ? summary.average_score : '-'}
                                </CardTitle>
                            </CardHeader>
                        </Card>

                        <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                            <CardHeader className="pb-2">
                                <CardDescription>Mata Pelajaran Dinilai</CardDescription>
                                <CardTitle className="text-3xl">
                                    {summary.graded_count} / {summary.expected_subjects_count}
                                </CardTitle>
                            </CardHeader>
                        </Card>

                        <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                            <CardHeader className="pb-2">
                                <CardDescription>Status Kelengkapan</CardDescription>
                                <CardTitle className="text-xl">
                                    {summary.is_complete ? 'Lengkap' : 'Belum Lengkap'}
                                </CardTitle>
                            </CardHeader>
                        </Card>
                    </div>
                )}

                <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                    <CardHeader>
                        <CardTitle className="text-lg">Nilai Semester Terpilih</CardTitle>
                        <CardDescription>Nilai bersifat hanya baca dan dikelola oleh guru pengampu.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        {!summary || summary.grades.length === 0 ? (
                            <div className="rounded-xl border border-dashed border-sky-200 bg-sky-50/40 p-8 text-center text-sm text-muted-foreground">
                                Belum ada nilai akhir yang diinput untuk periode ini.
                            </div>
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Kode</TableHead>
                                        <TableHead>Mata Pelajaran</TableHead>
                                        <TableHead className="text-right">Nilai Akhir</TableHead>
                                        <TableHead className="text-right">KKM</TableHead>
                                        <TableHead>Status</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {summary.grades.map((g) => (
                                        <TableRow key={g.id}>
                                            <TableCell className="font-mono text-xs">{g.subject.code}</TableCell>
                                            <TableCell className="font-medium">{g.subject.name}</TableCell>
                                            <TableCell className="text-right font-semibold">{g.final_score}</TableCell>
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

                {historicalGrades.length > 0 && (
                    <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                        <CardHeader>
                            <CardTitle className="text-lg">Riwayat Nilai Seluruh Semester</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Tahun Ajaran</TableHead>
                                        <TableHead>Semester</TableHead>
                                        <TableHead>Kelas</TableHead>
                                        <TableHead>Mata Pelajaran</TableHead>
                                        <TableHead className="text-right">Nilai</TableHead>
                                        <TableHead className="text-right">KKM</TableHead>
                                        <TableHead>Status</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {historicalGrades.map((g) => (
                                        <TableRow key={g.id}>
                                            <TableCell>{g.academic_year?.name ?? '-'}</TableCell>
                                            <TableCell>{g.semester?.name ?? '-'}</TableCell>
                                            <TableCell>{g.classroom?.name ?? '-'}</TableCell>
                                            <TableCell className="font-medium">{g.subject.name}</TableCell>
                                            <TableCell className="text-right font-semibold">{g.final_score}</TableCell>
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
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}
