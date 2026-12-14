import { LegalizationStatusBadge } from '@/components/alumni/legalization-status-badge';
import { RoleHeroBanner } from '@/components/dashboard/role-ui';
import InputError from '@/components/input-error';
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
import { type BreadcrumbItem, type PaginatedData } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { Eye, FileCheck2, Send, Upload } from 'lucide-react';
import { FormEventHandler } from 'react';

interface DocumentTypeOption {
    id: number;
    code: string;
    name: string;
    description: string | null;
    requires_supporting_file: boolean;
    supporting_file_note: string | null;
    max_copies: number;
}

interface RequestRow {
    id: number;
    request_number: string;
    purpose: string;
    quantity: number;
    status: string;
    submitted_at: string;
    last_status_changed_at: string;
    result_file_path: string | null;
    document_type: { code: string; name: string } | null;
    processor: { name: string } | null;
}

interface AlumniLegalizationProps {
    alumnus: {
        full_name: string | null;
        education_unit: { code: string; name: string } | null;
    };
    documentTypes: DocumentTypeOption[];
    requests: PaginatedData<RequestRow>;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard Alumni', href: '/alumni/dashboard' },
    { title: 'Layanan Legalisasi', href: '/alumni/legalisasi' },
];

export default function AlumniLegalizationIndex({
    alumnus,
    documentTypes,
    requests,
}: AlumniLegalizationProps) {
    const firstTypeId = documentTypes[0]?.id ? String(documentTypes[0].id) : '';
    const { data, setData, post, processing, errors, reset } = useForm({
        document_type_id: firstTypeId,
        purpose: '',
        quantity: '2',
        supporting_file: null as File | null,
    });

    const selectedType = documentTypes.find((t) => String(t.id) === data.document_type_id);

    const handleSubmit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('alumni.legalization.store'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => reset('purpose', 'supporting_file'),
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Layanan Legalisasi Dokumen" />

            <div className="flex flex-1 flex-col gap-5 p-4 sm:gap-6 md:p-6">
                <FlashBanner />

                <RoleHeroBanner
                    badges={
                        <Badge className="flex items-center gap-1.5 border-0 bg-white/20 text-white backdrop-blur-xs">
                            <FileCheck2 className="h-3.5 w-3.5" />
                            <span>Layanan Alumni Online</span>
                        </Badge>
                    }
                    title="Permohonan Legalisasi Dokumen"
                    description={`Ajukan legalisasi dokumen kelulusan pada unit ${alumnus.education_unit?.name ?? 'belum ditentukan'} dan pantau status pemrosesannya secara real-time.`}
                />

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <Card className="rounded-xl border-sky-100 shadow-xs lg:col-span-1 dark:border-sky-900/50">
                        <CardHeader>
                            <CardTitle className="text-base">Ajukan Permohonan Baru</CardTitle>
                            <CardDescription>Lengkapi jenis dokumen, keperluan, dan dokumen pendukung.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={handleSubmit} className="space-y-4">
                                <div className="space-y-1.5">
                                    <Label>Jenis Dokumen</Label>
                                    <Select
                                        value={data.document_type_id}
                                        onValueChange={(value) => setData('document_type_id', value)}
                                    >
                                        <SelectTrigger>
                                            <SelectValue placeholder="Pilih Jenis Dokumen" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {documentTypes.map((type) => (
                                                <SelectItem key={type.id} value={String(type.id)}>
                                                    {type.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.document_type_id} />
                                    {selectedType?.description && (
                                        <p className="text-xs text-muted-foreground">{selectedType.description}</p>
                                    )}
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="purpose">Keperluan Legalisasi</Label>
                                    <Input
                                        id="purpose"
                                        value={data.purpose}
                                        onChange={(e) => setData('purpose', e.target.value)}
                                        placeholder="Contoh: Pendaftaran SNBP / Lamaran Kerja"
                                        required
                                    />
                                    <InputError message={errors.purpose} />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="quantity">
                                        Jumlah Lembar {selectedType ? `(Maks. ${selectedType.max_copies})` : ''}
                                    </Label>
                                    <Input
                                        id="quantity"
                                        type="number"
                                        min={1}
                                        max={selectedType?.max_copies ?? 20}
                                        value={data.quantity}
                                        onChange={(e) => setData('quantity', e.target.value)}
                                        required
                                    />
                                    <InputError message={errors.quantity} />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="supporting_file">
                                        Dokumen Pendukung{' '}
                                        {selectedType?.requires_supporting_file ? '(Wajib)' : '(Opsional)'}
                                    </Label>
                                    <div className="flex items-center gap-2">
                                        <Upload className="h-4 w-4 text-sky-600" />
                                        <Input
                                            id="supporting_file"
                                            type="file"
                                            accept=".pdf,.jpg,.jpeg,.png"
                                            onChange={(e) =>
                                                setData('supporting_file', e.target.files?.[0] ?? null)
                                            }
                                        />
                                    </div>
                                    {selectedType?.supporting_file_note && (
                                        <p className="text-xs text-muted-foreground">{selectedType.supporting_file_note}</p>
                                    )}
                                    <InputError message={errors.supporting_file} />
                                </div>

                                <Button
                                    type="submit"
                                    disabled={processing || documentTypes.length === 0}
                                    className="w-full bg-sky-600 text-white hover:bg-sky-700"
                                >
                                    <Send className="mr-2 h-4 w-4" />
                                    Kirim Permohonan
                                </Button>
                            </form>
                        </CardContent>
                    </Card>

                    <Card className="rounded-xl border-sky-100 shadow-xs lg:col-span-2 dark:border-sky-900/50">
                        <CardHeader>
                            <CardTitle className="text-base">
                                Daftar Permohonan Anda ({requests.total})
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            {requests.data.length === 0 ? (
                                <div className="rounded-xl border border-dashed border-sky-200 bg-sky-50/40 p-8 text-center text-sm text-muted-foreground">
                                    Anda belum memiliki permohonan legalisasi. Gunakan formulir di samping untuk mengajukan.
                                </div>
                            ) : (
                                <div className="overflow-x-auto">
                                    <Table>
                                        <TableHeader>
                                            <TableRow className="bg-sky-50/60 dark:bg-slate-900/60">
                                                <TableHead>No. Permohonan</TableHead>
                                                <TableHead>Dokumen</TableHead>
                                                <TableHead>Jumlah</TableHead>
                                                <TableHead>Status</TableHead>
                                                <TableHead>Tanggal Ajuan</TableHead>
                                                <TableHead className="text-right">Aksi</TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {requests.data.map((row) => (
                                                <TableRow key={row.id}>
                                                    <TableCell className="font-medium">{row.request_number}</TableCell>
                                                    <TableCell>
                                                        <div>{row.document_type?.name}</div>
                                                        <div className="text-xs text-muted-foreground">{row.purpose}</div>
                                                    </TableCell>
                                                    <TableCell>{row.quantity} lembar</TableCell>
                                                    <TableCell>
                                                        <LegalizationStatusBadge status={row.status} />
                                                    </TableCell>
                                                    <TableCell className="text-xs whitespace-nowrap">
                                                        {new Date(row.submitted_at).toLocaleDateString('id-ID')}
                                                    </TableCell>
                                                    <TableCell className="text-right">
                                                        <Button asChild size="sm" variant="ghost">
                                                            <Link href={route('alumni.legalization.show', row.id)}>
                                                                <Eye className="mr-1 h-4 w-4 text-sky-600" />
                                                                Detail
                                                            </Link>
                                                        </Button>
                                                    </TableCell>
                                                </TableRow>
                                            ))}
                                        </TableBody>
                                    </Table>
                                </div>
                            )}
                            <div className="mt-4">
                                <PaginationBar links={requests.links} />
                            </div>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
