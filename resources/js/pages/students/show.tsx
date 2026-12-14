import InputError from '@/components/input-error';
import { FlashBanner } from '@/components/master-data/flash-banner';
import { StatusBadge } from '@/components/master-data/status-badge';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useInitials } from '@/hooks/use-initials';
import AppLayout from '@/layouts/app-layout';
import { studentStatusBadge } from '@/pages/students/index';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, KeyRound, LoaderCircle, Pencil, Power, ShieldCheck, UserPlus } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface StudentDetailProps {
    student: {
        id: number;
        user_id: number | null;
        full_name: string;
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
        education_unit: { id: number; code: string; name: string };
        classroom: { id: number; name: string; grade_level: string | null; academic_year: string } | null;
        entry_academic_year: { id: number; name: string } | null;
        user: { id: number; name: string; username: string; email: string; is_active: boolean } | null;
        guardian: {
            father_name: string | null;
            mother_name: string | null;
            guardian_name: string | null;
            phone: string | null;
            address: string | null;
        } | null;
        status_histories: Array<{
            id: number;
            previous_status: string | null;
            new_status: string;
            reason: string | null;
            effective_date: string | null;
            created_at: string;
            changed_by_user: { id: number; name: string } | null;
        }>;
    };
    statuses: Array<{ value: string; label: string }>;
    canManage: boolean;
    availableUsers: Array<{ id: number; name: string; username: string; email: string }>;
    accountSetupInfo?: {
        username: string;
        email: string;
        temporary_password: string | null;
        reset_url: string;
    } | null;
}

