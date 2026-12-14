import {
    AhpConsistencyBadge,
    formatMatrixNumber,
    type AhpAssessmentItem,
    type AhpCriterionItem,
    type AhpEvaluatorItem,
} from '@/components/ahp/ahp-types-and-badges';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Calculator, Edit, Grid2X2 } from 'lucide-react';

interface AhpMatrixProps {
    evaluator: AhpEvaluatorItem;
    criteria: AhpCriterionItem[];
    assessment: AhpAssessmentItem | null;
    canManage: boolean;
}

export default function AhpMatrix({ evaluator, criteria, assessment, canManage }: AhpMatrixProps) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Pembobotan AHP', href: '/ahp' },
        { title: `Detail Matriks — ${evaluator.title}`, href: '#' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Detail Matriks AHP — ${evaluator.title}`} />

            <div className="flex flex-1 flex-col gap-6 bg-[#F4FAFD] p-4 md:p-6 dark:bg-slate-950">
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-[#DDF4FF] bg-white p-6 shadow-xs dark:border-sky-900/60 dark:bg-slate-900">
                    <div>
                        <div className="flex items-center gap-2 text-[#12618F]">
                            <Grid2X2 className="h-5 w-5 text-[#08A9E8]" />
                            <span className="text-xs font-semibold uppercase tracking-wider">Detail Matriks 4 × 4</span>
                        </div>
                        <h1 className="mt-1 text-2xl font-bold text-[#12618F] dark:text-slate-100">
                            {evaluator.title}
                        </h1>
                        {assessment && (
                            <div className="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                <span>
                                    Versi #{assessment.version_number} • Tanggal {assessment.assessment_date}
                                </span>
                                <AhpConsistencyBadge isConsistent={assessment.is_consistent} />
                            </div>
                        )}
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {assessment && (
                            <Button asChild className="bg-[#08A9E8] text-white hover:bg-[#12618F]">
                                <Link href={route('ahp.results', { evaluator: evaluator.id, assessment_id: assessment.id })}>
                                    <Calculator className="mr-2 h-4 w-4" />
                                    Lihat Hasil Perhitungan
                                </Link>
                            </Button>
                        )}
                        {canManage && (
                            <Button asChild variant="outline">
                                <Link href={route('ahp.input', evaluator.id)}>
                                    <Edit className="mr-2 h-4 w-4 text-[#08A9E8]" />
                                    Ubah Penilaian
                                </Link>
                            </Button>
                        )}
                        <Button asChild variant="outline">
                            <Link href={route('ahp.index')}>
                                <ArrowLeft className="mr-2 h-4 w-4" />
                                Daftar Evaluator
                            </Link>
                        </Button>
                    </div>
                </div>

                {!assessment ? (
                    <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs">
                        <CardContent className="p-10 text-center text-sm text-muted-foreground">
                            Belum ada matriks perbandingan berpasangan yang tersimpan untuk evaluator ini.
                        </CardContent>
                    </Card>
                ) : (
                    <>
                        <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs dark:border-sky-900/60 dark:bg-slate-900">
                            <CardHeader>
                                <CardTitle className="text-base text-[#12618F]">
                                    Matriks Perbandingan Berpasangan 4 × 4 &amp; Jumlah Kolom
                                </CardTitle>
                                <CardDescription>
                                    Nilai di bawah diagonal utama merupakan kebalikan resiprokal (1 / nilai pasangan).
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow className="bg-[#DDF4FF]/70">
                                            <TableHead>Kriteria</TableHead>
                                            {criteria.map((c) => (
                                                <TableHead key={c.code} className="text-center">
                                                    {c.code} — {c.name}
                                                </TableHead>
                                            ))}
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {criteria.map((rowCrit, i) => (
                                            <TableRow key={rowCrit.code}>
                                                <TableCell className="font-semibold text-[#12618F]">
                                                    {rowCrit.code} — {rowCrit.name}
                                                </TableCell>
                                                {criteria.map((colCrit, j) => (
                                                    <TableCell key={colCrit.code} className="text-center font-mono text-xs">
                                                        {formatMatrixNumber(assessment.matrix_snapshot[i][j])}
                                                    </TableCell>
                                                ))}
                                            </TableRow>
                                        ))}
                                        <TableRow className="bg-[#F4FAFD] font-semibold">
                                            <TableCell className="text-[#12618F]">Jumlah Kolom</TableCell>
                                            {assessment.column_sums_snapshot.map((sumVal, idx) => (
                                                <TableCell key={idx} className="text-center font-mono text-xs text-[#12618F]">
                                                    {Number(sumVal).toFixed(4)}
                                                </TableCell>
                                            ))}
                                        </TableRow>
                                    </TableBody>
                                </Table>
                            </CardContent>
                        </Card>

                        <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs dark:border-sky-900/60 dark:bg-slate-900">
                            <CardHeader>
                                <CardTitle className="text-base text-[#12618F]">
                                    Rincian Pasangan Perbandingan (Skala Saaty 1–9)
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <Table>
                                    <TableHeader>
                                        <TableRow className="bg-[#DDF4FF]/70">
                                            <TableHead>Pasangan</TableHead>
                                            <TableHead>Prioritas Pilihan</TableHead>
                                            <TableHead className="text-center">Skala Saaty</TableHead>
                                            <TableHead className="text-center">Nilai (Baris vs Kolom)</TableHead>
                                            <TableHead className="text-center">Resiprokal (Kebalikan)</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {(assessment.comparisons ?? []).map((pair) => (
                                            <TableRow key={pair.id}>
                                                <TableCell className="font-medium text-[#12618F]">
                                                    {pair.row_criterion_code} vs {pair.col_criterion_code}
                                                </TableCell>
                                                <TableCell>
                                                    <Badge variant="outline">
                                                        {pair.preferred_side === 'equal'
                                                            ? 'Sama Penting'
                                                            : pair.preferred_side === 'left'
                                                              ? `${pair.row_criterion_code} Lebih Penting`
                                                              : `${pair.col_criterion_code} Lebih Penting`}
                                                    </Badge>
                                                </TableCell>
                                                <TableCell className="text-center font-semibold">{pair.saaty_scale}</TableCell>
                                                <TableCell className="text-center font-mono text-xs">
                                                    {pair.numeric_value.toFixed(4)}
                                                </TableCell>
                                                <TableCell className="text-center font-mono text-xs">
                                                    {pair.reciprocal_value.toFixed(4)}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </CardContent>
                        </Card>
                    </>
                )}
            </div>
        </AppLayout>
    );
}
