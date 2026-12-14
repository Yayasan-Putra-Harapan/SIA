import { KpiStatCard, RoleHeroBanner } from '@/components/dashboard/role-ui';
import { FlashBanner } from '@/components/master-data/flash-banner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';
import {
    Activity,
    AlertTriangle,
    BarChart3,
    CheckCircle2,
    Database,
    Globe,
    KeyRound,
    PlugZap,
    RefreshCw,
    Server,
    ShieldCheck,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';

interface ApiAuditEntry {
    action: string;
    ok: boolean;
    endpoint: string;
    http_status: number | null;
    error_type: string | null;
    message: string;
    item_count: number;
    synced_count?: number;
    failed_count: number;
    fields: string[];
    raw_top_keys: string[];
    pagination: {
        current_page: number | null;
        last_page: number | null;
        per_page: number | null;
        total: number | null;
    } | null;
    checked_at: string;
}

interface VerifiedEndpointItem {
    endpoint: string;
    method: string;
    access: string;
    description: string;
    verified: boolean;
    last_http_status: number | null;
}

interface FetchedUnitsResult extends ApiAuditEntry {
    items: Array<Record<string, unknown>>;
}

interface SyncStatPair {
    total: number;
    synced: number;
}

interface DataQualityResult {
    ok: boolean;
    http_status?: number | null;
    message: string;
    timestamp?: string;
    data?: {
        completeness?: { score?: number; total_records?: number; complete_records?: number };
        uniqueness?: { score?: number; duplicates_found?: number };
        consistency?: { score?: number; orphaned_records?: number };
        validity?: { score?: number; valid_records?: number };
        accuracy?: { score?: number; accurate_records?: number; inaccurate_records?: number };
        summary?: number;
    } | null;
}

interface MasterDataIntegrationProps {
    configStatus: {
        base_url: string;
        token_configured: boolean;
        timeout: number;
        sso_login_enabled?: boolean;
    };
    lastStatus: ApiAuditEntry | null;
    lastSync: {
        ok: boolean;
        message: string;
        synced_count: number;
        failed_count: number;
        breakdown: Record<string, unknown>;
        checked_at: string | null;
    } | null;
    syncStats: Record<string, SyncStatPair>;
    logs: ApiAuditEntry[];
    fetchedUnitsResult: FetchedUnitsResult | null;
    dataQualityResult: DataQualityResult | null;
    verifiedEndpoints: VerifiedEndpointItem[];
    apiFirstMode?: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard Admin Yayasan', href: '/admin-yayasan/dashboard' },
    { title: 'Integrasi Master Data', href: '/admin-yayasan/integrasi-master-data' },
];

const statLabels: Array<{ key: string; label: string }> = [
    { key: 'units', label: 'Unit Pendidikan' },
    { key: 'semesters', label: 'Semester & TA' },
    { key: 'teachers', label: 'Guru & Wali Kelas' },
    { key: 'classrooms', label: 'Kelas' },
    { key: 'subjects', label: 'Mata Pelajaran' },
    { key: 'schedules', label: 'Jadwal Pelajaran' },
    { key: 'students', label: 'Siswa' },
    { key: 'extracurriculars', label: 'Ekstrakurikuler' },
    { key: 'users', label: 'Akun Pengguna' },
];

function formatTimestamp(iso: string | null | undefined): string {
    if (!iso) return 'Belum Pernah Diuji';
    try {
        return new Date(iso).toLocaleString('id-ID', {
            dateStyle: 'medium',
            timeStyle: 'medium',
        });
    } catch {
        return iso;
    }
}

export default function MasterDataIntegrationPage({
    configStatus,
    lastStatus,
    lastSync,
    syncStats,
    logs,
    fetchedUnitsResult,
    dataQualityResult,
    verifiedEndpoints,
    apiFirstMode = false,
}: MasterDataIntegrationProps) {
    const [testing, setTesting] = useState(false);
    const [fetchingUnits, setFetchingUnits] = useState(false);
    const [syncing, setSyncing] = useState(false);
    const [checkingQuality, setCheckingQuality] = useState(false);

    const busy = testing || fetchingUnits || syncing || checkingQuality;

    const handleTestConnection = () => {
        setTesting(true);
        router.post(
            route('admin-yayasan.master-data-integration.test'),
            {},
            {
                preserveScroll: true,
                onFinish: () => setTesting(false),
            }
        );
    };

    const handleFetchUnits = (page?: number) => {
        setFetchingUnits(true);
        router.post(
            route('admin-yayasan.master-data-integration.fetch-units'),
            page ? { page } : {},
            {
                preserveScroll: true,
                onFinish: () => setFetchingUnits(false),
            }
        );
    };

    const handleSyncAll = () => {
        setSyncing(true);
        router.post(
            route('admin-yayasan.master-data-integration.sync'),
            { purge_samples: true, include_members: true },
            {
                preserveScroll: true,
                onFinish: () => setSyncing(false),
            }
        );
    };

    const handleCheckDataQuality = () => {
        setCheckingQuality(true);
        router.post(
            route('admin-yayasan.master-data-integration.data-quality'),
            {},
            {
                preserveScroll: true,
                onFinish: () => setCheckingQuality(false),
            }
        );
    };

    const connectionLabel = lastStatus
        ? lastStatus.ok
            ? `Terhubung (HTTP ${lastStatus.http_status})`
            : `Gagal (${lastStatus.http_status ? `HTTP ${lastStatus.http_status}` : lastStatus.error_type ?? 'Error'})`
        : 'Belum Diuji';

    const displayFields = fetchedUnitsResult?.fields?.length
        ? fetchedUnitsResult.fields
        : Object.keys(fetchedUnitsResult?.items?.[0] ?? {});

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Integrasi Master Data MDM - Admin Yayasan" />

            <div className="flex flex-1 flex-col gap-5 p-4 sm:gap-6 md:p-6">
                <FlashBanner />

                <RoleHeroBanner
                    badges={
                        <>
                            <Badge className="flex items-center gap-1.5 border-0 bg-white/20 text-white backdrop-blur-xs">
                                <PlugZap className="h-3.5 w-3.5" />
                                <span>Admin Yayasan Only</span>
                            </Badge>
                            <Badge variant="outline" className="border-white/30 bg-white/10 text-white">
                                {configStatus.sso_login_enabled ? 'Login SSO MDM Aktif' : 'Login Lokal'}
                            </Badge>
                            {apiFirstMode && (
                                <Badge variant="outline" className="border-emerald-200/50 bg-emerald-500/20 text-white">
                                    Mode API-First (Tanpa Kloning DB)
                                </Badge>
                            )}
                        </>
                    }
                    title="Integrasi Master Data Yayasan (MDM)"
                    description={
                        apiFirstMode
                            ? 'Pengelolaan koneksi REST API terpusat Yayasan Pendidikan Putra Harapan. Seluruh data master, pengguna, jadwal, kelas, guru, dan siswa dibaca langsung dari API MDM tanpa disimpan ke tabel duplikat di database lokal.'
                            : 'Pengelolaan koneksi, sinkronisasi penuh entitas Master Data, serta otentikasi akun terpusat Yayasan Pendidikan Putra Harapan melalui REST API.'
                    }
                    actions={
                        <>
                            <Button
                                type="button"
                                variant="secondary"
                                disabled={busy}
                                className="w-full rounded-xl bg-white/95 text-[#0F2D4A] hover:bg-white sm:w-auto"
                                onClick={handleTestConnection}
                            >
                                <Activity className="mr-2 h-4 w-4 text-[#08A9E8]" />
                                {testing ? 'Menguji Koneksi...' : 'Tes Koneksi API'}
                            </Button>
                            <Button
                                type="button"
                                variant="secondary"
                                disabled={busy}
                                className="w-full rounded-xl border border-white/25 bg-white/15 text-white hover:bg-white/25 sm:w-auto"
                                onClick={() => handleFetchUnits()}
                            >
                                <Database className="mr-2 h-4 w-4" />
                                {fetchingUnits ? 'Mengambil Unit...' : 'Pratinjau /units'}
                            </Button>
                            <Button
                                type="button"
                                variant="secondary"
                                disabled={busy}
                                className="w-full rounded-xl border border-white/25 bg-white/15 text-white hover:bg-white/25 sm:w-auto"
                                onClick={handleCheckDataQuality}
                            >
                                <BarChart3 className="mr-2 h-4 w-4" />
                                {checkingQuality ? 'Memuat Skor...' : 'Kualitas Data'}
                            </Button>
                            <Button
                                type="button"
                                disabled={busy}
                                className="w-full rounded-xl border border-white/25 bg-[#08A9E8] text-white shadow-sm hover:bg-[#0694cc] sm:w-auto"
                                onClick={handleSyncAll}
                            >
                                <RefreshCw className={`mr-2 h-4 w-4 ${syncing ? 'animate-spin' : ''}`} />
                                {syncing
                                    ? 'Menyegarkan Data MDM...'
                                    : apiFirstMode
                                      ? 'Segarkan Cache API MDM'
                                      : 'Sinkronisasi Penuh MDM'}
                            </Button>
                        </>
                    }
                />

                {/* Ringkasan Status Integrasi */}
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <KpiStatCard
                        label="Status Koneksi API"
                        value={connectionLabel}
                        hint={lastStatus ? `Terakhir diuji: ${formatTimestamp(lastStatus.checked_at)}` : 'Tekan Tes Koneksi API'}
                        icon={lastStatus?.ok ? CheckCircle2 : AlertTriangle}
                        tone={lastStatus?.ok ? 'emerald' : 'amber'}
                    />
                    <KpiStatCard
                        label="Status Token & Login MDM"
                        value={configStatus.token_configured ? 'Terkonfigurasi (.env)' : 'Token Belum Diisi'}
                        hint={configStatus.sso_login_enabled ? 'Login /auth/login terhubung ke MDM' : 'Mode login lokal'}
                        icon={KeyRound}
                        tone={configStatus.token_configured ? 'sky' : 'amber'}
                    />
                    <KpiStatCard
                        label="Akun Pengguna Tersinkron"
                        value={`${syncStats.users?.synced ?? 0} / ${syncStats.users?.total ?? 0}`}
                        hint="Pengguna MDM yang aktif di database lokal"
                        icon={Database}
                        tone="navy"
                    />
                    <KpiStatCard
                        label="Sinkronisasi Database Lokal"
                        value={lastSync?.ok ? `${lastSync.synced_count} Entitas` : 'Belum Disinkronkan'}
                        hint={lastSync ? `Terakhir: ${formatTimestamp(lastSync.checked_at)}` : 'Klik Sinkronisasi Penuh MDM'}
                        icon={RefreshCw}
                        tone={lastSync?.ok ? 'emerald' : 'violet'}
                    />
                </div>

                {/* Cakupan Entitas Tersinkronisasi */}
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base text-[#12618F] dark:text-sky-200">
                            Cakupan Data Lokal vs Master Data MDM
                        </CardTitle>
                        <CardDescription>
                            Jumlah entitas lokal yang telah terhubung melalui <code>master_data_id</code> resmi dari MDM.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                            {statLabels.map(({ key, label }) => {
                                const pair = syncStats[key] ?? { total: 0, synced: 0 };
                                return (
                                    <div
                                        key={key}
                                        className="rounded-xl border border-[#DDF4FF] bg-[#F4FAFD]/70 p-3 dark:border-sky-900/40 dark:bg-slate-900/40"
                                    >
                                        <p className="text-xs text-muted-foreground">{label}</p>
                                        <p className="mt-1 text-lg font-semibold text-[#0F2D4A] dark:text-sky-100">
                                            {pair.synced}{' '}
                                            <span className="text-xs font-normal text-muted-foreground">
                                                / {pair.total} total
                                            </span>
                                        </p>
                                    </div>
                                );
                            })}
                        </div>
                    </CardContent>
                </Card>

                {/* Ringkasan Kualitas Data MDM bila diminta */}
                {dataQualityResult && dataQualityResult.ok && dataQualityResult.data && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base text-[#12618F] dark:text-sky-200">
                                Skor Kualitas Data MDM (GET /data-quality)
                            </CardTitle>
                            <CardDescription>
                                Indeks keseluruhan: <strong>{dataQualityResult.data.summary ?? '-'}%</strong> • Diperiksa:{' '}
                                {formatTimestamp(dataQualityResult.timestamp)}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <div className="grid grid-cols-2 gap-3 sm:grid-cols-5">
                                <div className="rounded-xl border p-3">
                                    <p className="text-xs text-muted-foreground">Completeness</p>
                                    <p className="text-lg font-semibold text-emerald-700">{dataQualityResult.data.completeness?.score ?? 0}%</p>
                                </div>
                                <div className="rounded-xl border p-3">
                                    <p className="text-xs text-muted-foreground">Uniqueness</p>
                                    <p className="text-lg font-semibold text-emerald-700">{dataQualityResult.data.uniqueness?.score ?? 0}%</p>
                                </div>
                                <div className="rounded-xl border p-3">
                                    <p className="text-xs text-muted-foreground">Consistency</p>
                                    <p className="text-lg font-semibold text-emerald-700">{dataQualityResult.data.consistency?.score ?? 0}%</p>
                                </div>
                                <div className="rounded-xl border p-3">
                                    <p className="text-xs text-muted-foreground">Validity</p>
                                    <p className="text-lg font-semibold text-emerald-700">{dataQualityResult.data.validity?.score ?? 0}%</p>
                                </div>
                                <div className="rounded-xl border p-3">
                                    <p className="text-xs text-muted-foreground">Accuracy</p>
                                    <p className="text-lg font-semibold text-amber-700">{dataQualityResult.data.accuracy?.score ?? 0}%</p>
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                )}

                {/* Detail Konfigurasi & Error Terakhir */}
                <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base text-[#12618F] dark:text-sky-200">
                                <Globe className="h-4 w-4 text-[#08A9E8]" />
                                <span>Konfigurasi &amp; Keamanan Koneksi</span>
                            </CardTitle>
                            <CardDescription>
                                Seluruh permintaan HTTP dijalankan oleh backend Laravel menggunakan Bearer Token dari `.env`.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3 text-sm">
                            <div className="flex flex-col gap-0.5 border-b pb-2 sm:flex-row sm:items-center sm:justify-between">
                                <span className="text-xs text-muted-foreground sm:text-sm">Base URL API</span>
                                <span className="font-mono text-xs font-semibold text-[#12618F] sm:text-right">
                                    {configStatus.base_url || '(Belum Diatur)'}
                                </span>
                            </div>
                            <div className="flex flex-col gap-0.5 border-b pb-2 sm:flex-row sm:items-center sm:justify-between">
                                <span className="text-xs text-muted-foreground sm:text-sm">Status Bearer Token</span>
                                <Badge variant={configStatus.token_configured ? 'default' : 'outline'}>
                                    {configStatus.token_configured ? 'Siap (Disimpan di .env)' : 'Kosong di .env'}
                                </Badge>
                            </div>
                            <div className="flex flex-col gap-0.5 border-b pb-2 sm:flex-row sm:items-center sm:justify-between">
                                <span className="text-xs text-muted-foreground sm:text-sm">Timeout Request</span>
                                <span className="font-medium sm:text-right">{configStatus.timeout} detik</span>
                            </div>
                            <div className="flex flex-col gap-0.5 border-b pb-2 sm:flex-row sm:items-center sm:justify-between">
                                <span className="text-xs text-muted-foreground sm:text-sm">Tes Koneksi Terakhir</span>
                                <span className="text-xs font-medium sm:text-right">
                                    {formatTimestamp(lastStatus?.checked_at)}
                                </span>
                            </div>
                            <div className="flex flex-col gap-0.5 sm:flex-row sm:items-center sm:justify-between">
                                <span className="text-xs text-muted-foreground sm:text-sm">Sinkronisasi Terakhir</span>
                                <span className="text-xs font-medium sm:text-right">
                                    {lastSync?.checked_at ? formatTimestamp(lastSync.checked_at) : 'Belum pernah dijalankan'}
                                </span>
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base text-[#12618F] dark:text-sky-200">
                                <Server className="h-4 w-4 text-[#08A9E8]" />
                                <span>Status Respons &amp; Pesan Sistem</span>
                            </CardTitle>
                            <CardDescription>
                                Informasi status HTTP aktual dari server Master Data tanpa menampilkan kredensial rahasia.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3 text-sm">
                            {!lastStatus ? (
                                <div className="rounded-xl border border-dashed border-[#DDF4FF] bg-[#F4FAFD] p-5 text-center text-xs text-muted-foreground">
                                    Belum ada pengujian koneksi dijalankan. Klik tombol <strong>Tes Koneksi API</strong>{' '}
                                    atau <strong>Sinkronisasi Penuh MDM</strong> untuk menarik data.
                                </div>
                            ) : (
                                <div
                                    className={`rounded-xl border p-4 text-xs ${
                                        lastStatus.ok
                                            ? 'border-emerald-200 bg-emerald-50/70 text-emerald-900'
                                            : 'border-rose-200 bg-rose-50/70 text-rose-900'
                                    }`}
                                >
                                    <div className="flex items-center gap-2 font-semibold">
                                        {lastStatus.ok ? (
                                            <CheckCircle2 className="h-4 w-4 text-emerald-600" />
                                        ) : (
                                            <XCircle className="h-4 w-4 text-rose-600" />
                                        )}
                                        <span>
                                            {lastStatus.action} — HTTP {lastStatus.http_status ?? 'N/A'}
                                        </span>
                                    </div>
                                    <p className="mt-1.5 leading-relaxed">{lastStatus.message}</p>
                                    {lastStatus.fields.length > 0 && (
                                        <p className="mt-2 text-[11px] opacity-85">
                                            <strong>Field Terdeteksi:</strong> {lastStatus.fields.join(', ')}
                                        </p>
                                    )}
                                </div>
                            )}

                            <div className="flex items-start gap-2 rounded-xl border border-[#DDF4FF] bg-[#F4FAFD] p-3 text-xs text-[#12618F]">
                                <ShieldCheck className="mt-0.5 h-4 w-4 shrink-0 text-[#08A9E8]" />
                                <span>
                                    Keamanan Aktif: API Token MDM disimpan di server Laravel (<code>.env</code>) dan token
                                    sesi login pengguna disimpan terenkripsi pada server session Laravel.
                                </span>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                {/* Hasil Aktual Pengambilan Data /units */}
                {fetchedUnitsResult && fetchedUnitsResult.ok && (
                    <Card>
                        <CardHeader>
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <CardTitle className="text-lg text-[#12618F] dark:text-sky-200">
                                        Hasil Respons Aktual Endpoint GET /units
                                    </CardTitle>
                                    <CardDescription>
                                        Ditemukan {fetchedUnitsResult.item_count} item (HTTP{' '}
                                        {fetchedUnitsResult.http_status}). Top-level keys:{' '}
                                        {fetchedUnitsResult.raw_top_keys.join(', ') || '-'}.
                                    </CardDescription>
                                </div>
                                {fetchedUnitsResult.pagination && (
                                    <Badge variant="outline">
                                        Halaman {fetchedUnitsResult.pagination.current_page ?? 1} dari{' '}
                                        {fetchedUnitsResult.pagination.last_page ?? 1} (Total:{' '}
                                        {fetchedUnitsResult.pagination.total ?? fetchedUnitsResult.item_count})
                                    </Badge>
                                )}
                            </div>
                        </CardHeader>
                        <CardContent>
                            {fetchedUnitsResult.items.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    Server mengembalikan daftar kosong (`0` data unit).
                                </p>
                            ) : (
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>No.</TableHead>
                                            {displayFields.map((field) => (
                                                <TableHead key={field}>{field}</TableHead>
                                            ))}
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {fetchedUnitsResult.items.map((item, idx) => (
                                            <TableRow key={idx}>
                                                <TableCell>{idx + 1}</TableCell>
                                                {displayFields.map((field) => {
                                                    const val = item[field];
                                                    return (
                                                        <TableCell key={field} className="text-xs">
                                                            {val === null || val === undefined
                                                                ? '-'
                                                                : typeof val === 'object'
                                                                  ? JSON.stringify(val)
                                                                  : String(val)}
                                                        </TableCell>
                                                    );
                                                })}
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            )}
                        </CardContent>
                    </Card>
                )}

                {/* Daftar Endpoint Terverifikasi & Riwayat Pemeriksaan */}
                <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base text-[#12618F] dark:text-sky-200">
                                Daftar Endpoint Resmi MDM Terintegrasi
                            </CardTitle>
                            <CardDescription>
                                Endpoint resmi dari spesifikasi OpenAPI Master Data Yayasan Pendidikan Putra Harapan.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Endpoint</TableHead>
                                        <TableHead>Method</TableHead>
                                        <TableHead>Status</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {verifiedEndpoints.map((ep) => (
                                        <TableRow key={ep.endpoint}>
                                            <TableCell>
                                                <p className="font-mono text-xs font-semibold text-[#12618F]">
                                                    {ep.endpoint}
                                                </p>
                                                <p className="text-xs text-muted-foreground">{ep.description}</p>
                                            </TableCell>
                                            <TableCell>
                                                <Badge variant="outline">{ep.method}</Badge>
                                            </TableCell>
                                            <TableCell>
                                                {ep.verified ? (
                                                    <Badge className="border-0 bg-emerald-600 text-white">
                                                        Terhubung {ep.last_http_status ? `(HTTP ${ep.last_http_status})` : ''}
                                                    </Badge>
                                                ) : (
                                                    <Badge variant="outline">Siap Disinkronkan</Badge>
                                                )}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base text-[#12618F] dark:text-sky-200">
                                Riwayat Koneksi &amp; Sinkronisasi Database
                            </CardTitle>
                            <CardDescription>
                                Log tes koneksi dan sinkronisasi data dari MDM (tersimpan di database tanpa token).
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-2.5 text-xs">
                            {logs.length === 0 ? (
                                <p className="text-muted-foreground">Belum ada riwayat pemeriksaan API.</p>
                            ) : (
                                logs.map((log, idx) => (
                                    <div
                                        key={`${log.checked_at}-${idx}`}
                                        className="flex flex-col gap-1 rounded-xl border border-[#DDF4FF] bg-[#F4FAFD]/60 p-3 sm:flex-row sm:items-center sm:justify-between"
                                    >
                                        <div className="min-w-0">
                                            <p className="font-semibold text-[#0F2D4A]">
                                                {log.action} • HTTP {log.http_status ?? '-'}
                                            </p>
                                            <p className="truncate text-muted-foreground">{log.message}</p>
                                        </div>
                                        <div className="flex shrink-0 items-center gap-2">
                                            <Badge variant={log.ok ? 'default' : 'destructive'}>
                                                {log.ok ? `${log.synced_count ?? log.item_count} data` : log.error_type ?? 'Gagal'}
                                            </Badge>
                                            <span className="text-[11px] text-muted-foreground">
                                                {formatTimestamp(log.checked_at)}
                                            </span>
                                        </div>
                                    </div>
                                ))
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
