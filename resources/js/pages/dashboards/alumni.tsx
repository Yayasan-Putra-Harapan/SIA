import { LegalizationStatusBadge } from '@/components/alumni/legalization-status-badge';
import { RoleHeroBanner } from '@/components/dashboard/role-ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type EducationUnitSummary, type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight, ClipboardList, FileCheck2, UserCheck } from 'lucide-react';

interface AlumniDashboardProps {
    alumnus: {
        id: number;
        nis: string | null;
        nisn: string | null;
        graduation_year: string | null;
        phone: string | null;
        email: string | null;
        current_activity: string | null;
        job_title: string | null;
        institution_name: string | null;
        address: string | null;
        education_unit: EducationUnitSummary | null;
    } | null;
    profileCompleteness?: {
        filled: number;
        total: number;
        percentage: number;
    };
    legalizationCount: number;
    latestLegalization: {
        id: number;
        request_number: string;
        status: string;
        submitted_at: string;
        document_type: { name: string } | null;
    } | null;
    legalizationHistory?: Array<{
        id: number;
        request_number: string;
        status: string;
        submitted_at: string;
        document_type: { name: string } | null;
    }>;
    profileChangeRequests?: Array<{
        id: number;
        field_name: string;
        requested_value: string;
        status: string;
        created_at: string;
    }>;
    tracerSummary: {
        available_count: number;
        submitted_count: number;
        pending_period_id: number | null;
        pending_period_title: string | null;
    };
}

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard Alumni',
        href: '/alumni/dashboard',
    },
];

