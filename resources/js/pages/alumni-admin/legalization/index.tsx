import { LegalizationStatusBadge } from '@/components/alumni/legalization-status-badge';
import { RoleHeroBanner } from '@/components/dashboard/role-ui';
import { FlashBanner } from '@/components/master-data/flash-banner';
import { PaginationBar } from '@/components/master-data/pagination-bar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type EducationUnitSummary, type PaginatedData } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { BookOpen, Check, CheckCircle2, Download, Eye, FileCheck2, Printer, Search } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface LegalizationAdminRow {
    id: number;
    request_number: string;
    quantity: number;
    status: string;
    submitted_at: string;
    last_status_changed_at: string;
    alumnus: { full_name: string | null; nis: string | null; graduation_year: string | null } | null;
    education_unit: { code: string; name: string } | null;
    document_type: { name: string } | null;
    processor: { name: string } | null;
}

interface LegalizationAdminIndexProps {
    requests: PaginatedData<LegalizationAdminRow>;
    units: EducationUnitSummary[];
    statusOptions: Array<{ value: string; label: string }>;
    filters: {
        search: string;
        education_unit_id: string;
        status: string;
    };
    isFoundationAdmin: boolean;
    canManageDocumentTypes: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Data Alumni Yayasan', href: '/kelola-alumni' },
    { title: 'Permohonan Legalisasi', href: '/kelola-alumni/legalisasi' },
];

