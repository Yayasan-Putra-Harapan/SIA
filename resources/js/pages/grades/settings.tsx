import InputError from '@/components/input-error';
import { FlashBanner } from '@/components/master-data/flash-banner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type EducationUnitSummary } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Plus, Save, Trash2 } from 'lucide-react';
import { FormEventHandler } from 'react';

interface GradeSettingsProps {
    scales: Array<{
        id: number;
        min_score: number;
        max_score: number;
        description: string | null;
        education_unit: { id: number; code: string; name: string } | null;
    }>;
    components: Array<{
        id: number;
        code: string;
        name: string;
        weight: number | null;
        education_unit: { code: string; name: string };
        subject: { code: string; name: string } | null;
    }>;
    assignments: Array<{
        id: number;
        is_homeroom: boolean;
        teacher: { id: number; full_name: string; nip: string | null };
        classroom: { id: number; name: string; academic_year: string };
        subject: { id: number; code: string; name: string };
    }>;
    units: EducationUnitSummary[];
    teachers: Array<{ id: number; education_unit_id: number; full_name: string }>;
    classrooms: Array<{ id: number; education_unit_id: number; name: string; academic_year: string }>;
    subjects: Array<{ id: number; education_unit_id: number; code: string; name: string }>;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Daftar Nilai Akademik', href: '/nilai' },
    { title: 'Konfigurasi Penilaian', href: '/nilai/konfigurasi' },
];

