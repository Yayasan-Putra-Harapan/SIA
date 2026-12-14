import { AttendanceStatusBadge, type AttendanceStatusCode } from '@/components/attendance/attendance-status-badge';
import InputError from '@/components/input-error';
import { ConfirmDialog } from '@/components/master-data/confirm-dialog';
import { FlashBanner } from '@/components/master-data/flash-banner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, CalendarCheck2, CheckCheck, ClipboardList, Info, Save } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface RosterRow {
    student_id: number;
    nis: string | null;
    full_name: string;
    gender: string | null;
    existing_attendance_id: number | null;
    status: string;
    notes: string;
    recorded_by_name: string | null;
}

interface AttendanceInputProps {
    academicYears: Array<{
        id: number;
        name: string;
        is_active: boolean;
        semesters: Array<{ id: number; type: string; name: string; is_active: boolean }>;
    }>;
    classrooms: Array<{
        id: number;
        education_unit_id: number;
        name: string;
        academic_year: string;
        education_unit?: { id: number; code: string; name: string };
    }>;
    selectedClassroom: {
        id: number;
        name: string;
        academic_year: string;
        education_unit?: { id: number; code: string; name: string };
    } | null;
    selection: {
        academic_year_id: number | null;
        semester_id: number | null;
        classroom_id: number | null;
        attendance_date: string;
    };
    holiday: {
        id: number;
        holiday_date: string;
        type: string;
        title: string;
        notes: string | null;
    } | null;
    existingSession: {
        id: number;
        notes: string | null;
        updated_at: string;
    } | null;
    roster: RosterRow[];
    statusOptions: Array<{ value: AttendanceStatusCode; label: string }>;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Daftar Absensi Siswa', href: '/absensi' },
    { title: 'Input Absensi Harian', href: '/absensi/input' },
];

const STATUS_BUTTON_ACTIVE: Record<AttendanceStatusCode, string> = {
    hadir: 'border-emerald-600 bg-emerald-600 text-white hover:bg-emerald-700',
    sakit: 'border-amber-500 bg-amber-500 text-white hover:bg-amber-600',
    izin: 'border-sky-600 bg-sky-600 text-white hover:bg-sky-700',
    alpa: 'border-rose-600 bg-rose-600 text-white hover:bg-rose-700',
};

