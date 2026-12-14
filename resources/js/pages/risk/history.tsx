import { PaginationBar } from '@/components/master-data/pagination-bar';
import { RiskCategoryBadge } from '@/components/risk/risk-category-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type PaginatedData } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Eye, History } from 'lucide-react';

interface RunRow {
    id: number;
    scope_type: string;
    total_targeted: number;
    completed_count: number;
    incomplete_count: number;
    is_test_data: boolean;
    analyzed_at: string;
    education_unit: { code: string; name: string } | null;
    classroom: { name: string } | null;
    student: { full_name: string } | null;
    academic_year: { name: string } | null;
    semester: { name: string } | null;
    analyzed_by_user: { name: string } | null;
}

interface HistoricalAssessmentRow {
    id: number;
    version_number: number;
    is_current: boolean;
    analysis_status: string;
    risk_score: number | null;
    risk_category: string | null;
    analyzed_at: string;
    student: { nis: string | null; full_name: string } | null;
    education_unit: { code: string } | null;
    classroom: { name: string } | null;
    academic_year: { name: string } | null;
    semester: { name: string } | null;
    analyzed_by_user: { name: string } | null;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard Risk Scoring', href: '/risiko' },
    { title: 'Riwayat Analisis', href: '/risiko/riwayat' },
];

export default function RiskHistory({
    runs,
    assessments,
}: {
    runs: RunRow[];
    assessments: PaginatedData<HistoricalAssessmentRow>;
}) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Riwayat Analisis Risk Scoring" />

            <div className="flex flex-1 flex-col gap-6 bg-[#F4FAFD] p-4 md:p-6 dark:bg-slate-950">
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-[#DDF4FF] bg-white p-6 shadow-xs">
                    <div>
                        <div className="flex items-center gap-2 text-[#12618F]">
                            <History className="h-5 w-5 text-[#08A9E8]" />
                            <span className="text-xs font-semibold uppercase tracking-wider">Audit Trail</span>
                        </div>
                        <h1 className="mt-1 text-2xl font-bold text-[#12618F]">Riwayat Analisis Risk Scoring</h1>
                        <p className="text-sm text-muted-foreground">
                            Setiap proses analisis dan analisis ulang menghasilkan versi rekaman baru tanpa menghapus hasil
                            periode atau versi sebelumnya.
                        </p>
                    </div>
                    <Button asChild variant="outline">
                        <Link href={route('risk.dashboard')}>
                            <ArrowLeft className="mr-2 h-4 w-4" />
                            Dashboard
                        </Link>
                    </Button>
                </div>

                <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs">
                    <CardHeader className="pb-3">
                        <CardTitle className="text-base text-[#12618F]">Log Eksekusi Analisis ({runs.length})</CardTitle>
                    </CardHeader>
                    <CardContent className="overflow-x-auto">
                        {runs.length === 0 ? (
                            <p className="text-sm text-muted-foreground">Belum ada eksekusi analisis yang dicatat.</p>
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow className="bg-[#DDF4FF]/70">
                                        <TableHead>Waktu</TableHead>
                                        <TableHead>Cakupan</TableHead>
                                        <TableHead>Periode</TableHead>
                                        <TableHead className="text-right">Target</TableHead>
                                        <TableHead className="text-right">Selesai</TableHead>
                                        <TableHead className="text-right">Belum Lengkap</TableHead>
                                        <TableHead>Pelaksana</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {runs.map((run) => (
                                        <TableRow key={run.id}>
                                            <TableCell className="text-xs whitespace-nowrap">
                                                {new Date(run.analyzed_at).toLocaleString('id-ID')}
                                            </TableCell>
                                            <TableCell className="text-xs">
                                                <Badge variant="outline" className="mr-1.5">
                                                    {run.scope_type}
                                                </Badge>
                                                {run.student?.full_name ??
                                                    run.classroom?.name ??
                                                    run.education_unit?.name ??
                                                    '-'}
                                            </TableCell>
                                            <TableCell className="text-xs">
                                                {run.academic_year?.name} • {run.semester?.name}
                                            </TableCell>
                                            <TableCell className="text-right">{run.total_targeted}</TableCell>
                                            <TableCell className="text-right font-semibold text-emerald-700">
                                                {run.completed_count}
                                            </TableCell>
                                            <TableCell className="text-right text-amber-700">
                                                {run.incomplete_count}
                                            </TableCell>
                                            <TableCell className="text-xs">{run.analyzed_by_user?.name ?? '-'}</TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}
                    </CardContent>
                </Card>

                <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs">
                    <CardHeader className="pb-3">
                        <CardTitle className="text-base text-[#12618F]">
                            Riwayat Versi Penilaian Siswa ({assessments.total})
                        </CardTitle>
                        <CardDescription>Mencakup versi aktif maupun versi lama sebelum analisis ulang.</CardDescription>
                    </CardHeader>
                    <CardContent className="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow className="bg-[#DDF4FF]/70">
                                    <TableHead>Siswa</TableHead>
                                    <TableHead>Versi</TableHead>
                                    <TableHead>Periode</TableHead>
                                    <TableHead className="text-right">Skor</TableHead>
                                    <TableHead>Kategori</TableHead>
                                    <TableHead>Waktu</TableHead>
                                    <TableHead className="text-right">Aksi</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {assessments.data.map((row) => (
                                    <TableRow key={row.id}>
                                        <TableCell>
                                            <div className="font-medium text-[#12618F]">{row.student?.full_name}</div>
                                            <div className="text-xs text-muted-foreground">
                                                {row.education_unit?.code} • {row.classroom?.name ?? '-'}
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant={row.is_current ? 'default' : 'outline'}>
                                                v{row.version_number} {row.is_current ? '(Aktif)' : ''}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="text-xs">
                                            {row.academic_year?.name} • {row.semester?.name}
                                        </TableCell>
                                        <TableCell className="text-right font-mono text-xs font-bold">
                                            {row.risk_score !== null ? row.risk_score.toFixed(4) : '-'}
                                        </TableCell>
                                        <TableCell>
                                            <RiskCategoryBadge
                                                category={row.risk_category}
                                                analysisStatus={row.analysis_status}
                                            />
                                        </TableCell>
                                        <TableCell className="text-xs whitespace-nowrap">
                                            {new Date(row.analyzed_at).toLocaleString('id-ID')}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <Button asChild size="sm" variant="ghost">
                                                <Link href={route('risk.show', row.id)}>
                                                    <Eye className="mr-1 h-4 w-4 text-[#08A9E8]" />
                                                    Lihat
                                                </Link>
                                            </Button>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                        <div className="mt-4">
                            <PaginationBar links={assessments.links} />
                        </div>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
