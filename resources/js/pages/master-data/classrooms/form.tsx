import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type EducationUnitSummary } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, LoaderCircle, Save } from 'lucide-react';
import { FormEventHandler } from 'react';

interface ClassroomFormProps {
    classroom: {
        id: number;
        education_unit_id: number;
        academic_year_id: number | null;
        name: string;
        grade_level: string | null;
        homeroom_teacher_id: number | null;
        is_active: boolean;
    } | null;
    units: EducationUnitSummary[];
    academicYears: Array<{ id: number; name: string; education_unit_id: number | null; is_active: boolean }>;
    teachers: Array<{ id: number; education_unit_id: number; full_name: string; nip: string | null }>;
    isFoundationAdmin: boolean;
    defaultUnitId: number | null;
}

export default function ClassroomForm({
    classroom,
    units,
    academicYears,
    teachers,
    isFoundationAdmin,
    defaultUnitId,
}: ClassroomFormProps) {
    const isEdit = classroom !== null;

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Master Data', href: '/master-data/kelas' },
        { title: 'Data Kelas', href: '/master-data/kelas' },
        { title: isEdit ? 'Edit Kelas' : 'Tambah Kelas', href: '#' },
    ];

    const activeYear = academicYears.find((y) => y.is_active) ?? academicYears[0];

    const form = useForm({
        education_unit_id: String(classroom?.education_unit_id ?? defaultUnitId ?? units[0]?.id ?? ''),
        academic_year_id: String(classroom?.academic_year_id ?? activeYear?.id ?? ''),
        name: classroom?.name ?? '',
        grade_level: classroom?.grade_level ?? '',
        homeroom_teacher_id: classroom?.homeroom_teacher_id ? String(classroom.homeroom_teacher_id) : 'none',
        is_active: classroom?.is_active ?? true,
    });

    const selectedUnitId = Number(form.data.education_unit_id);
    const unitTeachers = teachers.filter((t) => t.education_unit_id === selectedUnitId);
    const unitYears = academicYears.filter(
        (y) => y.education_unit_id === null || y.education_unit_id === selectedUnitId
    );

    const handleSubmit: FormEventHandler = (e) => {
        e.preventDefault();
        form.transform((d) => ({
            education_unit_id: Number(d.education_unit_id),
            academic_year_id: Number(d.academic_year_id),
            name: d.name,
            grade_level: d.grade_level || null,
            homeroom_teacher_id: d.homeroom_teacher_id !== 'none' ? Number(d.homeroom_teacher_id) : null,
            is_active: d.is_active,
        }));

        if (isEdit) {
            form.put(route('master-data.classrooms.update', classroom.id));
        } else {
            form.post(route('master-data.classrooms.store'));
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={isEdit ? 'Edit Kelas' : 'Tambah Kelas'} />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex items-center justify-between">
                    <h1 className="text-2xl font-bold text-slate-900 dark:text-slate-100">
                        {isEdit ? `Edit Kelas: ${classroom.name}` : 'Tambah Kelas Baru'}
                    </h1>
                    <Button asChild variant="outline">
                        <Link href={route('master-data.classrooms.index')}>
                            <ArrowLeft className="mr-2 h-4 w-4" />
                            Kembali
                        </Link>
                    </Button>
                </div>

                <Card className="max-w-2xl rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                    <CardHeader>
                        <CardTitle>Informasi Kelas</CardTitle>
                        <CardDescription>
                            Penamaan kelas bersifat fleksibel menyesuaikan jenjang unit (misal Kelompok B, Kelas 1A,
                            VII-A, X-IPA-1, atau Asrama Putra).
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={handleSubmit} className="space-y-4">
                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div className="space-y-2">
                                    <Label htmlFor="education_unit_id">Unit Pendidikan</Label>
                                    <Select
                                        value={form.data.education_unit_id}
                                        onValueChange={(val) => {
                                            form.setData('education_unit_id', val);
                                            form.setData('homeroom_teacher_id', 'none');
                                        }}
                                        disabled={!isFoundationAdmin}
                                    >
                                        <SelectTrigger id="education_unit_id">
                                            <SelectValue placeholder="Pilih unit" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {units.map((u) => (
                                                <SelectItem key={u.id} value={String(u.id)}>
                                                    {u.code} — {u.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={form.errors.education_unit_id} />
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="academic_year_id">Tahun Ajaran</Label>
                                    <Select
                                        value={form.data.academic_year_id}
                                        onValueChange={(val) => form.setData('academic_year_id', val)}
                                    >
                                        <SelectTrigger id="academic_year_id">
                                            <SelectValue placeholder="Pilih tahun ajaran" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {unitYears.map((y) => (
                                                <SelectItem key={y.id} value={String(y.id)}>
                                                    {y.name} {y.is_active ? '(Aktif)' : ''}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={form.errors.academic_year_id} />
                                </div>
                            </div>

                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div className="space-y-2">
                                    <Label htmlFor="name">Nama Kelas</Label>
                                    <Input
                                        id="name"
                                        value={form.data.name}
                                        onChange={(e) => form.setData('name', e.target.value)}
                                        placeholder="Contoh: VII-A, 1 Al-Farabi, TK B1"
                                        required
                                    />
                                    <InputError message={form.errors.name} />
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="grade_level">Tingkat / Jenjang Kelas</Label>
                                    <Input
                                        id="grade_level"
                                        value={form.data.grade_level}
                                        onChange={(e) => form.setData('grade_level', e.target.value)}
                                        placeholder="Contoh: VII, 1, X, TK-B"
                                    />
                                    <InputError message={form.errors.grade_level} />
                                </div>
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="homeroom_teacher_id">Wali Kelas (Opsional)</Label>
                                <Select
                                    value={form.data.homeroom_teacher_id}
                                    onValueChange={(val) => form.setData('homeroom_teacher_id', val)}
                                >
                                    <SelectTrigger id="homeroom_teacher_id">
                                        <SelectValue placeholder="Pilih wali kelas" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="none">Belum ditetapkan</SelectItem>
                                        {unitTeachers.map((t) => (
                                            <SelectItem key={t.id} value={String(t.id)}>
                                                {t.full_name} {t.nip ? `(${t.nip})` : ''}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={form.errors.homeroom_teacher_id} />
                            </div>

                            <div className="flex items-center space-x-2 pt-1">
                                <Checkbox
                                    id="is_active"
                                    checked={form.data.is_active}
                                    onCheckedChange={(checked) => form.setData('is_active', Boolean(checked))}
                                />
                                <Label htmlFor="is_active" className="cursor-pointer font-normal">
                                    Kelas berstatus aktif
                                </Label>
                            </div>

                            <div className="flex items-center gap-3 pt-2">
                                <Button type="submit" className="bg-sky-600 text-white hover:bg-sky-700" disabled={form.processing}>
                                    {form.processing ? (
                                        <LoaderCircle className="mr-2 h-4 w-4 animate-spin" />
                                    ) : (
                                        <Save className="mr-2 h-4 w-4" />
                                    )}
                                    {isEdit ? 'Simpan Perubahan' : 'Simpan Kelas'}
                                </Button>
                                <Button asChild type="button" variant="outline">
                                    <Link href={route('master-data.classrooms.index')}>Batal</Link>
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
