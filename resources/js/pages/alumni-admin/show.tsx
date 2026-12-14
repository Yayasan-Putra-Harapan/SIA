import { LegalizationStatusBadge } from '@/components/alumni/legalization-status-badge';
import InputError from '@/components/input-error';
import { FlashBanner } from '@/components/master-data/flash-banner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, KeyRound, Pencil, Power, ShieldCheck, UserPlus } from 'lucide-react';
import { FormEventHandler } from 'react';

interface AlumniAdminShowProps {
    alumnus: {
        id: number;
        user_id: number | null;
        student_id: number | null;
        full_name: string | null;
        nis: string | null;
        nisn: string | null;
        gender: string | null;
        birth_place: string | null;
        birth_date: string | null;
        phone: string | null;
        email: string | null;
        address: string | null;
        entry_year: string | null;
        graduation_year: string | null;
        last_class_name: string | null;
        education_history: string | null;
        current_activity: string | null;
        job_title: string | null;
        institution_name: string | null;
        alumni_status: string;
        education_unit: { id: number; code: string; name: string } | null;
        user: { id: number; username: string; email: string; is_active: boolean } | null;
        student: {
            id: number;
            nis: string | null;
            full_name: string;
            classroom: { name: string; academic_year: string } | null;
        } | null;
        legalization_requests: Array<{
            id: number;
            request_number: string;
            status: string;
            submitted_at: string;
            document_type: { name: string } | null;
        }>;
    };
    canManage: boolean;
    canManageAccount: boolean;
    availableUsers: Array<{ id: number; name: string; username: string; email: string }>;
    accountSetupInfo?: {
        username: string;
        email: string;
        temporary_password: string | null;
        reset_url: string;
    } | null;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Data Alumni Yayasan', href: '/kelola-alumni' },
    { title: 'Detail Alumni', href: '#' },
];

