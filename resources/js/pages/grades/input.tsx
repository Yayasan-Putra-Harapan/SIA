import InputError from '@/components/input-error';
import { FlashBanner } from '@/components/master-data/flash-banner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Calculator, ClipboardList, LoaderCircle, Save } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface RosterRow {
    student_id: number;
    nis: string | null;
    full_name: string;
    existing_grade_id: number | null;
    final_score: string;
    component_scores: Record<string, number>;
    notes: string;
    kkm_snapshot: number | null;
    is_passed: boolean | null;
}

interface ComponentOption {
    id: number;
    code: string;
    name: string;
    weight: number | null;
}

interface GradeInputProps {
    academicYears: Array<{
        id: number;
        name: string;
        is_active: boolean;
        semesters: Array<{ id: number; type: string; name: string; is_active: boolean }>;
    }>;
    classrooms: Array<{
        id: number;
        education_unit_id: number;
        name: string;
        academic_year: string;
        education_unit?: { id: number; code: string; name: string };
    }>;
    subjects: Array<{
        id: number;
        education_unit_id: number;
        code: string;
        name: string;
        default_kkm: number;
    }>;
    assignmentPairs: Array<{ classroom_id: number; subject_id: number }> | null;
    selection: {
        academic_year_id: number | null;
        semester_id: number | null;
        classroom_id: number | null;
        subject_id: number | null;
    };
    roster: RosterRow[];
    kkm: number | null;
    scale: { min: number; max: number; description: string | null } | null;
    components: ComponentOption[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Daftar Nilai Akademik', href: '/nilai' },
    { title: 'Input Nilai', href: '/nilai/input' },
];

export default function GradeInput({
    academicYears,
    classrooms,
    subjects,
    assignmentPairs,
    selection,
    roster,
    kkm,
    scale,
    components,
}: GradeInputProps) {
    const [yearId, setYearId] = useState(selection.academic_year_id ? String(selection.academic_year_id) : '');
    const [semesterId, setSemesterId] = useState(selection.semester_id ? String(selection.semester_id) : '');
    const [classroomId, setClassroomId] = useState(selection.classroom_id ? String(selection.classroom_id) : '');
    const [subjectId, setSubjectId] = useState(selection.subject_id ? String(selection.subject_id) : '');

    const selectedYear = academicYears.find((y) => String(y.id) === yearId);
    const semesters = selectedYear?.semesters ?? [];

    const selectedClassroom = classrooms.find((c) => String(c.id) === classroomId);
    const filteredClassrooms = classrooms.filter(
        (c) => !selectedYear || c.academic_year === selectedYear.name
    );
    const filteredSubjects = subjects.filter((s) => {
        if (selectedClassroom && s.education_unit_id !== selectedClassroom.education_unit_id) {
            return false;
        }
        if (assignmentPairs !== null && classroomId !== '') {
            return assignmentPairs.some(
                (pair) => pair.classroom_id === Number(classroomId) && pair.subject_id === s.id
            );
        }
        return true;
    });

    const loadRoster = () => {
        router.get(
            route('grades.input'),
            {
                academic_year_id: yearId || undefined,
                semester_id: semesterId || undefined,
                classroom_id: classroomId || undefined,
                subject_id: subjectId || undefined,
            },
            { preserveState: false }
        );
    };

    const form = useForm({
        academic_year_id: selection.academic_year_id ?? 0,
        semester_id: selection.semester_id ?? 0,
        classroom_id: selection.classroom_id ?? 0,
        subject_id: selection.subject_id ?? 0,
        reason: '',
        grades: roster.map((r) => ({
            student_id: r.student_id,
            nis: r.nis,
            full_name: r.full_name,
            final_score: r.final_score,
            component_scores: r.component_scores ?? {},
            notes: r.notes ?? '',
        })),
    });

    const totalWeight = components.reduce((sum, comp) => sum + (comp.weight ?? 0), 0);
    const canComputeWeighted = components.length > 0 && Math.abs(totalWeight - 100) < 0.01;

    const updateRowField = (
        index: number,
        field: 'final_score' | 'notes',
        value: string
    ) => {
        const updated = [...form.data.grades];
        updated[index] = { ...updated[index], [field]: value };
        form.setData('grades', updated);
    };

    const updateComponentScore = (index: number, code: string, rawValue: string) => {
        const updated = [...form.data.grades];
        const nextComponents = { ...(updated[index].component_scores ?? {}) };
        if (rawValue === '') {
            delete nextComponents[code];
        } else {
            nextComponents[code] = Number(rawValue);
        }
        updated[index] = { ...updated[index], component_scores: nextComponents };

        if (canComputeWeighted) {
            const allFilled = components.every((c) => typeof nextComponents[c.code] === 'number');
            if (allFilled) {
                const weighted = components.reduce(
                    (acc, c) => acc + nextComponents[c.code] * ((c.weight ?? 0) / 100),
                    0
                );
                updated[index].final_score = String(Math.round(weighted * 100) / 100);
            }
        }

        form.setData('grades', updated);
    };

    const handleSave: FormEventHandler = (e) => {
        e.preventDefault();
        const filledRows = form.data.grades.filter((g) => String(g.final_score).trim() !== '');
        form.transform((d) => ({
            academic_year_id: d.academic_year_id,
            semester_id: d.semester_id,
            classroom_id: d.classroom_id,
            subject_id: d.subject_id,
            reason: d.reason || null,
            grades: filledRows.map((g) => ({
                student_id: g.student_id,
                final_score: Number(g.final_score),
                component_scores: Object.keys(g.component_scores ?? {}).length > 0 ? g.component_scores : null,
                notes: g.notes || null,
            })),
        }));

        form.post(route('grades.save-bulk'), {
            preserveScroll: true,
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Input Nilai Akademik" />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <FlashBanner />

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="flex items-center gap-2 text-2xl font-bold text-slate-900 dark:text-slate-100">
                            <ClipboardList className="h-6 w-6 text-sky-600" />
                            <span>Input &amp; Pembaruan Nilai Semester</span>
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Pilih tahun ajaran, semester, kelas, dan mata pelajaran untuk mengisi nilai akhir siswa
                            aktif.
                        </p>
                    </div>
                    <Button asChild variant="outline">
                        <Link href={route('grades.index')}>
                            <ArrowLeft className="mr-2 h-4 w-4" />
                            Kembali ke Daftar Nilai
                        </Link>
                    </Button>
                </div>

                {/* Pemilihan Periode, Kelas, & Mapel */}
                <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                    <CardHeader className="pb-4">
                        <CardTitle className="text-lg">1. Pilih Kelas &amp; Periode Penilaian</CardTitle>
                    </CardHeader>
                    <CardContent className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
                        <div className="space-y-1.5">
                            <Label>Tahun Ajaran</Label>
                            <Select
                                value={yearId}
                                onValueChange={(val) => {
                                    setYearId(val);
                                    const yObj = academicYears.find((y) => String(y.id) === val);
                                    setSemesterId(yObj?.semesters[0] ? String(yObj.semesters[0].id) : '');
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Pilih tahun ajaran" />
                                </SelectTrigger>
                                <SelectContent>
                                    {academicYears.map((y) => (
                                        <SelectItem key={y.id} value={String(y.id)}>
                                            {y.name} {y.is_active ? '(Aktif)' : ''}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="space-y-1.5">
                            <Label>Semester</Label>
                            <Select value={semesterId} onValueChange={setSemesterId}>
                                <SelectTrigger>
                                    <SelectValue placeholder="Pilih semester" />
                                </SelectTrigger>
                                <SelectContent>
                                    {semesters.map((s) => (
                                        <SelectItem key={s.id} value={String(s.id)}>
                                            {s.name} {s.is_active ? '(Aktif)' : ''}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="space-y-1.5">
                            <Label>Kelas</Label>
                            <Select
                                value={classroomId}
                                onValueChange={(val) => {
                                    setClassroomId(val);
                                    setSubjectId('');
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Pilih kelas" />
                                </SelectTrigger>
                                <SelectContent>
                                    {filteredClassrooms.map((c) => (
                                        <SelectItem key={c.id} value={String(c.id)}>
                                            {c.education_unit ? `${c.education_unit.code} - ` : ''}
                                            {c.name} ({c.academic_year})
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="space-y-1.5">
                            <Label>Mata Pelajaran</Label>
                            <Select value={subjectId} onValueChange={setSubjectId}>
                                <SelectTrigger>
                                    <SelectValue placeholder="Pilih mata pelajaran" />
                                </SelectTrigger>
                                <SelectContent>
                                    {filteredSubjects.map((s) => (
                                        <SelectItem key={s.id} value={String(s.id)}>
                                            {s.code} — {s.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="flex items-end">
                            <Button
                                type="button"
                                className="w-full bg-sky-600 text-white hover:bg-sky-700"
                                disabled={!yearId || !semesterId || !classroomId || !subjectId}
                                onClick={loadRoster}
                            >
                                Muat Daftar Siswa
                            </Button>
                        </div>
                    </CardContent>
                </Card>

                {/* Tabel Input Nilai Siswa */}
                {selection.classroom_id && selection.subject_id && (
                    <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                        <CardHeader className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                            <div>
                                <CardTitle className="text-lg">2. Pengisian Nilai Siswa Aktif</CardTitle>
                                <CardDescription>
                                    Skala Nilai: <strong>{scale?.min ?? 0}</strong> –{' '}
                                    <strong>{scale?.max ?? 100}</strong> • KKM Periode Berlaku:{' '}
                                    <strong>{kkm ?? 75}</strong>
                                </CardDescription>
                            </div>
                            {canComputeWeighted && (
                                <Badge variant="secondary" className="gap-1.5">
                                    <Calculator className="h-3.5 w-3.5" />
                                    Hitung Otomatis dari Komponen Aktif (Total 100%)
                                </Badge>
                            )}
                        </CardHeader>

                        <CardContent>
                            {form.data.grades.length === 0 ? (
                                <div className="rounded-xl border border-dashed border-sky-200 bg-sky-50/40 p-8 text-center text-sm text-muted-foreground dark:border-sky-900">
                                    Belum ada siswa aktif pada kelas ini.
                                </div>
                            ) : (
                                <form onSubmit={handleSave} className="space-y-4">
                                    <div className="max-w-md space-y-1.5">
                                        <Label htmlFor="bulk_reason">Catatan Perubahan (Opsional)</Label>
                                        <Input
                                            id="bulk_reason"
                                            value={form.data.reason}
                                            onChange={(e) => form.setData('reason', e.target.value)}
                                            placeholder="Contoh: Input nilai akhir semester ganjil"
                                        />
                                    </div>

                                    <InputError message={form.errors.grades} />

                                    <Table>
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead className="w-12">No.</TableHead>
                                                <TableHead>NIS</TableHead>
                                                <TableHead>Nama Siswa</TableHead>
                                                {components.map((comp) => (
                                                    <TableHead key={comp.id}>
                                                        {comp.name}
                                                        {comp.weight ? ` (${comp.weight}%)` : ''}
                                                    </TableHead>
                                                ))}
                                                <TableHead className="w-36">Nilai Akhir *</TableHead>
                                                <TableHead>Ketuntasan</TableHead>
                                                <TableHead>Catatan</TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {form.data.grades.map((row, index) => {
                                                const numericScore =
                                                    row.final_score !== '' && !Number.isNaN(Number(row.final_score))
                                                        ? Number(row.final_score)
                                                        : null;
                                                const passed =
                                                    numericScore !== null && kkm !== null
                                                        ? numericScore >= kkm
                                                        : null;
                                                const scoreError = (form.errors as Record<string, string>)[
                                                    `grades.${index}.final_score`
                                                ];

                                                return (
                                                    <TableRow key={row.student_id}>
                                                        <TableCell>{index + 1}</TableCell>
                                                        <TableCell className="font-mono text-xs">
                                                            {row.nis || '-'}
                                                        </TableCell>
                                                        <TableCell className="font-medium">{row.full_name}</TableCell>

                                                        {components.map((comp) => (
                                                            <TableCell key={comp.id} className="w-28">
                                                                <Input
                                                                    type="number"
                                                                    min={scale?.min ?? 0}
                                                                    max={scale?.max ?? 100}
                                                                    step="0.01"
                                                                    value={row.component_scores?.[comp.code] ?? ''}
                                                                    onChange={(e) =>
                                                                        updateComponentScore(
                                                                            index,
                                                                            comp.code,
                                                                            e.target.value
                                                                        )
                                                                    }
                                                                    className="h-9"
                                                                />
                                                            </TableCell>
                                                        ))}

                                                        <TableCell>
                                                            <Input
                                                                type="number"
                                                                min={scale?.min ?? 0}
                                                                max={scale?.max ?? 100}
                                                                step="0.01"
                                                                value={row.final_score}
                                                                onChange={(e) =>
                                                                    updateRowField(index, 'final_score', e.target.value)
                                                                }
                                                                placeholder="0–100"
                                                                className="h-9 font-semibold"
                                                            />
                                                            <InputError message={scoreError} />
                                                        </TableCell>

                                                        <TableCell>
                                                            {passed === null ? (
                                                                <Badge variant="outline">Belum Diisi</Badge>
                                                            ) : (
                                                                <Badge
                                                                    className={
                                                                        passed
                                                                            ? 'bg-sky-600 text-white'
                                                                            : 'bg-red-600 text-white'
                                                                    }
                                                                >
                                                                    {passed ? 'Tuntas' : 'Belum Tuntas'}
                                                                </Badge>
                                                            )}
                                                        </TableCell>

                                                        <TableCell>
                                                            <Input
                                                                value={row.notes}
                                                                onChange={(e) =>
                                                                    updateRowField(index, 'notes', e.target.value)
                                                                }
                                                                placeholder="Opsional"
                                                                className="h-9"
                                                            />
                                                        </TableCell>
                                                    </TableRow>
                                                );
                                            })}
                                        </TableBody>
                                    </Table>

                                    <div className="flex justify-end pt-2">
                                        <Button
                                            type="submit"
                                            className="bg-sky-600 text-white hover:bg-sky-700"
                                            disabled={form.processing}
                                        >
                                            {form.processing ? (
                                                <LoaderCircle className="mr-2 h-4 w-4 animate-spin" />
                                            ) : (
                                                <Save className="mr-2 h-4 w-4" />
                                            )}
                                            Simpan Nilai Akhir
                                        </Button>
                                    </div>
                                </form>
                            )}
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}
