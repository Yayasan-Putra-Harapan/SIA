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

interface SubjectFormProps {
    subject: {
        id: number;
        education_unit_id: number;
        code: string;
        name: string;
        default_kkm: number;
        is_active: boolean;
    } | null;
    units: EducationUnitSummary[];
    academicYears: Array<{ id: number; name: string; education_unit_id: number | null; is_active: boolean }>;
    isFoundationAdmin: boolean;
    defaultUnitId: number | null;
}

export default function SubjectForm({
    subject,
    units,
    academicYears,
    isFoundationAdmin,
    defaultUnitId,
}: SubjectFormProps) {
    const isEdit = subject !== null;

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Master Data', href: '/master-data/mata-pelajaran' },
        { title: 'Mata Pelajaran & KKM', href: '/master-data/mata-pelajaran' },
        { title: isEdit ? 'Edit Mata Pelajaran' : 'Tambah Mata Pelajaran', href: '#' },
    ];

    const form = useForm({
        education_unit_id: String(subject?.education_unit_id ?? defaultUnitId ?? units[0]?.id ?? ''),
        code: subject?.code ?? '',
        name: subject?.name ?? '',
        default_kkm: String(subject?.default_kkm ?? 75),
        academic_year_id: 'none',
        is_active: subject?.is_active ?? true,
    });

    const selectedUnitId = Number(form.data.education_unit_id);
    const unitYears = academicYears.filter(
        (y) => y.education_unit_id === null || y.education_unit_id === selectedUnitId
    );

    const handleSubmit: FormEventHandler = (e) => {
        e.preventDefault();
        form.transform((d) => ({
            education_unit_id: Number(d.education_unit_id),
            code: d.code,
            name: d.name,
            default_kkm: Number(d.default_kkm),
            academic_year_id: d.academic_year_id !== 'none' ? Number(d.academic_year_id) : null,
            is_active: d.is_active,
        }));

        if (isEdit) {
            form.put(route('master-data.subjects.update', subject.id));
        } else {
            form.post(route('master-data.subjects.store'));
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={isEdit ? 'Edit Mata Pelajaran' : 'Tambah Mata Pelajaran'} />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex items-center justify-between">
                    <h1 className="text-2xl font-bold text-slate-900 dark:text-slate-100">
                        {isEdit ? `Edit Mata Pelajaran: ${subject.name}` : 'Tambah Mata Pelajaran Baru'}
                    </h1>
                    <Button asChild variant="outline">
                        <Link href={route('master-data.subjects.index')}>
                            <ArrowLeft className="mr-2 h-4 w-4" />
                            Kembali
                        </Link>
                    </Button>
                </div>

                <Card className="max-w-2xl rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                    <CardHeader>
                        <CardTitle>Informasi Mata Pelajaran &amp; KKM</CardTitle>
                        <CardDescription>
                            KKM harus berada pada rentang 0 sampai 100 dan dapat disesuaikan per tahun ajaran pada
                            halaman detail mata pelajaran.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={handleSubmit} className="space-y-4">
                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div className="space-y-2">
                                    <Label htmlFor="education_unit_id">Unit Pendidikan</Label>
                                    <Select
                                        value={form.data.education_unit_id}
                                        onValueChange={(val) => form.setData('education_unit_id', val)}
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
                                    <Label htmlFor="code">Kode Mata Pelajaran</Label>
                                    <Input
                                        id="code"
                                        value={form.data.code}
                                        onChange={(e) => form.setData('code', e.target.value.toUpperCase())}
                                        placeholder="Contoh: SMP-IPA, SMA-FIS"
                                        required
                                    />
                                    <InputError message={form.errors.code} />
                                </div>
                            </div>

                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div className="space-y-2">
                                    <Label htmlFor="name">Nama Mata Pelajaran</Label>
                                    <Input
                                        id="name"
                                        value={form.data.name}
                                        onChange={(e) => form.setData('name', e.target.value)}
                                        placeholder="Contoh: Ilmu Pengetahuan Alam"
                                        required
                                    />
                                    <InputError message={form.errors.name} />
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="default_kkm">Nilai KKM Default (0–100)</Label>
                                    <Input
                                        id="default_kkm"
                                        type="number"
                                        min="0"
                                        max="100"
                                        step="0.5"
                                        value={form.data.default_kkm}
                                        onChange={(e) => form.setData('default_kkm', e.target.value)}
                                        required
                                    />
                                    <InputError message={form.errors.default_kkm} />
                                </div>
                            </div>

                            {!isEdit && (
                                <div className="space-y-2">
                                    <Label htmlFor="academic_year_id">Catat KKM ke Tahun Ajaran (Opsional)</Label>
                                    <Select
                                        value={form.data.academic_year_id}
                                        onValueChange={(val) => form.setData('academic_year_id', val)}
                                    >
                                        <SelectTrigger id="academic_year_id">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="none">Tidak dicatat ke tahun ajaran dulu</SelectItem>
                                            {unitYears.map((y) => (
                                                <SelectItem key={y.id} value={String(y.id)}>
                                                    {y.name} {y.is_active ? '(Aktif)' : ''}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={form.errors.academic_year_id} />
                                </div>
                            )}

                            <div className="flex items-center space-x-2 pt-1">
                                <Checkbox
                                    id="is_active"
                                    checked={form.data.is_active}
                                    onCheckedChange={(checked) => form.setData('is_active', Boolean(checked))}
                                />
                                <Label htmlFor="is_active" className="cursor-pointer font-normal">
                                    Mata pelajaran aktif
                                </Label>
                            </div>

                            <div className="flex items-center gap-3 pt-2">
                                <Button type="submit" className="bg-sky-600 text-white hover:bg-sky-700" disabled={form.processing}>
                                    {form.processing ? (
                                        <LoaderCircle className="mr-2 h-4 w-4 animate-spin" />
                                    ) : (
                                        <Save className="mr-2 h-4 w-4" />
                                    )}
                                    {isEdit ? 'Simpan Perubahan' : 'Simpan Mata Pelajaran'}
                                </Button>
                                <Button asChild type="button" variant="outline">
                                    <Link href={route('master-data.subjects.index')}>Batal</Link>
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
