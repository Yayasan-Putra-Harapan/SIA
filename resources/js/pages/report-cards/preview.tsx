import { RoleHeroBanner } from '@/components/dashboard/role-ui';
import InputError from '@/components/input-error';
import { FlashBanner } from '@/components/master-data/flash-banner';
import { ReportCardDocument, type ReportCardDocumentData } from '@/components/report-cards/report-card-document';
import { ReportCardStatusBadge } from '@/components/report-cards/report-card-status-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type EducationUnitSummary } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    CheckCircle2,
    Download,
    Eye,
    FileArchive,
    FileCheck2,
    History,
    Printer,
    Save,
    Settings,
} from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface ReportCardPreviewProps {
    document: ReportCardDocumentData | null;
    reportCard: {
        id: number;
        phase_label: string | null;
        homeroom_teacher_name: string | null;
        homeroom_notes: string | null;
        homeroom_recommendation: string | null;
        other_notes: string | null;
        promotion_status: string | null;
        promotion_note: string | null;
        status: string;
        version: number;
        is_test_data: boolean;
    } | null;
    histories: Array<{
        id: number;
        action: string;
        previous_status: string | null;
        new_status: string | null;
        version_number: number;
        reason: string | null;
        changed_by: string;
        created_at: string | null;
    }>;
    selection: {
        education_unit_id: string;
        classroom_id: string;
        student_id: string;
        academic_year_id: string;
        semester_id: string;
    };
    options: {
        units: EducationUnitSummary[];
        classrooms: Array<{ id: number; education_unit_id: number; name: string; academic_year: string }>;
        students: Array<{ id: number; nis: string | null; full_name: string; classroom_id: number | null }>;
        academicYears: Array<{
            id: number;
            name: string;
            semesters: Array<{ id: number; name: string }>;
        }>;
        promotionDecisions: Array<{ value: string; label: string }>;
    };
    permissions: {
        canEditNotes: boolean;
        canPublish: boolean;
        canManageTemplate: boolean;
    };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Rapor Peserta Didik', href: '/rapor' },
    { title: 'Pratinjau Dokumen Rapor', href: '/rapor/pratinjau' },
];

