import { RoleHeroBanner } from '@/components/dashboard/role-ui';
import InputError from '@/components/input-error';
import { FlashBanner } from '@/components/master-data/flash-banner';
import { type ScheduleItem, WeeklyScheduleBoard } from '@/components/schedules/weekly-schedule-board';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useInitials } from '@/hooks/use-initials';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type EducationUnitSummary, type SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import {
    Award,
    CalendarCheck2,
    CalendarDays,
    Camera,
    CheckCircle2,
    Clock,
    FileSpreadsheet,
    Pencil,
    Save,
    Send,
    Sparkles,
    User,
    Wrench,
    X,
    XCircle,
} from 'lucide-react';
import { FormEventHandler, useEffect, useState } from 'react';

interface ProfileChangeRequestRow {
    id: number;
    field_name: string;
    requested_value: string;
    reason: string;
    status: string;
    admin_notes: string | null;
    created_at: string;
}

interface SiswaDashboardProps {
    student: {
        id: number;
        full_name: string | null;
        nis: string | null;
        nisn: string | null;
        gender: string | null;
        birth_place: string | null;
        birth_date: string | null;
        phone: string | null;
        address: string | null;
        status: string;
        education_unit: EducationUnitSummary | null;
        classroom: { id: number; name: string; grade_level: string | null; academic_year: string } | null;
        entry_academic_year: { id: number; name: string } | null;
        guardian: {
            father_name: string | null;
            mother_name: string | null;
            guardian_name: string | null;
            phone: string | null;
        } | null;
    } | null;
    photoUrl?: string | null;
    profileChangeRequests?: ProfileChangeRequestRow[];
    weeklySchedule?: ScheduleItem[];
}

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard Siswa',
        href: '/siswa/dashboard',
    },
];

const FIELD_LABELS: Record<string, string> = {
    full_name: 'Nama Lengkap',
    nis: 'NIS',
    nisn: 'NISN',
    birth_place: 'Tempat Lahir',
    birth_date: 'Tanggal Lahir',
    gender: 'Jenis Kelamin',
    classroom_name: 'Kelas',
    guardian_name: 'Nama Orang Tua / Wali',
};

