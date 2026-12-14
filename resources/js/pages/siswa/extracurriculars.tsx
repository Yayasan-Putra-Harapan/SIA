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
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { CheckCircle2, Clock, Plus, Sparkles, Trash2, UserCheck, XCircle } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface CatalogItem {
    id: number;
    name: string;
    coach_name: string | null;
    description: string | null;
}

interface StudentExtraRecord {
    id: number;
    extracurricular_id: number;
    participation_note: string | null;
    predicate: string | null;
    description: string | null;
    status: 'pending' | 'approved' | 'rejected';
    rejection_reason: string | null;
    extracurricular: CatalogItem | null;
    reviewed_by_user: { id: number; name: string } | null;
}

interface SiswaExtracurricularsProps {
    student: {
        id: number;
        nis: string | null;
        full_name: string;
        education_unit: { code: string; name: string } | null;
        classroom: { name: string; academic_year: string } | null;
    } | null;
    academicYears: Array<{
        id: number;
        name: string;
        semesters: Array<{ id: number; name: string }>;
    }>;
    selection: {
        academic_year_id: string;
        semester_id: string;
    };
    catalog: CatalogItem[];
    records: StudentExtraRecord[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard Siswa', href: '/siswa/dashboard' },
    { title: 'Ekstrakurikuler', href: '/siswa/ekstrakurikuler' },
];

function extraStatusBadge(status: string) {
    if (status === 'approved') {
        return (
            <Badge className="border-0 bg-emerald-600 text-white">
                <CheckCircle2 className="mr-1 h-3 w-3" /> Disetujui (ACC)
            </Badge>
        );
    }
    if (status === 'rejected') {
        return (
            <Badge variant="destructive">
                <XCircle className="mr-1 h-3 w-3" /> Ditolak
            </Badge>
        );
    }
    return (
        <Badge className="border border-amber-300 bg-amber-50 text-amber-800 hover:bg-amber-50">
            <Clock className="mr-1 h-3 w-3" /> Menunggu ACC Guru
        </Badge>
    );
}

export default function SiswaExtracurriculars({
    student,
    academicYears,
    selection,
    catalog,
    records,
}: SiswaExtracurricularsProps) {
    const [yearId, setYearId] = useState(selection.academic_year_id);
    const [semesterId, setSemesterId] = useState(selection.semester_id);
    const [selectedCatalogId, setSelectedCatalogId] = useState<string>(catalog[0]?.id ? String(catalog[0].id) : '');

    const semesters = academicYears.find((y) => String(y.id) === yearId)?.semesters ?? [];

    const applyForm = useForm({
        extracurricular_id: selectedCatalogId,
        academic_year_id: yearId,
        semester_id: semesterId,
        participation_note: '',
    });

    const changePeriod = (nextYear: string, nextSem: string) => {
        router.get(
            route('siswa.extracurriculars'),
            {
                academic_year_id: nextYear || undefined,
                semester_id: nextSem || undefined,
            },
            { preserveState: false }
        );
    };

    const submitApply = (e: FormEvent) => {
        e.preventDefault();
        if (!selectedCatalogId || !yearId || !semesterId) return;

        applyForm.transform((d) => ({
            ...d,
            extracurricular_id: Number(selectedCatalogId),
            academic_year_id: Number(yearId),
            semester_id: Number(semesterId),
        }));

        applyForm.post(route('siswa.extracurriculars.apply'), {
            preserveScroll: true,
            onSuccess: () => applyForm.reset('participation_note'),
        });
    };

    const statusByCatalogId = new Map(records.map((r) => [r.extracurricular_id, r]));

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Ekstrakurikuler Siswa" />

            <div className="flex flex-1 flex-col gap-5 p-4 sm:gap-6 md:p-6">
                <FlashBanner />

                <RoleHeroBanner
                    badges={
                        <Badge className="flex items-center gap-1.5 border-0 bg-white/20 text-white backdrop-blur-xs">
                            <Sparkles className="h-3.5 w-3.5" />
                            <span>Kegiatan Ekstrakurikuler</span>
                        </Badge>
                    }
                    title="Pilihan Ekstrakurikuler Siswa"
                    description={
                        student
                            ? `${student.full_name} • ${student.education_unit?.name ?? '-'} • Pilih kegiatan ekstrakurikuler yang ingin diikuti dan pantau persetujuan guru pembina.`
                            : 'Profil siswa belum tersedia.'
                    }
                />

                {/* Filter Periode */}
                <Card>
                    <CardContent className="grid grid-cols-1 gap-4 pt-5 sm:grid-cols-2 lg:max-w-xl">
                        <div className="space-y-1.5">
                            <Label>Tahun Akademik</Label>
                            <Select
                                value={yearId}
                                onValueChange={(v) => {
                                    setYearId(v);
                                    const firstSem = academicYears.find((y) => String(y.id) === v)?.semesters[0]?.id;
                                    const nextSem = firstSem ? String(firstSem) : '';
                                    setSemesterId(nextSem);
                                    changePeriod(v, nextSem);
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Pilih Tahun" />
                                </SelectTrigger>
                                <SelectContent>
                                    {academicYears.map((y) => (
                                        <SelectItem key={y.id} value={String(y.id)}>
                                            {y.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="space-y-1.5">
                            <Label>Semester</Label>
                            <Select
                                value={semesterId}
                                onValueChange={(v) => {
                                    setSemesterId(v);
                                    changePeriod(yearId, v);
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Pilih Semester" />
                                </SelectTrigger>
                                <SelectContent>
                                    {semesters.map((s) => (
                                        <SelectItem key={s.id} value={String(s.id)}>
                                            {s.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    </CardContent>
                </Card>

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    {/* Form Daftar Ekstra */}
                    <Card className="lg:col-span-1">
                        <CardHeader>
                            <CardTitle className="text-lg text-[#12618F] dark:text-sky-200">
                                Daftar Ekstrakurikuler Baru
                            </CardTitle>
                            <CardDescription>
                                Pendaftaran akan berstatus <strong>Menunggu ACC Guru</strong> sampai disetujui pembina.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {catalog.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    Belum ada kegiatan ekstrakurikuler aktif pada unit sekolah Anda.
                                </p>
                            ) : (
                                <form onSubmit={submitApply} className="space-y-4">
                                    <div className="space-y-1.5">
                                        <Label>Pilih Ekstrakurikuler</Label>
                                        <Select value={selectedCatalogId} onValueChange={setSelectedCatalogId}>
                                            <SelectTrigger>
                                                <SelectValue placeholder="Pilih kegiatan..." />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {catalog.map((item) => (
                                                    <SelectItem key={item.id} value={String(item.id)}>
                                                        {item.name}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        <InputError message={applyForm.errors.extracurricular_id} />
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="extra_note">Alasan / Catatan Minat (Opsional)</Label>
                                        <Input
                                            id="extra_note"
                                            value={applyForm.data.participation_note}
                                            onChange={(e) => applyForm.setData('participation_note', e.target.value)}
                                            placeholder="Mis. Berminat mengikuti latihan rutin"
                                        />
                                        <InputError message={applyForm.errors.participation_note} />
                                    </div>

                                    <Button
                                        type="submit"
                                        disabled={applyForm.processing || !selectedCatalogId}
                                        className="w-full rounded-xl bg-[#08A9E8] text-white hover:bg-[#12618F]"
                                    >
                                        <Plus className="mr-2 h-4 w-4" />
                                        Ajukan Masuk Ekstrakurikuler
                                    </Button>
                                </form>
                            )}
                        </CardContent>
                    </Card>

                    {/* Status Ekstrakurikuler Saya */}
                    <Card className="lg:col-span-2">
                        <CardHeader>
                            <CardTitle className="text-lg text-[#12618F] dark:text-sky-200">
                                Ekstrakurikuler yang Saya Ajukan / Ikuti
                            </CardTitle>
                            <CardDescription>
                                Hanya ekstrakurikuler yang telah disetujui (ACC) oleh guru pembina yang tampil pada
                                dokumen rapor.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {records.length === 0 ? (
                                <div className="rounded-xl border border-dashed border-[#DDF4FF] bg-[#F4FAFD] p-8 text-center text-sm text-muted-foreground">
                                    Anda belum memilih ekstrakurikuler pada semester ini. Silakan pilih dari form di
                                    samping atau daftar kegiatan di bawah.
                                </div>
                            ) : (
                                records.map((rec) => (
                                    <div
                                        key={rec.id}
                                        className="flex flex-col justify-between gap-3 rounded-xl border border-[#DDF4FF] bg-white p-4 sm:flex-row sm:items-center dark:border-sky-900/50 dark:bg-slate-900"
                                    >
                                        <div className="min-w-0 space-y-1">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <p className="font-semibold text-[#0F2D4A] dark:text-slate-100">
                                                    {rec.extracurricular?.name ?? '-'}
                                                </p>
                                                {extraStatusBadge(rec.status)}
                                            </div>
                                            <p className="text-xs text-muted-foreground">
                                                Pembina: {rec.extracurricular?.coach_name || '-'}
                                                {rec.participation_note ? ` • ${rec.participation_note}` : ''}
                                            </p>
                                            {rec.status === 'approved' && (rec.predicate || rec.description) && (
                                                <p className="text-xs text-[#12618F]">
                                                    {rec.predicate ? `Predikat: ${rec.predicate}` : ''}
                                                    {rec.description ? ` — ${rec.description}` : ''}
                                                </p>
                                            )}
                                            {rec.status === 'rejected' && rec.rejection_reason && (
                                                <p className="text-xs text-rose-600">
                                                    Alasan Penolakan: {rec.rejection_reason}
                                                </p>
                                            )}
                                        </div>

                                        {rec.status === 'pending' && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                className="w-full shrink-0 border-rose-200 text-rose-700 hover:bg-rose-50 sm:w-auto"
                                                onClick={() =>
                                                    router.delete(route('siswa.extracurriculars.cancel', rec.id), {
                                                        preserveScroll: true,
                                                    })
                                                }
                                            >
                                                <Trash2 className="mr-1.5 h-3.5 w-3.5" />
                                                Batalkan
                                            </Button>
                                        )}
                                    </div>
                                ))
                            )}
                        </CardContent>
                    </Card>
                </div>

                {/* Katalog Ekstrakurikuler Sekolah */}
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base text-[#12618F] dark:text-sky-200">
                            Daftar Ekstrakurikuler Tersedia di Sekolah
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {catalog.map((item) => {
                            const existing = statusByCatalogId.get(item.id);
                            return (
                                <div
                                    key={item.id}
                                    className="flex flex-col justify-between rounded-xl border border-[#DDF4FF] bg-[#F4FAFD]/50 p-4"
                                >
                                    <div className="space-y-1.5">
                                        <div className="flex items-start justify-between gap-2">
                                            <p className="font-semibold text-[#0F2D4A]">{item.name}</p>
                                            {existing && extraStatusBadge(existing.status)}
                                        </div>
                                        <p className="flex items-center gap-1 text-xs text-[#12618F]">
                                            <UserCheck className="h-3.5 w-3.5 text-[#08A9E8]" />
                                            {item.coach_name || 'Pembina belum ditentukan'}
                                        </p>
                                        {item.description && (
                                            <p className="text-xs text-muted-foreground">{item.description}</p>
                                        )}
                                    </div>

                                    {!existing && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            className="mt-3 w-full border-[#08A9E8]/40 text-[#12618F] hover:bg-white"
                                            onClick={() => {
                                                setSelectedCatalogId(String(item.id));
                                                router.post(
                                                    route('siswa.extracurriculars.apply'),
                                                    {
                                                        extracurricular_id: item.id,
                                                        academic_year_id: Number(yearId),
                                                        semester_id: Number(semesterId),
                                                        participation_note: 'Mendaftar melalui katalog ekstrakurikuler',
                                                    },
                                                    { preserveScroll: true }
                                                );
                                            }}
                                        >
                                            <Plus className="mr-1.5 h-3.5 w-3.5" />
                                            Daftar Sekarang
                                        </Button>
                                    )}
                                </div>
                            );
                        })}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
