import {
    AhpConsistencyBadge,
    type AhpAssessmentItem,
    type AhpCriterionItem,
    type AhpEvaluatorItem,
} from '@/components/ahp/ahp-types-and-badges';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Calculator, Edit, Grid2X2, History } from 'lucide-react';

interface AhpHistoryProps {
    evaluator: AhpEvaluatorItem;
    criteria: AhpCriterionItem[];
    assessments: AhpAssessmentItem[];
    canManage: boolean;
}

export default function AhpHistory({ evaluator, criteria, assessments, canManage }: AhpHistoryProps) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Pembobotan AHP', href: '/ahp' },
        { title: `Riwayat Penilaian — ${evaluator.title}`, href: '#' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Riwayat Penilaian AHP — ${evaluator.title}`} />

            <div className="flex flex-1 flex-col gap-6 bg-[#F4FAFD] p-4 md:p-6 dark:bg-slate-950">
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-[#DDF4FF] bg-white p-6 shadow-xs dark:border-sky-900/60 dark:bg-slate-900">
                    <div>
                        <div className="flex items-center gap-2 text-[#12618F]">
                            <History className="h-5 w-5 text-[#08A9E8]" />
                            <span className="text-xs font-semibold uppercase tracking-wider">
                                Log Versi Penilaian AHP
                            </span>
                        </div>
                        <h1 className="mt-1 text-2xl font-bold text-[#12618F] dark:text-slate-100">
                            Riwayat Penilaian — {evaluator.title}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Seluruh revisi penilaian wawancara tersimpan permanen tanpa menghapus versi terdahulu.
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {canManage && (
                            <Button asChild className="bg-[#08A9E8] text-white hover:bg-[#12618F]">
                                <Link href={route('ahp.input', evaluator.id)}>
                                    <Edit className="mr-2 h-4 w-4" />
                                    Input Revisi Baru
                                </Link>
                            </Button>
                        )}
                        <Button asChild variant="outline">
                            <Link href={route('ahp.index')}>
                                <ArrowLeft className="mr-2 h-4 w-4" />
                                Kembali
                            </Link>
                        </Button>
                    </div>
                </div>

                <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs dark:border-sky-900/60 dark:bg-slate-900">
                    <CardHeader>
                        <CardTitle className="text-base text-[#12618F]">
                            Daftar Versi Penilaian ({assessments.length})
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="overflow-x-auto">
                        {assessments.length === 0 ? (
                            <p className="py-8 text-center text-sm text-muted-foreground">
                                Belum ada riwayat penilaian tersimpan untuk evaluator ini.
                            </p>
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow className="bg-[#DDF4FF]/70">
                                        <TableHead>Versi</TableHead>
                                        <TableHead>Tanggal &amp; Penginput</TableHead>
                                        {criteria.map((c) => (
                                            <TableHead key={c.code} className="text-right">
                                                {c.code}
                                            </TableHead>
                                        ))}
                                        <TableHead className="text-right">CR</TableHead>
                                        <TableHead>Konsistensi</TableHead>
                                        <TableHead>Catatan</TableHead>
                                        <TableHead className="text-right">Aksi</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {assessments.map((row) => {
                                        const weightsByCode = Object.fromEntries(
                                            (row.priority_weights ?? []).map((pw) => [pw.criterion_code, pw])
                                        );

                                        return (
                                            <TableRow key={row.id}>
                                                <TableCell className="whitespace-nowrap">
                                                    <div className="flex items-center gap-1.5">
                                                        <span className="font-bold text-[#12618F]">
                                                            v{row.version_number}
                                                        </span>
                                                        {row.is_current && (
                                                            <Badge className="bg-[#08A9E8] text-white hover:bg-[#08A9E8]">
                                                                Aktif
                                                            </Badge>
                                                        )}
                                                        {row.is_test_data && (
                                                            <Badge variant="outline" className="border-amber-300 text-amber-700">
                                                                Uji
                                                            </Badge>
                                                        )}
                                                    </div>
                                                </TableCell>
                                                <TableCell className="text-xs">
                                                    <div className="font-medium">{row.assessment_date}</div>
                                                    <div className="text-muted-foreground">
                                                        {row.created_by_user?.name ?? '-'}
                                                    </div>
                                                </TableCell>
                                                {criteria.map((c) => (
                                                    <TableCell key={c.code} className="text-right font-mono text-xs">
                                                        {weightsByCode[c.code]
                                                            ? `${(weightsByCode[c.code].weight * 100).toFixed(2)}%`
                                                            : '-'}
                                                    </TableCell>
                                                ))}
                                                <TableCell className="text-right font-mono text-xs">
                                                    {row.consistency_ratio.toFixed(4)}
                                                </TableCell>
                                                <TableCell>
                                                    <AhpConsistencyBadge isConsistent={row.is_consistent} />
                                                </TableCell>
                                                <TableCell className="max-w-xs truncate text-xs text-muted-foreground">
                                                    {row.notes || '-'}
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    <div className="flex justify-end gap-1">
                                                        <Button asChild size="sm" variant="ghost">
                                                            <Link
                                                                href={route('ahp.matrix', {
                                                                    evaluator: evaluator.id,
                                                                    assessment_id: row.id,
                                                                })}
                                                            >
                                                                <Grid2X2 className="mr-1 h-4 w-4 text-[#08A9E8]" />
                                                                Matriks
                                                            </Link>
                                                        </Button>
                                                        <Button asChild size="sm" variant="ghost">
                                                            <Link
                                                                href={route('ahp.results', {
                                                                    evaluator: evaluator.id,
                                                                    assessment_id: row.id,
                                                                })}
                                                            >
                                                                <Calculator className="mr-1 h-4 w-4 text-[#12618F]" />
                                                                Hasil
                                                            </Link>
                                                        </Button>
                                                    </div>
                                                </TableCell>
                                            </TableRow>
                                        );
                                    })}
                                </TableBody>
                            </Table>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
