import InputError from '@/components/input-error';
import { FlashBanner } from '@/components/master-data/flash-banner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Plus, Power } from 'lucide-react';
import { FormEventHandler } from 'react';

interface DocumentTypeItem {
    id: number;
    code: string;
    name: string;
    description: string | null;
    requires_supporting_file: boolean;
    supporting_file_note: string | null;
    max_copies: number;
    is_active: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Permohonan Legalisasi', href: '/kelola-alumni/legalisasi' },
    { title: 'Jenis Dokumen Legalisasi', href: '/kelola-alumni/jenis-dokumen' },
];

export default function LegalizationDocumentTypes({
    documentTypes,
}: {
    documentTypes: DocumentTypeItem[];
}) {
    const { data, setData, post, processing, errors, reset } = useForm({
        code: '',
        name: '',
        description: '',
        requires_supporting_file: true,
        supporting_file_note: '',
        max_copies: '10',
    });

    const handleSubmit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('alumni-admin.document-types.store'), {
            preserveScroll: true,
            onSuccess: () => reset('code', 'name', 'description', 'supporting_file_note'),
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Jenis Dokumen Legalisasi" />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <FlashBanner />

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold text-slate-900 dark:text-slate-100">
                            Konfigurasi Jenis Dokumen Legalisasi
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Atur daftar dokumen dan persyaratan lampiran pendukung untuk permohonan legalisasi alumni.
                        </p>
                    </div>
                    <Button asChild variant="outline">
                        <Link href={route('alumni-admin.legalization.index')}>
                            <ArrowLeft className="mr-2 h-4 w-4" />
                            Kembali
                        </Link>
                    </Button>
                </div>

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <Card className="rounded-xl border-sky-100 shadow-xs lg:col-span-1 dark:border-sky-900/50">
                        <CardHeader>
                            <CardTitle className="text-base">Tambah Jenis Dokumen</CardTitle>
                            <CardDescription>Hanya Admin Yayasan yang dapat mengelola daftar ini.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={handleSubmit} className="space-y-3">
                                <div className="space-y-1">
                                    <Label htmlFor="doc-code">Kode</Label>
                                    <Input
                                        id="doc-code"
                                        placeholder="PIAGAM"
                                        value={data.code}
                                        onChange={(e) => setData('code', e.target.value)}
                                        required
                                    />
                                    <InputError message={errors.code} />
                                </div>
                                <div className="space-y-1">
                                    <Label htmlFor="doc-name">Nama Dokumen</Label>
                                    <Input
                                        id="doc-name"
                                        placeholder="Piagam Penghargaan"
                                        value={data.name}
                                        onChange={(e) => setData('name', e.target.value)}
                                        required
                                    />
                                    <InputError message={errors.name} />
                                </div>
                                <div className="space-y-1">
                                    <Label htmlFor="doc-desc">Deskripsi</Label>
                                    <Input
                                        id="doc-desc"
                                        value={data.description}
                                        onChange={(e) => setData('description', e.target.value)}
                                    />
                                </div>
                                <div className="space-y-1">
                                    <Label htmlFor="doc-max">Maksimal Lembar</Label>
                                    <Input
                                        id="doc-max"
                                        type="number"
                                        min={1}
                                        max={50}
                                        value={data.max_copies}
                                        onChange={(e) => setData('max_copies', e.target.value)}
                                        required
                                    />
                                </div>
                                <Label className="flex items-center gap-2 text-sm font-normal">
                                    <Checkbox
                                        checked={data.requires_supporting_file}
                                        onCheckedChange={(checked) =>
                                            setData('requires_supporting_file', Boolean(checked))
                                        }
                                    />
                                    <span>Wajib unggah dokumen pendukung</span>
                                </Label>
                                <div className="space-y-1">
                                    <Label htmlFor="doc-note">Catatan Persyaratan Berkas</Label>
                                    <Input
                                        id="doc-note"
                                        value={data.supporting_file_note}
                                        onChange={(e) => setData('supporting_file_note', e.target.value)}
                                    />
                                </div>
                                <Button type="submit" disabled={processing} className="w-full bg-sky-600 text-white hover:bg-sky-700">
                                    <Plus className="mr-2 h-4 w-4" />
                                    Tambah Jenis Dokumen
                                </Button>
                            </form>
                        </CardContent>
                    </Card>

                    <Card className="rounded-xl border-sky-100 shadow-xs lg:col-span-2 dark:border-sky-900/50">
                        <CardHeader>
                            <CardTitle className="text-base">Daftar Jenis Dokumen ({documentTypes.length})</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <Table>
                                <TableHeader>
                                    <TableRow className="bg-sky-50/60 dark:bg-slate-900/60">
                                        <TableHead>Kode</TableHead>
                                        <TableHead>Nama &amp; Ketentuan</TableHead>
                                        <TableHead>Maks. Lembar</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead className="text-right">Aksi</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {documentTypes.map((row) => (
                                        <TableRow key={row.id}>
                                            <TableCell className="font-mono text-xs">{row.code}</TableCell>
                                            <TableCell>
                                                <div className="font-medium">{row.name}</div>
                                                <div className="text-xs text-muted-foreground">
                                                    {row.requires_supporting_file
                                                        ? 'Wajib lampiran pendukung'
                                                        : 'Lampiran opsional'}
                                                </div>
                                            </TableCell>
                                            <TableCell>{row.max_copies}</TableCell>
                                            <TableCell>
                                                <Badge variant={row.is_active ? 'default' : 'outline'}>
                                                    {row.is_active ? 'Aktif' : 'Nonaktif'}
                                                </Badge>
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() =>
                                                        router.patch(route('alumni-admin.document-types.toggle', row.id))
                                                    }
                                                >
                                                    <Power className="mr-1 h-4 w-4 text-sky-600" />
                                                    {row.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                                                </Button>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
