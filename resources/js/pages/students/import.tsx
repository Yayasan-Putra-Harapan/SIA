import InputError from '@/components/input-error';
import { FlashBanner } from '@/components/master-data/flash-banner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, Download, LoaderCircle, Upload } from 'lucide-react';
import { FormEventHandler } from 'react';

interface PreviewRow {
    row_number: number;
    is_valid: boolean;
    errors: string[];
    data: {
        nis: string;
        nisn: string | null;
        full_name: string;
        gender: string;
        unit_code: string;
        academic_year_name: string;
        classroom_name: string;
        status: string;
    };
}

interface ImportPageProps {
    previewRows: PreviewRow[];
    importReport?: {
        succeeded: number;
        failed_count: number;
        failed_rows: Array<{ row_number: number; nis: string; reason: string }>;
    } | null;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Data Siswa', href: '/data-siswa' },
    { title: 'Import CSV Siswa', href: '/data-siswa/import' },
];

export default function StudentImport({ previewRows, importReport }: ImportPageProps) {
    const form = useForm<{ file: File | null }>({
        file: null,
    });

    const handlePreview: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('students.import.preview'), {
            forceFormData: true,
        });
    };

    const validCount = previewRows.filter((r) => r.is_valid).length;
    const invalidCount = previewRows.length - validCount;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Import Data Siswa (CSV)" />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <FlashBanner />

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold text-slate-900 dark:text-slate-100">
                            Import Data Siswa (CSV)
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Unggah file CSV untuk divalidasi dan ditinjau sebelum disimpan ke database.
                        </p>
                    </div>

                    <div className="flex gap-2">
                        <Button asChild variant="outline" className="border-sky-200 hover:bg-sky-50 dark:border-sky-800">
                            <a href={route('students.import.template')}>
                                <Download className="mr-2 h-4 w-4 text-sky-600" />
                                Unduh Template CSV
                            </a>
                        </Button>
                        <Button asChild variant="outline">
                            <Link href={route('students.index')}>
                                <ArrowLeft className="mr-2 h-4 w-4" />
                                Kembali
                            </Link>
                        </Button>
                    </div>
                </div>

                {importReport && (
                    <Card className="rounded-xl border-sky-200 bg-sky-50/70 shadow-xs dark:border-sky-800 dark:bg-sky-950/30">
                        <CardHeader className="pb-2">
                            <CardTitle className="text-base">Laporan Hasil Impor</CardTitle>
                            <CardDescription>
                                Berhasil disimpan: <strong>{importReport.succeeded}</strong> baris • Dilewati/Gagal:{' '}
                                <strong>{importReport.failed_count}</strong> baris.
                            </CardDescription>
                        </CardHeader>
                        {importReport.failed_rows.length > 0 && (
                            <CardContent>
                                <ul className="space-y-1 text-xs text-red-700 dark:text-red-300">
                                    {importReport.failed_rows.map((f, idx) => (
                                        <li key={idx}>
                                            Baris {f.row_number} (NIS {f.nis}): {f.reason}
                                        </li>
                                    ))}
                                </ul>
                            </CardContent>
                        )}
                    </Card>
                )}

                <Card className="max-w-xl rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                    <CardHeader>
                        <CardTitle className="text-lg">1. Unggah File CSV</CardTitle>
                        <CardDescription>
                            Gunakan format CSV sesuai template resmi agar kolom NIS, unit, tahun ajaran, dan kelas
                            terbaca tepat.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={handlePreview} className="space-y-4">
                            <div className="space-y-2">
                                <Label htmlFor="file">File CSV (.csv)</Label>
                                <Input
                                    id="file"
                                    type="file"
                                    accept=".csv,text/csv"
                                    onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)}
                                    required
                                />
                                <InputError message={form.errors.file} />
                            </div>

                            <Button type="submit" className="bg-sky-600 text-white hover:bg-sky-700" disabled={form.processing}>
                                {form.processing ? (
                                    <LoaderCircle className="mr-2 h-4 w-4 animate-spin" />
                                ) : (
                                    <Upload className="mr-2 h-4 w-4" />
                                )}
                                Validasi &amp; Tampilkan Pratinjau
                            </Button>
                        </form>
                    </CardContent>
                </Card>

                {previewRows.length > 0 && (
                    <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                        <CardHeader className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                            <div>
                                <CardTitle className="text-lg">2. Pratinjau Hasil Validasi</CardTitle>
                                <CardDescription>
                                    Total {previewRows.length} baris • Valid: {validCount} • Gagal Validasi:{' '}
                                    {invalidCount}
                                </CardDescription>
                            </div>

                            {validCount > 0 && (
                                <Button
                                    type="button"
                                    className="bg-sky-600 text-white hover:bg-sky-700"
                                    onClick={() => router.post(route('students.import.confirm'))}
                                >
                                    <CheckCircle2 className="mr-2 h-4 w-4" />
                                    Konfirmasi &amp; Impor {validCount} Data Valid
                                </Button>
                            )}
                        </CardHeader>
                        <CardContent>
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Baris</TableHead>
                                        <TableHead>NIS / NISN</TableHead>
                                        <TableHead>Nama</TableHead>
                                        <TableHead>Unit / Kelas</TableHead>
                                        <TableHead>Validasi</TableHead>
                                        <TableHead>Catatan</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {previewRows.map((row) => (
                                        <TableRow key={row.row_number}>
                                            <TableCell>{row.row_number}</TableCell>
                                            <TableCell className="font-mono text-xs">
                                                {row.data.nis || '-'} / {row.data.nisn || '-'}
                                            </TableCell>
                                            <TableCell className="font-medium">{row.data.full_name || '-'}</TableCell>
                                            <TableCell className="text-xs">
                                                {row.data.unit_code || '-'} / {row.data.classroom_name || '-'} (
                                                {row.data.academic_year_name || '-'})
                                            </TableCell>
                                            <TableCell>
                                                <Badge variant={row.is_valid ? 'default' : 'destructive'}>
                                                    {row.is_valid ? 'Valid' : 'Tidak Valid'}
                                                </Badge>
                                            </TableCell>
                                            <TableCell className="text-xs text-red-600 dark:text-red-400">
                                                {row.errors.length > 0 ? row.errors.join(' ') : 'Siap diimpor'}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}
