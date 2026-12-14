import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type EducationUnitSummary } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, LoaderCircle, Save } from 'lucide-react';
import { FormEventHandler } from 'react';

interface StudentFormProps {
    student: {
        id: number;
        education_unit_id: number;
        classroom_id: number | null;
        entry_academic_year_id: number | null;
        full_name: string | null;
        nis: string | null;
        nisn: string | null;
        gender: string | null;
        birth_place: string | null;
        birth_date: string | null;
        religion: string | null;
        address: string | null;
        phone: string | null;
        email: string | null;
        status: string;
        enrolled_at: string | null;
        left_at: string | null;
        guardian: {
            father_name: string | null;
            mother_name: string | null;
            guardian_name: string | null;
            phone: string | null;
            address: string | null;
        } | null;
    } | null;
    units: EducationUnitSummary[];
    classrooms: Array<{
        id: number;
        education_unit_id: number;
        academic_year_id: number | null;
        name: string;
        academic_year: string;
    }>;
    academicYears: Array<{
        id: number;
        name: string;
        education_unit_id: number | null;
        is_active: boolean;
    }>;
    statuses: Array<{ value: string; label: string }>;
    isFoundationAdmin: boolean;
    defaultUnitId: number | null;
    mdmLiveMode?: boolean;
}

export default function StudentForm({
    student,
    units,
    classrooms,
    academicYears,
    statuses,
    isFoundationAdmin,
    defaultUnitId,
    mdmLiveMode = false,
}: StudentFormProps) {
    const isEdit = student !== null;

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Data Siswa', href: '/data-siswa' },
        { title: isEdit ? 'Edit Siswa' : 'Tambah Siswa', href: '#' },
    ];

    const activeYear = academicYears.find((y) => y.is_active) ?? academicYears[0];

    const form = useForm({
        education_unit_id: String(student?.education_unit_id ?? defaultUnitId ?? units[0]?.id ?? ''),
        entry_academic_year_id: String(student?.entry_academic_year_id ?? activeYear?.id ?? 'none'),
        classroom_id: student?.classroom_id ? String(student.classroom_id) : 'none',
        nis: student?.nis ?? '',
        nisn: student?.nisn ?? '',
        full_name: student?.full_name ?? '',
        gender: student?.gender ?? 'L',
        birth_place: student?.birth_place ?? '',
        birth_date: student?.birth_date ?? '',
        religion: student?.religion ?? '',
        address: student?.address ?? '',
        phone: student?.phone ?? '',
        email: student?.email ?? '',
        status: student?.status ?? 'aktif',
        enrolled_at: student?.enrolled_at ?? '',
        left_at: student?.left_at ?? '',
        father_name: student?.guardian?.father_name ?? '',
        mother_name: student?.guardian?.mother_name ?? '',
        guardian_name: student?.guardian?.guardian_name ?? '',
        parent_phone: student?.guardian?.phone ?? '',
        parent_address: student?.guardian?.address ?? '',
    });

    const selectedUnitId = Number(form.data.education_unit_id);
    const selectedYearId = form.data.entry_academic_year_id !== 'none' ? Number(form.data.entry_academic_year_id) : null;

    const unitYears = academicYears.filter(
        (y) => y.education_unit_id === null || y.education_unit_id === selectedUnitId
    );

    const filteredClassrooms = classrooms.filter((c) => {
        if (c.education_unit_id !== selectedUnitId) {
            return false;
        }
        if (selectedYearId !== null && c.academic_year_id !== null) {
            return c.academic_year_id === selectedYearId;
        }
        return true;
    });

    const handleSubmit: FormEventHandler = (e) => {
        e.preventDefault();
        form.transform((d) => ({
            education_unit_id: Number(d.education_unit_id),
            entry_academic_year_id: d.entry_academic_year_id !== 'none' ? Number(d.entry_academic_year_id) : null,
            classroom_id: d.classroom_id !== 'none' ? Number(d.classroom_id) : null,
            nis: d.nis || null,
            nisn: d.nisn || null,
            full_name: d.full_name,
            gender: d.gender,
            birth_place: d.birth_place || null,
            birth_date: d.birth_date || null,
            religion: d.religion || null,
            address: d.address || null,
            phone: d.phone || null,
            email: d.email || null,
            status: d.status,
            enrolled_at: d.enrolled_at || null,
            left_at: d.left_at || null,
            father_name: d.father_name || null,
            mother_name: d.mother_name || null,
            guardian_name: d.guardian_name || null,
            parent_phone: d.parent_phone || null,
            parent_address: d.parent_address || null,
        }));

        if (isEdit) {
            form.put(route('students.update', student.id));
        } else {
            form.post(route('students.store'));
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={isEdit ? 'Edit Data Siswa' : 'Tambah Data Siswa'} />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex items-center justify-between">
                    <h1 className="text-2xl font-bold text-slate-900 dark:text-slate-100">
                        {isEdit ? `Edit Siswa: ${student.full_name}` : 'Tambah Data Siswa Baru'}
                    </h1>
                    <Button asChild variant="outline">
                        <Link href={route('students.index')}>
                            <ArrowLeft className="mr-2 h-4 w-4" />
                            Kembali
                        </Link>
                    </Button>
                </div>

                <form onSubmit={handleSubmit} className="space-y-6">
                    {/* Bagian A: Identitas Siswa */}
                    <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                        <CardHeader>
                            <CardTitle className="text-lg">A. Identitas Siswa</CardTitle>
                            <CardDescription>Data pokok kependudukan dan kontak siswa.</CardDescription>
                        </CardHeader>
                        <CardContent className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            <div className="space-y-2">
                                <Label htmlFor="nis">{mdmLiveMode ? 'NIS (Opsional)' : 'NIS *'}</Label>
                                <Input
                                    id="nis"
                                    value={form.data.nis}
                                    onChange={(e) => form.setData('nis', e.target.value)}
                                    placeholder="Nomor Induk Siswa"
                                    required={!mdmLiveMode}
                                />
                                <InputError message={form.errors.nis} />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="nisn">{mdmLiveMode ? 'NISN *' : 'NISN (Opsional)'}</Label>
                                <Input
                                    id="nisn"
                                    value={form.data.nisn}
                                    onChange={(e) => form.setData('nisn', e.target.value)}
                                    placeholder="10 digit NISN"
                                    required={mdmLiveMode}
                                />
                                <InputError message={form.errors.nisn} />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="gender">Jenis Kelamin *</Label>
                                <Select value={form.data.gender} onValueChange={(val) => form.setData('gender', val)}>
                                    <SelectTrigger id="gender">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="L">Laki-laki</SelectItem>
                                        <SelectItem value="P">Perempuan</SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError message={form.errors.gender} />
                            </div>

                            <div className="space-y-2 sm:col-span-2">
                                <Label htmlFor="full_name">Nama Lengkap *</Label>
                                <Input
                                    id="full_name"
                                    value={form.data.full_name}
                                    onChange={(e) => form.setData('full_name', e.target.value)}
                                    placeholder="Nama lengkap siswa"
                                    required
                                />
                                <InputError message={form.errors.full_name} />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="religion">Agama (Opsional)</Label>
                                <Input
                                    id="religion"
                                    value={form.data.religion}
                                    onChange={(e) => form.setData('religion', e.target.value)}
                                    placeholder="Islam / Kristen / Katolik / dll"
                                />
                                <InputError message={form.errors.religion} />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="birth_place">{mdmLiveMode ? 'Tempat Lahir *' : 'Tempat Lahir'}</Label>
                                <Input
                                    id="birth_place"
                                    value={form.data.birth_place}
                                    onChange={(e) => form.setData('birth_place', e.target.value)}
                                    placeholder="Purwokerto"
                                    required={mdmLiveMode}
                                />
                                <InputError message={form.errors.birth_place} />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="birth_date">{mdmLiveMode ? 'Tanggal Lahir *' : 'Tanggal Lahir'}</Label>
                                <Input
                                    id="birth_date"
                                    type="date"
                                    value={form.data.birth_date}
                                    onChange={(e) => form.setData('birth_date', e.target.value)}
                                    required={mdmLiveMode}
                                />
                                <InputError message={form.errors.birth_date} />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="phone">Nomor Telepon Siswa (Opsional)</Label>
                                <Input
                                    id="phone"
                                    value={form.data.phone}
                                    onChange={(e) => form.setData('phone', e.target.value)}
                                    placeholder="08xxxxxxxxxx"
                                />
                                <InputError message={form.errors.phone} />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="email">Email Siswa (Opsional)</Label>
                                <Input
                                    id="email"
                                    type="email"
                                    value={form.data.email}
                                    onChange={(e) => form.setData('email', e.target.value)}
                                    placeholder="siswa@putraharapan.sch.id"
                                />
                                <InputError message={form.errors.email} />
                            </div>

                            <div className="space-y-2 sm:col-span-2">
                                <Label htmlFor="address">{mdmLiveMode ? 'Alamat Siswa *' : 'Alamat Siswa'}</Label>
                                <Input
                                    id="address"
                                    value={form.data.address}
                                    onChange={(e) => form.setData('address', e.target.value)}
                                    placeholder="Alamat lengkap tempat tinggal"
                                    required={mdmLiveMode}
                                />
                                <InputError message={form.errors.address} />
                            </div>
                        </CardContent>
                    </Card>

                    {/* Bagian B: Informasi Pendidikan */}
                    <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                        <CardHeader>
                            <CardTitle className="text-lg">B. Informasi Pendidikan</CardTitle>
                            <CardDescription>
                                Pilihan kelas menyesuaikan unit pendidikan dan tahun ajaran dari master data.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            <div className="space-y-2">
                                <Label htmlFor="education_unit_id">Unit Pendidikan *</Label>
                                <Select
                                    value={form.data.education_unit_id}
                                    onValueChange={(val) => {
                                        form.setData('education_unit_id', val);
                                        form.setData('classroom_id', 'none');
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
                                <Label htmlFor="entry_academic_year_id">Tahun Ajaran Masuk</Label>
                                <Select
                                    value={form.data.entry_academic_year_id}
                                    onValueChange={(val) => {
                                        form.setData('entry_academic_year_id', val);
                                        form.setData('classroom_id', 'none');
                                    }}
                                >
                                    <SelectTrigger id="entry_academic_year_id">
                                        <SelectValue placeholder="Pilih tahun ajaran" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="none">Belum ditentukan</SelectItem>
                                        {unitYears.map((y) => (
                                            <SelectItem key={y.id} value={String(y.id)}>
                                                {y.name} {y.is_active ? '(Aktif)' : ''}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={form.errors.entry_academic_year_id} />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="classroom_id">Kelas Saat Ini</Label>
                                <Select
                                    value={form.data.classroom_id}
                                    onValueChange={(val) => form.setData('classroom_id', val)}
                                >
                                    <SelectTrigger id="classroom_id">
                                        <SelectValue placeholder="Pilih kelas" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="none">Belum ditempatkan</SelectItem>
                                        {filteredClassrooms.map((c) => (
                                            <SelectItem key={c.id} value={String(c.id)}>
                                                {c.name} ({c.academic_year})
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={form.errors.classroom_id} />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="status">Status Siswa *</Label>
                                <Select value={form.data.status} onValueChange={(val) => form.setData('status', val)}>
                                    <SelectTrigger id="status">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {statuses.map((s) => (
                                            <SelectItem key={s.value} value={s.value}>
                                                {s.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={form.errors.status} />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="enrolled_at">Tanggal Masuk</Label>
                                <Input
                                    id="enrolled_at"
                                    type="date"
                                    value={form.data.enrolled_at}
                                    onChange={(e) => form.setData('enrolled_at', e.target.value)}
                                />
                                <InputError message={form.errors.enrolled_at} />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="left_at">Tanggal Keluar (Jika Tidak Aktif)</Label>
                                <Input
                                    id="left_at"
                                    type="date"
                                    value={form.data.left_at}
                                    onChange={(e) => form.setData('left_at', e.target.value)}
                                />
                                <InputError message={form.errors.left_at} />
                            </div>
                        </CardContent>
                    </Card>

                    {/* Bagian C: Informasi Orang Tua / Wali */}
                    <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                        <CardHeader>
                            <CardTitle className="text-lg">C. Informasi Orang Tua atau Wali</CardTitle>
                            <CardDescription>Seluruh kolom bersifat opsional dan dapat dilengkapi bertahap.</CardDescription>
                        </CardHeader>
                        <CardContent className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            <div className="space-y-2">
                                <Label htmlFor="father_name">Nama Ayah</Label>
                                <Input
                                    id="father_name"
                                    value={form.data.father_name}
                                    onChange={(e) => form.setData('father_name', e.target.value)}
                                    placeholder="Nama ayah kandung"
                                />
                                <InputError message={form.errors.father_name} />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="mother_name">Nama Ibu</Label>
                                <Input
                                    id="mother_name"
                                    value={form.data.mother_name}
                                    onChange={(e) => form.setData('mother_name', e.target.value)}
                                    placeholder="Nama ibu kandung"
                                />
                                <InputError message={form.errors.mother_name} />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="guardian_name">Nama Wali (Jika Ada)</Label>
                                <Input
                                    id="guardian_name"
                                    value={form.data.guardian_name}
                                    onChange={(e) => form.setData('guardian_name', e.target.value)}
                                    placeholder="Nama wali siswa"
                                />
                                <InputError message={form.errors.guardian_name} />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="parent_phone">Nomor Telepon Orang Tua/Wali</Label>
                                <Input
                                    id="parent_phone"
                                    value={form.data.parent_phone}
                                    onChange={(e) => form.setData('parent_phone', e.target.value)}
                                    placeholder="08xxxxxxxxxx"
                                />
                                <InputError message={form.errors.parent_phone} />
                            </div>

                            <div className="space-y-2 sm:col-span-2">
                                <Label htmlFor="parent_address">Alamat Orang Tua/Wali</Label>
                                <Input
                                    id="parent_address"
                                    value={form.data.parent_address}
                                    onChange={(e) => form.setData('parent_address', e.target.value)}
                                    placeholder="Alamat orang tua/wali"
                                />
                                <InputError message={form.errors.parent_address} />
                            </div>
                        </CardContent>
                    </Card>

                    <div className="flex items-center gap-3">
                        <Button type="submit" className="bg-sky-600 text-white hover:bg-sky-700" disabled={form.processing}>
                            {form.processing ? (
                                <LoaderCircle className="mr-2 h-4 w-4 animate-spin" />
                            ) : (
                                <Save className="mr-2 h-4 w-4" />
                            )}
                            {isEdit ? 'Simpan Perubahan Siswa' : 'Simpan Data Siswa'}
                        </Button>
                        <Button asChild type="button" variant="outline">
                            <Link href={route('students.index')}>Batal</Link>
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
