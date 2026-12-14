import InputError from '@/components/input-error';
import { ConfirmDialog } from '@/components/master-data/confirm-dialog';
import { FlashBanner } from '@/components/master-data/flash-banner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type EducationUnitSummary } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, Play } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface RiskAnalyzeProps {
    academicYears: Array<{
        id: number;
        name: string;
        semesters: Array<{ id: number; name: string; type: string }>;
    }>;
    units: EducationUnitSummary[];
    classrooms: Array<{ id: number; education_unit_id: number; name: string; academic_year: string }>;
    students: Array<{
        id: number;
        education_unit_id: number;
        classroom_id: number | null;
        nis: string | null;
        full_name: string;
    }>;
    defaultPeriod: {
        academic_year_id: number | null;
        semester_id: number | null;
    };
    detectedPreviousSemester: {
        id: number;
        name: string;
        academic_year: { name: string } | null;
    } | null;
    ahpStatus: {
        ready: boolean;
        message: string;
        weights: Record<string, number> | null;
    };
    normalizationConfig: {
        version_number: number;
        c1_min: number;
        c1_max: number;
        c2_min: number;
        c2_max: number;
        c2_is_research_approved: boolean;
        c3_min: number;
        c3_max: number;
        c3_is_research_approved: boolean;
        c4_min: number;
        c4_max: number;
    };
    isFoundationAdmin: boolean;
    isGuru?: boolean;
    userUnitId: number | null;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard Risk Scoring', href: '/risiko' },
    { title: 'Jalankan Analisis Risiko', href: '/risiko/jalankan' },
];

