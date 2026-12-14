import {
    AhpConsistencyBadge,
    type AhpCriterionItem,
    type AhpEvaluatorItem,
} from '@/components/ahp/ahp-types-and-badges';
import { FlashBanner } from '@/components/master-data/flash-banner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { AlertCircle, ArrowLeft, BarChart3, Eye, Printer } from 'lucide-react';

interface AhpRecapProps {
    criteria: AhpCriterionItem[];
    evaluators: AhpEvaluatorItem[];
    riskScoringStatus: {
        ready: boolean;
        status: string;
        message: string;
    };
    isFoundationAdmin: boolean;
    canManage: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Pembobotan AHP', href: '/ahp' },
    { title: 'Rekap Bobot Semua Evaluator', href: '/ahp/rekap' },
];

export default function AhpRecap({
    criteria,
    evaluators,
    riskScoringStatus,
    isFoundationAdmin,
}: AhpRecapProps) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Rekap Bobot Evaluator AHP" />

            <div className="flex flex-1 flex-col gap-6 bg-[#F4FAFD] p-4 md:p-6 dark:bg-slate-950">
                <FlashBanner />

                <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-[#DDF4FF] bg-white p-6 shadow-xs dark:border-sky-900/60 dark:bg-slate-900">
                    <div>
                        <div className="flex items-center gap-2 text-[#12618F]">
                            <BarChart3 className="h-5 w-5 text-[#08A9E8]" />
                            <span className="text-xs font-semibold uppercase tracking-wider">
                                Rekapitulasi Lintas Evaluator
                            </span>
                        </div>
                        <h1 className="mt-1 text-2xl font-bold text-[#12618F] dark:text-slate-100">
                            Rekap Bobot AHP Seluruh Evaluator
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {isFoundationAdmin
                                ? 'Perbandingan bobot kriteria C1–C4 serta uji konsistensi dari Kepala Sekolah SD, SMP, dan SMA.'
                                : 'Hasil bobot kriteria AHP yang relevan dengan jenjang unit pendidikan Anda.'}
                        </p>
                    </div>
                    <div className="flex gap-2 print:hidden">
                        <Button type="button" variant="outline" onClick={() => window.print()}>
                            <Printer className="mr-2 h-4 w-4 text-[#08A9E8]" />
                            Cetak Rekap
                        </Button>
                        <Button asChild variant="outline">
                            <Link href={route('ahp.index')}>
                                <ArrowLeft className="mr-2 h-4 w-4" />
                                Daftar Evaluator
                            </Link>
                        </Button>
                    </div>
                </div>

                <Card className="rounded-xl border-amber-200 bg-amber-50/70 shadow-xs dark:border-amber-900 dark:bg-amber-950/20">
                    <CardContent className="flex items-start gap-3 p-4 text-sm text-amber-900 dark:text-amber-200">
                        <AlertCircle className="mt-0.5 h-5 w-5 shrink-0 text-amber-600" />
                        <div className="space-y-1">
                            <p className="font-semibold">Status Bobot Final Gabungan: Belum Ditetapkan</p>
                            <p className="text-xs">
                                {riskScoringStatus.message} Hasil masing-masing evaluator tetap disimpan terpisah agar
                                dapat ditelusuri dan tidak mengklaim hasil satu evaluator sebagai bobot final gabungan.
                            </p>
                        </div>
                    </CardContent>
                </Card>

                <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs dark:border-sky-900/60 dark:bg-slate-900">
                    <CardHeader>
                        <CardTitle className="text-base text-[#12618F]">
                            Tabel Perbandingan Hasil Penilaian Evaluator
                        </CardTitle>
                        <CardDescription>
                            Bobot ditampilkan per kriteria (C1–C4) beserta nilai CI, CR, dan status konsistensi.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow className="bg-[#DDF4FF]/70">
                                    <TableHead>Evaluator &amp; Jenjang</TableHead>
                                    <TableHead>Tanggal Penilaian</TableHead>
                                    <TableHead>Status Matriks</TableHead>
                                    {criteria.map((c) => (
                                        <TableHead key={c.code} className="text-right">
                                            {c.code}
                                        </TableHead>
                                    ))}
                                    <TableHead className="text-right">CI</TableHead>
                                    <TableHead className="text-right">CR</TableHead>
                                    <TableHead>Konsistensi</TableHead>
                                    <TableHead className="text-right print:hidden">Aksi</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {evaluators.map((evaluator) => {
                                    const assess = evaluator.current_assessment;
                                    const weightsByCode = Object.fromEntries(
                                        (assess?.priority_weights ?? []).map((pw) => [pw.criterion_code, pw])
                                    );

                                    return (
                                        <TableRow key={evaluator.id}>
                                            <TableCell>
                                                <div className="font-semibold text-[#12618F]">{evaluator.title}</div>
                                                <div className="text-xs text-muted-foreground">
                                                    {evaluator.evaluator_name ?? 'Nama belum diisi'} •{' '}
                                                    {evaluator.school_level.toUpperCase()}
                                                </div>
                                            </TableCell>
                                            <TableCell className="text-xs whitespace-nowrap">
                                                {assess ? assess.assessment_date : '-'}
                                            </TableCell>
                                            <TableCell>
                                                {assess ? (
                                                    <div className="flex flex-wrap gap-1">
                                                        <Badge className="bg-[#DDF4FF] text-[#12618F] hover:bg-[#DDF4FF]">
                                                            Lengkap (v{assess.version_number})
                                                        </Badge>
                                                        {assess.is_test_data && (
                                                            <Badge variant="outline" className="border-amber-300 text-amber-700">
                                                                Data Uji
                                                            </Badge>
                                                        )}
                                                    </div>
                                                ) : (
                                                    <Badge variant="outline">Belum Diisi</Badge>
                                                )}
                                            </TableCell>
                                            {criteria.map((c) => {
                                                const pw = weightsByCode[c.code];
                                                return (
                                                    <TableCell key={c.code} className="text-right font-mono text-xs">
                                                        {pw ? `${(pw.weight * 100).toFixed(2)}%` : '-'}
                                                    </TableCell>
                                                );
                                            })}
                                            <TableCell className="text-right font-mono text-xs">
                                                {assess ? assess.consistency_index.toFixed(4) : '-'}
                                            </TableCell>
                                            <TableCell className="text-right font-mono text-xs">
                                                {assess ? assess.consistency_ratio.toFixed(4) : '-'}
                                            </TableCell>
                                            <TableCell>
                                                <AhpConsistencyBadge isConsistent={assess?.is_consistent ?? null} />
                                            </TableCell>
                                            <TableCell className="text-right print:hidden">
                                                {assess && (
                                                    <Button asChild size="sm" variant="ghost">
                                                        <Link href={route('ahp.results', evaluator.id)}>
                                                            <Eye className="mr-1 h-4 w-4 text-[#08A9E8]" />
                                                            Detail
                                                        </Link>
                                                    </Button>
                                                )}
                                            </TableCell>
                                        </TableRow>
                                    );
                                })}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