export default function LegalizationAdminIndex({
    requests,
    units,
    statusOptions,
    filters,
    isFoundationAdmin,
    canManageDocumentTypes,
}: LegalizationAdminIndexProps) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [unitFilter, setUnitFilter] = useState(filters.education_unit_id || 'all');
    const [statusFilter, setStatusFilter] = useState(filters.status || 'all');

    const buildParams = (overrides: Record<string, string | undefined> = {}) => {
        const next = {
            search,
            education_unit_id: unitFilter,
            status: statusFilter,
            ...overrides,
        };

        return {
            search: next.search || undefined,
            education_unit_id: next.education_unit_id !== 'all' ? next.education_unit_id : undefined,
            status: next.status !== 'all' ? next.status : undefined,
        };
    };

    const applyFilters = (overrides: Record<string, string | undefined> = {}) => {
        router.get(route('alumni-admin.legalization.index'), buildParams(overrides), {
            preserveState: true,
            replace: true,
        });
    };

    const handleSearch = (e: FormEvent) => {
        e.preventDefault();
        applyFilters();
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Manajemen Permohonan Legalisasi" />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <FlashBanner />

                <RoleHeroBanner
                    className="print:hidden"
                    badges={
                        <Badge className="flex items-center gap-1.5 border-0 bg-white/20 text-white backdrop-blur-xs">
                            <FileCheck2 className="h-3.5 w-3.5" />
                            <span>Layanan &amp; Approval Alumni</span>
                        </Badge>
                    }
                    title="Approval Permohonan Legalisasi Dokumen"
                    description="Tinjau pengajuan legalisasi alumni, klik Setujui/Proses, dan unggah dokumen hasil legalisasi."
                    actions={
                        <div className="flex flex-wrap gap-2">
                            {canManageDocumentTypes && (
                                <Button
                                    asChild
                                    variant="secondary"
                                    className="w-full rounded-xl bg-white/95 text-[#0F2D4A] hover:bg-white sm:w-auto"
                                >
                                    <Link href={route('alumni-admin.document-types.index')}>
                                        <BookOpen className="mr-2 h-4 w-4 text-[#08A9E8]" />
                                        Jenis Dokumen
                                    </Link>
                                </Button>
                            )}
                            <Button
                                asChild
                                variant="secondary"
                                className="w-full rounded-xl border border-white/25 bg-white/15 text-white hover:bg-white/25 sm:w-auto"
                            >
                                <a href={route('alumni-admin.legalization.index', { ...buildParams(), export: 'csv' })}>
                                    <Download className="mr-2 h-4 w-4" />
                                    Export CSV
                                </a>
                            </Button>
                            <Button
                                type="button"
                                variant="secondary"
                                onClick={() => window.print()}
                                className="w-full rounded-xl border border-white/25 bg-white/15 text-white hover:bg-white/25 sm:w-auto"
                            >
                                <Printer className="mr-2 h-4 w-4" />
                                Cetak
                            </Button>
                        </div>
                    }
                />

                <Card className="rounded-xl border-sky-100 shadow-xs print:hidden dark:border-sky-900/50">
                    <CardContent className="pt-5">
                        <form onSubmit={handleSearch} className="grid grid-cols-1 gap-3 md:grid-cols-4">
                            <div className="space-y-1.5">
                                <Label htmlFor="leg-search">No. Permohonan / Nama Alumni</Label>
                                <div className="relative">
                                    <Search className="absolute top-2.5 left-2.5 h-4 w-4 text-muted-foreground" />
                                    <Input
                                        id="leg-search"
                                        value={search}
                                        onChange={(e) => setSearch(e.target.value)}
                                        placeholder="LEG-... atau nama alumni"
                                        className="pl-8"
                                    />
                                </div>
                            </div>

                            {isFoundationAdmin && (
                                <div className="space-y-1.5">
                                    <Label>Unit Pendidikan</Label>
                                    <Select
                                        value={unitFilter}
                                        onValueChange={(value) => {
                                            setUnitFilter(value);
                                            applyFilters({ education_unit_id: value });
                                        }}
                                    >
                                        <SelectTrigger>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="all">Semua Unit</SelectItem>
                                            {units.map((u) => (
                                                <SelectItem key={u.id} value={String(u.id)}>
                                                    {u.code} - {u.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                            )}

                            <div className="space-y-1.5">
                                <Label>Status</Label>
                                <Select
                                    value={statusFilter}
                                    onValueChange={(value) => {
                                        setStatusFilter(value);
                                        applyFilters({ status: value });
                                    }}
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">Semua Status</SelectItem>
                                        {statusOptions.map((opt) => (
                                            <SelectItem key={opt.value} value={opt.value}>
                                                {opt.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="flex items-end gap-2">
                                <Button type="submit" className="bg-sky-600 text-white hover:bg-sky-700">
                                    Filter
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    onClick={() => router.get(route('alumni-admin.legalization.index'))}
                                >
                                    Reset
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>

                <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                    <CardHeader className="pb-3">
                        <CardTitle className="text-base">Riwayat Permohonan ({requests.total})</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {requests.data.length === 0 ? (
                            <p className="py-8 text-center text-sm text-muted-foreground">
                                Belum ada permohonan legalisasi pada cakupan ini.
                            </p>
                        ) : (
                            <div className="overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow className="bg-sky-50/60 dark:bg-slate-900/60">
                                            <TableHead>No. Permohonan</TableHead>
                                            <TableHead>Alumni &amp; Unit</TableHead>
                                            <TableHead>Dokumen</TableHead>
                                            <TableHead>Jumlah</TableHead>
                                            <TableHead>Status</TableHead>
                                            <TableHead>Petugas</TableHead>
                                            <TableHead>Terakhir Diubah</TableHead>
                                            <TableHead className="text-right print:hidden">Aksi</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {requests.data.map((row) => (
                                            <TableRow key={row.id}>
                                                <TableCell className="font-medium whitespace-nowrap">
                                                    {row.request_number}
                                                </TableCell>
                                                <TableCell>
                                                    <div className="font-medium">{row.alumnus?.full_name ?? '-'}</div>
                                                    <div className="text-xs text-muted-foreground">
                                                        {row.education_unit?.code} • Lulus {row.alumnus?.graduation_year ?? '-'}
                                                    </div>
                                                </TableCell>
                                                <TableCell>{row.document_type?.name}</TableCell>
                                                <TableCell>{row.quantity} lbr</TableCell>
                                                <TableCell>
                                                    <LegalizationStatusBadge status={row.status} />
                                                </TableCell>
                                                <TableCell className="text-xs">{row.processor?.name ?? '-'}</TableCell>
                                                <TableCell className="text-xs whitespace-nowrap">
                                                    {new Date(row.last_status_changed_at).toLocaleString('id-ID')}
                                                </TableCell>
                                                <TableCell className="text-right print:hidden">
                                                    <div className="flex justify-end gap-1">
                                                        {(row.status === 'diajukan' || row.status === 'diproses') && (
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                onClick={() =>
                                                                    router.post(
                                                                        route('alumni-admin.legalization.process', row.id),
                                                                        { status: 'disetujui' },
                                                                        { preserveScroll: true },
                                                                    )
                                                                }
                                                                className="h-8 bg-emerald-600 px-2.5 text-xs text-white hover:bg-emerald-700"
                                                            >
                                                                <Check className="mr-1 h-3.5 w-3.5" />
                                                                Setujui
                                                            </Button>
                                                        )}
                                                        {row.status === 'disetujui' && (
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="outline"
                                                                onClick={() =>
                                                                    router.post(
                                                                        route('alumni-admin.legalization.process', row.id),
                                                                        { status: 'selesai' },
                                                                        { preserveScroll: true },
                                                                    )
                                                                }
                                                                className="h-8 border-emerald-300 px-2.5 text-xs text-emerald-700 hover:bg-emerald-50"
                                                            >
                                                                <CheckCircle2 className="mr-1 h-3.5 w-3.5" />
                                                                Selesai
                                                            </Button>
                                                        )}
                                                        <Button asChild size="sm" variant="outline" className="h-8 px-2.5 text-xs">
                                                            <Link href={route('alumni-admin.legalization.show', row.id)}>
                                                                <Eye className="mr-1 h-3.5 w-3.5 text-[#08A9E8]" />
                                                                Proses
                                                            </Link>
                                                        </Button>
                                                    </div>
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                        )}
                        <div className="mt-4 print:hidden">
                            <PaginationBar links={requests.links} />
                        </div>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
