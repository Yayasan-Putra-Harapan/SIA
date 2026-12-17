import { RoleHeroBanner } from '@/components/dashboard/role-ui';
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
import { Head, Link, router } from '@inertiajs/react';
import { Check, ClipboardList, Download, Eye, FileCheck2, Pencil, Plus, Printer, RefreshCw, Search, Users, X } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface AlumniRow {
    id: number;
    full_name: string | null;
    nis: string | null;
    nisn: string | null;
    graduation_year: string | null;
    current_activity: string | null;
    alumni_status: string;
    student_id: number | null;
    education_unit: { id: number; code: string; name: string } | null;
    user: { id: number; username: string; email: string; is_active: boolean } | null;
}

interface PendingChangeRow {
    id: number;
    field_name: string;
    requested_value: string;
    reason: string;
    alumnus: {
        id: number;
        full_name: string | null;
        nis: string | null;
        graduation_year: string | null;
        education_unit: { code: string } | null;
    };
}

interface PendingLegalizationRow {
    id: number;
    request_number: string;
    quantity: number;
    status: string;
    submitted_at: string;
    alumnus: { full_name: string | null; nis: string | null } | null;
    education_unit: { code: string; name: string } | null;
    document_type: { name: string } | null;
}

interface AlumniAdminIndexProps {
    alumni: PaginatedData<AlumniRow>;
    units: EducationUnitSummary[];
    graduationYears: string[];
    pendingChangeRequests: PendingChangeRow[];
    pendingLegalizations?: PendingLegalizationRow[];
    tracerStats?: {
        active_periods: number;
        submitted_responses: number;
        latest_period_id: number | null;
        latest_period_title: string | null;
    };
    filters: {
        search: string;
        education_unit_id: string;
        graduation_year: string;
        account_status: string;
    };
    isFoundationAdmin: boolean;
    isLiveMdm?: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Data Alumni Yayasan', href: '/kelola-alumni' }];

export default function AlumniAdminIndex({
    alumni,
    units,
    graduationYears,
    pendingChangeRequests,
    pendingLegalizations = [],
    tracerStats,
    filters,
    isFoundationAdmin,
    isLiveMdm = false,
}: AlumniAdminIndexProps) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [unitFilter, setUnitFilter] = useState(filters.education_unit_id || 'all');
    const [yearFilter, setYearFilter] = useState(filters.graduation_year || 'all');
    const [accountStatus, setAccountStatus] = useState(filters.account_status || 'all');
    const [syncingMdm, setSyncingMdm] = useState(false);

    const handleSyncMdm = () => {
        setSyncingMdm(true);
        router.post(
            route('alumni-admin.sync-mdm'),
            {},
            {
                preserveScroll: true,
                onFinish: () => setSyncingMdm(false),
            },
        );
    };

    const buildParams = (overrides: Record<string, string | undefined> = {}) => {
        const next = {
            search,
            education_unit_id: unitFilter,
            graduation_year: yearFilter,
            account_status: accountStatus,
            ...overrides,
        };

        return {
            search: next.search || undefined,
            education_unit_id: next.education_unit_id !== 'all' ? next.education_unit_id : undefined,
            graduation_year: next.graduation_year !== 'all' ? next.graduation_year : undefined,
            account_status: next.account_status !== 'all' ? next.account_status : undefined,
        };
    };

    const applyFilters = (overrides: Record<string, string | undefined> = {}) => {
        router.get(route('alumni-admin.index'), buildParams(overrides), { preserveState: true, replace: true });
    };

    const handleSearch = (e: FormEvent) => {
        e.preventDefault();
        applyFilters();
    };