export default function ReportCardPreview({
    document,
    reportCard,
    histories,
    selection,
    options,
    permissions,
}: ReportCardPreviewProps) {
    const [unitId, setUnitId] = useState(selection.education_unit_id);
    const [classroomId, setClassroomId] = useState(selection.classroom_id);
    const [studentId, setStudentId] = useState(selection.student_id);
    const [yearId, setYearId] = useState(selection.academic_year_id);
    const [semesterId, setSemesterId] = useState(selection.semester_id);

    const semesters = options.academicYears.find((y) => String(y.id) === yearId)?.semesters ?? [];
    const isPublished = document?.meta.status === 'diterbitkan';

    const form = useForm({
        academic_year_id: yearId,
        semester_id: semesterId,
        phase_label: reportCard?.phase_label ?? document?.student.phase_label ?? '',
        homeroom_teacher_name: reportCard?.homeroom_teacher_name ?? document?.student.homeroom_teacher_name ?? '',
        homeroom_notes: reportCard?.homeroom_notes ?? '',
        homeroom_recommendation: reportCard?.homeroom_recommendation ?? '',
        other_notes: reportCard?.other_notes ?? '',
        promotion_status: reportCard?.promotion_status ?? 'belum_ditetapkan',
        promotion_note: reportCard?.promotion_note ?? '',
        keep_as_draft: false,
        correction_reason: '',
    });

    const loadPreview = (overrides: Record<string, string | undefined> = {}) => {
        const next = {
            education_unit_id: unitId,
            classroom_id: classroomId,
            student_id: studentId,
            academic_year_id: yearId,
            semester_id: semesterId,
            ...overrides,
        };

        router.get(
            route('report-cards.preview'),
            {
                education_unit_id: next.education_unit_id || undefined,
                classroom_id: next.classroom_id || undefined,
                student_id: next.student_id || undefined,
                academic_year_id: next.academic_year_id || undefined,
                semester_id: next.semester_id || undefined,
            },
            { preserveState: false }
        );
    };

    const submitNotes: FormEventHandler = (e) => {
        e.preventDefault();
        if (!studentId) return;

        form.transform((data) => ({
            ...data,
            academic_year_id: yearId,
            semester_id: semesterId,
        }));

        form.post(route('report-cards.save', Number(studentId)), {
            preserveScroll: true,
        });
    };

    const handlePublish = () => {
        if (!studentId || !yearId || !semesterId) return;

        router.post(
            route('report-cards.publish', Number(studentId)),
            {
                academic_year_id: Number(yearId),
                semester_id: Number(semesterId),
            },
            { preserveScroll: true }
        );
    };

    const pdfUrl =
        studentId && yearId && semesterId
            ? route('report-cards.pdf', {
                  student: Number(studentId),
                  academic_year_id: Number(yearId),
                  semester_id: Number(semesterId),
              })
            : null;
    const classZipUrl =
        classroomId && yearId && semesterId
            ? route('report-cards.class.zip', {
                  classroom: Number(classroomId),
                  academic_year_id: Number(yearId),
                  semester_id: Number(semesterId),
              })
            : null;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Pratinjau Rapor Peserta Didik" />

            <div className="flex flex-1 flex-col gap-5 p-4 sm:gap-6 md:p-6 print:p-0">
                <div className="print:hidden">
                    <FlashBanner />
                </div>

                <RoleHeroBanner
                    className="print:hidden"
                    badges={
                        <>
                            <Badge className="border-0 bg-white/20 text-white backdrop-blur-xs">
                                Pratinjau Cetak A4
                            </Badge>
                            {document && (
                                <Badge variant="outline" className="border-white/30 bg-white/10 text-white">
                                    Status: {document.meta.status_label} (v{document.meta.version})
                                </Badge>
                            )}
                        </>
                    }
                    title="Pratinjau & Penerbitan Rapor Resmi"
                    description="Tampilan pratinjau A4 diselaraskan dengan dokumen PDF yang akan dicetak dan diunduh siswa."
                    actions={
                        <>
                            <Button
                                asChild
                                variant="secondary"
                                className="w-full rounded-xl bg-white/95 text-[#0F2D4A] hover:bg-white sm:w-auto"
                            >
                                <Link href={route('report-cards.index')}>
                                    <ArrowLeft className="mr-2 h-4 w-4 text-[#08A9E8]" />
                                    Kembali
                                </Link>
                            </Button>
                            {permissions.canManageTemplate && (
                                <Button
                                    asChild
                                    variant="secondary"
                                    className="w-full rounded-xl border border-white/25 bg-white/15 text-white hover:bg-white/25 sm:w-auto"
                                >
                                    <Link
                                        href={route('report-cards.template.index', {
                                            education_unit_id: unitId || undefined,
                                        })}
                                    >
                                        <Settings className="mr-2 h-4 w-4" />
                                        Pengaturan Template
                                    </Link>
                                </Button>
                            )}
                            {document && (
                                <>
                                    <Button
                                        type="button"
                                        variant="secondary"
                                        className="w-full rounded-xl border border-white/25 bg-white/15 text-white hover:bg-white/25 sm:w-auto"
                                        onClick={() => window.print()}
                                    >
                                        <Printer className="mr-2 h-4 w-4" />
                                        Cetak Rapor
                                    </Button>
                                    {pdfUrl && (
                                        <Button
                                            asChild
                                            className="w-full rounded-xl border border-white/25 bg-[#08A9E8] text-white shadow-sm hover:bg-[#0694cc] sm:w-auto"
                                        >
                                            <a href={pdfUrl}>
                                                <Download className="mr-2 h-4 w-4" />
                                                Unduh PDF
                                            </a>
                                        </Button>
                                    )}
                                    {classZipUrl && (
                                        <Button
                                            asChild
                                            variant="secondary"
                                            className="w-full rounded-xl border border-white/25 bg-white/15 text-white hover:bg-white/25 sm:w-auto"
                                        >
                                            <a href={classZipUrl}>
                                                <FileArchive className="mr-2 h-4 w-4" />
                                                ZIP Kelas
                                            </a>
                                        </Button>
                                    )}
                                </>
                            )}
                        </>
                    }
                />

                {/* Pemilih Siswa & Periode */}
                <Card className="print:hidden">
                    <CardHeader className="pb-3">
                        <CardTitle className="text-base text-[#12618F] dark:text-sky-200">
                            Pilih Dokumen Rapor Siswa
                        </CardTitle>
                        <CardDescription>
                            Tentukan unit pendidikan, kelas, siswa, tahun akademik, serta semester.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-6">
                        <div className="space-y-1.5">
                            <Label>Unit Sekolah</Label>
                            <Select
                                value={unitId}
                                onValueChange={(v) => {
                                    setUnitId(v);
                                    setClassroomId('');
                                    setStudentId('');
                                    loadPreview({ education_unit_id: v, classroom_id: '', student_id: '' });
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Pilih Unit" />
                                </SelectTrigger>
                                <SelectContent>
                                    {options.units.map((u) => (
                                        <SelectItem key={u.id} value={String(u.id)}>
                                            {u.code} — {u.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="space-y-1.5">
                            <Label>Kelas</Label>
                            <Select
                                value={classroomId}
                                onValueChange={(v) => {
                                    setClassroomId(v);
                                    setStudentId('');
                                    loadPreview({ classroom_id: v, student_id: '' });
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Pilih Kelas" />
                                </SelectTrigger>
                                <SelectContent>
                                    {options.classrooms.map((c) => (
                                        <SelectItem key={c.id} value={String(c.id)}>
                                            {c.name} ({c.academic_year})
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="space-y-1.5">
                            <Label>Siswa</Label>
                            <Select
                                value={studentId}
                                onValueChange={(v) => {
                                    setStudentId(v);
                                    loadPreview({ student_id: v });
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Pilih Siswa" />
                                </SelectTrigger>
                                <SelectContent>
                                    {options.students.map((st) => (
                                        <SelectItem key={st.id} value={String(st.id)}>
                                            {st.full_name} {st.nis ? `(${st.nis})` : ''}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="space-y-1.5">
                            <Label>Tahun Akademik</Label>
                            <Select
                                value={yearId}
                                onValueChange={(v) => {
                                    setYearId(v);
                                    const firstSem = options.academicYears.find((y) => String(y.id) === v)
                                        ?.semesters[0]?.id;
                                    const nextSem = firstSem ? String(firstSem) : '';
                                    setSemesterId(nextSem);
                                    loadPreview({ academic_year_id: v, semester_id: nextSem });
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Pilih Tahun" />
                                </SelectTrigger>
                                <SelectContent>
                                    {options.academicYears.map((y) => (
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
                                    loadPreview({ semester_id: v });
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

                        <div className="flex items-end">
                            <Button
                                type="button"
                                className="w-full bg-[#08A9E8] text-white hover:bg-[#12618F]"
                                onClick={() => loadPreview()}
                            >
                                <Eye className="mr-2 h-4 w-4" />
                                Lihat Pratinjau
                            </Button>
                        </div>
                    </CardContent>
                </Card>

                {!document ? (
                    <Card className="print:hidden">
                        <CardContent className="p-10 text-center text-sm text-muted-foreground">
                            Pilih unit, kelas, siswa, dan semester yang memiliki data siswa aktif untuk melihat
                            pratinjau dokumen rapor.
                        </CardContent>
                    </Card>
                ) : (
                    <>
                        {/* Panel Pemeriksaan Kelengkapan, Catatan Wali Kelas & Penerbitan */}
                        <div className="grid grid-cols-1 gap-6 lg:grid-cols-3 print:hidden">
                            <Card className="lg:col-span-2">
                                <CardHeader>
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div>
                                            <CardTitle className="text-base text-[#12618F] dark:text-sky-200">
                                                Catatan Wali Kelas &amp; Keputusan Sekolah
                                            </CardTitle>
                                            <CardDescription>
                                                Catatan perkembangan siswa dan keputusan kenaikan kelas diisi secara
                                                resmi (tidak dibuat otomatis oleh sistem).
                                            </CardDescription>
                                        </div>
                                        <ReportCardStatusBadge
                                            status={document.meta.status}
                                            label={document.meta.status_label}
                                        />
                                    </div>
                                </CardHeader>
                                <CardContent>
                                    <form onSubmit={submitNotes} className="space-y-4">
                                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                            <div className="space-y-1.5">
                                                <Label htmlFor="phase_label">Fase / Tingkat</Label>
                                                <Input
                                                    id="phase_label"
                                                    value={form.data.phase_label}
                                                    onChange={(e) => form.setData('phase_label', e.target.value)}
                                                    disabled={!permissions.canEditNotes}
                                                    placeholder="Contoh: Fase D (Kelas VII)"
                                                />
                                            </div>
                                            <div className="space-y-1.5">
                                                <Label htmlFor="homeroom_teacher_name">Nama Wali Kelas</Label>
                                                <Input
                                                    id="homeroom_teacher_name"
                                                    value={form.data.homeroom_teacher_name}
                                                    onChange={(e) =>
                                                        form.setData('homeroom_teacher_name', e.target.value)
                                                    }
                                                    disabled={!permissions.canEditNotes}
                                                    placeholder="Nama lengkap beserta gelar"
                                                />
                                            </div>
                                        </div>

                                        <div className="space-y-1.5">
                                            <Label htmlFor="homeroom_notes">Catatan Perkembangan Siswa</Label>
                                            <textarea
                                                id="homeroom_notes"
                                                rows={3}
                                                disabled={!permissions.canEditNotes}
                                                value={form.data.homeroom_notes}
                                                onChange={(e) => form.setData('homeroom_notes', e.target.value)}
                                                className="border-input bg-background w-full rounded-xl border px-3 py-2 text-sm focus-visible:ring-2 focus-visible:ring-[#08A9E8] focus-visible:outline-none disabled:opacity-60"
                                                placeholder="Tuliskan catatan perkembangan akademik, sikap, dan karakter siswa..."
                                            />
                                            <InputError message={form.errors.homeroom_notes} />
                                        </div>

                                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                            <div className="space-y-1.5">
                                                <Label htmlFor="homeroom_recommendation">Saran / Arahan Wali Kelas</Label>
                                                <textarea
                                                    id="homeroom_recommendation"
                                                    rows={2}
                                                    disabled={!permissions.canEditNotes}
                                                    value={form.data.homeroom_recommendation}
                                                    onChange={(e) =>
                                                        form.setData('homeroom_recommendation', e.target.value)
                                                    }
                                                    className="border-input bg-background w-full rounded-xl border px-3 py-2 text-sm focus-visible:ring-2 focus-visible:ring-[#08A9E8] focus-visible:outline-none disabled:opacity-60"
                                                    placeholder="Arahan pembinaan pada semester berikutnya..."
                                                />
                                            </div>
                                            <div className="space-y-1.5">
                                                <Label htmlFor="other_notes">Catatan Lain</Label>
                                                <textarea
                                                    id="other_notes"
                                                    rows={2}
                                                    disabled={!permissions.canEditNotes}
                                                    value={form.data.other_notes}
                                                    onChange={(e) => form.setData('other_notes', e.target.value)}
                                                    className="border-input bg-background w-full rounded-xl border px-3 py-2 text-sm focus-visible:ring-2 focus-visible:ring-[#08A9E8] focus-visible:outline-none disabled:opacity-60"
                                                    placeholder="Catatan tambahan sekolah atau prestasi (opsional)..."
                                                />
                                            </div>
                                        </div>

                                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                            <div className="space-y-1.5">
                                                <Label>Keputusan Kenaikan Kelas / Kelulusan</Label>
                                                <Select
                                                    value={form.data.promotion_status}
                                                    disabled={!permissions.canEditNotes}
                                                    onValueChange={(v) => form.setData('promotion_status', v)}
                                                >
                                                    <SelectTrigger>
                                                        <SelectValue />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        {options.promotionDecisions.map((opt) => (
                                                            <SelectItem key={opt.value} value={opt.value}>
                                                                {opt.label}
                                                            </SelectItem>
                                                        ))}
                                                    </SelectContent>
                                                </Select>
                                            </div>
                                            <div className="space-y-1.5">
                                                <Label htmlFor="promotion_note">Keterangan Keputusan</Label>
                                                <Input
                                                    id="promotion_note"
                                                    disabled={!permissions.canEditNotes}
                                                    value={form.data.promotion_note}
                                                    onChange={(e) => form.setData('promotion_note', e.target.value)}
                                                    placeholder="Contoh: Naik ke Kelas VIII-A"
                                                />
                                            </div>
                                        </div>

                                        {isPublished && permissions.canEditNotes && (
                                            <div className="space-y-1.5 rounded-xl border border-amber-200 bg-amber-50/60 p-3">
                                                <Label htmlFor="correction_reason" className="text-amber-900">
                                                    Alasan Koreksi Rapor (Wajib karena rapor sudah diterbitkan)
                                                </Label>
                                                <Input
                                                    id="correction_reason"
                                                    value={form.data.correction_reason}
                                                    onChange={(e) => form.setData('correction_reason', e.target.value)}
                                                    placeholder="Jelaskan alasan koreksi agar tercatat pada riwayat versi..."
                                                    required
                                                />
                                                <InputError message={form.errors.correction_reason} />
                                            </div>
                                        )}

                                        {permissions.canEditNotes && (
                                            <div className="flex flex-wrap items-center gap-2.5 pt-1">
                                                <Button
                                                    type="submit"
                                                    disabled={form.processing}
                                                    variant="outline"
                                                    className="border-[#08A9E8]/40 text-[#12618F] hover:bg-[#F4FAFD]"
                                                >
                                                    <Save className="mr-2 h-4 w-4" />
                                                    {isPublished ? 'Simpan Koreksi Resmi' : 'Simpan & Cek Kelengkapan'}
                                                </Button>

                                                {permissions.canPublish && (
                                                    <Button
                                                        type="button"
                                                        disabled={!document.completeness.is_ready_to_publish}
                                                        className="bg-[#08A9E8] text-white hover:bg-[#12618F]"
                                                        onClick={handlePublish}
                                                    >
                                                        <FileCheck2 className="mr-2 h-4 w-4" />
                                                        {isPublished ? 'Terbitkan Ulang Versi Baru' : 'Terbitkan Rapor'}
                                                    </Button>
                                                )}
                                            </div>
                                        )}
                                    </form>
                                </CardContent>
                            </Card>

                            {/* Status Kelengkapan & Riwayat Versi */}
                            <div className="space-y-5">
                                <Card>
                                    <CardHeader className="pb-3">
                                        <CardTitle className="text-base text-[#12618F] dark:text-sky-200">
                                            Pemeriksaan Kelengkapan
                                        </CardTitle>
                                    </CardHeader>
                                    <CardContent className="space-y-2.5 text-xs">
                                        <div className="flex items-center justify-between rounded-lg bg-[#F4FAFD] px-3 py-2">
                                            <span>Nilai Mata Pelajaran</span>
                                            <Badge
                                                variant="outline"
                                                className={
                                                    document.completeness.grades_complete
                                                        ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                                                        : 'border-amber-200 bg-amber-50 text-amber-800'
                                                }
                                            >
                                                {document.completeness.graded_subjects}/
                                                {document.completeness.total_subjects} Mapel
                                            </Badge>
                                        </div>
                                        <div className="flex items-center justify-between rounded-lg bg-[#F4FAFD] px-3 py-2">
                                            <span>Rekap Kehadiran</span>
                                            {document.completeness.attendance_available ? (
                                                <span className="inline-flex items-center gap-1 font-semibold text-emerald-700">
                                                    <CheckCircle2 className="h-3.5 w-3.5" /> Tersedia
                                                </span>
                                            ) : (
                                                <span className="inline-flex items-center gap-1 font-semibold text-amber-700">
                                                    <AlertTriangle className="h-3.5 w-3.5" /> Belum Ada
                                                </span>
                                            )}
                                        </div>
                                        <div className="flex items-center justify-between rounded-lg bg-[#F4FAFD] px-3 py-2">
                                            <span>Catatan Wali Kelas</span>
                                            {document.completeness.homeroom_notes_filled ? (
                                                <span className="inline-flex items-center gap-1 font-semibold text-emerald-700">
                                                    <CheckCircle2 className="h-3.5 w-3.5" /> Terisi
                                                </span>
                                            ) : (
                                                <span className="inline-flex items-center gap-1 font-semibold text-amber-700">
                                                    <AlertTriangle className="h-3.5 w-3.5" /> Kosong
                                                </span>
                                            )}
                                        </div>

                                        {document.completeness.missing_items.length > 0 && (
                                            <div className="rounded-xl border border-amber-200 bg-amber-50/70 p-3 text-amber-900">
                                                <p className="font-semibold">Syarat Terbit Belum Lengkap:</p>
                                                <ul className="mt-1 list-disc space-y-0.5 pl-4">
                                                    {document.completeness.missing_items.map((msg, i) => (
                                                        <li key={i}>{msg}</li>
                                                    ))}
                                                </ul>
                                            </div>
                                        )}
                                    </CardContent>
                                </Card>

                                <Card>
                                    <CardHeader className="pb-3">
                                        <CardTitle className="flex items-center gap-2 text-base text-[#12618F] dark:text-sky-200">
                                            <History className="h-4 w-4 text-[#08A9E8]" />
                                            <span>Riwayat Penerbitan &amp; Koreksi</span>
                                        </CardTitle>
                                    </CardHeader>
                                    <CardContent className="space-y-2 text-xs">
                                        {histories.length === 0 ? (
                                            <p className="text-muted-foreground">
                                                Belum ada riwayat penerbitan untuk siswa pada periode ini.
                                            </p>
                                        ) : (
                                            histories.map((h) => (
                                                <div
                                                    key={h.id}
                                                    className="rounded-xl border border-[#DDF4FF] bg-[#F4FAFD]/60 p-2.5"
                                                >
                                                    <div className="flex items-center justify-between gap-2">
                                                        <span className="font-semibold text-[#12618F] uppercase">
                                                            v{h.version_number} • {h.action}
                                                        </span>
                                                        <span className="text-[11px] text-muted-foreground">
                                                            {h.created_at}
                                                        </span>
                                                    </div>
                                                    {h.reason && <p className="mt-1 text-slate-700">{h.reason}</p>}
                                                    <p className="mt-0.5 text-[11px] text-muted-foreground">
                                                        Oleh: {h.changed_by}
                                                    </p>
                                                </div>
                                            ))
                                        )}
                                    </CardContent>
                                </Card>
                            </div>
                        </div>

                        {/* Pratinjau Dokumen Kertas A4 */}
                        <div className="rounded-2xl border border-[#DDF4FF] bg-slate-100/80 p-3 sm:p-6 dark:bg-slate-900/60 print:border-0 print:bg-white print:p-0">
                            <ReportCardDocument document={document} />
                        </div>
                    </>
                )}
            </div>
        </AppLayout>
    );
}
