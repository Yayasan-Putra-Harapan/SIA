import { AttendanceStatusBadge, attendanceStatusLabel } from '@/components/attendance/attendance-status-badge';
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
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, CalendarCheck2, History, Save } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface AttendanceHistoryItem {
    id: number;
    previous_status: string | null;
    new_status: string;
    previous_notes: string | null;
    new_notes: string | null;
    reason: string | null;
    created_at: string;
    changed_by_user: { id: number; name: string } | null;
}

interface AttendanceShowProps {
    attendance: {
        id: number;
        attendance_date: string;
        session_type: string;
        status: string;
        notes: string | null;
        student: { id: number; nis: string | null; nisn: string | null; full_name: string };
        education_unit: { id: number; code: string; name: string };
        classroom: { id: number; name: string; academic_year: string };
        academic_year: { id: number; name: string };
        semester: { id: number; type: string; name: string };
        teacher: { id: number; full_name: string } | null;
        recorded_by_user: { id: number; name: string } | null;
        histories: AttendanceHistoryItem[];
    };
    statusOptions: Array<{ value: string; label: string }>;
    canEdit: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Daftar Absensi Siswa', href: '/absensi' },
    { title: 'Detail & Riwayat Absensi', href: '#' },
];

export default function AttendanceShow({ attendance, statusOptions, canEdit }: AttendanceShowProps) {
    const [confirmOpen, setConfirmOpen] = useState(false);

    const { data, setData, put, processing, errors } = useForm({
        status: attendance.status,
        notes: attendance.notes ?? '',
        reason: '',
    });

    const handleSubmit: FormEventHandler = (e) => {
        e.preventDefault();
        setConfirmOpen(true);
    };

    const handleConfirm = () => {
        put(route('attendance.update', attendance.id), {
            preserveScroll: true,
            onSuccess: () => {
                setConfirmOpen(false);
                setData('reason', '');
            },
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Detail Absensi — ${attendance.student.full_name}`} />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <FlashBanner />

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="flex items-center gap-2 text-2xl font-bold text-slate-900 dark:text-slate-100">
                            <CalendarCheck2 className="h-6 w-6 text-sky-600" />
                            <span>Detail Kehadiran Siswa</span>
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {attendance.student.full_name} (NIS: {attendance.student.nis ?? '-'}) — Tanggal{' '}
                            {attendance.attendance_date}
                        </p>
                    </div>

                    <Button asChild variant="outline">
                        <Link href={route('attendance.index')}>
                            <ArrowLeft className="mr-2 h-4 w-4" />
                            Kembali ke Daftar
                        </Link>
                    </Button>
                </div>

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <Card className="rounded-xl border-sky-100 shadow-xs lg:col-span-1 dark:border-sky-900/50">
                        <CardHeader>
                            <CardTitle className="text-base">Informasi Catatan Absensi</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3 text-sm">
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Status Saat Ini</span>
                                <AttendanceStatusBadge status={attendance.status} />
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Tanggal</span>
                                <span className="font-medium">{attendance.attendance_date}</span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Unit Pendidikan</span>
                                <span className="font-medium">{attendance.education_unit.name}</span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Kelas</span>
                                <span className="font-medium">{attendance.classroom.name}</span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Tahun Ajaran</span>
                                <span className="font-medium">{attendance.academic_year.name}</span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Semester</span>
                                <span className="font-medium">{attendance.semester.name}</span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Dicatat Oleh</span>
                                <span className="font-medium">{attendance.recorded_by_user?.name ?? '-'}</span>
                            </div>
                            <div>
                                <span className="text-muted-foreground">Catatan:</span>
                                <p className="mt-1 rounded-lg bg-sky-50/50 p-2.5 text-xs dark:bg-slate-900">
                                    {attendance.notes || 'Tidak ada catatan tambahan.'}
                                </p>
                            </div>
                        </CardContent>
                    </Card>

                    <Card className="rounded-xl border-sky-100 shadow-xs lg:col-span-2 dark:border-sky-900/50">
                        <CardHeader>
                            <CardTitle className="text-base">Perbarui Status Kehadiran</CardTitle>
                            <CardDescription>
                                Setiap perubahan status kehadiran tercatat otomatis ke log riwayat audit.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {!canEdit ? (
                                <Badge variant="outline">Mode Hanya Baca</Badge>
                            ) : (
                                <form onSubmit={handleSubmit} className="space-y-4">
                                    <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                                        <div className="space-y-1.5">
                                            <Label>Status Kehadiran</Label>
                                            <Select
                                                value={data.status}
                                                onValueChange={(value) => setData('status', value)}
                                            >
                                                <SelectTrigger>
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    {statusOptions.map((opt) => (
                                                        <SelectItem key={opt.value} value={opt.value}>
                                                            {opt.label}
                                                        </SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                            <InputError message={errors.status} />
                                        </div>

                                        <div className="space-y-1.5">
                                            <Label htmlFor="edit-notes">Catatan</Label>
                                            <Input
                                                id="edit-notes"
                                                placeholder="Contoh: Surat keterangan dokter diterima"
                                                value={data.notes}
                                                onChange={(e) => setData('notes', e.target.value)}
                                            />
                                            <InputError message={errors.notes} />
                                        </div>
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="edit-reason">Alasan Perubahan</Label>
                                        <Input
                                            id="edit-reason"
                                            placeholder="Contoh: Koreksi status berdasarkan konfirmasi orang tua"
                                            value={data.reason}
                                            onChange={(e) => setData('reason', e.target.value)}
                                        />
                                        <InputError message={errors.reason} />
                                    </div>

                                    <Button type="submit" disabled={processing} className="bg-sky-600 text-white hover:bg-sky-700">
                                        <Save className="mr-2 h-4 w-4" />
                                        Simpan Perubahan
                                    </Button>
                                </form>
                            )}
                        </CardContent>
                    </Card>
                </div>

                <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2 text-base">
                            <History className="h-5 w-5 text-sky-600" />
                            <span>Riwayat Audit Perubahan ({attendance.histories.length})</span>
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        {attendance.histories.length === 0 ? (
                            <p className="text-sm text-muted-foreground">Belum ada riwayat perubahan untuk catatan ini.</p>
                        ) : (
                            <div className="overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow className="bg-sky-50/60 dark:bg-slate-900/60">
                                            <TableHead>Waktu</TableHead>
                                            <TableHead>Status Lama</TableHead>
                                            <TableHead>Status Baru</TableHead>
                                            <TableHead>Catatan Baru</TableHead>
                                            <TableHead>Alasan</TableHead>
                                            <TableHead>Diubah Oleh</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {attendance.histories.map((item) => (
                                            <TableRow key={item.id}>
                                                <TableCell className="text-xs whitespace-nowrap">
                                                    {new Date(item.created_at).toLocaleString('id-ID')}
                                                </TableCell>
                                                <TableCell>
                                                    {item.previous_status ? (
                                                        <AttendanceStatusBadge status={item.previous_status} />
                                                    ) : (
                                                        <span className="text-xs text-muted-foreground">Awal</span>
                                                    )}
                                                </TableCell>
                                                <TableCell>
                                                    <AttendanceStatusBadge status={item.new_status} />
                                                </TableCell>
                                                <TableCell className="text-xs">{item.new_notes || '-'}</TableCell>
                                                <TableCell className="text-xs">{item.reason || '-'}</TableCell>
                                                <TableCell className="text-xs font-medium">
                                                    {item.changed_by_user?.name ?? '-'}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                        )}
                    </CardContent>
                </Card>

                <ConfirmDialog
                    open={confirmOpen}
                    onOpenChange={setConfirmOpen}
                    title="Konfirmasi Perubahan Absensi"
                    description={`Ubah status kehadiran ${attendance.student.full_name} pada ${attendance.attendance_date} menjadi "${attendanceStatusLabel(data.status)}"?`}
                    confirmLabel="Ya, Perbarui"
                    processing={processing}
                    onConfirm={handleConfirm}
                />
            </div>
        </AppLayout>
    );
}