    const reviewChange = (changeId: number, decision: 'disetujui' | 'ditolak') => {
        router.post(
            route('alumni-admin.profile-changes.review', changeId),
            { decision },
            { preserveScroll: true }
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Pengelolaan Data Alumni" />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <FlashBanner />

                <RoleHeroBanner
                    className="print:hidden"
                    badges={
                        <Badge className="flex items-center gap-1.5 border-0 bg-white/20 text-white backdrop-blur-xs">
                            <Users className="h-3.5 w-3.5" />
                            <span>Manajemen Alumni</span>
                        </Badge>
                    }
                    title="Direktori &amp; Akun Alumni"
                    description="Kelola data alumni lintas angkatan, konversi siswa lulus, dan aktivasi akun login alumni."
                    actions={
                        <div className="flex flex-wrap gap-2">
                            {isLiveMdm && (
                                <Button
                                    type="button"
                                    variant="secondary"
                                    disabled={syncingMdm}
                                    onClick={handleSyncMdm}
                                    className="w-full rounded-xl bg-white/95 text-[#0F2D4A] hover:bg-white sm:w-auto"
                                >
                                    <RefreshCw className={`mr-2 h-4 w-4 text-[#08A9E8] ${syncingMdm ? 'animate-spin' : ''}`} />
                                    {syncingMdm ? 'Menarik MDM...' : 'Tarik Alumni MDM'}
                                </Button>
                            )}
                            <Button
                                asChild
                                variant="secondary"
                                className="w-full rounded-xl bg-white/95 text-[#0F2D4A] hover:bg-white sm:w-auto"
                            >
                                <a href={route('alumni-admin.export', buildParams())}>
                                    <Download className="mr-2 h-4 w-4 text-[#08A9E8]" />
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
                            <Button
                                asChild
                                className="w-full rounded-xl border border-white/25 bg-[#08A9E8] text-white shadow-sm hover:bg-[#0694cc] sm:w-auto"
                            >
                                <Link href={route('alumni-admin.create')}>
                                    <Plus className="mr-2 h-4 w-4" />
                                    Tambah / Konversi Alumni
                                </Link>
                            </Button>
                        </div>
                    }
                />

                {pendingLegalizations.length > 0 && (
                    <Card className="rounded-xl border-sky-200 bg-[#F4FAFD] shadow-xs print:hidden dark:border-sky-900 dark:bg-slate-900">
                        <CardHeader className="flex flex-col gap-2 pb-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <CardTitle className="flex items-center gap-2 text-base text-[#12618F] dark:text-sky-300">
                                    <FileCheck2 className="h-4 w-4 text-[#08A9E8]" />
                                    <span>Permohonan Legalisasi Menunggu Approval ({pendingLegalizations.length})</span>
                                </CardTitle>
                                <CardDescription>
                                    Klik Setujui untuk langsung menyetujui atau buka detail untuk mengunggah file hasil legalisasi.
                                </CardDescription>
                            </div>
                            <Button asChild size="sm" variant="outline" className="border-[#DDF4FF] bg-white dark:border-slate-700 dark:bg-slate-800">
                                <Link href={route('alumni-admin.legalization.index')}>Lihat Semua Legalisasi</Link>
                            </Button>
                        </CardHeader>
                        <CardContent className="space-y-2">
                            {pendingLegalizations.map((req) => (
                                <div
                                    key={req.id}
                                    className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-[#DDF4FF] bg-white p-3 text-sm dark:border-slate-800 dark:bg-slate-950"
                                >
                                    <div>
                                        <p className="font-semibold text-[#0F2D4A] dark:text-slate-100">
                                            {req.request_number} — {req.alumnus?.full_name ?? '-'} ({req.education_unit?.code ?? '-'})
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {req.document_type?.name ?? '-'} ({req.quantity} lbr) • Status: {req.status}
                                        </p>
                                    </div>
                                    <div className="flex flex-wrap gap-2">
                                        <Button
                                            type="button"
                                            size="sm"
                                            onClick={() =>
                                                router.post(
                                                    route('alumni-admin.legalization.process', req.id),
                                                    { status: 'disetujui' },
                                                    { preserveScroll: true },
                                                )
                                            }
                                            className="h-8 bg-emerald-600 px-3 text-xs text-white hover:bg-emerald-700"
                                        >
                                            <Check className="mr-1 h-3.5 w-3.5" />
                                            Setujui
                                        </Button>
                                        <Button asChild size="sm" variant="outline" className="h-8 px-3 text-xs">
                                            <Link href={route('alumni-admin.legalization.show', req.id)}>
                                                <Eye className="mr-1 h-3.5 w-3.5 text-[#08A9E8]" />
                                                Detail &amp; Tolak
                                            </Link>
                                        </Button>
                                    </div>
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                )}

                <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs print:hidden dark:border-slate-800 dark:bg-slate-900">
                    <CardContent className="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                        <div className="flex items-center gap-3">
                            <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#DDF4FF] text-[#12618F] dark:bg-sky-950 dark:text-sky-300">
                                <ClipboardList className="h-5 w-5" />
                            </div>
                            <div>
                                <p className="text-sm font-semibold text-[#0F2D4A] dark:text-slate-100">
                                    Layanan Legalisasi &amp; Tracer Study Alumni
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {pendingLegalizations.length} permohonan legalisasi menunggu proses •{' '}
                                    {tracerStats?.submitted_responses ?? 0} isian tracer study terkumpul
                                    {tracerStats?.latest_period_title ? ` (${tracerStats.latest_period_title})` : ''}.
                                </p>
                            </div>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <Button asChild size="sm" variant="outline" className="border-[#DDF4FF] dark:border-slate-700">
                                <Link href={route('alumni-admin.legalization.index')}>
                                    <FileCheck2 className="mr-1.5 h-3.5 w-3.5 text-[#08A9E8]" />
                                    Approval Legalisasi
                                </Link>
                            </Button>
                            <Button asChild size="sm" variant="outline" className="border-[#DDF4FF] dark:border-slate-700">
                                <Link href={route('alumni-admin.tracer.index')}>
                                    <ClipboardList className="mr-1.5 h-3.5 w-3.5 text-[#08A9E8]" />
                                    Isian Tracer Study
                                </Link>
                            </Button>
                            {tracerStats?.latest_period_id && (
                                <Button asChild size="sm" className="bg-[#08A9E8] text-white hover:bg-[#12618F]">
                                    <a href={route('alumni-admin.tracer.show', { period: tracerStats.latest_period_id, export: 'csv' })}>
                                        <Download className="mr-1.5 h-3.5 w-3.5" />
                                        Download CSV Tracer
                                    </a>
                                </Button>
                            )}
                        </div>
                    </CardContent>
                </Card>

                {pendingChangeRequests.length > 0 && (
                    <Card className="rounded-xl border-amber-200 bg-amber-50/50 shadow-xs print:hidden dark:border-amber-900 dark:bg-amber-950/20">
                        <CardHeader className="pb-3">
                            <CardTitle className="text-base">
                                Pengajuan Koreksi Data Administratif ({pendingChangeRequests.length})
                            </CardTitle>
                            <CardDescription>Tinjau usulan perbaikan data dari akun alumni.</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-2">
                            {pendingChangeRequests.map((req) => (
                                <div
                                    key={req.id}
                                    className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-200 bg-white p-3 text-sm dark:border-amber-900/60 dark:bg-slate-900"
                                >
                                    <div>
                                        <p className="font-semibold">
                                            {req.alumnus.full_name} ({req.alumnus.education_unit?.code ?? '-'})
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            Kolom <strong>{req.field_name}</strong> → <strong>{req.requested_value}</strong>{' '}
                                            • Alasan: {req.reason}
                                        </p>
                                    </div>
                                    <div className="flex gap-2">
                                        <Button
                                            type="button"
                                            size="sm"
                                            className="bg-emerald-600 text-white hover:bg-emerald-700"
                                            onClick={() => reviewChange(req.id, 'disetujui')}
                                        >
                                            <Check className="mr-1 h-3.5 w-3.5" />
                                            Setujui
                                        </Button>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            className="border-rose-200 text-rose-700 hover:bg-rose-50"
                                            onClick={() => reviewChange(req.id, 'ditolak')}
                                        >
                                            <X className="mr-1 h-3.5 w-3.5" />
                                            Tolak
                                        </Button>
                                    </div>
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                )}

                <Card className="rounded-xl border-sky-100 shadow-xs print:hidden dark:border-sky-900/50">
                    <CardHeader className="pb-3">
                        <CardTitle className="text-base">Filter &amp; Pencarian Alumni</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={handleSearch} className="grid grid-cols-1 gap-3 md:grid-cols-2 lg:grid-cols-5">
                            <div className="space-y-1.5 lg:col-span-2">
                                <Label htmlFor="alumni-search">Nama, NIS, NISN, atau Tahun Lulus</Label>
                                <div className="relative">
                                    <Search className="absolute top-2.5 left-2.5 h-4 w-4 text-muted-foreground" />
                                    <Input
                                        id="alumni-search"
                                        placeholder="Cari alumni..."
                                        value={search}
                                        onChange={(e) => setSearch(e.target.value)}
                                        className="pl-8"
                                    />
                                </div>
                            </div>

                            {isFoundationAdmin && (
                                <div className="space-y-1.5">
                                    <Label>Unit Pendidikan Asal</Label>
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
                                            {units.map((unit) => (
                                                <SelectItem key={unit.id} value={String(unit.id)}>
                                                    {unit.code} - {unit.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                            )}

                            <div className="space-y-1.5">
                                <Label>Tahun Lulus</Label>
                                <Select
                                    value={yearFilter}
                                    onValueChange={(value) => {
                                        setYearFilter(value);
                                        applyFilters({ graduation_year: value });
                                    }}
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">Semua Tahun</SelectItem>
                                        {graduationYears.map((yr) => (
                                            <SelectItem key={yr} value={yr}>
                                                {yr}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="space-y-1.5">
                                <Label>Status Akun</Label>
                                <Select
                                    value={accountStatus}
                                    onValueChange={(value) => {
                                        setAccountStatus(value);
                                        applyFilters({ account_status: value });
                                    }}
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">Semua Status</SelectItem>
                                        <SelectItem value="with_account">Sudah Punya Akun</SelectItem>
                                        <SelectItem value="without_account">Belum Punya Akun</SelectItem>
                                        <SelectItem value="active">Akun Aktif</SelectItem>
                                        <SelectItem value="inactive">Akun Nonaktif</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="flex items-end gap-2 lg:col-span-5">
                                <Button type="submit" className="bg-sky-600 text-white hover:bg-sky-700">
                                    Terapkan Filter
                                </Button>
                                <Button type="button" variant="ghost" onClick={() => router.get(route('alumni-admin.index'))}>
                                    Reset
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>

                <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                    <CardHeader className="pb-3">
                        <CardTitle className="text-base">Daftar Alumni ({alumni.total} data)</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {alumni.data.length === 0 ? (
                            <div className="rounded-xl border border-dashed border-sky-200 bg-sky-50/40 p-10 text-center text-sm text-muted-foreground">
                                Belum ada data alumni yang sesuai dengan filter saat ini.
                            </div>
                        ) : (
                            <div className="overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow className="bg-sky-50/60 dark:bg-slate-900/60">
                                            <TableHead>Nama &amp; NIS/NISN</TableHead>
                                            <TableHead>Unit Asal</TableHead>
                                            <TableHead>Tahun Lulus</TableHead>
                                            <TableHead>Aktivitas Saat Ini</TableHead>
                                            <TableHead>Akun Login</TableHead>
                                            <TableHead className="text-right print:hidden">Aksi</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {alumni.data.map((row) => (
                                            <TableRow key={row.id}>
                                                <TableCell>
                                                    <div className="font-medium">{row.full_name || '-'}</div>
                                                    <div className="text-xs text-muted-foreground">
                                                        NIS: {row.nis ?? '-'} • NISN: {row.nisn ?? '-'}
                                                    </div>
                                                </TableCell>
                                                <TableCell>
                                                    <Badge variant="outline">{row.education_unit?.code ?? '-'}</Badge>
                                                </TableCell>
                                                <TableCell>{row.graduation_year ?? '-'}</TableCell>
                                                <TableCell className="text-xs text-muted-foreground">
                                                    {row.current_activity || '-'}
                                                </TableCell>
                                                <TableCell>
                                                    {row.user ? (
                                                        <Badge
                                                            variant="outline"
                                                            className={
                                                                row.user.is_active
                                                                    ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                                                                    : 'border-rose-200 bg-rose-50 text-rose-700'
                                                            }
                                                        >
                                                            @{row.user.username} ({row.user.is_active ? 'Aktif' : 'Nonaktif'})
                                                        </Badge>
                                                    ) : (
                                                        <Badge variant="outline">Belum Ada Akun</Badge>
                                                    )}
                                                </TableCell>
                                                <TableCell className="text-right print:hidden">
                                                    <div className="flex justify-end gap-1">
                                                        <Button asChild size="sm" variant="ghost">
                                                            <Link href={route('alumni-admin.show', row.id)}>
                                                                <Eye className="mr-1 h-4 w-4 text-sky-600" />
                                                                Detail
                                                            </Link>
                                                        </Button>
                                                        <Button asChild size="sm" variant="ghost">
                                                            <Link href={route('alumni-admin.edit', row.id)}>
                                                                <Pencil className="mr-1 h-4 w-4 text-slate-600" />
                                                                Edit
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
                            <PaginationBar links={alumni.links} />
                        </div>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
