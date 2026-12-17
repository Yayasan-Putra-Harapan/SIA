import { RoleHeroBanner } from '@/components/dashboard/role-ui';
import InputError from '@/components/input-error';
import { FlashBanner } from '@/components/master-data/flash-banner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type EducationUnitSummary } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, Clock, Plus, Power, Sparkles, Trash2, XCircle } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface ExtracurricularCatalogItem {
    id: number;
    name: string;
    coach_name: string | null;
    description: string | null;
    is_active: boolean;
}

interface StudentExtracurricularRecord {
    id: number;
    participation_note: string | null;
    predicate: string | null;
    description: string | null;
    coach_name_override: string | null;
    status: 'pending' | 'approved' | 'rejected';
    rejection_reason: string | null;
    student: { id: number; nis: string | null; full_name: string; classroom: { name: string } | null } | null;
    education_unit?: { id: number; code: string; name: string } | null;
    extracurricular: { id: number; name: string; coach_name: string | null } | null;
    academic_year?: { id: number; name: string } | null;
    semester?: { id: number; name: string } | null;
    reviewed_by_user?: { id: number; name: string } | null;
}

interface ExtracurricularsPageProps {
    units: EducationUnitSummary[];
    isFoundationAdmin: boolean;
    academicYears: Array<{
        id: number;
        name: string;
        semesters: Array<{ id: number; name: string }>;
    }>;
    classrooms: Array<{ id: number; name: string; academic_year: string }>;
    students: Array<{ id: number; nis: string | null; full_name: string }>;
    extracurriculars: ExtracurricularCatalogItem[];
    records: StudentExtracurricularRecord[];
    pendingCount: number;
    pendingRecords?: StudentExtracurricularRecord[];
    totalPendingCount?: number;
    selection: {
        education_unit_id: string;
        classroom_id: string;
        academic_year_id: string;
        semester_id: string;
        status: string;
    };
    canManageCatalog: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Rapor Peserta Didik', href: '/rapor' },
    { title: 'Ekstrakurikuler', href: '/ekstrakurikuler' },
];