export default function AttendanceInput({
    academicYears,
    classrooms,
    selectedClassroom,
    selection,
    holiday,
    existingSession,
    roster,
    statusOptions,
}: AttendanceInputProps) {
    const [yearId, setYearId] = useState(selection.academic_year_id ? String(selection.academic_year_id) : '');
    const [semesterId, setSemesterId] = useState(selection.semester_id ? String(selection.semester_id) : '');
    const [classroomId, setClassroomId] = useState(selection.classroom_id ? String(selection.classroom_id) : '');
    const [attendanceDate, setAttendanceDate] = useState(selection.attendance_date || '');
    const [confirmOpen, setConfirmOpen] = useState(false);

    const [rows, setRows] = useState<RosterRow[]>(roster);
    const [sessionNotes, setSessionNotes] = useState(existingSession?.notes ?? '');
    const [reason, setReason] = useState('');

    const { setData, post, processing, errors } = useForm({
        academic_year_id: selection.academic_year_id ?? '',
        semester_id: selection.semester_id ?? '',
        classroom_id: selection.classroom_id ?? '',
        attendance_date: selection.attendance_date,
        session_type: 'harian',
        session_notes: existingSession?.notes ?? '',
        reason: '',
        records: [] as Array<{ student_id: number; status: string; notes: string }>,
    });

    const selectedYear = academicYears.find((y) => String(y.id) === yearId);
    const semesters = selectedYear?.semesters ?? [];

    const loadContext = (nextYear: string, nextSemester: string, nextClass: string, nextDate: string) => {
        router.get(
            route('attendance.input'),
            {
                academic_year_id: nextYear || undefined,
                semester_id: nextSemester || undefined,
                classroom_id: nextClass || undefined,
                attendance_date: nextDate || undefined,
            },
            { preserveState: false }
        );
    };

    const updateRowStatus = (studentId: number, status: string) => {
        setRows((prev) =>
            prev.map((row) => (row.student_id === studentId ? { ...row, status } : row))
        );
    };

    const updateRowNotes = (studentId: number, notes: string) => {
        setRows((prev) =>
            prev.map((row) => (row.student_id === studentId ? { ...row, notes } : row))
        );
    };

    const markAllPresent = () => {
        setRows((prev) => prev.map((row) => ({ ...row, status: 'hadir' })));
    };

    const filledRows = rows.filter((r) => r.status !== '');
    const unfilledCount = rows.length - filledRows.length;
    const hadirCount = rows.filter((r) => r.status === 'hadir').length;
    const sakitCount = rows.filter((r) => r.status === 'sakit').length;
    const izinCount = rows.filter((r) => r.status === 'izin').length;
    const alpaCount = rows.filter((r) => r.status === 'alpa').length;

    const handleOpenConfirm: FormEventHandler = (e) => {
        e.preventDefault();
        if (filledRows.length === 0 || holiday !== null) {
            return;
        }

        setData({
            academic_year_id: selection.academic_year_id ?? yearId,
            semester_id: selection.semester_id ?? semesterId,
            classroom_id: selection.classroom_id ?? classroomId,
            attendance_date: selection.attendance_date,
            session_type: 'harian',
            session_notes: sessionNotes,
            reason,
            records: filledRows.map((row) => ({
                student_id: row.student_id,
                status: row.status,
                notes: row.notes,
            })),
        });
        setConfirmOpen(true);
    };

    const handleConfirmSubmit = () => {
        post(route('attendance.save-bulk'), {
            preserveScroll: true,
            onSuccess: () => setConfirmOpen(false),
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Input Absensi Siswa" />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <FlashBanner />

                <div className="flex flex-col justify-between gap-4 rounded-2xl border border-sky-100 bg-gradient-to-r from-sky-50 via-white to-sky-50/70 p-6 shadow-xs md:flex-row md:items-center dark:border-sky-900/50 dark:from-slate-900 dark:via-slate-900 dark:to-sky-950/30">
                    <div className="space-y-1">
                        <div className="flex items-center gap-2 text-sky-700 dark:text-sky-300">
                            <ClipboardList className="h-5 w-5" />
                            <span className="text-xs font-semibold uppercase tracking-wider">Pencatatan Kehadiran Kelas</span>
                        </div>
                        <h1 className="text-2xl font-bold tracking-tight text-slate-900 dark:text-slate-100">
                            Input Absensi Harian Siswa
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Pilih tahun ajaran, semester, kelas, dan tanggal aktif untuk mencatat kehadiran siswa.
                        </p>
                    </div>
                    <Button asChild variant="outline" className="border-sky-200 bg-white hover:bg-sky-50 dark:border-sky-800 dark:bg-slate-900">
                        <Link href={route('attendance.index')}>
                            <ArrowLeft className="mr-2 h-4 w-4" />
                            Kembali ke Daftar
                        </Link>
                    </Button>
                </div>

                <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                    <CardHeader className="pb-3">
                        <CardTitle className="text-base">Pilih Kelas &amp; Tanggal Absensi</CardTitle>
                        <CardDescription>Daftar siswa aktif akan dimuat sesuai kelas yang dipilih.</CardDescription>
                    </CardHeader>
                    <CardContent className="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-5">
                        <div className="space-y-1.5">
                            <Label>Tahun Ajaran</Label>
                            <Select
                                value={yearId}
                                onValueChange={(value) => {
                                    setYearId(value);
                                    const nextSem = academicYears.find((y) => String(y.id) === value)?.semesters[0]?.id;
                                    const nextSemStr = nextSem ? String(nextSem) : '';
                                    setSemesterId(nextSemStr);
                                    if (classroomId) {
                                        loadContext(value, nextSemStr, classroomId, attendanceDate);
                                    }
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Pilih Tahun" />
                                </SelectTrigger>
                                <SelectContent>
                                    {academicYears.map((year) => (
                                        <SelectItem key={year.id} value={String(year.id)}>
                                            {year.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="space-y-1.5">
                            <Label>Semester</Label>
                            <Select
                                value={semesterId}
                                onValueChange={(value) => {
                                    setSemesterId(value);
                                    if (classroomId) {
                                        loadContext(yearId, value, classroomId, attendanceDate);
                                    }
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Pilih Semester" />
                                </SelectTrigger>
                                <SelectContent>
                                    {semesters.map((semester) => (
                                        <SelectItem key={semester.id} value={String(semester.id)}>
                                            {semester.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="space-y-1.5">
                            <Label>Kelas</Label>
                            <Select
                                value={classroomId}
                                onValueChange={(value) => {
                                    setClassroomId(value);
                                    loadContext(yearId, semesterId, value, attendanceDate);
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Pilih Kelas" />
                                </SelectTrigger>
                                <SelectContent>
                                    {classrooms.map((classroom) => (
                                        <SelectItem key={classroom.id} value={String(classroom.id)}>
                                            {classroom.education_unit?.code ? `[${classroom.education_unit.code}] ` : ''}
                                            {classroom.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="attendance-date">Tanggal Absensi</Label>
                            <Input
                                id="attendance-date"
                                type="date"
                                value={attendanceDate}
                                onChange={(e) => {
                                    setAttendanceDate(e.target.value);
                                    if (classroomId && e.target.value) {
                                        loadContext(yearId, semesterId, classroomId, e.target.value);
                                    }
                                }}
                            />
                        </div>

                        <div className="flex items-end">
                            <Button
                                type="button"
                                className="w-full bg-sky-600 text-white hover:bg-sky-700"
                                disabled={!yearId || !semesterId || !classroomId || !attendanceDate}
                                onClick={() => loadContext(yearId, semesterId, classroomId, attendanceDate)}
                            >
                                Muat Daftar Siswa
                            </Button>
                        </div>
                    </CardContent>
                </Card>

                {holiday && (
                    <Card className="rounded-xl border-amber-300 bg-amber-50/70 shadow-xs dark:border-amber-800 dark:bg-amber-950/30">
                        <CardContent className="flex items-start gap-3 p-4">
                            <AlertTriangle className="mt-0.5 h-5 w-5 shrink-0 text-amber-600" />
                            <div className="space-y-1 text-sm">
                                <p className="font-semibold text-amber-900 dark:text-amber-200">
                                    Tanggal Non-Efektif / Hari Libur: {holiday.title}
                                </p>
                                <p className="text-amber-800 dark:text-amber-300">
                                    Tanggal {selection.attendance_date} tercatat sebagai <strong>{holiday.type}</strong>.
                                    Input absensi diblokir pada hari non-efektif agar perhitungan hari efektif tetap akurat.
                                    {holiday.notes ? ` Catatan: ${holiday.notes}` : ''}
                                </p>
                            </div>
                        </CardContent>
                    </Card>
                )}

                {selectedClassroom && !holiday && (
                    <form onSubmit={handleOpenConfirm} className="space-y-6">
                        <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                            <CardHeader className="flex flex-col justify-between gap-4 border-b border-sky-100 pb-4 md:flex-row md:items-center dark:border-sky-900/50">
                                <div>
                                    <CardTitle className="flex items-center gap-2 text-lg">
                                        <CalendarCheck2 className="h-5 w-5 text-sky-600" />
                                        <span>
                                            {selectedClassroom.name} ({selectedClassroom.education_unit?.code}) —{' '}
                                            {selection.attendance_date}
                                        </span>
                                    </CardTitle>
                                    <CardDescription>
                                        Siswa yang belum dipilih statusnya tetap bertanda <strong>Belum Diisi</strong> dan
                                        tidak akan otomatis dianggap Hadir.
                                    </CardDescription>
                                </div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={markAllPresent}
                                    disabled={rows.length === 0}
                                    className="border-emerald-200 bg-emerald-50/60 text-emerald-700 hover:bg-emerald-100 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300"
                                >
                                    <CheckCheck className="mr-2 h-4 w-4" />
                                    Tandai Semua Hadir
                                </Button>
                            </CardHeader>

                            <CardContent className="space-y-4 pt-4">
                                <div className="flex flex-wrap items-center gap-2 text-xs">
                                    <Badge variant="outline">Total Siswa: {rows.length}</Badge>
                                    <Badge variant="outline" className="border-emerald-200 bg-emerald-50 text-emerald-700">
                                        Hadir: {hadirCount}
                                    </Badge>
                                    <Badge variant="outline" className="border-amber-200 bg-amber-50 text-amber-700">
                                        Sakit: {sakitCount}
                                    </Badge>
                                    <Badge variant="outline" className="border-sky-200 bg-sky-50 text-sky-700">
                                        Izin: {izinCount}
                                    </Badge>
                                    <Badge variant="outline" className="border-rose-200 bg-rose-50 text-rose-700">
                                        Alpa: {alpaCount}
                                    </Badge>
                                    {unfilledCount > 0 && (
                                        <Badge variant="outline" className="border-slate-300 bg-slate-100 text-slate-700">
                                            Belum Diisi: {unfilledCount}
                                        </Badge>
                                    )}
                                </div>

                                <InputError message={errors.attendance_date} />
                                <InputError message={errors.records} />

                                {rows.length === 0 ? (
                                    <div className="rounded-xl border border-dashed border-sky-200 bg-sky-50/40 p-8 text-center text-sm text-muted-foreground">
                                        Tidak ada siswa berstatus aktif pada kelas ini.
                                    </div>
                                ) : (
                                    <div className="overflow-x-auto">
                                        <Table>
                                            <TableHeader>
                                                <TableRow className="bg-sky-50/60 dark:bg-slate-900/60">
                                                    <TableHead className="w-12">No</TableHead>
                                                    <TableHead>Siswa</TableHead>
                                                    <TableHead>Status Saat Ini</TableHead>
                                                    <TableHead>Pilih Status Kehadiran</TableHead>
                                                    <TableHead>Catatan</TableHead>
                                                </TableRow>
                                            </TableHeader>
                                            <TableBody>
                                                {rows.map((row, index) => (
                                                    <TableRow key={row.student_id}>
                                                        <TableCell className="text-muted-foreground">{index + 1}</TableCell>
                                                        <TableCell>
                                                            <div className="font-medium">{row.full_name}</div>
                                                            <div className="text-xs text-muted-foreground">
                                                                NIS: {row.nis ?? '-'}
                                                            </div>
                                                        </TableCell>
                                                        <TableCell>
                                                            <AttendanceStatusBadge status={row.status} />
                                                        </TableCell>
                                                        <TableCell>
                                                            <div className="flex flex-wrap gap-1.5">
                                                                {statusOptions.map((option) => {
                                                                    const active = row.status === option.value;
                                                                    return (
                                                                        <Button
                                                                            key={option.value}
                                                                            type="button"
                                                                            size="sm"
                                                                            variant="outline"
                                                                            className={
                                                                                active
                                                                                    ? STATUS_BUTTON_ACTIVE[option.value]
                                                                                    : 'border-slate-200 hover:bg-slate-100 dark:border-slate-700'
                                                                            }
                                                                            onClick={() =>
                                                                                updateRowStatus(row.student_id, option.value)
                                                                            }
                                                                        >
                                                                            {option.label}
                                                                        </Button>
                                                                    );
                                                                })}
                                                            </div>
                                                        </TableCell>
                                                        <TableCell className="min-w-[200px]">
                                                            <Input
                                                                placeholder="Keterangan singkat (opsional)"
                                                                value={row.notes}
                                                                onChange={(e) =>
                                                                    updateRowNotes(row.student_id, e.target.value)
                                                                }
                                                            />
                                                        </TableCell>
                                                    </TableRow>
                                                ))}
                                            </TableBody>
                                        </Table>
                                    </div>
                                )}

                                {rows.length > 0 && (
                                    <div className="grid grid-cols-1 gap-4 rounded-xl border border-sky-100 bg-sky-50/30 p-4 md:grid-cols-2 dark:border-sky-900/50 dark:bg-slate-900/40">
                                        <div className="space-y-1.5">
                                            <Label htmlFor="session-notes">Catatan Sesi Kelas (Opsional)</Label>
                                            <Input
                                                id="session-notes"
                                                placeholder="Contoh: Kegiatan pembelajaran tatap muka reguler"
                                                value={sessionNotes}
                                                onChange={(e) => setSessionNotes(e.target.value)}
                                            />
                                        </div>
                                        <div className="space-y-1.5">
                                            <Label htmlFor="bulk-reason">Keterangan Perubahan / Log Audit</Label>
                                            <Input
                                                id="bulk-reason"
                                                placeholder="Contoh: Absensi harian wali kelas / pembaruan surat izin"
                                                value={reason}
                                                onChange={(e) => setReason(e.target.value)}
                                            />
                                        </div>
                                        <div className="flex flex-wrap items-center justify-between gap-3 md:col-span-2">
                                            <p className="flex items-center gap-1.5 text-xs text-muted-foreground">
                                                <Info className="h-4 w-4 text-sky-600" />
                                                {filledRows.length} dari {rows.length} siswa siap disimpan.
                                            </p>
                                            <Button
                                                type="submit"
                                                disabled={filledRows.length === 0 || processing}
                                                className="bg-sky-600 text-white hover:bg-sky-700"
                                            >
                                                <Save className="mr-2 h-4 w-4" />
                                                Simpan Absensi ({filledRows.length})
                                            </Button>
                                        </div>
                                    </div>
                                )}
                            </CardContent>
                        </Card>
                    </form>
                )}

                <ConfirmDialog
                    open={confirmOpen}
                    onOpenChange={setConfirmOpen}
                    title="Konfirmasi Penyimpanan Absensi"
                    description={`Simpan ${filledRows.length} catatan kehadiran untuk ${selectedClassroom?.name ?? 'kelas'} pada tanggal ${selection.attendance_date} (Hadir: ${hadirCount}, Sakit: ${sakitCount}, Izin: ${izinCount}, Alpa: ${alpaCount}${unfilledCount > 0 ? `, Belum Diisi: ${unfilledCount} tidak disimpan` : ''})?`}
                    confirmLabel="Ya, Simpan Absensi"
                    processing={processing}
                    onConfirm={handleConfirmSubmit}
                />
            </div>
        </AppLayout>
    );
}
