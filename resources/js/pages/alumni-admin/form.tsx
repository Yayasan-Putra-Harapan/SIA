import InputError from '@/components/input-error';
import { FlashBanner } from '@/components/master-data/flash-banner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type EducationUnitSummary } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, ArrowRightCircle, Save } from 'lucide-react';
import { FormEventHandler } from 'react';

interface GraduatedStudentOption {
    id: number;
    full_name: string;
    nis: string | null;
    nisn: string | null;
    education_unit: { id: number; code: string; name: string } | null;
    classroom: { name: string } | null;
}

interface AlumnusFormProps {
    units: EducationUnitSummary[];
    isFoundationAdmin: boolean;
    alumnus: {
        id: number;
        education_unit_id: number | null;
        full_name: string | null;
        nis: string | null;
        nisn: string | null;
        gender: string | null;
        birth_place: string | null;
        birth_date: string | null;
        address: string | null;
        phone: string | null;
        email: string | null;
        entry_year: string | null;
        graduation_year: string | null;
        last_class_name: string | null;
        education_history: string | null;
        current_activity: string | null;
        job_title: string | null;
        institution_name: string | null;
        alumni_status: string;
    } | null;
    graduatedStudents: GraduatedStudentOption[];
}

export default function AlumniAdminForm({
    units,
    isFoundationAdmin,
    alumnus,
    graduatedStudents,
}: AlumnusFormProps) {
    const isEdit = alumnus !== null;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Data Alumni Yayasan', href: '/kelola-alumni' },
        { title: isEdit ? 'Edit Alumni' : 'Tambah Alumni', href: '#' },
    ];

    const { data, setData, post, put, processing, errors } = useForm({
        education_unit_id: alumnus?.education_unit_id
            ? String(alumnus.education_unit_id)
            : units[0]?.id
              ? String(units[0].id)
              : '',
        full_name: alumnus?.full_name ?? '',
        nis: alumnus?.nis ?? '',
        nisn: alumnus?.nisn ?? '',
        gender: alumnus?.gender ?? '',
        birth_place: alumnus?.birth_place ?? '',
        birth_date: alumnus?.birth_date ?? '',
        address: alumnus?.address ?? '',
        phone: alumnus?.phone ?? '',
        email: alumnus?.email ?? '',
        entry_year: alumnus?.entry_year ?? '',
        graduation_year: alumnus?.graduation_year ?? '',
        last_class_name: alumnus?.last_class_name ?? '',
        education_history: alumnus?.education_history ?? '',
        current_activity: alumnus?.current_activity ?? '',
        job_title: alumnus?.job_title ?? '',
        institution_name: alumnus?.institution_name ?? '',
        alumni_status: alumnus?.alumni_status ?? 'aktif',
    });

    const handleSubmit: FormEventHandler = (e) => {
        e.preventDefault();
        if (isEdit && alumnus) {
            put(route('alumni-admin.update', alumnus.id));
        } else {
            post(route('alumni-admin.store'));
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={isEdit ? 'Edit Data Alumni' : 'Tambah / Konversi Alumni'} />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <FlashBanner />

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold text-slate-900 dark:text-slate-100">
                            {isEdit ? `Edit Alumni — ${alumnus?.full_name}` : 'Tambah atau Konversi Data Alumni'}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Konversi siswa berstatus lulus secara otomatis atau daftarkan alumni lama secara manual.
                        </p>
                    </div>
                    <Button asChild variant="outline">
                        <Link href={route('alumni-admin.index')}>
                            <ArrowLeft className="mr-2 h-4 w-4" />
                            Kembali
                        </Link>
                    </Button>
                </div>

                {!isEdit && graduatedStudents.length > 0 && (
                    <Card className="rounded-xl border-sky-200 bg-sky-50/40 shadow-xs dark:border-sky-900 dark:bg-sky-950/20">
                        <CardHeader className="pb-3">
                            <CardTitle className="text-base">
                                Konversi Cepat dari Siswa Berstatus Lulus ({graduatedStudents.length})
                            </CardTitle>
                            <CardDescription>
                                Siswa lulus berikut belum memiliki data alumni. Klik konversi untuk memindahkan riwayat tanpa duplikasi.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid grid-cols-1 gap-3 md:grid-cols-2 lg:grid-cols-3">
                            {graduatedStudents.map((st) => (
                                <div
                                    key={st.id}
                                    className="flex items-center justify-between gap-2 rounded-lg border border-sky-100 bg-white p-3 text-sm dark:border-sky-900 dark:bg-slate-900"
                                >
                                    <div>
                                        <p className="font-semibold">{st.full_name}</p>
                                        <p className="text-xs text-muted-foreground">
                                            NIS: {st.nis ?? '-'} • {st.education_unit?.code}{' '}
                                            {st.classroom?.name ? `(${st.classroom.name})` : ''}
                                        </p>
                                    </div>
                                    <Button
                                        type="button"
                                        size="sm"
                                        className="bg-sky-600 text-white hover:bg-sky-700"
                                        onClick={() => router.post(route('alumni-admin.convert-student', st.id))}
                                    >
                                        <ArrowRightCircle className="mr-1 h-3.5 w-3.5" />
                                        Konversi
                                    </Button>
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                )}

                <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                    <CardHeader>
                        <div className="flex items-center justify-between">
                            <CardTitle className="text-base">Formulir Data Alumni</CardTitle>
                            <Badge variant="outline">{isEdit ? 'Mode Edit' : 'Input Manual'}</Badge>
                        </div>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={handleSubmit} className="grid grid-cols-1 gap-4 md:grid-cols-2">
                            {isFoundationAdmin && (
                                <div className="space-y-1.5">
                                    <Label>Unit Pendidikan Asal</Label>
                                    <Select
                                        value={data.education_unit_id}
                                        onValueChange={(value) => setData('education_unit_id', value)}
                                    >
                                        <SelectTrigger>
                                            <SelectValue placeholder="Pilih Unit" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {units.map((u) => (
                                                <SelectItem key={u.id} value={String(u.id)}>
                                                    {u.code} - {u.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.education_unit_id} />
                                </div>
                            )}

                            <div className="space-y-1.5">
                                <Label htmlFor="full_name">Nama Lengkap</Label>
                                <Input
                                    id="full_name"
                                    value={data.full_name}
                                    onChange={(e) => setData('full_name', e.target.value)}
                                    required
                                />
                                <InputError message={errors.full_name} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="nis">NIS (Opsional)</Label>
                                <Input
                                    id="nis"
                                    value={data.nis}
                                    onChange={(e) => setData('nis', e.target.value)}
                                />
                                <InputError message={errors.nis} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="nisn">NISN (Opsional)</Label>
                                <Input
                                    id="nisn"
                                    value={data.nisn}
                                    onChange={(e) => setData('nisn', e.target.value)}
                                />
                                <InputError message={errors.nisn} />
                            </div>

                            <div className="space-y-1.5">
                                <Label>Jenis Kelamin</Label>
                                <Select
                                    value={data.gender || 'none'}
                                    onValueChange={(value) => setData('gender', value === 'none' ? '' : value)}
                                >
                                    <SelectTrigger>
                                        <SelectValue placeholder="Pilih" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="none">Tidak Disebutkan</SelectItem>
                                        <SelectItem value="L">Laki-laki</SelectItem>
                                        <SelectItem value="P">Perempuan</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="graduation_year">Tahun Lulus (4 Digit)</Label>
                                <Input
                                    id="graduation_year"
                                    placeholder="2025"
                                    value={data.graduation_year}
                                    onChange={(e) => setData('graduation_year', e.target.value)}
                                    required
                                />
                                <InputError message={errors.graduation_year} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="entry_year">Tahun Masuk (Opsional)</Label>
                                <Input
                                    id="entry_year"
                                    placeholder="2022"
                                    value={data.entry_year}
                                    onChange={(e) => setData('entry_year', e.target.value)}
                                />
                                <InputError message={errors.entry_year} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="last_class_name">Kelas Terakhir (Opsional)</Label>
                                <Input
                                    id="last_class_name"
                                    placeholder="XII IPA 1"
                                    value={data.last_class_name}
                                    onChange={(e) => setData('last_class_name', e.target.value)}
                                />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="birth_place">Tempat Lahir</Label>
                                <Input
                                    id="birth_place"
                                    value={data.birth_place}
                                    onChange={(e) => setData('birth_place', e.target.value)}
                                />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="birth_date">Tanggal Lahir</Label>
                                <Input
                                    id="birth_date"
                                    type="date"
                                    value={data.birth_date}
                                    onChange={(e) => setData('birth_date', e.target.value)}
                                />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="phone">Nomor Telepon</Label>
                                <Input
                                    id="phone"
                                    value={data.phone}
                                    onChange={(e) => setData('phone', e.target.value)}
                                />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="email">Email (Opsional)</Label>
                                <Input
                                    id="email"
                                    type="email"
                                    value={data.email}
                                    onChange={(e) => setData('email', e.target.value)}
                                />
                                <InputError message={errors.email} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="current_activity">Aktivitas Saat Ini</Label>
                                <Input
                                    id="current_activity"
                                    value={data.current_activity}
                                    onChange={(e) => setData('current_activity', e.target.value)}
                                />
                            </div>

                            <div className="space-y-1.5">
                                <Label>Status Alumni</Label>
                                <Select
                                    value={data.alumni_status}
                                    onValueChange={(value) => setData('alumni_status', value)}
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="aktif">Terdata Aktif</SelectItem>
                                        <SelectItem value="kuliah">Melanjutkan Kuliah</SelectItem>
                                        <SelectItem value="bekerja">Bekerja</SelectItem>
                                        <SelectItem value="wirausaha">Wirausaha</SelectItem>
                                        <SelectItem value="mencari_kerja">Mencari Kerja</SelectItem>
                                        <SelectItem value="lainnya">Lainnya</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="space-y-1.5 md:col-span-2">
                                <Label htmlFor="address">Alamat</Label>
                                <Input
                                    id="address"
                                    value={data.address}
                                    onChange={(e) => setData('address', e.target.value)}
                                />
                            </div>

                            <div className="space-y-1.5 md:col-span-2">
                                <Label htmlFor="education_history">Catatan Riwayat Pendidikan</Label>
                                <Input
                                    id="education_history"
                                    value={data.education_history}
                                    onChange={(e) => setData('education_history', e.target.value)}
                                    placeholder="Riwayat unit atau kelas selama menempuh pendidikan di Yayasan Putra Harapan"
                                />
                            </div>

                            <div className="md:col-span-2">
                                <Button type="submit" disabled={processing} className="bg-sky-600 text-white hover:bg-sky-700">
                                    <Save className="mr-2 h-4 w-4" />
                                    {isEdit ? 'Simpan Perubahan' : 'Simpan Data Alumni'}
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
