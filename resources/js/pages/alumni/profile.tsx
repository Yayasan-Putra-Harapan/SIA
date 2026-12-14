import { RoleHeroBanner } from '@/components/dashboard/role-ui';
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
import { Head, Link, useForm } from '@inertiajs/react';
import { KeyRound, Lock, Send } from 'lucide-react';
import { FormEventHandler } from 'react';

interface ChangeRequestItem {
    id: number;
    field_name: string;
    requested_value: string;
    reason: string;
    status: string;
    admin_notes: string | null;
    created_at: string;
}

interface AlumniProfileProps {
    alumnus: {
        id: number;
        full_name: string | null;
        nis: string | null;
        nisn: string | null;
        graduation_year: string | null;
        entry_year: string | null;
        last_class_name: string | null;
        education_history: string | null;
        phone: string | null;
        email: string | null;
        current_activity: string | null;
        job_title: string | null;
        institution_name: string | null;
        address: string | null;
        education_unit: EducationUnitSummary | null;
        user: { name: string; username: string; email: string } | null;
        profile_change_requests?: ChangeRequestItem[];
    };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard Alumni', href: '/alumni/dashboard' },
    { title: 'Profil Alumni', href: '/alumni/profil' },
];

const FIELD_LABELS: Record<string, string> = {
    full_name: 'Nama Lengkap',
    nis: 'NIS',
    nisn: 'NISN',
    graduation_year: 'Tahun Lulus',
    last_class_name: 'Kelas Terakhir',
    birth_place: 'Tempat Lahir',
};

