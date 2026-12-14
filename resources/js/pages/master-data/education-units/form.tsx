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

interface UnitFormProps {
    unit: EducationUnitSummary | null;
    isFoundationAdmin: boolean;
}

export default function EducationUnitForm({ unit, isFoundationAdmin }: UnitFormProps) {
    const isEdit = unit !== null;

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Master Data', href: '/master-data/unit-pendidikan' },
        { title: 'Unit Pendidikan', href: '/master-data/unit-pendidikan' },
        { title: isEdit ? 'Edit Unit' : 'Tambah Unit', href: '#' },
    ];

    const { data, setData, post, put, processing, errors } = useForm({
        code: unit?.code ?? '',
        name: unit?.name ?? '',
        level: unit?.level ?? 'sd',
        address: unit?.address ?? '',
        phone: unit?.phone ?? '',
        is_active: unit?.is_active ?? true,
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        if (isEdit) {
            put(route('master-data.education-units.update', unit.id));
        } else {
            post(route('master-data.education-units.store'));
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={isEdit ? 'Edit Unit Pendidikan' : 'Tambah Unit Pendidikan'} />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex items-center justify-between">
                    <h1 className="text-2xl font-bold text-slate-900 dark:text-slate-100">
                        {isEdit ? `Edit Unit: ${unit.name}` : 'Tambah Unit Pendidikan Baru'}
                    </h1>
                    <Button asChild variant="outline">
                        <Link href={route('master-data.education-units.index')}>
                            <ArrowLeft className="mr-2 h-4 w-4" />
                            Kembali
                        </Link>
                    </Button>
                </div>

                <Card className="max-w-2xl rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                    <CardHeader>
                        <CardTitle>Informasi Unit Pendidikan</CardTitle>
                        <CardDescription>
                            {isFoundationAdmin
                                ? 'Pastikan kode dan nama unit tidak duplikat. Dukungan analisis risiko AHP otomatis aktif untuk SD, SMP, dan SMA.'
                                : 'Anda dapat memperbarui alamat dan nomor telepon untuk unit sekolah Anda.'}
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={submit} className="space-y-4">
                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div className="space-y-2">
                                    <Label htmlFor="code">Kode Unit</Label>
                                    <Input
                                        id="code"
                                        value={data.code}
                                        onChange={(e) => setData('code', e.target.value.toUpperCase())}
                                        placeholder="Contoh: SD, SMP, SMA"
                                        disabled={!isFoundationAdmin}
                                        required
                                    />
                                    <InputError message={errors.code} />
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="level">Jenjang Pendidikan</Label>
                                    <Select
                                        value={data.level}
                                        onValueChange={(val) => setData('level', val)}
                                        disabled={!isFoundationAdmin}
                                    >
                                        <SelectTrigger id="level">
                                            <SelectValue placeholder="Pilih jenjang" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="kb">KB / Playgroup</SelectItem>
                                            <SelectItem value="tpa">TPA (Taman Penitipan Anak)</SelectItem>
                                            <SelectItem value="tk">TK (Taman Kanak-Kanak)</SelectItem>
                                            <SelectItem value="sd">SD (Sekolah Dasar)</SelectItem>
                                            <SelectItem value="smp">SMP (Sekolah Menengah Pertama)</SelectItem>
                                            <SelectItem value="sma">SMA (Sekolah Menengah Atas)</SelectItem>
                                            <SelectItem value="boarding">Boarding School</SelectItem>
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.level} />
                                </div>
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="name">Nama Unit Pendidikan</Label>
                                <Input
                                    id="name"
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    placeholder="Contoh: Sekolah Menengah Pertama (SMP) Putra Harapan"
                                    disabled={!isFoundationAdmin}
                                    required
                                />
                                <InputError message={errors.name} />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="phone">Nomor Telepon</Label>
                                <Input
                                    id="phone"
                                    value={data.phone}
                                    onChange={(e) => setData('phone', e.target.value)}
                                    placeholder="Contoh: (0281) 123456"
                                />
                                <InputError message={errors.phone} />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="address">Alamat Unit Pendidikan</Label>
                                <Input
                                    id="address"
                                    value={data.address}
                                    onChange={(e) => setData('address', e.target.value)}
                                    placeholder="Jl. ... Purwokerto"
                                />
                                <InputError message={errors.address} />
                            </div>

                            {isFoundationAdmin && (
                                <div className="flex items-center space-x-2 pt-1">
                                    <Checkbox
                                        id="is_active"
                                        checked={data.is_active}
                                        onCheckedChange={(checked) => setData('is_active', Boolean(checked))}
                                    />
                                    <Label htmlFor="is_active" className="cursor-pointer font-normal">
                                        Unit pendidikan berstatus aktif
                                    </Label>
                                </div>
                            )}

                            <div className="flex items-center gap-3 pt-2">
                                <Button type="submit" className="bg-sky-600 text-white hover:bg-sky-700" disabled={processing}>
                                    {processing ? <LoaderCircle className="mr-2 h-4 w-4 animate-spin" /> : <Save className="mr-2 h-4 w-4" />}
                                    {isEdit ? 'Simpan Perubahan' : 'Simpan Unit'}
                                </Button>
                                <Button asChild type="button" variant="outline">
                                    <Link href={route('master-data.education-units.index')}>Batal</Link>
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
