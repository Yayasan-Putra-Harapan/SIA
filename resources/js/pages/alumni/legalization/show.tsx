import { LegalizationStatusBadge } from '@/components/alumni/legalization-status-badge';
import { FlashBanner } from '@/components/master-data/flash-banner';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Download, FileCheck2, History } from 'lucide-react';

interface HistoryRow {
    id: number;
    previous_status: string | null;
    new_status: string;
    notes: string | null;
    created_at: string;
    changed_by_user: { name: string } | null;
}

interface AlumniLegalizationShowProps {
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
        last_status_changed_at: string;
        document_type: { code: string; name: string } | null;
        education_unit: { code: string; name: string } | null;
        processor: { name: string } | null;
        histories: HistoryRow[];
    };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Layanan Legalisasi', href: '/alumni/legalisasi' },
    { title: 'Detail Permohonan', href: '#' },
];

export default function AlumniLegalizationShow({ legalization }: AlumniLegalizationShowProps) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Permohonan ${legalization.request_number}`} />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <FlashBanner />

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="flex items-center gap-2 text-2xl font-bold text-slate-900 dark:text-slate-100">
                            <FileCheck2 className="h-6 w-6 text-sky-600" />
                            <span>{legalization.request_number}</span>
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {legalization.document_type?.name} — {legalization.education_unit?.name}
                        </p>
                    </div>
                    <Button asChild variant="outline">
                        <Link href={route('alumni.legalization')}>
                            <ArrowLeft className="mr-2 h-4 w-4" />
                            Kembali ke Daftar
                        </Link>
                    </Button>
                </div>

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                    <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                        <CardHeader>
                            <CardTitle className="text-base">Rincian Permohonan</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3 text-sm">
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Status Saat Ini</span>
                                <LegalizationStatusBadge status={legalization.status} />
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Jenis Dokumen</span>
                                <span className="font-medium">{legalization.document_type?.name}</span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Jumlah</span>
                                <span className="font-medium">{legalization.quantity} lembar</span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Keperluan</span>
                                <span className="font-medium">{legalization.purpose}</span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Petugas Pemroses</span>
                                <span className="font-medium">{legalization.processor?.name ?? 'Belum ditugaskan'}</span>
                            </div>
                            {legalization.admin_notes && (
                                <div className="rounded-lg bg-sky-50/70 p-3 text-xs dark:bg-slate-900">
                                    <strong>Catatan Petugas:</strong> {legalization.admin_notes}
                                </div>
                            )}
                            {legalization.rejection_reason && (
                                <div className="rounded-lg border border-rose-200 bg-rose-50/70 p-3 text-xs text-rose-800 dark:border-rose-900 dark:bg-rose-950/30 dark:text-rose-300">
                                    <strong>Alasan Penolakan:</strong> {legalization.rejection_reason}
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                        <CardHeader>
                            <CardTitle className="text-base">Berkas Dokumen (Penyimpanan Privat)</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4 text-sm">
                            <div className="flex items-center justify-between rounded-lg border border-sky-100 p-3">
                                <div>
                                    <p className="font-medium">Dokumen Pendukung Alumni</p>
                                    <p className="text-xs text-muted-foreground">
                                        {legalization.supporting_file_name ?? 'Tidak ada lampiran'}
                                    </p>
                                </div>
                                {legalization.supporting_file_path && (
                                    <Button asChild size="sm" variant="outline">
                                        <a href={route('legalization.file', { legalizationRequest: legalization.id, kind: 'supporting' })}>
                                            <Download className="mr-1 h-4 w-4 text-sky-600" />
                                            Unduh
                                        </a>
                                    </Button>
                                )}
                            </div>

                            <div className="flex items-center justify-between rounded-lg border border-emerald-200 bg-emerald-50/40 p-3 dark:border-emerald-900/60 dark:bg-emerald-950/20">
                                <div>
                                    <p className="font-medium">Dokumen Hasil Legalisasi</p>
                                    <p className="text-xs text-muted-foreground">
                                        {legalization.result_file_name ?? 'Belum tersedia — menunggu unggahan petugas'}
                                    </p>
                                </div>
                                {legalization.result_file_path && (
                                    <Button asChild size="sm" className="bg-emerald-600 text-white hover:bg-emerald-700">
                                        <a href={route('legalization.file', { legalizationRequest: legalization.id, kind: 'result' })}>
                                            <Download className="mr-1 h-4 w-4" />
                                            Unduh Hasil
                                        </a>
                                    </Button>
                                )}
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2 text-base">
                            <History className="h-5 w-5 text-sky-600" />
                            <span>Timeline Perubahan Status ({legalization.histories.length})</span>
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <Table>
                            <TableHeader>
                                <TableRow className="bg-sky-50/60 dark:bg-slate-900/60">
                                    <TableHead>Waktu</TableHead>
                                    <TableHead>Status Sebelumnya</TableHead>
                                    <TableHead>Status Baru</TableHead>
                                    <TableHead>Catatan</TableHead>
                                    <TableHead>Oleh</TableHead>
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
