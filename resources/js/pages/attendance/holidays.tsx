import InputError from '@/components/input-error';
import { ConfirmDialog } from '@/components/master-data/confirm-dialog';
import { FlashBanner } from '@/components/master-data/flash-banner';
import { PaginationBar } from '@/components/master-data/pagination-bar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type EducationUnitSummary, type PaginatedData } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, CalendarOff, Plus, Trash2 } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface HolidayRow {
    id: number;
    education_unit_id: number | null;
    holiday_date: string;
    type: string;
    title: string;
    notes: string | null;
    education_unit: { id: number; code: string; name: string } | null;
    created_by_user: { id: number; name: string } | null;
}

interface HolidaysPageProps {
    holidays: PaginatedData<HolidayRow>;
    units: EducationUnitSummary[];
    isFoundationAdmin: boolean;
    userUnitId: number | null;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Daftar Absensi Siswa', href: '/absensi' },
    { title: 'Kalender Hari Libur & Non-Efektif', href: '/absensi/kalender' },
];

const HOLIDAY_TYPE_LABELS: Record<string, string> = {
    libur_nasional: 'Libur Nasional',
    libur_sekolah: 'Libur Sekolah',
    kegiatan_non_akademik: 'Kegiatan Non-Akademik',
};

export default function AttendanceHolidays({
    holidays,
    units,
    isFoundationAdmin,
    userUnitId,
}: HolidaysPageProps) {
    const [deleteTarget, setDeleteTarget] = useState<HolidayRow | null>(null);
    const [deleting, setDeleting] = useState(false);

    const { data, setData, post, processing, errors, reset } = useForm({
        education_unit_id: isFoundationAdmin ? '' : String(userUnitId ?? ''),
        holiday_date: '',
        type: 'libur_sekolah',
        title: '',
        notes: '',
    });

    const handleSubmit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('attendance.holidays.store'), {
            preserveScroll: true,
            onSuccess: () => {
                reset('holiday_date', 'title', 'notes');
            },
        });
    };

    const confirmDelete = () => {
        if (!deleteTarget) {
            return;
        }
        setDeleting(true);
        router.delete(route('attendance.holidays.destroy', deleteTarget.id), {
            preserveScroll: true,
            onFinish: () => {
                setDeleting(false);
                setDeleteTarget(null);
            },
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Kalender Hari Libur & Non-Efektif" />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <FlashBanner />

                <div className="flex flex-col justify-between gap-4 rounded-2xl border border-sky-100 bg-gradient-to-r from-sky-50 via-white to-sky-50/70 p-6 shadow-xs md:flex-row md:items-center dark:border-sky-900/50 dark:from-slate-900 dark:via-slate-900 dark:to-sky-950/30">
                    <div className="space-y-1">
                        <div className="flex items-center gap-2 text-sky-700 dark:text-sky-300">
                            <CalendarOff className="h-5 w-5" />
                            <span className="text-xs font-semibold uppercase tracking-wider">Kalender Akademik</span>
                        </div>
                        <h1 className="text-2xl font-bold tracking-tight text-slate-900 dark:text-slate-100">
                            Hari Libur &amp; Tanggal Non-Efektif
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Tanggal yang ditandai pada kalender ini otomatis memblokir pencatatan absensi harian kelas.
                        </p>
                    </div>

                    <Button asChild variant="outline" className="border-sky-200 bg-white hover:bg-sky-50 dark:border-sky-800 dark:bg-slate-900">
                        <Link href={route('attendance.index')}>
                            <ArrowLeft className="mr-2 h-4 w-4" />
                            Daftar Absensi
                        </Link>
                    </Button>
                </div>

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <Card className="rounded-xl border-sky-100 shadow-xs lg:col-span-1 dark:border-sky-900/50">
                        <CardHeader>
                            <CardTitle className="text-base">Tambah Tanggal Non-Efektif</CardTitle>
                            <CardDescription>Tentukan cakupan yayasan atau unit sekolah tertentu.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form
                                onSubmit={handleSubmit}
                                onChange={() => undefined}
                                className="space-y-4"
                            >
                                {isFoundationAdmin && (
                                    <div className="space-y-1.5">
                                        <Label>Cakupan Unit</Label>
                                        <Select
                                            value={data.education_unit_id || 'global'}
                                            onValueChange={(value) =>
                                                setData('education_unit_id', value === 'global' ? '' : value)
                                            }
                                        >
                                            <SelectTrigger>
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="global">Seluruh Unit Yayasan (Global)</SelectItem>
                                                {units.map((unit) => (
                                                    <SelectItem key={unit.id} value={String(unit.id)}>
                                                        {unit.code} - {unit.name}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        <InputError message={errors.education_unit_id} />
                                    </div>
                                )}

                                <div className="space-y-1.5">
                                    <Label htmlFor="holiday-date">Tanggal</Label>
                                    <Input
                                        id="holiday-date"
                                        type="date"
                                        value={data.holiday_date}
                                        onChange={(e) => setData('holiday_date', e.target.value)}
                                        required
                                    />
                                    <InputError message={errors.holiday_date} />
                                </div>

                                <div className="space-y-1.5">
                                    <Label>Jenis</Label>
                                    <Select value={data.type} onValueChange={(value) => setData('type', value)}>
                                        <SelectTrigger>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {Object.entries(HOLIDAY_TYPE_LABELS).map(([key, label]) => (
                                                <SelectItem key={key} value={key}>
                                                    {label}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.type} />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="holiday-title">Keterangan / Nama Hari Libur</Label>
                                    <Input
                                        id="holiday-title"
                                        placeholder="Contoh: Hari Pendidikan Nasional / Rapat Kerja Guru"
                                        value={data.title}
                                        onChange={(e) => setData('title', e.target.value)}
                                        required
                                    />
                                    <InputError message={errors.title} />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="holiday-notes">Catatan Tambahan (Opsional)</Label>
                                    <Input
                                        id="holiday-notes"
                                        placeholder="Keterangan singkat..."
                                        value={data.notes}
                                        onChange={(e) => setData('notes', e.target.value)}
                                    />
                                </div>

                                <Button type="submit" disabled={processing} className="w-full bg-sky-600 text-white hover:bg-sky-700">
                                    <Plus className="mr-2 h-4 w-4" />
                                    Simpan Hari Non-Efektif
                                </Button>
                            </form>
                        </CardContent>
                    </Card>

                    <Card className="rounded-xl border-sky-100 shadow-xs lg:col-span-2 dark:border-sky-900/50">
                        <CardHeader>
                            <CardTitle className="text-base">Daftar Kalender Libur ({holidays.total})</CardTitle>
                        </CardHeader>
                        <CardContent>
                            {holidays.data.length === 0 ? (
                                <p className="text-sm text-muted-foreground">Belum ada hari libur atau non-efektif yang dicatat.</p>
                            ) : (
                                <div className="overflow-x-auto">
                                    <Table>
                                        <TableHeader>
                                            <TableRow className="bg-sky-50/60 dark:bg-slate-900/60">
                                                <TableHead>Tanggal</TableHead>
                                                <TableHead>Cakupan</TableHead>
                                                <TableHead>Jenis</TableHead>
                                                <TableHead>Keterangan</TableHead>
                                                <TableHead className="text-right">Aksi</TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {holidays.data.map((row) => {
                                                const canDelete =
                                                    isFoundationAdmin ||
                                                    (row.education_unit_id !== null &&
                                                        row.education_unit_id === userUnitId);

                                                return (
                                                    <TableRow key={row.id}>
                                                        <TableCell className="font-medium whitespace-nowrap">
                                                            {row.holiday_date}
                                                        </TableCell>
                                                        <TableCell>
                                                            {row.education_unit ? (
                                                                <Badge variant="outline">{row.education_unit.code}</Badge>
                                                            ) : (
                                                                <Badge className="bg-sky-600 text-white">Yayasan</Badge>
                                                            )}
                                                        </TableCell>
                                                        <TableCell className="text-xs">
                                                            {HOLIDAY_TYPE_LABELS[row.type] ?? row.type}
                                                        </TableCell>
                                                        <TableCell>
                                                            <div className="font-medium">{row.title}</div>
                                                            {row.notes && (
                                                                <div className="text-xs text-muted-foreground">{row.notes}</div>
                                                            )}
                                                        </TableCell>
                                                        <TableCell className="text-right">
                                                            {canDelete && (
                                                                <Button
                                                                    type="button"
                                                                    size="sm"
                                                                    variant="ghost"
                                                                    className="text-rose-600 hover:bg-rose-50 hover:text-rose-700"
                                                                    onClick={() => setDeleteTarget(row)}
                                                                >
                                                                    <Trash2 className="h-4 w-4" />
                                                                </Button>
                                                            )}
                                                        </TableCell>
                                                    </TableRow>
                                                );
                                            })}
                                        </TableBody>
                                    </Table>
                                </div>
                            )}
                            <div className="mt-4">
                                <PaginationBar links={holidays.links} />
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <ConfirmDialog
                    open={deleteTarget !== null}
                    onOpenChange={(open) => {
                        if (!open) setDeleteTarget(null);
                    }}
                    title="Hapus Hari Libur"
                    description={`Hapus "${deleteTarget?.title}" (${deleteTarget?.holiday_date}) dari kalender non-efektif?`}
                    confirmLabel="Ya, Hapus"
                    destructive
                    processing={deleting}
                    onConfirm={confirmDelete}
                />
            </div>
        </AppLayout>
    );
}