export default function AlumniAdminShow({
    alumnus,
    canManage,
    canManageAccount,
    availableUsers,
    accountSetupInfo,
}: AlumniAdminShowProps) {
    const accountForm = useForm({
        mode: 'create' as 'create' | 'link',
        username: alumnus.nis ? `alumni.${alumnus.nis}` : '',
        email: alumnus.email ?? '',
        password: '',
        password_confirmation: '',
        user_id: availableUsers[0]?.id ? String(availableUsers[0].id) : '',
    });

    const submitAccount: FormEventHandler = (e) => {
        e.preventDefault();
        accountForm.post(route('alumni-admin.account.store', alumnus.id), {
            preserveScroll: true,
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Detail Alumni — ${alumnus.full_name}`} />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <FlashBanner />

                {accountSetupInfo && (
                    <Card className="rounded-xl border-emerald-300 bg-emerald-50/70 shadow-xs dark:border-emerald-800 dark:bg-emerald-950/30">
                        <CardHeader className="pb-2">
                            <CardTitle className="text-base text-emerald-900 dark:text-emerald-200">
                                Informasi Akses Akun Login Alumni
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-1 text-xs text-emerald-900 dark:text-emerald-200">
                            <p>
                                Username: <strong>@{accountSetupInfo.username}</strong> • Email:{' '}
                                <strong>{accountSetupInfo.email}</strong>
                            </p>
                            {accountSetupInfo.temporary_password && (
                                <p>
                                    Kata Sandi Sementara (Acak Aman):{' '}
                                    <code className="rounded bg-white px-1.5 py-0.5 font-mono text-emerald-800">
                                        {accountSetupInfo.temporary_password}
                                    </code>
                                </p>
                            )}
                            <p className="break-all">
                                Tautan Atur Ulang Kata Sandi: <strong>{accountSetupInfo.reset_url}</strong>
                            </p>
                        </CardContent>
                    </Card>
                )}

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold text-slate-900 dark:text-slate-100">
                            {alumnus.full_name || '-'}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {alumnus.education_unit?.name ?? '-'} • Angkatan Lulus {alumnus.graduation_year ?? '-'}
                        </p>
                    </div>
                    <div className="flex gap-2">
                        {canManage && (
                            <Button asChild variant="outline">
                                <Link href={route('alumni-admin.edit', alumnus.id)}>
                                    <Pencil className="mr-2 h-4 w-4 text-sky-600" />
                                    Edit Data
                                </Link>
                            </Button>
                        )}
                        <Button asChild variant="outline">
                            <Link href={route('alumni-admin.index')}>
                                <ArrowLeft className="mr-2 h-4 w-4" />
                                Kembali
                            </Link>
                        </Button>
                    </div>
                </div>

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <Card className="rounded-xl border-sky-100 shadow-xs lg:col-span-2 dark:border-sky-900/50">
                        <CardHeader>
                            <CardTitle className="text-base">Biodata &amp; Riwayat Pendidikan</CardTitle>
                        </CardHeader>
                        <CardContent className="grid grid-cols-1 gap-3 text-sm md:grid-cols-2">
                            <div>
                                <span className="text-muted-foreground">NIS / NISN</span>
                                <p className="font-medium">
                                    {alumnus.nis ?? '-'} / {alumnus.nisn ?? '-'}
                                </p>
                            </div>
                            <div>
                                <span className="text-muted-foreground">Tempat, Tanggal Lahir</span>
                                <p className="font-medium">
                                    {alumnus.birth_place ?? '-'}, {alumnus.birth_date ?? '-'}
                                </p>
                            </div>
                            <div>
                                <span className="text-muted-foreground">Tahun Masuk / Lulus</span>
                                <p className="font-medium">
                                    {alumnus.entry_year ?? '-'} / {alumnus.graduation_year ?? '-'}
                                </p>
                            </div>
                            <div>
                                <span className="text-muted-foreground">Kelas Terakhir</span>
                                <p className="font-medium">{alumnus.last_class_name ?? '-'}</p>
                            </div>
                            <div>
                                <span className="text-muted-foreground">Telepon / Email</span>
                                <p className="font-medium">
                                    {alumnus.phone ?? '-'} • {alumnus.email ?? '-'}
                                </p>
                            </div>
                            <div>
                                <span className="text-muted-foreground">Aktivitas / Pekerjaan</span>
                                <p className="font-medium">
                                    {alumnus.current_activity ?? '-'}
                                    {alumnus.institution_name ? ` (${alumnus.institution_name})` : ''}
                                </p>
                            </div>
                            <div className="md:col-span-2">
                                <span className="text-muted-foreground">Alamat</span>
                                <p className="font-medium">{alumnus.address ?? '-'}</p>
                            </div>
                            <div className="md:col-span-2">
                                <span className="text-muted-foreground">Keterkaitan Riwayat Siswa</span>
                                <p className="font-medium">
                                    {alumnus.student ? (
                                        <Link
                                            href={route('students.show', alumnus.student.id)}
                                            className="text-sky-600 underline"
                                        >
                                            Terhubung ke Data Siswa #{alumnus.student.id} ({alumnus.student.full_name})
                                        </Link>
                                    ) : (
                                        'Alumni Terdaftar Manual (Non-Konversi)'
                                    )}
                                </p>
                            </div>
                        </CardContent>
                    </Card>

                    <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <ShieldCheck className="h-5 w-5 text-sky-600" />
                                <span>Akun Login Alumni</span>
                            </CardTitle>
                            <CardDescription>Satu data alumni terhubung dengan tepat satu akun ber-role Alumni.</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4 text-sm">
                            {alumnus.user ? (
                                <div className="space-y-3">
                                    <div className="flex items-center justify-between">
                                        <span className="text-muted-foreground">Username</span>
                                        <span className="font-semibold">@{alumnus.user.username}</span>
                                    </div>
                                    <div className="flex items-center justify-between">
                                        <span className="text-muted-foreground">Email Akun</span>
                                        <span className="font-medium">{alumnus.user.email}</span>
                                    </div>
                                    <div className="flex items-center justify-between">
                                        <span className="text-muted-foreground">Status Akun</span>
                                        <Badge
                                            variant="outline"
                                            className={
                                                alumnus.user.is_active
                                                    ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                                                    : 'border-rose-200 bg-rose-50 text-rose-700'
                                            }
                                        >
                                            {alumnus.user.is_active ? 'Aktif' : 'Nonaktif'}
                                        </Badge>
                                    </div>

                                    {canManageAccount && (
                                        <div className="flex flex-col gap-2 pt-2">
                                            <Button
                                                type="button"
                                                variant="outline"
                                                onClick={() =>
                                                    router.patch(route('alumni-admin.account.toggle', alumnus.id))
                                                }
                                            >
                                                <Power className="mr-2 h-4 w-4 text-amber-600" />
                                                {alumnus.user.is_active ? 'Nonaktifkan Akun' : 'Aktifkan Akun'}
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                onClick={() =>
                                                    router.post(
                                                        route('alumni-admin.account.reset-password', alumnus.id)
                                                    )
                                                }
                                            >
                                                <KeyRound className="mr-2 h-4 w-4 text-sky-600" />
                                                Buat Tautan Reset Password
                                            </Button>
                                        </div>
                                    )}
                                </div>
                            ) : canManageAccount ? (
                                <form onSubmit={submitAccount} className="space-y-3">
                                    <div className="space-y-1">
                                        <Label>Mode</Label>
                                        <Select
                                            value={accountForm.data.mode}
                                            onValueChange={(value) =>
                                                accountForm.setData('mode', value as 'create' | 'link')
                                            }
                                        >
                                            <SelectTrigger>
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="create">Buat Akun Login Baru</SelectItem>
                                                {availableUsers.length > 0 && (
                                                    <SelectItem value="link">Tautkan Akun Alumni Tersedia</SelectItem>
                                                )}
                                            </SelectContent>
                                        </Select>
                                    </div>

                                    {accountForm.data.mode === 'create' ? (
                                        <>
                                            <div className="space-y-1">
                                                <Label htmlFor="acc-username">Username</Label>
                                                <Input
                                                    id="acc-username"
                                                    value={accountForm.data.username}
                                                    onChange={(e) => accountForm.setData('username', e.target.value)}
                                                    required
                                                />
                                                <InputError message={accountForm.errors.username} />
                                            </div>
                                            <div className="space-y-1">
                                                <Label htmlFor="acc-email">Email</Label>
                                                <Input
                                                    id="acc-email"
                                                    type="email"
                                                    value={accountForm.data.email}
                                                    onChange={(e) => accountForm.setData('email', e.target.value)}
                                                    required
                                                />
                                                <InputError message={accountForm.errors.email} />
                                            </div>
                                            <p className="text-xs text-muted-foreground">
                                                Kosongkan sandi untuk menghasilkan kata sandi acak aman 16 karakter secara
                                                otomatis.
                                            </p>
                                        </>
                                    ) : (
                                        <div className="space-y-1">
                                            <Label>Pilih Akun Alumni</Label>
                                            <Select
                                                value={accountForm.data.user_id}
                                                onValueChange={(value) => accountForm.setData('user_id', value)}
                                            >
                                                <SelectTrigger>
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    {availableUsers.map((u) => (
                                                        <SelectItem key={u.id} value={String(u.id)}>
                                                            @{u.username} ({u.email})
                                                        </SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                            <InputError message={accountForm.errors.user_id} />
                                        </div>
                                    )}

                                    <Button
                                        type="submit"
                                        disabled={accountForm.processing}
                                        className="w-full bg-sky-600 text-white hover:bg-sky-700"
                                    >
                                        <UserPlus className="mr-2 h-4 w-4" />
                                        Simpan Akun Alumni
                                    </Button>
                                </form>
                            ) : (
                                <p className="text-xs text-muted-foreground">Belum memiliki akun login.</p>
                            )}
                        </CardContent>
                    </Card>
                </div>

                <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                    <CardHeader>
                        <CardTitle className="text-base">
                            Riwayat Permohonan Legalisasi ({alumnus.legalization_requests.length})
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        {alumnus.legalization_requests.length === 0 ? (
                            <p className="text-sm text-muted-foreground">Belum pernah mengajukan permohonan legalisasi.</p>
                        ) : (
                            <div className="space-y-2">
                                {alumnus.legalization_requests.map((req) => (
                                    <div
                                        key={req.id}
                                        className="flex items-center justify-between rounded-lg border border-sky-100 p-3 text-sm"
                                    >
                                        <div>
                                            <p className="font-medium">
                                                {req.request_number} — {req.document_type?.name}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                Diajukan: {new Date(req.submitted_at).toLocaleDateString('id-ID')}
                                            </p>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <LegalizationStatusBadge status={req.status} />
                                            <Button asChild size="sm" variant="ghost">
                                                <Link href={route('alumni-admin.legalization.show', req.id)}>Detail</Link>
                                            </Button>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