export default function StudentShow({
    student,
    statuses,
    canManage,
    availableUsers,
    accountSetupInfo,
}: StudentDetailProps) {
    const getInitials = useInitials();
    const [activeSection, setActiveSection] = useState<'profil' | 'status' | 'akun' | 'akademik'>('profil');
    const [statusModalOpen, setStatusModalOpen] = useState(false);
    const [accountModalOpen, setAccountModalOpen] = useState(false);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Data Siswa', href: '/data-siswa' },
        { title: student.full_name, href: '#' },
    ];

    const statusForm = useForm({
        status: student.status,
        effective_date: new Date().toISOString().slice(0, 10),
        reason: '',
    });

    const accountForm = useForm({
        mode: 'create' as 'create' | 'link',
        user_id: availableUsers[0] ? String(availableUsers[0].id) : '',
        username: '',
        email: student.email ?? '',
        password: '',
        password_confirmation: '',
    });

    const submitStatus: FormEventHandler = (e) => {
        e.preventDefault();
        statusForm.patch(route('students.status.update', student.id), {
            preserveScroll: true,
            onSuccess: () => setStatusModalOpen(false),
        });
    };

    const submitAccount: FormEventHandler = (e) => {
        e.preventDefault();
        accountForm.transform((d) =>
            d.mode === 'link'
                ? { mode: 'link', user_id: Number(d.user_id) }
                : {
                      mode: 'create',
                      username: d.username,
                      email: d.email,
                      password: d.password || null,
                      password_confirmation: d.password_confirmation || null,
                  }
        );

        accountForm.post(route('students.account.store', student.id), {
            preserveScroll: true,
            onSuccess: () => {
                setAccountModalOpen(false);
                setActiveSection('akun');
            },
        });
    };

    const sectionButtons: Array<{ key: typeof activeSection; label: string }> = [
        { key: 'profil', label: 'Identitas & Orang Tua' },
        { key: 'status', label: 'Status & Riwayat' },
        { key: 'akun', label: 'Akun Login Siswa' },
        { key: 'akademik', label: 'Nilai & Absensi' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Detail Siswa - ${student.full_name}`} />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <FlashBanner />

                {accountSetupInfo && (
                    <Card className="rounded-xl border-sky-200 bg-sky-50/80 shadow-xs dark:border-sky-800 dark:bg-sky-950/40">
                        <CardHeader className="pb-2">
                            <CardTitle className="flex items-center gap-2 text-base text-sky-900 dark:text-sky-100">
                                <ShieldCheck className="h-4 w-4 text-sky-600" />
                                Informasi Pengaturan Akun Aman (@{accountSetupInfo.username})
                            </CardTitle>
                            <CardDescription>
                                Simpan atau berikan tautan reset password satu kali ini kepada siswa. Password tidak
                                menggunakan NIS maupun tanggal lahir.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-1.5 text-xs">
                            <p>
                                <strong>Email:</strong> {accountSetupInfo.email}
                            </p>
                            {accountSetupInfo.temporary_password && (
                                <p>
                                    <strong>Password Sementara Acak:</strong>{' '}
                                    <code className="rounded bg-white px-2 py-0.5 font-mono text-slate-900">
                                        {accountSetupInfo.temporary_password}
                                    </code>
                                </p>
                            )}
                            <p className="break-all">
                                <strong>Tautan Reset Password:</strong>{' '}
                                <a
                                    href={accountSetupInfo.reset_url}
                                    className="font-mono text-sky-700 underline dark:text-sky-300"
                                >
                                    {accountSetupInfo.reset_url}
                                </a>
                            </p>
                        </CardContent>
                    </Card>
                )}

                {/* Header Profil Siswa */}
                <div className="flex flex-col justify-between gap-4 rounded-2xl border border-sky-100 bg-gradient-to-r from-sky-50 via-white to-sky-50/70 p-6 shadow-xs md:flex-row md:items-center dark:border-sky-900/50 dark:from-slate-900 dark:via-slate-900">
                    <div className="flex items-center gap-4">
                        <Avatar className="h-16 w-16 rounded-2xl border border-sky-200 shadow-xs">
                            <AvatarFallback className="rounded-2xl bg-sky-100 text-lg font-bold text-sky-800 dark:bg-sky-950 dark:text-sky-200">
                                {getInitials(student.full_name)}
                            </AvatarFallback>
                        </Avatar>
                        <div className="space-y-1">
                            <div className="flex flex-wrap items-center gap-2">
                                <Badge variant="outline">{student.education_unit.code}</Badge>
                                {studentStatusBadge(student.status, statuses)}
                            </div>
                            <h1 className="text-2xl font-bold text-slate-900 dark:text-slate-100">
                                {student.full_name}
                            </h1>
                            <p className="text-sm text-muted-foreground">
                                NIS: {student.nis || '-'} • NISN: {student.nisn || '-'} • Kelas:{' '}
                                {student.classroom?.name ?? 'Belum ditempatkan'}
                            </p>
                        </div>
                    </div>

                    <div className="flex flex-wrap gap-2">
                        {canManage && (
                            <>
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="border-sky-200 bg-white hover:bg-sky-50 dark:border-sky-800 dark:bg-slate-900"
                                    onClick={() => setStatusModalOpen(true)}
                                >
                                    Ubah Status
                                </Button>
                                <Button asChild className="bg-sky-600 text-white hover:bg-sky-700">
                                    <Link href={route('students.edit', student.id)}>
                                        <Pencil className="mr-2 h-4 w-4" />
                                        Edit Siswa
                                    </Link>
                                </Button>
                            </>
                        )}
                        <Button asChild variant="outline">
                            <Link href={route('students.index')}>
                                <ArrowLeft className="mr-2 h-4 w-4" />
                                Kembali
                            </Link>
                        </Button>
                    </div>
                </div>

                {/* Navigasi Tab */}
                <div className="flex flex-wrap gap-2">
                    {sectionButtons.map((btn) => (
                        <Button
                            key={btn.key}
                            type="button"
                            size="sm"
                            variant={activeSection === btn.key ? 'default' : 'outline'}
                            className={
                                activeSection === btn.key
                                    ? 'bg-sky-600 text-white hover:bg-sky-700'
                                    : 'border-sky-200 hover:bg-sky-50 dark:border-sky-800'
                            }
                            onClick={() => setActiveSection(btn.key)}
                        >
                            {btn.label}
                        </Button>
                    ))}
                </div>

                {activeSection === 'profil' && (
                    <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                        <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                            <CardHeader>
                                <CardTitle className="text-lg">Identitas &amp; Pendidikan</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-2.5 text-sm">
                                <div className="flex justify-between border-b border-border/60 pb-2">
                                    <span className="text-muted-foreground">Unit Pendidikan</span>
                                    <span className="font-medium">{student.education_unit.name}</span>
                                </div>
                                <div className="flex justify-between border-b border-border/60 pb-2">
                                    <span className="text-muted-foreground">Tahun Ajaran Masuk</span>
                                    <span className="font-medium">{student.entry_academic_year?.name ?? '-'}</span>
                                </div>
                                <div className="flex justify-between border-b border-border/60 pb-2">
                                    <span className="text-muted-foreground">Kelas Saat Ini</span>
                                    <span className="font-medium">
                                        {student.classroom
                                            ? `${student.classroom.name} (${student.classroom.academic_year})`
                                            : 'Belum ditempatkan'}
                                    </span>
                                </div>
                                <div className="flex justify-between border-b border-border/60 pb-2">
                                    <span className="text-muted-foreground">Jenis Kelamin</span>
                                    <span className="font-medium">
                                        {student.gender === 'L'
                                            ? 'Laki-laki'
                                            : student.gender === 'P'
                                              ? 'Perempuan'
                                              : '-'}
                                    </span>
                                </div>
                                <div className="flex justify-between border-b border-border/60 pb-2">
                                    <span className="text-muted-foreground">Tempat, Tanggal Lahir</span>
                                    <span className="font-medium">
                                        {student.birth_place || '-'}
                                        {student.birth_date ? `, ${student.birth_date}` : ''}
                                    </span>
                                </div>
                                <div className="flex justify-between border-b border-border/60 pb-2">
                                    <span className="text-muted-foreground">Agama</span>
                                    <span className="font-medium">{student.religion || '-'}</span>
                                </div>
                                <div className="flex justify-between border-b border-border/60 pb-2">
                                    <span className="text-muted-foreground">Telepon / Email</span>
                                    <span className="text-right font-medium">
                                        {student.phone || '-'} / {student.email || '-'}
                                    </span>
                                </div>
                                <div className="flex justify-between border-b border-border/60 pb-2">
                                    <span className="text-muted-foreground">Tanggal Masuk / Keluar</span>
                                    <span className="font-medium">
                                        {student.enrolled_at || '-'} / {student.left_at || '-'}
                                    </span>
                                </div>
                                <div className="flex justify-between gap-4">
                                    <span className="text-muted-foreground">Alamat</span>
                                    <span className="text-right font-medium">{student.address || '-'}</span>
                                </div>
                            </CardContent>
                        </Card>

                        <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                            <CardHeader>
                                <CardTitle className="text-lg">Informasi Orang Tua / Wali</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-2.5 text-sm">
                                <div className="flex justify-between border-b border-border/60 pb-2">
                                    <span className="text-muted-foreground">Nama Ayah</span>
                                    <span className="font-medium">{student.guardian?.father_name || '-'}</span>
                                </div>
                                <div className="flex justify-between border-b border-border/60 pb-2">
                                    <span className="text-muted-foreground">Nama Ibu</span>
                                    <span className="font-medium">{student.guardian?.mother_name || '-'}</span>
                                </div>
                                <div className="flex justify-between border-b border-border/60 pb-2">
                                    <span className="text-muted-foreground">Nama Wali</span>
                                    <span className="font-medium">{student.guardian?.guardian_name || '-'}</span>
                                </div>
                                <div className="flex justify-between border-b border-border/60 pb-2">
                                    <span className="text-muted-foreground">Nomor Telepon Orang Tua/Wali</span>
                                    <span className="font-medium">{student.guardian?.phone || '-'}</span>
                                </div>
                                <div className="flex justify-between gap-4">
                                    <span className="text-muted-foreground">Alamat Orang Tua/Wali</span>
                                    <span className="text-right font-medium">{student.guardian?.address || '-'}</span>
                                </div>
                            </CardContent>
                        </Card>
                    </div>
                )}

                {activeSection === 'status' && (
                    <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                        <CardHeader className="flex flex-row items-center justify-between">
                            <div>
                                <CardTitle className="text-lg">Riwayat Status Akademik Siswa</CardTitle>
                                <CardDescription>
                                    Catatan setiap perubahan status siswa (Aktif, Tidak Aktif, Lulus, Pindah, Keluar).
                                </CardDescription>
                            </div>
                            {canManage && (
                                <Button
                                    type="button"
                                    size="sm"
                                    className="bg-sky-600 text-white hover:bg-sky-700"
                                    onClick={() => setStatusModalOpen(true)}
                                >
                                    Ubah Status Siswa
                                </Button>
                            )}
                        </CardHeader>
                        <CardContent>
                            {student.status_histories.length === 0 ? (
                                <p className="text-sm text-muted-foreground">Belum ada riwayat perubahan status.</p>
                            ) : (
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Tanggal Efektif</TableHead>
                                            <TableHead>Status Sebelumnya</TableHead>
                                            <TableHead>Status Baru</TableHead>
                                            <TableHead>Keterangan</TableHead>
                                            <TableHead>Diubah Oleh</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {student.status_histories.map((item) => (
                                            <TableRow key={item.id}>
                                                <TableCell>{item.effective_date || '-'}</TableCell>
                                                <TableCell>
                                                    {item.previous_status
                                                        ? studentStatusBadge(item.previous_status, statuses)
                                                        : '-'}
                                                </TableCell>
                                                <TableCell>{studentStatusBadge(item.new_status, statuses)}</TableCell>
                                                <TableCell>{item.reason || '-'}</TableCell>
                                                <TableCell>{item.changed_by_user?.name ?? '-'}</TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            )}
                        </CardContent>
                    </Card>
                )}

                {activeSection === 'akun' && (
                    <Card className="max-w-2xl rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                        <CardHeader>
                            <CardTitle className="text-lg">Akun Login Siswa</CardTitle>
                            <CardDescription>
                                Satu data siswa terhubung dengan maksimal satu akun berhak akses Siswa.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {student.user ? (
                                <>
                                    <div className="space-y-2.5 rounded-xl border border-sky-100 bg-sky-50/50 p-4 text-sm dark:border-sky-900/50 dark:bg-slate-900/60">
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground">Username</span>
                                            <span className="font-mono font-semibold">@{student.user.username}</span>
                                        </div>
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground">Email Akun</span>
                                            <span className="font-medium">{student.user.email}</span>
                                        </div>
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground">Status Akun</span>
                                            <StatusBadge active={student.user.is_active} />
                                        </div>
                                    </div>

                                    {canManage && (
                                        <div className="flex flex-wrap gap-2">
                                            <Button
                                                type="button"
                                                variant="outline"
                                                onClick={() =>
                                                    router.patch(route('students.account.toggle-active', student.id))
                                                }
                                            >
                                                <Power className="mr-2 h-4 w-4 text-sky-600" />
                                                {student.user.is_active ? 'Nonaktifkan Akun' : 'Aktifkan Akun'}
                                            </Button>
                                            <Button
                                                type="button"
                                                className="bg-sky-600 text-white hover:bg-sky-700"
                                                onClick={() =>
                                                    router.post(route('students.account.reset-password', student.id))
                                                }
                                            >
                                                <KeyRound className="mr-2 h-4 w-4" />
                                                Buat Tautan Reset Password Aman
                                            </Button>
                                        </div>
                                    )}
                                </>
                            ) : (
                                <div className="space-y-4">
                                    <div className="rounded-xl border border-dashed border-sky-200 bg-sky-50/40 p-6 text-sm text-muted-foreground dark:border-sky-900">
                                        Siswa ini belum memiliki akun login. Data siswa tetap tersimpan dan akun dapat
                                        dibuat atau ditautkan kapan saja.
                                    </div>

                                    {canManage && (
                                        <Button
                                            type="button"
                                            className="bg-sky-600 text-white hover:bg-sky-700"
                                            onClick={() => setAccountModalOpen(true)}
                                        >
                                            <UserPlus className="mr-2 h-4 w-4" />
                                            Buat / Hubungkan Akun Siswa
                                        </Button>
                                    )}
                                </div>
                            )}
                        </CardContent>
                    </Card>
                )}

                {activeSection === 'akademik' && (
                    <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                        <CardHeader>
                            <CardTitle className="text-lg">Informasi Nilai &amp; Absensi Siswa</CardTitle>
                            <CardDescription>
                                Bagian ini disiapkan untuk modul nilai akademik dan riwayat absensi pada tahap
                                pengembangan berikutnya.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <div className="rounded-xl border border-dashed border-sky-200 bg-sky-50/40 p-8 text-center text-sm text-muted-foreground dark:border-sky-900">
                                Modul nilai akademik dan absensi belum diimplementasikan pada Tahap 6. Tidak ada data
                                nilai maupun kehadiran tiruan yang ditampilkan.
                            </div>
                        </CardContent>
                    </Card>
                )}
            </div>

            {/* Modal Ubah Status Siswa */}
            <Dialog open={statusModalOpen} onOpenChange={setStatusModalOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Perbarui Status Siswa</DialogTitle>
                        <DialogDescription>
                            Perubahan status akan dicatat ke dalam riwayat status akademik siswa.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitStatus} className="space-y-4">
                        <div className="space-y-2">
                            <Label htmlFor="status_select">Status Baru</Label>
                            <Select value={statusForm.data.status} onValueChange={(v) => statusForm.setData('status', v)}>
                                <SelectTrigger id="status_select">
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
                            <InputError message={statusForm.errors.status} />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="effective_date">Tanggal Efektif</Label>
                            <Input
                                id="effective_date"
                                type="date"
                                value={statusForm.data.effective_date}
                                onChange={(e) => statusForm.setData('effective_date', e.target.value)}
                            />
                            <InputError message={statusForm.errors.effective_date} />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="reason">Alasan / Catatan</Label>
                            <Input
                                id="reason"
                                value={statusForm.data.reason}
                                onChange={(e) => statusForm.setData('reason', e.target.value)}
                                placeholder="Contoh: Lulus tahun ajaran 2026/2027"
                            />
                            <InputError message={statusForm.errors.reason} />
                        </div>

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setStatusModalOpen(false)}>
                                Batal
                            </Button>
                            <Button type="submit" className="bg-sky-600 text-white hover:bg-sky-700" disabled={statusForm.processing}>
                                {statusForm.processing && <LoaderCircle className="mr-2 h-4 w-4 animate-spin" />}
                                Simpan Status
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Modal Buat / Hubungkan Akun Siswa */}
            <Dialog open={accountModalOpen} onOpenChange={setAccountModalOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Buat atau Hubungkan Akun Siswa</DialogTitle>
                        <DialogDescription>
                            Jika password dikosongkan saat membuat akun baru, sistem menghasilkan password acak yang
                            aman beserta tautan reset satu kali.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitAccount} className="space-y-4">
                        <div className="space-y-2">
                            <Label>Metode</Label>
                            <Select
                                value={accountForm.data.mode}
                                onValueChange={(v: 'create' | 'link') => accountForm.setData('mode', v)}
                            >
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="create">Buat Akun Login Baru</SelectItem>
                                    <SelectItem value="link" disabled={availableUsers.length === 0}>
                                        Hubungkan ke Akun Siswa Tersedia ({availableUsers.length})
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError message={accountForm.errors.mode} />
                        </div>

                        {accountForm.data.mode === 'link' ? (
                            <div className="space-y-2">
                                <Label htmlFor="link_user_id">Pilih Akun Siswa</Label>
                                <Select
                                    value={accountForm.data.user_id}
                                    onValueChange={(v) => accountForm.setData('user_id', v)}
                                >
                                    <SelectTrigger id="link_user_id">
                                        <SelectValue placeholder="Pilih akun" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {availableUsers.map((u) => (
                                            <SelectItem key={u.id} value={String(u.id)}>
                                                {u.name} (@{u.username})
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={accountForm.errors.user_id} />
                            </div>
                        ) : (
                            <>
                                <div className="space-y-2">
                                    <Label htmlFor="acc_username">Username *</Label>
                                    <Input
                                        id="acc_username"
                                        value={accountForm.data.username}
                                        onChange={(e) => accountForm.setData('username', e.target.value)}
                                        placeholder="Contoh: aisyah.putri"
                                        required
                                    />
                                    <InputError message={accountForm.errors.username} />
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="acc_email">Email *</Label>
                                    <Input
                                        id="acc_email"
                                        type="email"
                                        value={accountForm.data.email}
                                        onChange={(e) => accountForm.setData('email', e.target.value)}
                                        placeholder="siswa@putraharapan.sch.id"
                                        required
                                    />
                                    <InputError message={accountForm.errors.email} />
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="acc_password">Password Awal (Opsional, Kosongkan untuk Acak Aman)</Label>
                                    <Input
                                        id="acc_password"
                                        type="password"
                                        value={accountForm.data.password}
                                        onChange={(e) => accountForm.setData('password', e.target.value)}
                                        placeholder="Minimal 8 karakter atau kosongkan"
                                    />
                                    <InputError message={accountForm.errors.password} />
                                </div>

                                {accountForm.data.password !== '' && (
                                    <div className="space-y-2">
                                        <Label htmlFor="acc_password_conf">Konfirmasi Password</Label>
                                        <Input
                                            id="acc_password_conf"
                                            type="password"
                                            value={accountForm.data.password_confirmation}
                                            onChange={(e) =>
                                                accountForm.setData('password_confirmation', e.target.value)
                                            }
                                        />
                                    </div>
                                )}
                            </>
                        )}

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setAccountModalOpen(false)}>
                                Batal
                            </Button>
                            <Button
                                type="submit"
                                className="bg-sky-600 text-white hover:bg-sky-700"
                                disabled={accountForm.processing}
                            >
                                {accountForm.processing && <LoaderCircle className="mr-2 h-4 w-4 animate-spin" />}
                                Simpan Akun
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