export default function GradeSettings({
    scales,
    components,
    assignments,
    units,
    teachers,
    classrooms,
    subjects,
}: GradeSettingsProps) {
    const defaultUnitId = units[0] ? String(units[0].id) : '';

    const scaleForm = useForm({
        education_unit_id: defaultUnitId,
        min_score: '0',
        max_score: '100',
        description: '',
    });

    const compForm = useForm({
        education_unit_id: defaultUnitId,
        subject_id: 'all',
        code: '',
        name: '',
        weight: '',
    });

    const assignForm = useForm({
        unit_id: defaultUnitId,
        teacher_id: '',
        classroom_id: '',
        subject_id: '',
        is_homeroom: false as boolean,
    });

    const assignUnitId = Number(assignForm.data.unit_id);
    const unitTeachers = teachers.filter((t) => t.education_unit_id === assignUnitId);
    const unitClassrooms = classrooms.filter((c) => c.education_unit_id === assignUnitId);
    const unitSubjects = subjects.filter((s) => s.education_unit_id === assignUnitId);

    const compUnitId = Number(compForm.data.education_unit_id);
    const compSubjects = subjects.filter((s) => s.education_unit_id === compUnitId);

    const submitScale: FormEventHandler = (e) => {
        e.preventDefault();
        scaleForm.transform((d) => ({
            education_unit_id: Number(d.education_unit_id),
            min_score: Number(d.min_score),
            max_score: Number(d.max_score),
            description: d.description || null,
        }));
        scaleForm.post(route('grades.config.scale.save'), { preserveScroll: true });
    };

    const submitComponent: FormEventHandler = (e) => {
        e.preventDefault();
        compForm.transform((d) => ({
            education_unit_id: Number(d.education_unit_id),
            subject_id: d.subject_id !== 'all' ? Number(d.subject_id) : null,
            code: d.code,
            name: d.name,
            weight: d.weight !== '' ? Number(d.weight) : null,
            is_active: true,
        }));
        compForm.post(route('grades.config.component.store'), {
            preserveScroll: true,
            onSuccess: () => compForm.reset('code', 'name', 'weight'),
        });
    };

    const submitAssignment: FormEventHandler = (e) => {
        e.preventDefault();
        assignForm.transform((d) => ({
            teacher_id: Number(d.teacher_id),
            classroom_id: Number(d.classroom_id),
            subject_id: Number(d.subject_id),
            is_homeroom: d.is_homeroom,
        }));
        assignForm.post(route('grades.config.assignment.store'), { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Konfigurasi Penilaian & Penugasan" />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <FlashBanner />

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold text-slate-900 dark:text-slate-100">
                            Konfigurasi Skala, Komponen &amp; Penugasan Guru
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Atur rentang skala penilaian, komponen penilaian opsional, dan penugasan kelas–mata
                            pelajaran guru.
                        </p>
                    </div>
                    <Button asChild variant="outline">
                        <Link href={route('grades.index')}>
                            <ArrowLeft className="mr-2 h-4 w-4" />
                            Kembali
                        </Link>
                    </Button>
                </div>

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                    {/* Skala Nilai */}
                    <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                        <CardHeader>
                            <CardTitle className="text-lg">Skala Penilaian per Unit</CardTitle>
                            <CardDescription>Default sistem adalah 0 sampai 100 apabila belum dikustomisasi.</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <form onSubmit={submitScale} className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                <div className="space-y-1 sm:col-span-3">
                                    <Label>Unit Pendidikan</Label>
                                    <Select
                                        value={scaleForm.data.education_unit_id}
                                        onValueChange={(v) => scaleForm.setData('education_unit_id', v)}
                                    >
                                        <SelectTrigger>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {units.map((u) => (
                                                <SelectItem key={u.id} value={String(u.id)}>
                                                    {u.code} — {u.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                                <div className="space-y-1">
                                    <Label>Nilai Min</Label>
                                    <Input
                                        type="number"
                                        value={scaleForm.data.min_score}
                                        onChange={(e) => scaleForm.setData('min_score', e.target.value)}
                                        required
                                    />
                                    <InputError message={scaleForm.errors.min_score} />
                                </div>
                                <div className="space-y-1">
                                    <Label>Nilai Maks</Label>
                                    <Input
                                        type="number"
                                        value={scaleForm.data.max_score}
                                        onChange={(e) => scaleForm.setData('max_score', e.target.value)}
                                        required
                                    />
                                    <InputError message={scaleForm.errors.max_score} />
                                </div>
                                <div className="flex items-end">
                                    <Button type="submit" className="w-full bg-sky-600 text-white hover:bg-sky-700">
                                        <Save className="mr-1.5 h-4 w-4" />
                                        Simpan Skala
                                    </Button>
                                </div>
                            </form>

                            {scales.length > 0 && (
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Unit</TableHead>
                                            <TableHead>Rentang</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {scales.map((s) => (
                                            <TableRow key={s.id}>
                                                <TableCell>{s.education_unit?.name ?? 'Default'}</TableCell>
                                                <TableCell>
                                                    {s.min_score} – {s.max_score}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            )}
                        </CardContent>
                    </Card>

                    {/* Komponen Penilaian Opsional */}
                    <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                        <CardHeader>
                            <CardTitle className="text-lg">Komponen Penilaian (Opsional)</CardTitle>
                            <CardDescription>
                                Total bobot komponen aktif dalam satu cakupan maksimal 100%. Jika tidak dikonfigurasi,
                                guru langsung menginput nilai akhir.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <form onSubmit={submitComponent} className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div className="space-y-1">
                                    <Label>Unit</Label>
                                    <Select
                                        value={compForm.data.education_unit_id}
                                        onValueChange={(v) => {
                                            compForm.setData('education_unit_id', v);
                                            compForm.setData('subject_id', 'all');
                                        }}
                                    >
                                        <SelectTrigger>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {units.map((u) => (
                                                <SelectItem key={u.id} value={String(u.id)}>
                                                    {u.code}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                                <div className="space-y-1">
                                    <Label>Mapel (Opsional)</Label>
                                    <Select
                                        value={compForm.data.subject_id}
                                        onValueChange={(v) => compForm.setData('subject_id', v)}
                                    >
                                        <SelectTrigger>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="all">Semua Mapel Unit</SelectItem>
                                            {compSubjects.map((s) => (
                                                <SelectItem key={s.id} value={String(s.id)}>
                                                    {s.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                                <div className="space-y-1">
                                    <Label>Kode</Label>
                                    <Input
                                        value={compForm.data.code}
                                        onChange={(e) => compForm.setData('code', e.target.value.toUpperCase())}
                                        placeholder="TUGAS / UTS / UAS"
                                        required
                                    />
                                    <InputError message={compForm.errors.code} />
                                </div>
                                <div className="space-y-1">
                                    <Label>Nama Komponen</Label>
                                    <Input
                                        value={compForm.data.name}
                                        onChange={(e) => compForm.setData('name', e.target.value)}
                                        placeholder="Contoh: Tugas"
                                        required
                                    />
                                    <InputError message={compForm.errors.name} />
                                </div>
                                <div className="space-y-1">
                                    <Label>Bobot % (Opsional)</Label>
                                    <Input
                                        type="number"
                                        min="0"
                                        max="100"
                                        step="0.5"
                                        value={compForm.data.weight}
                                        onChange={(e) => compForm.setData('weight', e.target.value)}
                                        placeholder="0–100"
                                    />
                                    <InputError message={compForm.errors.weight} />
                                </div>
                                <div className="flex items-end">
                                    <Button type="submit" className="w-full bg-sky-600 text-white hover:bg-sky-700">
                                        <Plus className="mr-1.5 h-4 w-4" />
                                        Tambah Komponen
                                    </Button>
                                </div>
                            </form>

                            {components.length > 0 && (
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Komponen</TableHead>
                                            <TableHead>Cakupan</TableHead>
                                            <TableHead>Bobot</TableHead>
                                            <TableHead className="text-right">Aksi</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {components.map((c) => (
                                            <TableRow key={c.id}>
                                                <TableCell className="font-medium">
                                                    {c.name} ({c.code})
                                                </TableCell>
                                                <TableCell className="text-xs">
                                                    {c.education_unit.code} {c.subject ? `— ${c.subject.name}` : ''}
                                                </TableCell>
                                                <TableCell>{c.weight !== null ? `${c.weight}%` : '-'}</TableCell>
                                                <TableCell className="text-right">
                                                    <Button
                                                        type="button"
                                                        size="icon"
                                                        variant="ghost"
                                                        onClick={() =>
                                                            router.delete(route('grades.config.component.destroy', c.id))
                                                        }
                                                    >
                                                        <Trash2 className="h-4 w-4 text-red-600" />
                                                    </Button>
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            )}
                        </CardContent>
                    </Card>
                </div>

                {/* Penugasan Mengajar Guru */}
                <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                    <CardHeader>
                        <CardTitle className="text-lg">Penugasan Mengajar Guru (Kelas &amp; Mata Pelajaran)</CardTitle>
                        <CardDescription>
                            Guru hanya dapat menginput dan mengedit nilai pada penugasan yang terdaftar di sini.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-5">
                        <form onSubmit={submitAssignment} className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
                            <div className="space-y-1">
                                <Label>Unit</Label>
                                <Select
                                    value={assignForm.data.unit_id}
                                    onValueChange={(v) =>
                                        assignForm.setData({
                                            ...assignForm.data,
                                            unit_id: v,
                                            teacher_id: '',
                                            classroom_id: '',
                                            subject_id: '',
                                        })
                                    }
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {units.map((u) => (
                                            <SelectItem key={u.id} value={String(u.id)}>
                                                {u.code}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="space-y-1">
                                <Label>Guru</Label>
                                <Select
                                    value={assignForm.data.teacher_id}
                                    onValueChange={(v) => assignForm.setData('teacher_id', v)}
                                >
                                    <SelectTrigger>
                                        <SelectValue placeholder="Pilih guru" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {unitTeachers.map((t) => (
                                            <SelectItem key={t.id} value={String(t.id)}>
                                                {t.full_name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={assignForm.errors.teacher_id} />
                            </div>

                            <div className="space-y-1">
                                <Label>Kelas</Label>
                                <Select
                                    value={assignForm.data.classroom_id}
                                    onValueChange={(v) => assignForm.setData('classroom_id', v)}
                                >
                                    <SelectTrigger>
                                        <SelectValue placeholder="Pilih kelas" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {unitClassrooms.map((c) => (
                                            <SelectItem key={c.id} value={String(c.id)}>
                                                {c.name} ({c.academic_year})
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={assignForm.errors.classroom_id} />
                            </div>

                            <div className="space-y-1">
                                <Label>Mata Pelajaran</Label>
                                <Select
                                    value={assignForm.data.subject_id}
                                    onValueChange={(v) => assignForm.setData('subject_id', v)}
                                >
                                    <SelectTrigger>
                                        <SelectValue placeholder="Pilih mapel" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {unitSubjects.map((s) => (
                                            <SelectItem key={s.id} value={String(s.id)}>
                                                {s.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={assignForm.errors.subject_id} />
                            </div>

                            <div className="flex flex-col justify-end gap-2">
                                <div className="flex items-center space-x-2">
                                    <Checkbox
                                        id="assign_homeroom"
                                        checked={assignForm.data.is_homeroom}
                                        onCheckedChange={(c) => assignForm.setData('is_homeroom', Boolean(c))}
                                    />
                                    <Label htmlFor="assign_homeroom" className="text-xs font-normal">
                                        Wali Kelas
                                    </Label>
                                </div>
                                <Button
                                    type="submit"
                                    className="w-full bg-sky-600 text-white hover:bg-sky-700"
                                    disabled={
                                        !assignForm.data.teacher_id ||
                                        !assignForm.data.classroom_id ||
                                        !assignForm.data.subject_id
                                    }
                                >
                                    <Plus className="mr-1.5 h-4 w-4" />
                                    Tambah Penugasan
                                </Button>
                            </div>
                        </form>

                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Guru</TableHead>
                                    <TableHead>Kelas</TableHead>
                                    <TableHead>Mata Pelajaran</TableHead>
                                    <TableHead>Peran</TableHead>
                                    <TableHead className="text-right">Aksi</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {assignments.map((a) => (
                                    <TableRow key={a.id}>
                                        <TableCell className="font-medium">{a.teacher.full_name}</TableCell>
                                        <TableCell>
                                            {a.classroom.name} ({a.classroom.academic_year})
                                        </TableCell>
                                        <TableCell>
                                            {a.subject.name} ({a.subject.code})
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant={a.is_homeroom ? 'secondary' : 'outline'}>
                                                {a.is_homeroom ? 'Wali Kelas' : 'Pengampu'}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <Button
                                                type="button"
                                                size="icon"
                                                variant="ghost"
                                                onClick={() =>
                                                    router.delete(route('grades.config.assignment.destroy', a.id))
                                                }
                                            >
                                                <Trash2 className="h-4 w-4 text-red-600" />
                                            </Button>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