export default function AlumniDashboard({
    alumnus,
    profileCompleteness,
    legalizationCount,
    latestLegalization,
    legalizationHistory = [],
    profileChangeRequests = [],
    tracerSummary,
}: AlumniDashboardProps) {
    const { auth } = usePage<SharedData>().props;
    const user = auth.user;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard Alumni" />

            <div className="flex flex-1 flex-col gap-5 p-4 sm:gap-6 md:p-6">
                <RoleHeroBanner
                    badges={
                        <>
                            <Badge className="border-0 bg-white/20 text-white backdrop-blur-xs hover:bg-white/25">
                                Alumni
                            </Badge>
                            {alumnus?.graduation_year && (
                                <Badge variant="outline" className="border-white/30 bg-white/10 text-white">
                                    Angkatan {alumnus.graduation_year}
                                </Badge>
                            )}
                            {alumnus?.education_unit && (
                                <Badge variant="outline" className="border-white/30 bg-white/10 text-white">
                                    {alumnus.education_unit.name}
                                </Badge>
                            )}
                        </>
                    }
                    title={`Selamat Datang, ${user.name}`}
                    description="Portal layanan alumni Yayasan Pendidikan Putra Harapan Purwokerto untuk pembaruan profil, legalisasi dokumen, dan tracer study."
                    actions={
                        <Button
                            asChild
                            variant="secondary"
                            className="w-full rounded-xl bg-white/95 text-[#0F2D4A] hover:bg-white sm:w-auto"
                        >
                            <Link href={route('alumni.profile.edit')}>
                                <UserCheck className="mr-2 h-4 w-4 text-[#08A9E8]" />
                                Perbarui Profil Alumni
                            </Link>
                        </Button>
                    }
                />

                <div className="grid grid-cols-1 gap-5 md:grid-cols-2 lg:grid-cols-3">
                    <Card>
                        <CardHeader>
                            <div className="flex items-center justify-between gap-2">
                                <CardTitle className="text-lg text-[#12618F] dark:text-sky-200">
                                    Kelengkapan Profil
                                </CardTitle>
                                {profileCompleteness && (
                                    <Badge className="border border-[#08A9E8]/25 bg-[#DDF4FF] text-[#12618F] dark:bg-sky-950 dark:text-sky-200">
                                        {profileCompleteness.percentage}%
                                    </Badge>
                                )}
                            </div>
                            <CardDescription>Ringkasan data kelulusan dan kontak pribadi</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3 text-sm">
                            {profileCompleteness && (
                                <div className="h-2.5 w-full overflow-hidden rounded-full bg-[#DDF4FF] dark:bg-slate-800">
                                    <div
                                        className="h-full rounded-full bg-gradient-to-r from-[#12618F] to-[#08A9E8] transition-all duration-500"
                                        style={{ width: `${profileCompleteness.percentage}%` }}
                                    />
                                </div>
                            )}
                            <div className="flex flex-col gap-0.5 border-b border-border/60 pb-2 sm:flex-row sm:items-center sm:justify-between">
                                <span className="text-xs text-muted-foreground sm:text-sm">Unit Asal</span>
                                <span className="font-medium sm:text-right">
                                    {alumnus?.education_unit?.name ?? '-'}
                                </span>
                            </div>
                            <div className="flex flex-col gap-0.5 border-b border-border/60 pb-2 sm:flex-row sm:items-center sm:justify-between">
                                <span className="text-xs text-muted-foreground sm:text-sm">Tahun Lulus</span>
                                <span className="font-medium sm:text-right">{alumnus?.graduation_year ?? '-'}</span>
                            </div>
                            <div className="flex flex-col gap-0.5 border-b border-border/60 pb-2 sm:flex-row sm:items-center sm:justify-between">
                                <span className="text-xs text-muted-foreground sm:text-sm">NIS / NISN</span>
                                <span className="font-medium sm:text-right">
                                    {alumnus?.nis || '-'} / {alumnus?.nisn || '-'}
                                </span>
                            </div>
                            <div className="flex flex-col gap-0.5 sm:flex-row sm:items-center sm:justify-between">
                                <span className="text-xs text-muted-foreground sm:text-sm">Aktivitas Saat Ini</span>
                                <span className="font-medium sm:text-right">
                                    {alumnus?.current_activity ?? 'Belum diisi'}
                                </span>
                            </div>
                        </CardContent>
                    </Card>

                    <Card className="flex flex-col justify-between rounded-xl border-[#DDF4FF] bg-white shadow-xs">
                        <CardHeader>
                            <div className="mb-2 flex items-center justify-between">
                                <div className="flex h-10 w-10 items-center justify-center rounded-lg bg-[#DDF4FF] text-[#12618F]">
                                    <FileCheck2 className="h-5 w-5" />
                                </div>
                                <Badge variant="outline">{legalizationCount} Permohonan</Badge>
                            </div>
                            <CardTitle className="text-lg text-[#12618F]">Layanan Legalisasi</CardTitle>
                            <CardDescription>
                                {latestLegalization ? (
                                    <span className="flex flex-wrap items-center gap-2 pt-1">
                                        <span>Terbaru: {latestLegalization.request_number}</span>
                                        <LegalizationStatusBadge status={latestLegalization.status} />
                                    </span>
                                ) : (
                                    'Belum ada permohonan legalisasi yang diajukan.'
                                )}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <Button asChild variant="outline" className="w-full border-[#DDF4FF] hover:bg-[#F4FAFD]">
                                <Link href={route('alumni.legalization')}>
                                    Buka Layanan Legalisasi
                                    <ArrowRight className="ml-2 h-4 w-4" />
                                </Link>
                            </Button>
                        </CardContent>
                    </Card>

                    <Card className="flex flex-col justify-between rounded-xl border-[#DDF4FF] bg-white shadow-xs">
                        <CardHeader>
                            <div className="mb-2 flex items-center justify-between">
                                <div className="flex h-10 w-10 items-center justify-center rounded-lg bg-[#DDF4FF] text-[#12618F]">
                                    <ClipboardList className="h-5 w-5" />
                                </div>
                                {tracerSummary.available_count > 0 ? (
                                    <Badge variant="outline">
                                        {tracerSummary.submitted_count}/{tracerSummary.available_count} Terisi
                                    </Badge>
                                ) : (
                                    <Badge variant="outline">Belum Ada Periode</Badge>
                                )}
                            </div>
                            <CardTitle className="text-lg text-[#12618F]">Tracer Study</CardTitle>
                            <CardDescription>
                                {tracerSummary.available_count === 0
                                    ? 'Belum ada kuesioner tracer study aktif untuk angkatan Anda.'
                                    : tracerSummary.pending_period_title
                                      ? `Menunggu pengisian: ${tracerSummary.pending_period_title}`
                                      : 'Seluruh periode tracer study aktif telah Anda selesaikan.'}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <Button asChild variant="outline" className="w-full border-[#DDF4FF] hover:bg-[#F4FAFD]">
                                <Link href={route('alumni.tracer-study')}>
                                    Buka Tracer Study
                                    <ArrowRight className="ml-2 h-4 w-4" />
                                </Link>
                            </Button>
                        </CardContent>
                    </Card>
                </div>

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                    <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs">
                        <CardHeader>
                            <CardTitle className="text-base text-[#12618F]">Riwayat Permohonan Legalisasi Terbaru</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-2 text-xs">
                            {legalizationHistory.length === 0 ? (
                                <p className="text-muted-foreground">Belum ada riwayat permohonan legalisasi.</p>
                            ) : (
                                legalizationHistory.map((item) => (
                                    <div
                                        key={item.id}
                                        className="flex flex-col gap-2 rounded-xl border border-[#DDF4FF] p-3 transition-colors hover:bg-[#F4FAFD]/70 sm:flex-row sm:items-center sm:justify-between dark:border-sky-900/50 dark:hover:bg-slate-900/50"
                                    >
                                        <div className="min-w-0">
                                            <p className="truncate font-semibold text-[#12618F] dark:text-sky-200">
                                                {item.request_number}
                                            </p>
                                            <p className="truncate text-muted-foreground">{item.document_type?.name}</p>
                                        </div>
                                        <div className="flex items-center justify-between gap-2 sm:justify-end">
                                            <LegalizationStatusBadge status={item.status} />
                                            <Button asChild size="sm" variant="ghost">
                                                <Link href={route('alumni.legalization.show', item.id)}>Detail</Link>
                                            </Button>
                                        </div>
                                    </div>
                                ))
                            )}
                        </CardContent>
                    </Card>

                    <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs">
                        <CardHeader>
                            <CardTitle className="text-base text-[#12618F]">Riwayat Pengajuan Koreksi Profil</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-2 text-xs">
                            {profileChangeRequests.length === 0 ? (
                                <p className="text-muted-foreground">Belum ada pengajuan koreksi data administratif.</p>
                            ) : (
                                profileChangeRequests.map((req) => (
                                    <div
                                        key={req.id}
                                        className="flex flex-col gap-2 rounded-xl border border-[#DDF4FF] p-3 transition-colors hover:bg-[#F4FAFD]/70 sm:flex-row sm:items-center sm:justify-between dark:border-sky-900/50 dark:hover:bg-slate-900/50"
                                    >
                                        <div className="min-w-0">
                                            <p className="truncate font-semibold text-[#12618F] dark:text-sky-200">
                                                {req.field_name} → {req.requested_value}
                                            </p>
                                            <p className="text-muted-foreground">
                                                {new Date(req.created_at).toLocaleDateString('id-ID')}
                                            </p>
                                        </div>
                                        <Badge variant="outline" className="w-fit shrink-0">
                                            {req.status}
                                        </Badge>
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
