import { LegalizationStatusBadge } from '@/components/alumni/legalization-status-badge';
import InputError from '@/components/input-error';
import { FlashBanner } from '@/components/master-data/flash-banner';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Download, History, Save } from 'lucide-react';
import { FormEventHandler } from 'react';

interface LegalizationAdminShowProps {
    legalization: {
        id: number;
        request_number: string;
        purpose: string;
        quantity: number;
        status: string;
        admin_notes: string | null;
        rejection_reason: string | null;
        supporting_file_path: string | null;
        supporting_file_name: string | null;
        result_file_path: string | null;
        result_file_name: string | null;
        submitted_at: string;
        alumnus: {
            id: number;
            full_name: string | null;
            nis: string | null;
            nisn: string | null;
            graduation_year: string | null;
            phone: string | null;
        } | null;
        education_unit: { code: string; name: string } | null;
        document_type: { code: string; name: string } | null;
        histories: Array<{
            id: number;
            previous_status: string | null;
            new_status: string;
            notes: string | null;
            created_at: string;
            changed_by_user: { name: string } | null;
        }>;
    };
    statusOptions: Array<{ value: string; label: string }>;
    canProcess: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Permohonan Legalisasi', href: '/kelola-alumni/legalisasi' },
    { title: 'Proses Permohonan', href: '#' },
];

export default function LegalizationAdminShow({
    legalization,
    statusOptions,
    canProcess,
}: LegalizationAdminShowProps) {
    const { data, setData, post, processing, errors } = useForm({
        status: legalization.status,
        admin_notes: legalization.admin_notes ?? '',
        rejection_reason: legalization.rejection_reason ?? '',
        result_file: null as File | null,
    });

    const handleSubmit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('alumni-admin.legalization.process', legalization.id), {
            forceFormData: true,
            preserveScroll: true,
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Proses ${legalization.request_number}`} />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <FlashBanner />

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold text-slate-900 dark:text-slate-100">
                            {legalization.request_number}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {legalization.alumnus?.full_name} ({legalization.education_unit?.code}) •{' '}
                            {legalization.document_type?.name} ({legalization.quantity} lembar)
                        </p>
                    </div>
                    <Button asChild variant="outline">
                        <Link href={route('alumni-admin.legalization.index')}>
                            <ArrowLeft className="mr-2 h-4 w-4" />
                            Kembali
                        </Link>
                    </Button>
                </div>

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                    <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                        <CardHeader>
                            <CardTitle className="text-base">Informasi &amp; Berkas Permohonan</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3 text-sm">
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Status Saat Ini</span>
                                <LegalizationStatusBadge status={legalization.status} />
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Pemohon</span>
                                <span className="font-medium">
                                    {legalization.alumnus?.full_name} (NIS: {legalization.alumnus?.nis ?? '-'})
                                </span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Keperluan</span>
                                <span className="font-medium">{legalization.purpose}</span>
                            </div>

                            <div className="space-y-2 border-t pt-3">
                                <div className="flex items-center justify-between rounded-lg border border-sky-100 p-2.5">
                                    <span className="text-xs">
                                        Pendukung: <strong>{legalization.supporting_file_name ?? 'Tidak ada'}</strong>
                                    </span>
                                    {legalization.supporting_file_path && (
                                        <Button asChild size="sm" variant="outline">
                                            <a
                                                href={route('legalization.file', {
                                                    legalizationRequest: legalization.id,
                                                    kind: 'supporting',
                                                })}
                                            >
                                                <Download className="mr-1 h-4 w-4 text-sky-600" />
                                                Unduh
                                            </a>
                                        </Button>
                                    )}
                                </div>
                                <div className="flex items-center justify-between rounded-lg border border-emerald-200 bg-emerald-50/40 p-2.5">
                                    <span className="text-xs">
                                        Hasil Legalisasi:{' '}
                                        <strong>{legalization.result_file_name ?? 'Belum diunggah'}</strong>
                                    </span>
                                    {legalization.result_file_path && (
                                        <Button asChild size="sm" variant="outline">
                                            <a
                                                href={route('legalization.file', {
                                                    legalizationRequest: legalization.id,
                                                    kind: 'result',
                                                })}
                                            >
                                                <Download className="mr-1 h-4 w-4 text-emerald-600" />
                                                Unduh Hasil
                                            </a>
                                        </Button>
                                    )}
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                        <CardHeader>
                            <CardTitle className="text-base">Proses Permohonan</CardTitle>
                            <CardDescription>Perbarui status dan unggah dokumen hasil apabila sudah siap.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            {canProcess && (
                                <form onSubmit={handleSubmit} className="space-y-4">
                                    <div className="space-y-1.5">
                                        <Label>Status Baru</Label>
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

                                    {data.status === 'ditolak' && (
                                        <div className="space-y-1.5">
                                            <Label htmlFor="rejection_reason">Alasan Penolakan (Wajib)</Label>
                                            <Input
                                                id="rejection_reason"
                                                value={data.rejection_reason}
                                                onChange={(e) => setData('rejection_reason', e.target.value)}
                                                placeholder="Contoh: Scan ijazah tidak terbaca dengan jelas"
                                                required
                                            />
                                            <InputError message={errors.rejection_reason} />
                                        </div>
                                    )}

                                    <div className="space-y-1.5">
                                        <Label htmlFor="admin_notes">Catatan Untuk Alumni</Label>
                                        <Input
                                            id="admin_notes"
                                            value={data.admin_notes}
                                            onChange={(e) => setData('admin_notes', e.target.value)}
                                            placeholder="Catatan pengambilan atau verifikasi berkas"
                                        />
                                        <InputError message={errors.admin_notes} />
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="result_file">Unggah Dokumen Hasil Legalisasi (Opsional)</Label>
                                        <Input
                                            id="result_file"
                                            type="file"
                                            accept=".pdf,.jpg,.jpeg,.png"
                                            onChange={(e) => setData('result_file', e.target.files?.[0] ?? null)}
                                        />
                                        <InputError message={errors.result_file} />
                                    </div>

                                    <Button type="submit" disabled={processing} className="bg-sky-600 text-white hover:bg-sky-700">
                                        <Save className="mr-2 h-4 w-4" />
                                        Simpan Pembaruan Status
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
                            <span>Timeline Riwayat Perubahan ({legalization.histories.length})</span>
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <Table>
                            <TableHeader>
                                <TableRow className="bg-sky-50/60 dark:bg-slate-900/60">
                                    <TableHead>Waktu</TableHead>
                                    <TableHead>Status Lama</TableHead>
                                    <TableHead>Status Baru</TableHead>
                                    <TableHead>Catatan</TableHead>
                                    <TableHead>Petugas</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {legalization.histories.map((item) => (
                                    <TableRow key={item.id}>
                                        <TableCell className="text-xs whitespace-nowrap">
                                            {new Date(item.created_at).toLocaleString('id-ID')}
                                        </TableCell>
                                        <TableCell>
                                            {item.previous_status ? (
                                                <LegalizationStatusBadge status={item.previous_status} />
                                            ) : (
                                                <span className="text-xs text-muted-foreground">Awal</span>
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            <LegalizationStatusBadge status={item.new_status} />
                                        </TableCell>
                                        <TableCell className="text-xs">{item.notes || '-'}</TableCell>
                                        <TableCell className="text-xs font-medium">
                                            {item.changed_by_user?.name ?? '-'}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
