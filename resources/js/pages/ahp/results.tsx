import {
    AhpConsistencyBadge,
    formatMatrixNumber,
    type AhpAssessmentItem,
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
import { AlertTriangle, ArrowLeft, Calculator, CheckCircle2, Edit, Grid2X2, History, Printer } from 'lucide-react';

interface CalculationDetail {
    n: number;
    random_index: number;
    consistency_threshold: number;
    matrix: number[][];
    column_sums: number[];
    normalized_matrix: number[][];
    weighted_sums: number[];
    lambda_vector: number[];
    priority_weights: number[];
    weights_sum: number;
    lambda_max: number;
    consistency_index: number;
    consistency_ratio: number;
    is_consistent: boolean;
}

interface AhpResultsProps {
    evaluator: AhpEvaluatorItem;
    criteria: AhpCriterionItem[];
    assessment: AhpAssessmentItem | null;
    calculationDetail: CalculationDetail | null;
    canManage: boolean;
}

export default function AhpResults({
    evaluator,
    criteria,
    assessment,
    calculationDetail,
    canManage,
}: AhpResultsProps) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Pembobotan AHP', href: '/ahp' },
        { title: `Hasil Perhitungan — ${evaluator.title}`, href: '#' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Hasil Perhitungan AHP — ${evaluator.title}`} />

            <div className="flex flex-1 flex-col gap-6 bg-[#F4FAFD] p-4 md:p-6 dark:bg-slate-950">
                <FlashBanner />

                <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-[#DDF4FF] bg-white p-6 shadow-xs dark:border-sky-900/60 dark:bg-slate-900">
                    <div>
                        <div className="flex items-center gap-2 text-[#12618F]">
                            <Calculator className="h-5 w-5 text-[#08A9E8]" />
                            <span className="text-xs font-semibold uppercase tracking-wider">
                                Detail Perhitungan AHP
                            </span>
                        </div>
                        <h1 className="mt-1 text-2xl font-bold text-[#12618F] dark:text-slate-100">
                            {evaluator.title}
                        </h1>
                        {assessment && (
                            <div className="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                <span>
                                    Versi #{assessment.version_number} • Tanggal {assessment.assessment_date}
                                    {assessment.evaluator_name_snapshot
                                        ? ` • Evaluator: ${assessment.evaluator_name_snapshot}`
                                        : ''}
                                </span>
                                <AhpConsistencyBadge isConsistent={assessment.is_consistent} />
                                {assessment.is_test_data && (
                                    <Badge variant="outline" className="border-amber-300 text-amber-700">
                                        Data Uji
                                    </Badge>
                                )}
                            </div>
                        )}
                    </div>
                    <div className="flex flex-wrap gap-2 print:hidden">
                        {assessment && (
                            <Button asChild variant="outline">
                                <Link href={route('ahp.matrix', { evaluator: evaluator.id, assessment_id: assessment.id })}>
                                    <Grid2X2 className="mr-2 h-4 w-4 text-[#08A9E8]" />
                                    Matriks Awal
                                </Link>
                            </Button>
                        )}
                        <Button asChild variant="outline">
                            <Link href={route('ahp.history', evaluator.id)}>
                                <History className="mr-2 h-4 w-4 text-[#12618F]" />
                                Riwayat
                            </Link>
                        </Button>
                        {canManage && (
                            <Button asChild className="bg-[#08A9E8] text-white hover:bg-[#12618F]">
                                <Link href={route('ahp.input', evaluator.id)}>
                                    <Edit className="mr-2 h-4 w-4" />
                                    Revisi Penilaian
                                </Link>
                            </Button>
                        )}
                        <Button type="button" variant="outline" onClick={() => window.print()}>
                            <Printer className="mr-2 h-4 w-4 text-[#08A9E8]" />
                            Cetak
                        </Button>
                        <Button asChild variant="outline">
                            <Link href={route('ahp.index')}>
                                <ArrowLeft className="mr-2 h-4 w-4" />
                                Kembali
                            </Link>
                        </Button>
                    </div>
                </div>

                {!assessment || !calculationDetail ? (
                    <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs">
                        <CardContent className="p-10 text-center text-sm text-muted-foreground">
                            Belum ada perhitungan AHP yang tersedia untuk evaluator ini.
                        </CardContent>
                    </Card>
                ) : (
                    <>
                        {!calculationDetail.is_consistent ? (
                            <Card className="rounded-xl border-rose-300 bg-rose-50/80 shadow-xs dark:border-rose-900 dark:bg-rose-950/30">
                                <CardContent className="flex flex-wrap items-start justify-between gap-4 p-4">
                                    <div className="flex items-start gap-3">
                                        <AlertTriangle className="mt-0.5 h-5 w-5 shrink-0 text-rose-600" />
                                        <div className="space-y-1 text-sm">
                                            <p className="font-semibold text-rose-900 dark:text-rose-200">
                                                Peringatan: Penilaian Belum Konsisten (CR ={' '}
                                                {calculationDetail.consistency_ratio.toFixed(4)} &gt; 0,10)
                                            </p>
                                            <p className="text-xs text-rose-800 dark:text-rose-300">
                                                Rasio konsistensi melebihi ambang batas 0,10 sehingga hasil bobot ini{' '}
                                                <strong>tidak ditandai siap dipakai untuk Risk Scoring</strong>.
                                                Periksa kembali perbandingan berpasangan antar-kriteria yang saling
                                                bertentangan dan simpan revisi penilaian untuk menghitung ulang.
                                            </p>
                                        </div>
                                    </div>
                                    {canManage && (
                                        <Button asChild size="sm" className="bg-rose-600 text-white hover:bg-rose-700 print:hidden">
                                            <Link href={route('ahp.input', evaluator.id)}>
                                                Perbaiki Perbandingan
                                            </Link>
                                        </Button>
                                    )}
                                </CardContent>
                            </Card>
                        ) : (
                            <Card className="rounded-xl border-emerald-200 bg-emerald-50/60 shadow-xs dark:border-emerald-900 dark:bg-emerald-950/20">
                                <CardContent className="flex items-center gap-3 p-4 text-sm text-emerald-900 dark:text-emerald-200">
                                    <CheckCircle2 className="h-5 w-5 shrink-0 text-emerald-600" />
                                    <p>
                                        Penilaian dinyatakan <strong>KONSISTEN</strong> karena{' '}
                                        <strong>CR = {calculationDetail.consistency_ratio.toFixed(4)} ≤ 0,10</strong>{' '}
                                        dan dapat diterima sebagai hasil AHP evaluator ini.
                                    </p>
                                </CardContent>
                            </Card>
                        )}

                        <div className="grid grid-cols-2 gap-4 md:grid-cols-5">
                            <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs">
                                <CardContent className="p-4">
                                    <p className="text-xs text-muted-foreground">Lambda Maksimum (λ max)</p>
                                    <p className="mt-1 text-xl font-bold text-[#12618F]">
                                        {calculationDetail.lambda_max.toFixed(6)}
                                    </p>
                                </CardContent>
                            </Card>
                            <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs">
                                <CardContent className="p-4">
                                    <p className="text-xs text-muted-foreground">Consistency Index (CI)</p>
                                    <p className="mt-1 text-xl font-bold text-[#12618F]">
                                        {calculationDetail.consistency_index.toFixed(6)}
                                    </p>
                                </CardContent>
                            </Card>
                            <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs">
                                <CardContent className="p-4">
                                    <p className="text-xs text-muted-foreground">Random Index (RI, n=4)</p>
                                    <p className="mt-1 text-xl font-bold text-[#12618F]">
                                        {calculationDetail.random_index.toFixed(2)}
                                    </p>
                                </CardContent>
                            </Card>
                            <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs">
                                <CardContent className="p-4">
                                    <p className="text-xs text-muted-foreground">Consistency Ratio (CR)</p>
                                    <p
                                        className={`mt-1 text-xl font-bold ${
                                            calculationDetail.is_consistent ? 'text-emerald-700' : 'text-rose-700'
                                        }`}
                                    >
                                        {calculationDetail.consistency_ratio.toFixed(6)}
                                    </p>
                                </CardContent>
                            </Card>
                            <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs">
                                <CardContent className="p-4">
                                    <p className="text-xs text-muted-foreground">Jumlah Bobot</p>
                                    <p className="mt-1 text-xl font-bold text-[#08A9E8]">
                                        {calculationDetail.weights_sum.toFixed(6)}
                                    </p>
                                </CardContent>
                            </Card>
                        </div>

                        <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs dark:border-sky-900/60 dark:bg-slate-900">
                            <CardHeader>
                                <CardTitle className="text-base text-[#12618F]">
                                    Visualisasi &amp; Bobot Prioritas Kriteria
                                </CardTitle>
                                <CardDescription>
                                    Priority vector dihitung dari rata-rata tiap baris matriks ternormalisasi.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                {criteria.map((c, idx) => {
                                    const weight = calculationDetail.priority_weights[idx] ?? 0;
                                    const pct = weight * 100;

                                    return (
                                        <div key={c.code} className="space-y-1.5">
                                            <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
                                                <span className="font-semibold text-[#12618F]">
                                                    {c.code} — {c.name}
                                                </span>
                                                <span className="font-mono font-semibold text-[#08A9E8]">
                                                    {weight.toFixed(6)} ({pct.toFixed(2)}%)
                                                </span>
                                            </div>
                                            <div className="h-3.5 w-full overflow-hidden rounded-full bg-[#DDF4FF] dark:bg-slate-800">
                                                <div
                                                    className="h-full rounded-full bg-[#08A9E8] transition-all"
                                                    style={{ width: `${Math.min(100, pct)}%` }}
                                                />
                                            </div>
                                        </div>
                                    );
                                })}
                            </CardContent>
                        </Card>

                        <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs dark:border-sky-900/60 dark:bg-slate-900">
                            <CardHeader>
                                <CardTitle className="text-base text-[#12618F]">
                                    Matriks Normalisasi, Priority Vector, &amp; Vektor Konsistensi
                                </CardTitle>
                                <CardDescription>
                                    Setiap sel bernilai <code>A[i][j] / Jumlah Kolom[j]</code>;{' '}
                                    <code>λ max = Rata-rata ((A·w) / w)</code>.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow className="bg-[#DDF4FF]/70">
                                            <TableHead>Kriteria</TableHead>
                                            {criteria.map((c) => (
                                                <TableHead key={c.code} className="text-center">
                                                    {c.code}
                                                </TableHead>
                                            ))}
                                            <TableHead className="text-center">Priority Vector (Bobot)</TableHead>
                                            <TableHead className="text-center">A·w</TableHead>
                                            <TableHead className="text-center">(A·w) / w</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {criteria.map((rowCrit, i) => (
                                            <TableRow key={rowCrit.code}>
                                                <TableCell className="font-semibold text-[#12618F]">
                                                    {rowCrit.code}
                                                </TableCell>
                                                {criteria.map((colCrit, j) => (
                                                    <TableCell key={colCrit.code} className="text-center font-mono text-xs">
                                                        {calculationDetail.normalized_matrix[i][j].toFixed(6)}
                                                    </TableCell>
                                                ))}
                                                <TableCell className="text-center font-mono text-xs font-bold text-[#08A9E8]">
                                                    {calculationDetail.priority_weights[i].toFixed(6)}
                                                </TableCell>
                                                <TableCell className="text-center font-mono text-xs">
                                                    {calculationDetail.weighted_sums[i].toFixed(6)}
                                                </TableCell>
                                                <TableCell className="text-center font-mono text-xs">
                                                    {calculationDetail.lambda_vector[i].toFixed(6)}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </CardContent>
                        </Card>

                        <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs dark:border-sky-900/60 dark:bg-slate-900">
                            <CardHeader>
                                <CardTitle className="text-base text-[#12618F]">
                                    Matriks Perbandingan Berpasangan Awal &amp; Jumlah Kolom
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow className="bg-[#DDF4FF]/70">
                                            <TableHead>Kriteria</TableHead>
                                            {criteria.map((c) => (
                                                <TableHead key={c.code} className="text-center">
                                                    {c.code}
                                                </TableHead>
                                            ))}
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {criteria.map((rowCrit, i) => (
                                            <TableRow key={rowCrit.code}>
                                                <TableCell className="font-semibold text-[#12618F]">
                                                    {rowCrit.code}
                                                </TableCell>
                                                {criteria.map((colCrit, j) => (
                                                    <TableCell key={colCrit.code} className="text-center font-mono text-xs">
                                                        {formatMatrixNumber(calculationDetail.matrix[i][j])}
                                                    </TableCell>
                                                ))}
                                            </TableRow>
                                        ))}
                                        <TableRow className="bg-[#F4FAFD] font-semibold">
                                            <TableCell className="text-[#12618F]">Jumlah Kolom</TableCell>
                                            {calculationDetail.column_sums.map((sumVal, idx) => (
                                                <TableCell key={idx} className="text-center font-mono text-xs text-[#12618F]">
                                                    {sumVal.toFixed(6)}
                                                </TableCell>
                                            ))}
                                        </TableRow>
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