export default function SiswaDashboard({
    student,
    photoUrl = null,
    profileChangeRequests = [],
    weeklySchedule = [],
}: SiswaDashboardProps) {
    const { auth } = usePage<SharedData>().props;
    const user = auth.user;
    const getInitials = useInitials();

    const [isEditingProfile, setIsEditingProfile] = useState(false);
    const [isFixingData, setIsFixingData] = useState(false);
    const [previewPhoto, setPreviewPhoto] = useState<string | null>(photoUrl);

    useEffect(() => {
        setPreviewPhoto(photoUrl);
    }, [photoUrl]);

    const profileForm = useForm({
        _method: 'patch',
        phone: student?.phone ?? '',
        address: student?.address ?? '',
        photo: null as File | null,
    });

    const fixForm = useForm({
        field_name: 'full_name',
        requested_value: '',
        reason: '',
    });

    const submitProfile: FormEventHandler = (e) => {
        e.preventDefault();
        profileForm.post(route('siswa.profile.update'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                setIsEditingProfile(false);
                profileForm.setData('photo', null);
            },
        });
    };

    const submitFixRequest: FormEventHandler = (e) => {
        e.preventDefault();
        fixForm.post(route('siswa.profile.fix'), {
            preserveScroll: true,
            onSuccess: () => {
                fixForm.reset('requested_value', 'reason');
                setIsFixingData(false);
            },
        });
    };

    const displayName = student?.full_name ?? user.name;
    const guardianName =
        student?.guardian?.father_name || student?.guardian?.mother_name || student?.guardian?.guardian_name || '-';

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard Siswa" />

            <div className="flex flex-1 flex-col gap-5 p-4 sm:gap-6 md:p-6">
                <FlashBanner />

                <RoleHeroBanner
                    badges={
                        <>
                            <Badge className="border-0 bg-white/20 text-white backdrop-blur-xs">Siswa</Badge>
                            {student?.education_unit && (
                                <Badge variant="outline" className="border-white/30 bg-white/10 text-white">
                                    {student.education_unit.name}
                                </Badge>
                            )}
                            {student?.classroom && (
                                <Badge variant="outline" className="border-white/30 bg-white/10 text-white">
                                    Kelas {student.classroom.name}
                                </Badge>
                            )}
                        </>
                    }
                    title={`Selamat Datang, ${displayName}`}
                    description="Portal akademik siswa Yayasan Pendidikan Putra Harapan Purwokerto."
                    actions={
                        <>
                            <Button
                                asChild
                                variant="secondary"
                                className="w-full rounded-xl bg-white/95 text-[#0F2D4A] hover:bg-white sm:w-auto"
                            >
                                <Link href={route('siswa.grades')}>
                                    <Award className="mr-2 h-4 w-4 text-[#08A9E8]" />
                                    Nilai Akademik
                                </Link>
                            </Button>
                            <Button
                                asChild
                                variant="secondary"
                                className="w-full rounded-xl border border-white/25 bg-white/15 text-white hover:bg-white/25 sm:w-auto"
                            >
                                <Link href={route('siswa.attendance')}>
                                    <CalendarCheck2 className="mr-2 h-4 w-4" />
                                    Absensi
                                </Link>
                            </Button>
                            <Button
                                asChild
                                variant="secondary"
                                className="w-full rounded-xl border border-white/25 bg-white/15 text-white hover:bg-white/25 sm:w-auto"
                            >
                                <Link href={route('siswa.extracurriculars')}>
                                    <Sparkles className="mr-2 h-4 w-4" />
                                    Ekstrakurikuler
                                </Link>
                            </Button>
                            <Button
                                asChild
                                className="w-full rounded-xl border border-white/25 bg-[#08A9E8] text-white shadow-sm hover:bg-[#0694cc] sm:w-auto"
                            >
                                <Link href={route('siswa.report-card')}>
                                    <FileSpreadsheet className="mr-2 h-4 w-4" />
                                    Rapor &amp; Cetak
                                </Link>
                            </Button>
                        </>
                    }
                />

                {/* Kartu Profil Ringkas Siswa: Gambar, Nama, Identitas, Edit Profil & Tombol Perbaiki */}
                <Card>
                    <CardHeader className="flex flex-col gap-4 border-b border-[#DDF4FF] pb-5 sm:flex-row sm:items-center sm:justify-between">
                        <div className="flex items-center gap-4">
                            <Avatar className="h-20 w-20 shrink-0 rounded-2xl border-2 border-[#08A9E8]/30 shadow-xs">
                                <AvatarImage src={previewPhoto ?? undefined} alt={displayName} className="object-cover" />
                                <AvatarFallback className="rounded-2xl bg-[#DDF4FF] text-xl font-bold text-[#12618F]">
                                    {getInitials(displayName)}
                                </AvatarFallback>
                            </Avatar>
                            <div className="space-y-1">
                                <div className="flex flex-wrap items-center gap-2">
                                    <CardTitle className="text-xl text-[#0F2D4A] dark:text-slate-100">
                                        {displayName}
                                    </CardTitle>
                                    <Badge className="bg-[#08A9E8] text-white uppercase">
                                        {student?.status ?? 'aktif'}
                                    </Badge>
                                </div>
                                <CardDescription className="text-xs sm:text-sm">
                                    NIS: <strong>{student?.nis ?? '-'}</strong> • NISN:{' '}
                                    <strong>{student?.nisn ?? '-'}</strong> • {student?.education_unit?.name ?? '-'}
                                </CardDescription>
                            </div>
                        </div>

                        {student && (
                            <div className="flex flex-wrap gap-2">
                                <Button
                                    type="button"
                                    variant={isEditingProfile ? 'default' : 'outline'}
                                    className={
                                        isEditingProfile
                                            ? 'w-full bg-[#08A9E8] text-white sm:w-auto'
                                            : 'w-full border-[#08A9E8]/40 text-[#12618F] hover:bg-[#F4FAFD] sm:w-auto'
                                    }
                                    onClick={() => {
                                        setIsEditingProfile((v) => !v);
                                        setIsFixingData(false);
                                    }}
                                >
                                    <Pencil className="mr-2 h-4 w-4" />
                                    Edit Profil
                                </Button>
                                <Button
                                    type="button"
                                    variant={isFixingData ? 'default' : 'outline'}
                                    className={
                                        isFixingData
                                            ? 'w-full bg-[#12618F] text-white sm:w-auto'
                                            : 'w-full border-[#DDF4FF] text-[#12618F] hover:bg-[#F4FAFD] sm:w-auto'
                                    }
                                    onClick={() => {
                                        setIsFixingData((v) => !v);
                                        setIsEditingProfile(false);
                                    }}
                                >
                                    <Wrench className="mr-2 h-4 w-4 text-[#08A9E8]" />
                                    Perbaiki Data
                                </Button>
                            </div>
                        )}
                    </CardHeader>

                    <CardContent className="space-y-6 pt-5">
                        {/* Form Edit Profil (Foto, No Telepon, Alamat) */}
                        {isEditingProfile && student && (
                            <form
                                onSubmit={submitProfile}
                                className="space-y-4 rounded-2xl border border-[#08A9E8]/30 bg-[#F4FAFD] p-4 sm:p-5"
                            >
                                <div className="flex items-center justify-between">
                                    <h3 className="flex items-center gap-2 text-sm font-bold text-[#12618F]">
                                        <Camera className="h-4 w-4 text-[#08A9E8]" />
                                        <span>Edit Foto &amp; Kontak Profil</span>
                                    </h3>
                                    <Button
                                        type="button"
                                        size="icon"
                                        variant="ghost"
                                        className="h-7 w-7"
                                        onClick={() => setIsEditingProfile(false)}
                                    >
                                        <X className="h-4 w-4" />
                                    </Button>
                                </div>

                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                                    <div className="space-y-1.5">
                                        <Label htmlFor="siswa_photo">Foto Profil (JPG/PNG/WEBP)</Label>
                                        <Input
                                            id="siswa_photo"
                                            type="file"
                                            accept="image/jpeg,image/png,image/webp"
                                            onChange={(e) => {
                                                const file = e.target.files?.[0] ?? null;
                                                profileForm.setData('photo', file);
                                                if (file) {
                                                    setPreviewPhoto(URL.createObjectURL(file));
                                                }
                                            }}
                                        />
                                        <p className="text-[11px] text-muted-foreground">
                                            {profileForm.data.photo
                                                ? `Siap diunggah: ${profileForm.data.photo.name}`
                                                : 'Format JPG, PNG, atau WEBP (maks. 2 MB).'}
                                        </p>
                                        <InputError message={profileForm.errors.photo} />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label htmlFor="siswa_phone">Nomor Telepon</Label>
                                        <Input
                                            id="siswa_phone"
                                            value={profileForm.data.phone}
                                            onChange={(e) => profileForm.setData('phone', e.target.value)}
                                            placeholder="08xxxxxxxxxx"
                                        />
                                        <InputError message={profileForm.errors.phone} />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label htmlFor="siswa_address">Alamat Domisili</Label>
                                        <Input
                                            id="siswa_address"
                                            value={profileForm.data.address}
                                            onChange={(e) => profileForm.setData('address', e.target.value)}
                                            placeholder="Alamat tempat tinggal"
                                        />
                                        <InputError message={profileForm.errors.address} />
                                    </div>
                                </div>

                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        type="submit"
                                        size="sm"
                                        className="bg-[#08A9E8] text-white hover:bg-[#12618F]"
                                        disabled={profileForm.processing}
                                    >
                                        <Save className="mr-1.5 h-3.5 w-3.5" />
                                        Simpan Perubahan Profil
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() => {
                                            setIsEditingProfile(false);
                                            setPreviewPhoto(photoUrl);
                                            profileForm.setData('photo', null);
                                        }}
                                    >
                                        Batal
                                    </Button>
                                </div>
                            </form>
                        )}

                        {/* Form Perbaiki Data Identitas Akademik */}
                        {isFixingData && student && (
                            <form
                                onSubmit={submitFixRequest}
                                className="space-y-4 rounded-2xl border border-[#12618F]/25 bg-[#F4FAFD] p-4 sm:p-5"
                            >
                                <div className="flex items-center justify-between">
                                    <div>
                                        <h3 className="flex items-center gap-2 text-sm font-bold text-[#12618F]">
                                            <Wrench className="h-4 w-4 text-[#08A9E8]" />
                                            <span>Ajukan Perbaikan Data Identitas</span>
                                        </h3>
                                        <p className="text-xs text-muted-foreground">
                                            Jika terdapat kesalahan penulisan nama, NIS, NISN, atau data lahir, kirimkan
                                            pengajuan perbaikan kepada Admin Sekolah.
                                        </p>
                                    </div>
                                    <Button
                                        type="button"
                                        size="icon"
                                        variant="ghost"
                                        className="h-7 w-7"
                                        onClick={() => setIsFixingData(false)}
                                    >
                                        <X className="h-4 w-4" />
                                    </Button>
                                </div>

                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                                    <div className="space-y-1.5">
                                        <Label>Data yang Diperbaiki</Label>
                                        <Select
                                            value={fixForm.data.field_name}
                                            onValueChange={(v) => fixForm.setData('field_name', v)}
                                        >
                                            <SelectTrigger>
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {Object.entries(FIELD_LABELS).map(([val, label]) => (
                                                    <SelectItem key={val} value={val}>
                                                        {label}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label htmlFor="fix_value">Data Seharusnya</Label>
                                        <Input
                                            id="fix_value"
                                            value={fixForm.data.requested_value}
                                            onChange={(e) => fixForm.setData('requested_value', e.target.value)}
                                            placeholder="Masukkan data yang benar"
                                            required
                                        />
                                        <InputError message={fixForm.errors.requested_value} />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label htmlFor="fix_reason">Keterangan / Alasan</Label>
                                        <Input
                                            id="fix_reason"
                                            value={fixForm.data.reason}
                                            onChange={(e) => fixForm.setData('reason', e.target.value)}
                                            placeholder="Contoh: Sesuai Akta Kelahiran / KK"
                                            required
                                        />
                                        <InputError message={fixForm.errors.reason} />
                                    </div>
                                </div>

                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        type="submit"
                                        size="sm"
                                        className="bg-[#12618F] text-white hover:bg-[#0A3A5C]"
                                        disabled={fixForm.processing}
                                    >
                                        <Send className="mr-1.5 h-3.5 w-3.5" />
                                        Kirim Pengajuan Perbaikan
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() => setIsFixingData(false)}
                                    >
                                        Batal
                                    </Button>
                                </div>
                            </form>
                        )}

                        {/* Ringkasan Biodata Siswa */}
                        <div className="grid grid-cols-1 gap-x-8 gap-y-3 text-sm md:grid-cols-2">
                            <div className="flex flex-col gap-0.5 border-b border-border/60 pb-2 sm:flex-row sm:items-center sm:justify-between">
                                <span className="flex items-center gap-1.5 text-xs text-muted-foreground sm:text-sm">
                                    <User className="h-3.5 w-3.5 text-[#08A9E8]" /> Nama Lengkap
                                </span>
                                <span className="font-medium sm:text-right">{displayName}</span>
                            </div>
                            <div className="flex flex-col gap-0.5 border-b border-border/60 pb-2 sm:flex-row sm:items-center sm:justify-between">
                                <span className="text-xs text-muted-foreground sm:text-sm">Username</span>
                                <span className="font-mono text-xs sm:text-right">{user.username}</span>
                            </div>
                            <div className="flex flex-col gap-0.5 border-b border-border/60 pb-2 sm:flex-row sm:items-center sm:justify-between">
                                <span className="text-xs text-muted-foreground sm:text-sm">Kelas Saat Ini</span>
                                <span className="font-medium sm:text-right">
                                    {student?.classroom
                                        ? `${student.classroom.name} (${student.classroom.academic_year})`
                                        : 'Belum ditempatkan'}
                                </span>
                            </div>
                            <div className="flex flex-col gap-0.5 border-b border-border/60 pb-2 sm:flex-row sm:items-center sm:justify-between">
                                <span className="text-xs text-muted-foreground sm:text-sm">Tempat, Tgl Lahir</span>
                                <span className="font-medium sm:text-right">
                                    {student?.birth_place || student?.birth_date
                                        ? `${student.birth_place ?? '-'}${student.birth_date ? `, ${student.birth_date}` : ''}`
                                        : '-'}
                                </span>
                            </div>
                            <div className="flex flex-col gap-0.5 border-b border-border/60 pb-2 sm:flex-row sm:items-center sm:justify-between">
                                <span className="text-xs text-muted-foreground sm:text-sm">Jenis Kelamin</span>
                                <span className="font-medium sm:text-right">
                                    {student?.gender === 'L' ? 'Laki-laki' : student?.gender === 'P' ? 'Perempuan' : '-'}
                                </span>
                            </div>
                            <div className="flex flex-col gap-0.5 border-b border-border/60 pb-2 sm:flex-row sm:items-center sm:justify-between">
                                <span className="text-xs text-muted-foreground sm:text-sm">Orang Tua / Wali</span>
                                <span className="font-medium sm:text-right">{guardianName}</span>
                            </div>
                            <div className="flex flex-col gap-0.5 border-b border-border/60 pb-2 sm:flex-row sm:items-center sm:justify-between">
                                <span className="text-xs text-muted-foreground sm:text-sm">Nomor Telepon</span>
                                <span className="font-medium sm:text-right">{student?.phone || '-'}</span>
                            </div>
                            <div className="flex flex-col gap-0.5 border-b border-border/60 pb-2 sm:flex-row sm:items-center sm:justify-between">
                                <span className="text-xs text-muted-foreground sm:text-sm">Alamat</span>
                                <span className="font-medium sm:text-right">{student?.address || '-'}</span>
                            </div>
                        </div>

                        {/* Riwayat Pengajuan Perbaikan Data jika ada */}
                        {profileChangeRequests.length > 0 && (
                            <div className="space-y-2 border-t pt-4">
                                <p className="text-xs font-semibold tracking-wider text-[#12618F] uppercase">
                                    Riwayat Pengajuan Perbaikan Data
                                </p>
                                <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                    {profileChangeRequests.map((req) => (
                                        <div
                                            key={req.id}
                                            className="flex items-center justify-between gap-2 rounded-xl border border-[#DDF4FF] bg-[#F4FAFD]/70 px-3 py-2 text-xs"
                                        >
                                            <div className="min-w-0">
                                                <p className="truncate font-semibold text-[#0F2D4A]">
                                                    {FIELD_LABELS[req.field_name] ?? req.field_name} → {req.requested_value}
                                                </p>
                                                <p className="truncate text-muted-foreground">{req.reason}</p>
                                            </div>
                                            {req.status === 'approved' ? (
                                                <Badge className="shrink-0 bg-emerald-600 text-white">
                                                    <CheckCircle2 className="mr-1 h-3 w-3" /> Disetujui
                                                </Badge>
                                            ) : req.status === 'rejected' ? (
                                                <Badge variant="destructive" className="shrink-0">
                                                    <XCircle className="mr-1 h-3 w-3" /> Ditolak
                                                </Badge>
                                            ) : (
                                                <Badge
                                                    variant="outline"
                                                    className="shrink-0 border-amber-300 bg-amber-50 text-amber-800"
                                                >
                                                    <Clock className="mr-1 h-3 w-3" /> Menunggu
                                                </Badge>
                                            )}
                                        </div>
                                    ))}
                                </div>
                            </div>
                        )}
                    </CardContent>
                </Card>

                {/* Jadwal Pelajaran Senin - Sabtu & Waktu Nyata */}
                <div className="space-y-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 className="flex items-center gap-2 text-base font-bold text-[#12618F] dark:text-sky-200">
                                <CalendarDays className="h-4 w-4 text-[#08A9E8]" />
                                <span>Jadwal Pelajaran (Senin–Sabtu)</span>
                            </h2>
                            <p className="text-xs text-muted-foreground">
                                Jadwal real-time kelas {student?.classroom?.name ?? '-'} sesuai waktu saat ini.
                            </p>
                        </div>
                        <Button asChild size="sm" variant="outline" className="border-[#DDF4FF] bg-white text-xs">
                            <Link href={route('siswa.schedule')}>Lihat Jadwal Lengkap</Link>
                        </Button>
                    </div>
                    <WeeklyScheduleBoard
                        schedules={weeklySchedule}
                        mode="siswa"
                        compact
                        pdfUrl={route('siswa.schedule.pdf')}
                    />
                </div>
            </div>
        </AppLayout>
    );
}