function statusBadge(status: string) {
    if (status === 'approved') {
        return (
            <Badge className="border-0 bg-emerald-600 text-white">
                <CheckCircle2 className="mr-1 h-3 w-3" /> ACC / Disetujui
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
            <Clock className="mr-1 h-3 w-3" /> Menunggu ACC
        </Badge>
    );
}

export default function ExtracurricularsPage({
    units,
    isFoundationAdmin,
    academicYears,
    classrooms,
    students,
    extracurriculars,
    records,
    pendingCount,
    pendingRecords = [],
    totalPendingCount,
    selection,
    canManageCatalog,
}: ExtracurricularsPageProps) {
    const activePendingTotal = totalPendingCount ?? pendingCount;
    const [unitId, setUnitId] = useState(selection.education_unit_id);
    const [classroomId, setClassroomId] = useState(selection.classroom_id || 'all');
    const [yearId, setYearId] = useState(selection.academic_year_id);
    const [semesterId, setSemesterId] = useState(selection.semester_id);
    const [statusFilter, setStatusFilter] = useState(selection.status || 'all');
    const [rejectingId, setRejectingId] = useState<number | null>(null);
    const [rejectReason, setRejectReason] = useState('');

    const semesters = academicYears.find((y) => String(y.id) === yearId)?.semesters ?? [];

    const catalogForm = useForm({
        education_unit_id: unitId,
        name: '',
        coach_name: '',
        description: '',
    });

    const recordForm = useForm({
        student_id: students[0]?.id ? String(students[0].id) : '',
        extracurricular_id: extracurriculars.find((e) => e.is_active)?.id
            ? String(extracurriculars.find((e) => e.is_active)?.id)
            : '',
        academic_year_id: yearId,
        semester_id: semesterId,
        participation_note: '',
        predicate: '',
        description: '',
        coach_name_override: '',
    });

    const applySelection = (overrides: Record<string, string | undefined> = {}) => {
        const next = {
            education_unit_id: unitId,
            classroom_id: classroomId,
            academic_year_id: yearId,
            semester_id: semesterId,
            status: statusFilter,
            ...overrides,
        };

        router.get(
            route('extracurriculars.index'),
            {
                education_unit_id: next.education_unit_id || undefined,
                classroom_id: next.classroom_id && next.classroom_id !== 'all' ? next.classroom_id : undefined,
                academic_year_id: next.academic_year_id || undefined,
                semester_id: next.semester_id || undefined,
                status: next.status && next.status !== 'all' ? next.status : undefined,
            },
            { preserveState: false }
        );
    };

    const submitCatalog: FormEventHandler = (e) => {
        e.preventDefault();
        catalogForm.transform((d) => ({ ...d, education_unit_id: unitId }));
        catalogForm.post(route('extracurriculars.catalog.store'), {
            preserveScroll: true,
            onSuccess: () => catalogForm.reset('name', 'coach_name', 'description'),
        });
    };

    const submitRecord: FormEventHandler = (e) => {
        e.preventDefault();
        recordForm.transform((d) => ({
            ...d,
            academic_year_id: yearId,
            semester_id: semesterId,
        }));
        recordForm.post(route('extracurriculars.records.store'), {
            preserveScroll: true,
            onSuccess: () => recordForm.reset('participation_note', 'predicate', 'description', 'coach_name_override'),
        });
    };

    const approveRecord = (rec: StudentExtracurricularRecord) => {
        router.patch(
            route('extracurriculars.records.review', rec.id),
            {
                decision: 'approved',
                participation_note: rec.participation_note || 'Aktif mengikuti kegiatan',
                predicate: rec.predicate || 'Baik (B)',
            },
            { preserveScroll: true }
        );
    };

    const rejectRecord = (recId: number) => {
        if (!rejectReason.trim()) return;
        router.patch(
            route('extracurriculars.records.review', recId),
            {
                decision: 'rejected',
                rejection_reason: rejectReason.trim(),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setRejectingId(null);
                    setRejectReason('');
                },
            }
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Kegiatan Ekstrakurikuler & Persetujuan" />

            <div className="flex flex-1 flex-col gap-5 p-4 sm:gap-6 md:p-6">
                <FlashBanner />

                <RoleHeroBanner
                    badges={
                        <>
                            <Badge className="flex items-center gap-1.5 border-0 bg-white/20 text-white backdrop-blur-xs">
                                <Sparkles className="h-3.5 w-3.5" />
                                <span>Kegiatan Ekstrakurikuler &amp; ACC Pembina</span>
                            </Badge>
                            {activePendingTotal > 0 && (
                                <Badge className="border-0 bg-amber-400 text-amber-950">
                                    {activePendingTotal} Menunggu ACC Guru
                                </Badge>
                            )}
                        </>
                    }
                    title="Ekstrakurikuler & Persetujuan Peserta"
                    description="Kelola katalog ekstrakurikuler unit, ACC pendaftaran siswa yang masih pending, serta nilai predikat yang otomatis masuk ke rapor."
                    actions={
                        <Button
                            asChild
                            variant="secondary"
                            className="w-full rounded-xl bg-white/95 text-[#0F2D4A] hover:bg-white sm:w-auto"
                        >
                            <Link href={route('report-cards.index')}>
                                <ArrowLeft className="mr-2 h-4 w-4 text-[#08A9E8]" />
                                Kembali ke Modul Rapor
                            </Link>
                        </Button>
                    }
                />

                {/* Panel Khusus Approval Pengajuan Ekstrakurikuler Lintas Unit */}
                <Card className={activePendingTotal > 0 ? 'border-amber-300 bg-amber-50/30 dark:border-amber-800/70 dark:bg-amber-950/20' : ''}>
                    <CardHeader className="pb-3">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <CardTitle className="flex items-center gap-2 text-base text-[#12618F] dark:text-sky-200">
                                    <Clock className="h-4 w-4 text-amber-600" />
                                    <span>Approval Pengajuan Ekstrakurikuler ({activePendingTotal} Menunggu ACC)</span>
                                </CardTitle>
                                <CardDescription>
                                    Seluruh pengajuan ekstrakurikuler siswa dari semua unit/periode yang masih menunggu persetujuan admin atau guru pembina.
                                </CardDescription>
                            </div>
                            {activePendingTotal > 0 && (
                                <Badge className="bg-amber-500 text-white">{activePendingTotal} Pending</Badge>
                            )}
                        </div>
                    </CardHeader>
                    <CardContent>
                        {pendingRecords.length === 0 ? (
                            <p className="rounded-lg border border-dashed py-4 text-center text-sm text-muted-foreground">
                                Tidak ada pengajuan ekstrakurikuler baru yang menunggu persetujuan saat ini.
                            </p>
                        ) : (
                            <div className="overflow-x-auto rounded-lg border bg-white dark:bg-slate-950">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Siswa</TableHead>
                                            <TableHead>Unit &amp; Kelas</TableHead>
                                            <TableHead>Ekstrakurikuler</TableHead>
                                            <TableHead>Catatan Siswa</TableHead>
                                            <TableHead className="text-right">Approval</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {pendingRecords.map((rec) => (
                                            <TableRow key={`pending-${rec.id}`}>
                                                <TableCell>
                                                    <p className="font-semibold">{rec.student?.full_name ?? '-'}</p>
                                                    <p className="text-xs text-muted-foreground">
                                                        NIS: {rec.student?.nis ?? '-'}
                                                    </p>
                                                </TableCell>
                                                <TableCell className="text-xs">
                                                    <p className="font-medium">
                                                        {rec.education_unit?.code ?? '-'} • {rec.student?.classroom?.name ?? '-'}
                                                    </p>
                                                    <p className="text-muted-foreground">
                                                        {rec.academic_year?.name ?? '-'} • {rec.semester?.name ?? '-'}
                                                    </p>
                                                </TableCell>
                                                <TableCell className="font-medium">
                                                    {rec.extracurricular?.name ?? '-'}
                                                </TableCell>
                                                <TableCell className="text-xs text-muted-foreground">
                                                    {rec.participation_note || '-'}
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    <div className="flex flex-wrap justify-end gap-1.5">
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            className="bg-emerald-600 text-white hover:bg-emerald-700"
                                                            onClick={() => approveRecord(rec)}
                                                        >
                                                            <CheckCircle2 className="mr-1 h-3.5 w-3.5" />
                                                            ACC
                                                        </Button>
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            className="border-rose-200 text-rose-700 hover:bg-rose-50"
                                                            onClick={() => {
                                                                setRejectingId(rec.id);
                                                                setRejectReason('');
                                                            }}
                                                        >
                                                            <XCircle className="mr-1 h-3.5 w-3.5" />
                                                            Tolak
                                                        </Button>
                                                    </div>
                                                    {rejectingId === rec.id && (
                                                        <div className="mt-2 flex flex-col gap-1.5 text-left">
                                                            <Input
                                                                value={rejectReason}
                                                                onChange={(e) => setRejectReason(e.target.value)}
                                                                placeholder="Alasan penolakan..."
                                                                className="h-8 text-xs"
                                                            />
                                                            <div className="flex justify-end gap-1.5">
                                                                <Button
                                                                    type="button"
                                                                    size="sm"
                                                                    variant="destructive"
                                                                    className="h-7 text-xs"
                                                                    onClick={() => rejectRecord(rec.id)}
                                                                >
                                                                    Kirim Penolakan
                                                                </Button>
                                                                <Button
                                                                    type="button"
                                                                    size="sm"
                                                                    variant="ghost"
                                                                    className="h-7 text-xs"
                                                                    onClick={() => setRejectingId(null)}
                                                                >
                                                                    Batal
                                                                </Button>
                                                            </div>
                                                        </div>
                                                    )}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardContent className="grid grid-cols-1 gap-3.5 pt-5 sm:grid-cols-2 lg:grid-cols-5">
                        {isFoundationAdmin && (
                            <div className="space-y-1.5">
                                <Label>Unit Sekolah</Label>
                                <Select
                                    value={unitId}
                                    onValueChange={(v) => {
                                        setUnitId(v);
                                        setClassroomId('all');
                                        applySelection({ education_unit_id: v, classroom_id: 'all' });
                                    }}
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {units.map((u) => (
                                            <SelectItem key={u.id} value={String(u.id)}>
                                                {u.code} — {u.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                        )}

                        <div className="space-y-1.5">
                            <Label>Kelas</Label>
                            <Select
                                value={classroomId}
                                onValueChange={(v) => {
                                    setClassroomId(v);
                                    applySelection({ classroom_id: v });
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Semua Kelas" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Semua Kelas</SelectItem>
                                    {classrooms.map((c) => (
                                        <SelectItem key={c.id} value={String(c.id)}>
                                            {c.name} ({c.academic_year})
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
                                    const firstSem = academicYears.find((y) => String(y.id) === v)?.semesters[0]?.id;
                                    const nextSem = firstSem ? String(firstSem) : '';
                                    setSemesterId(nextSem);
                                    applySelection({ academic_year_id: v, semester_id: nextSem });
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue />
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
                                    applySelection({ semester_id: v });
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue />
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

                        <div className="space-y-1.5">
                            <Label>Status ACC</Label>
                            <Select
                                value={statusFilter}
                                onValueChange={(v) => {
                                    setStatusFilter(v);
                                    applySelection({ status: v });
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Semua Status</SelectItem>
                                    <SelectItem value="pending">Menunggu ACC</SelectItem>
                                    <SelectItem value="approved">Sudah ACC</SelectItem>
                                    <SelectItem value="rejected">Ditolak</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </CardContent>
                </Card>

                {/* Tabel Pendaftaran & ACC Siswa */}
                <Card>
                    <CardHeader>
                        <CardTitle className="text-lg text-[#12618F] dark:text-sky-200">
                            Daftar Permintaan &amp; Keikutsertaan Ekstrakurikuler Siswa
                        </CardTitle>
                        <CardDescription>
                            Permintaan siswa berstatus <strong>Menunggu ACC</strong> dapat langsung disetujui (ACC) atau
                            ditolak oleh guru/pembina. Hanya kegiatan berstatus ACC yang tampil pada rapor.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        {records.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                Belum ada catatan pendaftaran atau keikutsertaan ekstrakurikuler pada filter ini.
                            </p>
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Siswa</TableHead>
                                        <TableHead>Ekstrakurikuler</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead>Predikat &amp; Keterangan</TableHead>
                                        <TableHead className="text-right">Aksi Guru / Pembina</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {records.map((rec) => (
                                        <TableRow key={rec.id}>
                                            <TableCell>
                                                <p className="font-semibold">{rec.student?.full_name ?? '-'}</p>
                                                <p className="text-xs text-muted-foreground">
                                                    {rec.student?.classroom?.name ?? '-'} • NIS:{' '}
                                                    {rec.student?.nis ?? '-'}
                                                </p>
                                            </TableCell>
                                            <TableCell className="font-medium">
                                                {rec.extracurricular?.name ?? '-'}
                                            </TableCell>
                                            <TableCell>
                                                {statusBadge(rec.status)}
                                                {rec.reviewed_by_user && (
                                                    <p className="mt-0.5 text-[11px] text-muted-foreground">
                                                        Oleh: {rec.reviewed_by_user.name}
                                                    </p>
                                                )}
                                            </TableCell>
                                            <TableCell className="text-xs">
                                                <p className="font-semibold">{rec.predicate || '-'}</p>
                                                <p className="text-muted-foreground">
                                                    {rec.description || rec.participation_note || '-'}
                                                </p>
                                                {rec.rejection_reason && (
                                                    <p className="text-rose-600">Alasan: {rec.rejection_reason}</p>
                                                )}
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <div className="flex flex-wrap justify-end gap-1.5">
                                                    {rec.status === 'pending' && (
                                                        <>
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                className="bg-emerald-600 text-white hover:bg-emerald-700"
                                                                onClick={() => approveRecord(rec)}
                                                            >
                                                                <CheckCircle2 className="mr-1 h-3.5 w-3.5" />
                                                                ACC
                                                            </Button>
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="outline"
                                                                className="border-rose-200 text-rose-700 hover:bg-rose-50"
                                                                onClick={() => {
                                                                    setRejectingId(rec.id);
                                                                    setRejectReason('');
                                                                }}
                                                            >
                                                                <XCircle className="mr-1 h-3.5 w-3.5" />
                                                                Tolak
                                                            </Button>
                                                        </>
                                                    )}
                                                    <Button
                                                        type="button"
                                                        size="icon"
                                                        variant="ghost"
                                                        onClick={() =>
                                                            router.delete(
                                                                route('extracurriculars.records.destroy', rec.id),
                                                                { preserveScroll: true }
                                                            )
                                                        }
                                                    >
                                                        <Trash2 className="h-4 w-4 text-rose-500" />
                                                    </Button>
                                                </div>

                                                {rejectingId === rec.id && (
                                                    <div className="mt-2 flex items-center gap-1.5">
                                                        <Input
                                                            value={rejectReason}
                                                            onChange={(e) => setRejectReason(e.target.value)}
                                                            placeholder="Alasan penolakan..."
                                                            className="h-8 text-xs"
                                                        />
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="destructive"
                                                            onClick={() => rejectRecord(rec.id)}
                                                        >
                                                            Kirim
                                                        </Button>
                                                    </div>
                                                )}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}
                    </CardContent>
                </Card>

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <Card className="lg:col-span-2">
                        <CardHeader>
                            <CardTitle className="text-lg text-[#12618F] dark:text-sky-200">
                                Input / Perbarui Nilai Ekstrakurikuler (Langsung ACC)
                            </CardTitle>
                            <CardDescription>
                                Guru atau admin dapat memasukkan nilai &amp; predikat ekstrakurikuler secara langsung.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={submitRecord} className="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                                <div className="space-y-1.5">
                                    <Label>Siswa</Label>
                                    <Select
                                        value={recordForm.data.student_id}
                                        onValueChange={(v) => recordForm.setData('student_id', v)}
                                    >
                                        <SelectTrigger>
                                            <SelectValue placeholder="Pilih siswa" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {students.map((st) => (
                                                <SelectItem key={st.id} value={String(st.id)}>
                                                    {st.full_name} {st.nis ? `(${st.nis})` : ''}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={recordForm.errors.student_id} />
                                </div>

                                <div className="space-y-1.5">
                                    <Label>Kegiatan Ekstrakurikuler</Label>
                                    <Select
                                        value={recordForm.data.extracurricular_id}
                                        onValueChange={(v) => recordForm.setData('extracurricular_id', v)}
                                    >
                                        <SelectTrigger>
                                            <SelectValue placeholder="Pilih ekstrakurikuler" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {extracurriculars
                                                .filter((e) => e.is_active)
                                                .map((ex) => (
                                                    <SelectItem key={ex.id} value={String(ex.id)}>
                                                        {ex.name}
                                                    </SelectItem>
                                                ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={recordForm.errors.extracurricular_id} />
                                </div>

                                <div className="space-y-1.5">
                                    <Label>Keterangan Keikutsertaan</Label>
                                    <Input
                                        value={recordForm.data.participation_note}
                                        onChange={(e) => recordForm.setData('participation_note', e.target.value)}
                                        placeholder="Mis. Aktif mengikuti latihan rutin"
                                    />
                                </div>

                                <div className="space-y-1.5">
                                    <Label>Predikat / Nilai</Label>
                                    <Input
                                        value={recordForm.data.predicate}
                                        onChange={(e) => recordForm.setData('predicate', e.target.value)}
                                        placeholder="Mis. Sangat Baik (A)"
                                    />
                                </div>

                                <div className="space-y-1.5 sm:col-span-2">
                                    <Label>Deskripsi Perkembangan</Label>
                                    <Input
                                        value={recordForm.data.description}
                                        onChange={(e) => recordForm.setData('description', e.target.value)}
                                        placeholder="Uraikan perkembangan sikap, keterampilan, dan capaian kegiatan..."
                                    />
                                </div>

                                <div className="sm:col-span-2">
                                    <Button
                                        type="submit"
                                        disabled={
                                            recordForm.processing ||
                                            !recordForm.data.student_id ||
                                            !recordForm.data.extracurricular_id
                                        }
                                        className="bg-[#08A9E8] text-white hover:bg-[#12618F]"
                                    >
                                        <Plus className="mr-2 h-4 w-4" />
                                        Simpan &amp; ACC Ekstrakurikuler
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base text-[#12618F] dark:text-sky-200">
                                Daftar Ekstrakurikuler Unit
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3 text-xs">
                            <div className="space-y-2">
                                {extracurriculars.map((ex) => (
                                    <div
                                        key={ex.id}
                                        className="flex items-center justify-between gap-2 rounded-xl border border-[#DDF4FF] p-2.5"
                                    >
                                        <div className="min-w-0">
                                            <p className="truncate font-semibold text-[#0F2D4A]">{ex.name}</p>
                                            <p className="truncate text-muted-foreground">
                                                Pembina: {ex.coach_name || '-'}
                                            </p>
                                        </div>
                                        <div className="flex items-center gap-1.5">
                                            <Badge variant={ex.is_active ? 'default' : 'outline'}>
                                                {ex.is_active ? 'Aktif' : 'Nonaktif'}
                                            </Badge>
                                            {canManageCatalog && (
                                                <Button
                                                    type="button"
                                                    size="icon"
                                                    variant="ghost"
                                                    className="h-7 w-7"
                                                    onClick={() =>
                                                        router.patch(route('extracurriculars.catalog.toggle', ex.id))
                                                    }
                                                >
                                                    <Power className="h-3.5 w-3.5" />
                                                </Button>
                                            )}
                                        </div>
                                    </div>
                                ))}
                            </div>

                            {canManageCatalog && (
                                <form onSubmit={submitCatalog} className="space-y-2 border-t pt-3">
                                    <p className="font-semibold text-[#12618F]">Tambah Kegiatan Baru</p>
                                    <Input
                                        value={catalogForm.data.name}
                                        onChange={(e) => catalogForm.setData('name', e.target.value)}
                                        placeholder="Nama ekstrakurikuler (mis. Bola Voli)"
                                        required
                                    />
                                    <Input
                                        value={catalogForm.data.coach_name}
                                        onChange={(e) => catalogForm.setData('coach_name', e.target.value)}
                                        placeholder="Nama pembina"
                                    />
                                    <Button type="submit" size="sm" variant="outline" className="w-full">
                                        Tambah ke Katalog Unit
                                    </Button>
                                </form>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