export default function RiskAnalyze({
    academicYears,
    units,
    classrooms,
    students,
    defaultPeriod,
    detectedPreviousSemester,
    ahpStatus,
    normalizationConfig,
    isFoundationAdmin,
    isGuru = false,
    userUnitId,
}: RiskAnalyzeProps) {
    const [confirmOpen, setConfirmOpen] = useState(false);

    const { data, setData, post, processing, errors } = useForm({
        scope_type: (isFoundationAdmin ? 'foundation' : isGuru ? 'teacher_assigned' : 'unit') as
            | 'student'
            | 'classroom'
            | 'unit'
            | 'foundation'
            | 'teacher_assigned',
        academic_year_id: defaultPeriod.academic_year_id ? String(defaultPeriod.academic_year_id) : '',
        semester_id: defaultPeriod.semester_id ? String(defaultPeriod.semester_id) : '',
        education_unit_id: units[0]?.id ? String(units[0].id) : String(userUnitId ?? ''),
        classroom_id: classrooms[0]?.id ? String(classrooms[0].id) : '',
        student_id: students[0]?.id ? String(students[0].id) : '',
        is_test_data: false,
    });

    const selectedYear = academicYears.find((y) => String(y.id) === data.academic_year_id);
    const semesters = selectedYear?.semesters ?? [];

    const handleSubmit: FormEventHandler = (e) => {
        e.preventDefault();
        if (!ahpStatus.ready) {
            return;
        }
        setConfirmOpen(true);
    };

    const confirmExecute = () => {
        post(route('risk.analyze.execute'), {
            onFinish: () => setConfirmOpen(false),
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Jalankan Analisis Risk Scoring" />

            <div className="flex flex-1 flex-col gap-6 bg-[#F4FAFD] p-4 md:p-6 dark:bg-slate-950">
                <FlashBanner />

                <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-[#DDF4FF] bg-white p-6 shadow-xs dark:border-sky-900/60 dark:bg-slate-900">
                    <div>
                        <h1 className="text-2xl font-bold text-[#12618F] dark:text-slate-100">
                            Eksekusi Analisis Risk Scoring Siswa
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Pilih periode akademik serta cakupan siswa/kelas/jenjang (hanya siswa aktif SD, SMP, SMA).
                        </p>
                    </div>
                    <Button asChild variant="outline">
                        <Link href={route('risk.dashboard')}>
                            <ArrowLeft className="mr-2 h-4 w-4" />
                            Kembali
                        </Link>
                    </Button>
                </div>

                {!ahpStatus.ready && (
                    <Card className="rounded-xl border-rose-300 bg-rose-50/80 shadow-xs">
                        <CardContent className="flex items-start gap-3 p-4 text-sm text-rose-900">
                            <AlertTriangle className="mt-0.5 h-5 w-5 shrink-0 text-rose-600" />
                            <div>
                                <p className="font-semibold">Analisis Diblokir — Bobot AHP Final Belum Tersedia</p>
                                <p className="text-xs">{ahpStatus.message}</p>
                            </div>
                        </CardContent>
                    </Card>
                )}

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs lg:col-span-2">
                        <CardHeader>
                            <CardTitle className="text-base text-[#12618F]">Parameter Periode &amp; Cakupan</CardTitle>
                            <CardDescription>
                                Riwayat analisis lama tetap tersimpan; analisis ulang menghasilkan versi catatan baru.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={handleSubmit} className="space-y-4">
                                <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                                    <div className="space-y-1.5">
                                        <Label>Tahun Akademik</Label>
                                        <Select
                                            value={data.academic_year_id}
                                            onValueChange={(val) => {
                                                setData('academic_year_id', val);
                                                const firstSem = academicYears.find((y) => String(y.id) === val)
                                                    ?.semesters[0]?.id;
                                                if (firstSem) setData('semester_id', String(firstSem));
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
                                        <InputError message={errors.academic_year_id} />
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label>Semester Dianalisis</Label>
                                        <Select
                                            value={data.semester_id}
                                            onValueChange={(val) => setData('semester_id', val)}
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
                                        <InputError message={errors.semester_id} />
                                    </div>
                                </div>

                                <div className="rounded-lg bg-[#F4FAFD] p-3 text-xs text-[#12618F]">
                                    Semester Pembanding C2 (Berurutan):{' '}
                                    <strong>
                                        {detectedPreviousSemester
                                            ? `${detectedPreviousSemester.name} (${detectedPreviousSemester.academic_year?.name ?? ''})`
                                            : 'Tidak ditemukan otomatis (siswa akan ditandai Data Belum Lengkap pada C2 bila belum ada)'}
                                    </strong>
                                </div>

                                <div className="space-y-1.5">
                                    <Label>Cakupan Analisis</Label>
                                    <Select
                                        value={data.scope_type}
                                        onValueChange={(val) =>
                                            setData(
                                                'scope_type',
                                                val as 'student' | 'classroom' | 'unit' | 'foundation' | 'teacher_assigned'
                                            )
                                        }
                                    >
                                        <SelectTrigger>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {isFoundationAdmin && (
                                                <SelectItem value="foundation">Semua Jenjang (SD, SMP, &amp; SMA)</SelectItem>
                                            )}
                                            {!isGuru && (
                                                <SelectItem value="unit">Satu Jenjang Sekolah (SD/SMP/SMA)</SelectItem>
                                            )}
                                            {isGuru && (
                                                <SelectItem value="teacher_assigned">Semua Siswa di Kelas Ampuan Saya</SelectItem>
                                            )}
                                            <SelectItem value="classroom">Satu Kelas Tertentu</SelectItem>
                                            <SelectItem value="student">Satu Siswa Tertentu</SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>

                                {data.scope_type === 'unit' && isFoundationAdmin && (
                                    <div className="space-y-1.5">
                                        <Label>Pilih Jenjang Sekolah (SD/SMP/SMA)</Label>
                                        <Select
                                            value={data.education_unit_id}
                                            onValueChange={(val) => setData('education_unit_id', val)}
                                        >
                                            <SelectTrigger>
                                                <SelectValue />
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

                                {data.scope_type === 'classroom' && (
                                    <div className="space-y-1.5">
                                        <Label>Pilih Kelas</Label>
                                        <Select
                                            value={data.classroom_id}
                                            onValueChange={(val) => setData('classroom_id', val)}
                                        >
                                            <SelectTrigger>
                                                <SelectValue placeholder="Pilih Kelas" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {classrooms.map((c) => (
                                                    <SelectItem key={c.id} value={String(c.id)}>
                                                        {c.name} ({c.academic_year})
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        <InputError message={errors.classroom_id} />
                                    </div>
                                )}

                                {data.scope_type === 'student' && (
                                    <div className="space-y-1.5">
                                        <Label>Pilih Siswa Aktif (SD/SMP/SMA)</Label>
                                        <Select
                                            value={data.student_id}
                                            onValueChange={(val) => setData('student_id', val)}
                                        >
                                            <SelectTrigger>
                                                <SelectValue placeholder="Pilih Siswa" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {students.map((st) => (
                                                    <SelectItem key={st.id} value={String(st.id)}>
                                                        {st.full_name} (NIS: {st.nis ?? '-'})
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        <InputError message={errors.student_id} />
                                    </div>
                                )}

                                <Label className="flex items-center gap-2 text-xs font-normal">
                                    <Checkbox
                                        checked={data.is_test_data}
                                        onCheckedChange={(checked) => setData('is_test_data', Boolean(checked))}
                                    />
                                    <span>Tandai sebagai Data Uji / Simulasi (terpisah dari data operasional)</span>
                                </Label>

                                <Button
                                    type="submit"
                                    disabled={!ahpStatus.ready || processing}
                                    className="bg-[#08A9E8] text-white hover:bg-[#12618F]"
                                >
                                    <Play className="mr-2 h-4 w-4" />
                                    Jalankan Analisis Risk Scoring
                                </Button>
                            </form>
                        </CardContent>
                    </Card>

                    <div className="space-y-4">
                        <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs">
                            <CardHeader className="pb-2">
                                <CardTitle className="text-sm text-[#12618F]">Bobot AHP Aktif</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-1.5 text-xs">
                                {ahpStatus.ready && ahpStatus.weights ? (
                                    Object.entries(ahpStatus.weights).map(([code, weight]) => (
                                        <div key={code} className="flex justify-between">
                                            <span className="font-semibold text-[#12618F]">{code}</span>
                                            <span className="font-mono">
                                                {Number(weight).toFixed(4)} ({(Number(weight) * 100).toFixed(2)}%)
                                            </span>
                                        </div>
                                    ))
                                ) : (
                                    <Badge variant="outline" className="border-rose-300 text-rose-700">
                                        Belum Ditetapkan
                                    </Badge>
                                )}
                            </CardContent>
                        </Card>

                        <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs">
                            <CardHeader className="pb-2">
                                <CardTitle className="text-sm text-[#12618F]">
                                    Konfigurasi Normalisasi (v{normalizationConfig.version_number})
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-1 text-xs text-muted-foreground">
                                <p>
                                    C1 (Terbalik): {normalizationConfig.c1_min} – {normalizationConfig.c1_max}
                                </p>
                                <p>
                                    C2 (Positif): {normalizationConfig.c2_min} – {normalizationConfig.c2_max}{' '}
                                    {!normalizationConfig.c2_is_research_approved && '(Draft)'}
                                </p>
                                <p>
                                    C3 (Positif): {normalizationConfig.c3_min}% – {normalizationConfig.c3_max}%{' '}
                                    {!normalizationConfig.c3_is_research_approved && '(Draft)'}
                                </p>
                                <p>
                                    C4 (Terbalik): {normalizationConfig.c4_min}% – {normalizationConfig.c4_max}%
                                </p>
                            </CardContent>
                        </Card>
                    </div>
                </div>

                <ConfirmDialog
                    open={confirmOpen}
                    onOpenChange={setConfirmOpen}
                    title="Konfirmasi Eksekusi Risk Scoring"
                    description="Sistem akan mengevaluasi kelengkapan data C1–C4, menghitung skor risiko dengan bobot AHP aktif, dan menyimpan catatan versi baru ke riwayat analisis. Lanjutkan?"
                    confirmLabel="Ya, Jalankan Analisis"
                    processing={processing}
                    onConfirm={confirmExecute}
                />
            </div>
        </AppLayout>
    );
}
