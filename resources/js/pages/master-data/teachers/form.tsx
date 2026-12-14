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

interface TeacherFormProps {
    teacher: {
        id: number;
        education_unit_id: number;
        user_id: number | null;
        full_name: string;
        nip: string | null;
        nuptk: string | null;
        gender: string | null;
        birth_place: string | null;
        birth_date: string | null;
        address: string | null;
        phone: string | null;
        email: string | null;
        is_active: boolean;
    } | null;
    units: EducationUnitSummary[];
    availableUsers: Array<{
        id: number;
        name: string;
        username: string;
        email: string;
        education_unit_id: number | null;
    }>;
    isFoundationAdmin: boolean;
    defaultUnitId: number | null;
}

export default function TeacherForm({
    teacher,
    units,
    availableUsers,
    isFoundationAdmin,
    defaultUnitId,
}: TeacherFormProps) {
    const isEdit = teacher !== null;

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Master Data', href: '/master-data/guru' },
        { title: 'Data Guru', href: '/master-data/guru' },
        { title: isEdit ? 'Edit Guru' : 'Tambah Guru', href: '#' },
    ];

    const form = useForm({
        education_unit_id: String(teacher?.education_unit_id ?? defaultUnitId ?? units[0]?.id ?? ''),
        user_id: teacher?.user_id ? String(teacher.user_id) : 'none',
        full_name: teacher?.full_name ?? '',
        nip: teacher?.nip ?? '',
        nuptk: teacher?.nuptk ?? '',
        gender: teacher?.gender ?? 'none',
        birth_place: teacher?.birth_place ?? '',
        birth_date: teacher?.birth_date ?? '',
        address: teacher?.address ?? '',
        phone: teacher?.phone ?? '',
        email: teacher?.email ?? '',
        is_active: teacher?.is_active ?? true,
    });

    const handleSubmit: FormEventHandler = (e) => {
        e.preventDefault();
        form.transform((d) => ({
            education_unit_id: Number(d.education_unit_id),
            user_id: d.user_id !== 'none' ? Number(d.user_id) : null,
            full_name: d.full_name,
            nip: d.nip || null,
            nuptk: d.nuptk || null,
            gender: d.gender !== 'none' ? d.gender : null,
            birth_place: d.birth_place || null,
            birth_date: d.birth_date || null,
            address: d.address || null,
            phone: d.phone || null,
            email: d.email || null,
            is_active: d.is_active,
        }));

        if (isEdit) {
            form.put(route('master-data.teachers.update', teacher.id));
        } else {
            form.post(route('master-data.teachers.store'));
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={isEdit ? 'Edit Guru' : 'Tambah Guru'} />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex items-center justify-between">
                    <h1 className="text-2xl font-bold text-slate-900 dark:text-slate-100">
                        {isEdit ? `Edit Guru: ${teacher.full_name}` : 'Tambah Data Guru Baru'}
                    </h1>
                    <Button asChild variant="outline">
                        <Link href={route('master-data.teachers.index')}>
                            <ArrowLeft className="mr-2 h-4 w-4" />
                            Kembali
                        </Link>
                    </Button>
                </div>

                <Card className="max-w-3xl rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                    <CardHeader>
                        <CardTitle>Identitas &amp; Penempatan Guru</CardTitle>
                        <CardDescription>
                            Anda dapat menautkan data guru ke akun login Guru yang sudah terdaftar tanpa membuat akun
                            ganda.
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
                                    <Label htmlFor="user_id">Tautkan Akun Login Guru (Opsional)</Label>
                                    <Select
                                        value={form.data.user_id}
                                        onValueChange={(val) => form.setData('user_id', val)}
                                    >
                                        <SelectTrigger id="user_id">
                                            <SelectValue placeholder="Pilih akun guru" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="none">Tidak ditautkan</SelectItem>
                                            {availableUsers.map((u) => (
                                                <SelectItem key={u.id} value={String(u.id)}>
                                                    {u.name} (@{u.username})
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={form.errors.user_id} />
                                </div>
                            </div>

                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div className="space-y-2 sm:col-span-2">
                                    <Label htmlFor="full_name">Nama Lengkap</Label>
                                    <Input
                                        id="full_name"
                                        value={form.data.full_name}
                                        onChange={(e) => form.setData('full_name', e.target.value)}
                                        placeholder="Nama lengkap beserta gelar"
                                        required
                                    />
                                    <InputError message={form.errors.full_name} />
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="nip">NIP (Opsional)</Label>
                                    <Input
                                        id="nip"
                                        value={form.data.nip}
                                        onChange={(e) => form.setData('nip', e.target.value)}
                                        placeholder="Nomor Induk Pegawai"
                                    />
                                    <InputError message={form.errors.nip} />
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="nuptk">NUPTK (Opsional)</Label>
                                    <Input
                                        id="nuptk"
                                        value={form.data.nuptk}
                                        onChange={(e) => form.setData('nuptk', e.target.value)}
                                        placeholder="Nomor Unik Pendidik dan Tenaga Kependidikan"
                                    />
                                    <InputError message={form.errors.nuptk} />
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="gender">Jenis Kelamin</Label>
                                    <Select value={form.data.gender} onValueChange={(val) => form.setData('gender', val)}>
                                        <SelectTrigger id="gender">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="none">Belum diisi</SelectItem>
                                            <SelectItem value="L">Laki-laki</SelectItem>
                                            <SelectItem value="P">Perempuan</SelectItem>
                                        </SelectContent>
                                    </Select>
                                    <InputError message={form.errors.gender} />
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="phone">Nomor Telepon</Label>
                                    <Input
                                        id="phone"
                                        value={form.data.phone}
                                        onChange={(e) => form.setData('phone', e.target.value)}
                                        placeholder="08xxxxxxxxxx"
                                    />
                                    <InputError message={form.errors.phone} />
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="birth_place">Tempat Lahir</Label>
                                    <Input
                                        id="birth_place"
                                        value={form.data.birth_place}
                                        onChange={(e) => form.setData('birth_place', e.target.value)}
                                        placeholder="Contoh: Purwokerto"
                                    />
                                    <InputError message={form.errors.birth_place} />
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="birth_date">Tanggal Lahir</Label>
                                    <Input
                                        id="birth_date"
                                        type="date"
                                        value={form.data.birth_date}
                                        onChange={(e) => form.setData('birth_date', e.target.value)}
                                    />
                                    <InputError message={form.errors.birth_date} />
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="email">Email</Label>
                                    <Input
                                        id="email"
                                        type="email"
                                        value={form.data.email}
                                        onChange={(e) => form.setData('email', e.target.value)}
                                        placeholder="guru@putraharapan.sch.id"
                                    />
                                    <InputError message={form.errors.email} />
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="address">Alamat</Label>
                                    <Input
                                        id="address"
                                        value={form.data.address}
                                        onChange={(e) => form.setData('address', e.target.value)}
                                        placeholder="Alamat lengkap"
                                    />
                                    <InputError message={form.errors.address} />
                                </div>
                            </div>

                            <div className="flex items-center space-x-2 pt-1">
                                <Checkbox
                                    id="is_active"
                                    checked={form.data.is_active}
                                    onCheckedChange={(checked) => form.setData('is_active', Boolean(checked))}
                                />
                                <Label htmlFor="is_active" className="cursor-pointer font-normal">
                                    Status guru aktif
                                </Label>
                            </div>

                            <div className="flex items-center gap-3 pt-2">
                                <Button type="submit" className="bg-sky-600 text-white hover:bg-sky-700" disabled={form.processing}>
                                    {form.processing ? (
                                        <LoaderCircle className="mr-2 h-4 w-4 animate-spin" />
                                    ) : (
                                        <Save className="mr-2 h-4 w-4" />
                                    )}
                                    {isEdit ? 'Simpan Perubahan' : 'Simpan Guru'}
                                </Button>
                                <Button asChild type="button" variant="outline">
                                    <Link href={route('master-data.teachers.index')}>Batal</Link>
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