export default function AlumniProfile({ alumnus }: AlumniProfileProps) {
    const { data, setData, patch, errors, processing } = useForm({
        phone: alumnus.phone ?? '',
        email: alumnus.email ?? alumnus.user?.email ?? '',
        address: alumnus.address ?? '',
        current_activity: alumnus.current_activity ?? '',
        job_title: alumnus.job_title ?? '',
        institution_name: alumnus.institution_name ?? '',
    });

    const changeForm = useForm({
        field_name: 'full_name',
        requested_value: '',
        reason: '',
    });

    const submitProfile: FormEventHandler = (e) => {
        e.preventDefault();
        patch(route('alumni.profile.update'), { preserveScroll: true });
    };

    const submitChangeRequest: FormEventHandler = (e) => {
        e.preventDefault();
        changeForm.post(route('alumni.profile.request-change'), {
            preserveScroll: true,
            onSuccess: () => changeForm.reset('requested_value', 'reason'),
        });
    };

    const changeRequests = alumnus.profile_change_requests ?? [];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Profil Alumni" />

            <div className="flex flex-1 flex-col gap-5 p-4 sm:gap-6 md:p-6">
                <FlashBanner />

                <RoleHeroBanner
                    badges={
                        <>
                            <Badge className="border-0 bg-white/20 text-white backdrop-blur-xs">Profil Alumni</Badge>
                            {alumnus.graduation_year && (
                                <Badge variant="outline" className="border-white/30 bg-white/10 text-white">
                                    Angkatan {alumnus.graduation_year}
                                </Badge>
                            )}
                        </>
                    }
                    title="Profil & Data Alumni"
                    description="Kelola kontak, email, alamat, dan informasi karier Anda."
                    actions={
                        <Button
                            asChild
                            variant="secondary"
                            className="w-full rounded-xl bg-white/95 text-[#0F2D4A] hover:bg-white sm:w-auto"
                        >
                            <Link href="/settings/password">
                                <KeyRound className="mr-2 h-4 w-4 text-[#08A9E8]" />
                                Ubah Password Akun
                            </Link>
                        </Button>
                    }
                />

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <Card className="lg:col-span-1">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base text-[#12618F] dark:text-sky-200">
                                <Lock className="h-4 w-4 text-[#08A9E8]" />
                                <span>Identitas Administratif</span>
                            </CardTitle>
                            <CardDescription>
                                Data akademik bersifat tetap dan hanya dapat diperbarui oleh petugas melalui pengajuan.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3 text-sm">
                            <div className="flex flex-col gap-0.5 border-b pb-2 sm:flex-row sm:items-center sm:justify-between">
                                <span className="text-xs text-muted-foreground sm:text-sm">Nama Lengkap</span>
                                <span className="font-medium sm:text-right">{alumnus.full_name ?? alumnus.user?.name ?? '-'}</span>
                            </div>
                            <div className="flex flex-col gap-0.5 border-b pb-2 sm:flex-row sm:items-center sm:justify-between">
                                <span className="text-xs text-muted-foreground sm:text-sm">Username</span>
                                <span className="font-mono text-xs font-medium sm:text-right">@{alumnus.user?.username ?? '-'}</span>
                            </div>
                            <div className="flex flex-col gap-0.5 border-b pb-2 sm:flex-row sm:items-center sm:justify-between">
                                <span className="text-xs text-muted-foreground sm:text-sm">NIS</span>
                                <span className="font-medium sm:text-right">{alumnus.nis ?? '-'}</span>
                            </div>
                            <div className="flex flex-col gap-0.5 border-b pb-2 sm:flex-row sm:items-center sm:justify-between">
                                <span className="text-xs text-muted-foreground sm:text-sm">NISN</span>
                                <span className="font-medium sm:text-right">{alumnus.nisn ?? '-'}</span>
                            </div>
                            <div className="flex flex-col gap-0.5 border-b pb-2 sm:flex-row sm:items-center sm:justify-between">
                                <span className="text-xs text-muted-foreground sm:text-sm">Unit Asal</span>
                                <span className="font-medium sm:text-right">{alumnus.education_unit?.name ?? '-'}</span>
                            </div>
                            <div className="flex flex-col gap-0.5 border-b pb-2 sm:flex-row sm:items-center sm:justify-between">
                                <span className="text-xs text-muted-foreground sm:text-sm">Tahun Masuk / Lulus</span>
                                <span className="font-medium sm:text-right">
                                    {alumnus.entry_year ?? '-'} / {alumnus.graduation_year ?? '-'}
                                </span>
                            </div>
                            <div className="flex flex-col gap-0.5 border-b pb-2 sm:flex-row sm:items-center sm:justify-between">
                                <span className="text-xs text-muted-foreground sm:text-sm">Kelas Terakhir</span>
                                <span className="font-medium sm:text-right">{alumnus.last_class_name ?? '-'}</span>
                            </div>
                            <div>
                                <span className="text-muted-foreground">Riwayat Pendidikan:</span>
                                <p className="mt-1 rounded-lg bg-sky-50/50 p-2 text-xs dark:bg-slate-900">
                                    {alumnus.education_history || alumnus.education_unit?.name || '-'}
                                </p>
                            </div>
                        </CardContent>
                    </Card>

                    <div className="space-y-6 lg:col-span-2">
                        <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                            <CardHeader>
                                <CardTitle className="text-base">Pembaruan Kontak &amp; Karier</CardTitle>
                                <CardDescription>
                                    Pastikan email dan nomor WhatsApp aktif untuk notifikasi legalisasi dan tracer study.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form onSubmit={submitProfile} className="grid grid-cols-1 gap-4 md:grid-cols-2">
                                    <div className="space-y-1.5">
                                        <Label htmlFor="email">Email Aktif</Label>
                                        <Input
                                            id="email"
                                            type="email"
                                            value={data.email}
                                            onChange={(e) => setData('email', e.target.value)}
                                            required
                                        />
                                        <InputError message={errors.email} />
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="phone">Nomor Telepon / WhatsApp</Label>
                                        <Input
                                            id="phone"
                                            value={data.phone}
                                            onChange={(e) => setData('phone', e.target.value)}
                                            placeholder="08xxxxxxxxxx"
                                        />
                                        <InputError message={errors.phone} />
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="current_activity">Aktivitas Saat Ini</Label>
                                        <Input
                                            id="current_activity"
                                            value={data.current_activity}
                                            onChange={(e) => setData('current_activity', e.target.value)}
                                            placeholder="Contoh: Bekerja / Kuliah S1 / Wirausaha"
                                        />
                                        <InputError message={errors.current_activity} />
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="job_title">Posisi / Jabatan / Program Studi</Label>
                                        <Input
                                            id="job_title"
                                            value={data.job_title}
                                            onChange={(e) => setData('job_title', e.target.value)}
                                            placeholder="Contoh: Software Engineer / Mahasiswa Teknik"
                                        />
                                        <InputError message={errors.job_title} />
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="institution_name">Instansi / Perusahaan / Kampus</Label>
                                        <Input
                                            id="institution_name"
                                            value={data.institution_name}
                                            onChange={(e) => setData('institution_name', e.target.value)}
                                            placeholder="Nama instansi atau universitas"
                                        />
                                        <InputError message={errors.institution_name} />
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="address">Alamat Domisili</Label>
                                        <Input
                                            id="address"
                                            value={data.address}
                                            onChange={(e) => setData('address', e.target.value)}
                                            placeholder="Alamat lengkap saat ini"
                                        />
                                        <InputError message={errors.address} />
                                    </div>

                                    <div className="md:col-span-2">
                                        <Button
                                            type="submit"
                                            className="bg-sky-600 text-white hover:bg-sky-700"
                                            disabled={processing}
                                        >
                                            Simpan Perubahan Profil
                                        </Button>
                                    </div>
                                </form>
                            </CardContent>
                        </Card>

                        <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                            <CardHeader>
                                <CardTitle className="text-base">Ajukan Koreksi Data Administratif ke Admin</CardTitle>
                                <CardDescription>
                                    Jika ada kekeliruan pada NIS, NISN, nama ijazah, atau tahun lulus, ajukan permohonan verifikasi ke petugas.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <form onSubmit={submitChangeRequest} className="grid grid-cols-1 gap-3 md:grid-cols-3">
                                    <div className="space-y-1.5">
                                        <Label>Kolom Data</Label>
                                        <Select
                                            value={changeForm.data.field_name}
                                            onValueChange={(value) => changeForm.setData('field_name', value)}
                                        >
                                            <SelectTrigger>
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {Object.entries(FIELD_LABELS).map(([key, label]) => (
                                                    <SelectItem key={key} value={key}>
                                                        {label}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label htmlFor="req-value">Nilai Koreksi</Label>
                                        <Input
                                            id="req-value"
                                            value={changeForm.data.requested_value}
                                            onChange={(e) => changeForm.setData('requested_value', e.target.value)}
                                            placeholder="Nilai yang benar"
                                            required
                                        />
                                        <InputError message={changeForm.errors.requested_value} />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label htmlFor="req-reason">Alasan</Label>
                                        <Input
                                            id="req-reason"
                                            value={changeForm.data.reason}
                                            onChange={(e) => changeForm.setData('reason', e.target.value)}
                                            placeholder="Sesuai ijazah asli"
                                            required
                                        />
                                        <InputError message={changeForm.errors.reason} />
                                    </div>
                                    <div className="md:col-span-3">
                                        <Button type="submit" variant="outline" disabled={changeForm.processing}>
                                            <Send className="mr-2 h-4 w-4 text-sky-600" />
                                            Kirim Pengajuan Koreksi
                                        </Button>
                                    </div>
                                </form>

                                {changeRequests.length > 0 && (
                                    <div className="space-y-2 border-t pt-3">
                                        <p className="text-xs font-semibold text-muted-foreground">
                                            Riwayat Pengajuan Koreksi ({changeRequests.length})
                                        </p>
                                        {changeRequests.map((item) => (
                                            <div
                                                key={item.id}
                                                className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-sky-100 p-2.5 text-xs"
                                            >
                                                <div>
                                                    <span className="font-semibold">
                                                        {FIELD_LABELS[item.field_name] ?? item.field_name}:
                                                    </span>{' '}
                                                    {item.requested_value} —{' '}
                                                    <span className="text-muted-foreground">{item.reason}</span>
                                                    {item.admin_notes && (
                                                        <p className="mt-0.5 text-sky-700">Catatan Admin: {item.admin_notes}</p>
                                                    )}
                                                </div>
                                                <Badge variant="outline">{item.status}</Badge>
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
