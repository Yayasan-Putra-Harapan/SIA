import { RiskCategoryBadge } from '@/components/risk/risk-category-badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Calculator } from 'lucide-react';

interface RiskCalculationProps {
    assessment: {
        id: number;
        version_number: number;
        analysis_status: string;
        c1_value: number | null;
        c2_value: number | null;
        c3_value: number | null;
        c4_value: number | null;
        n1_value: number | null;
        n2_value: number | null;
        n3_value: number | null;
        n4_value: number | null;
        w1_value: number;
        w2_value: number;
        w3_value: number;
        w4_value: number;
        contrib_c1: number | null;
        contrib_c2: number | null;
        contrib_c3: number | null;
        contrib_c4: number | null;
        risk_score: number | null;
        risk_category: string | null;
        student: { nis: string | null; full_name: string } | null;
        academic_year: { name: string } | null;
        semester: { name: string } | null;
        run: {
            ahp_weights_snapshot: Record<string, number>;
            normalization_snapshot: {
                version_number: number;
                c1_min: number;
                c1_max: number;
                c2_min: number;
                c2_max: number;
                c3_min: number;
                c3_max: number;
                c4_min: number;
                c4_max: number;
            };
        } | null;
    };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard Risk Scoring', href: '/risiko' },
    { title: 'Detail Perhitungan', href: '#' },
];

export default function RiskCalculation({ assessment }: RiskCalculationProps) {
    const norm = assessment.run?.normalization_snapshot;

    const steps = [
        {
            code: 'C1',
            label: 'Rata-rata Nilai Akademik (Terbalik)',
            raw: assessment.c1_value,
            formula: norm ? `(${norm.c1_max} - C1) / (${norm.c1_max} - ${norm.c1_min})` : '-',
            norm: assessment.n1_value,
            weight: assessment.w1_value,
            contrib: assessment.contrib_c1,
        },
        {
            code: 'C2',
            label: 'Penurunan Rata-rata Nilai (Positif)',
            raw: assessment.c2_value,
            formula: norm ? `(C2 - ${norm.c2_min}) / (${norm.c2_max} - ${norm.c2_min})` : '-',
            norm: assessment.n2_value,
            weight: assessment.w2_value,
            contrib: assessment.contrib_c2,
        },
        {
            code: 'C3',
            label: 'Persentase Mapel di Bawah KKM (Positif)',
            raw: assessment.c3_value,
            formula: norm ? `(C3 - ${norm.c3_min}) / (${norm.c3_max} - ${norm.c3_min})` : '-',
            norm: assessment.n3_value,
            weight: assessment.w3_value,
            contrib: assessment.contrib_c3,
        },
        {
            code: 'C4',
            label: 'Persentase Kehadiran (Terbalik)',
            raw: assessment.c4_value,
            formula: norm ? `(${norm.c4_max} - C4) / (${norm.c4_max} - ${norm.c4_min})` : '-',
            norm: assessment.n4_value,
            weight: assessment.w4_value,
            contrib: assessment.contrib_c4,
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Detail Perhitungan — ${assessment.student?.full_name}`} />

            <div className="flex flex-1 flex-col gap-6 bg-[#F4FAFD] p-4 md:p-6 dark:bg-slate-950">
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-[#DDF4FF] bg-white p-6 shadow-xs dark:border-sky-900/60 dark:bg-slate-900">
                    <div>
                        <div className="flex items-center gap-2 text-[#12618F]">
                            <Calculator className="h-5 w-5 text-[#08A9E8]" />
                            <span className="text-xs font-semibold uppercase tracking-wider">
                                Audit Perhitungan Matematis
                            </span>
                        </div>
                        <h1 className="mt-1 text-2xl font-bold text-[#12618F]">
                            {assessment.student?.full_name} (NIS: {assessment.student?.nis ?? '-'})
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {assessment.academic_year?.name} • {assessment.semester?.name} • Versi Penilaian #
                            {assessment.version_number}
                        </p>
                    </div>
                    <Button asChild variant="outline">
                        <Link href={route('risk.show', assessment.id)}>
                            <ArrowLeft className="mr-2 h-4 w-4" />
                            Kembali ke Ringkasan
                        </Link>
                    </Button>
                </div>

                <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs">
                    <CardHeader>
                        <CardTitle className="text-base text-[#12618F]">
                            Langkah 1–3: Normalisasi, Pembobotan AHP, &amp; Penjumlahan Skor
                        </CardTitle>
                        <CardDescription>
                            Menggunakan Konfigurasi Normalisasi Versi #{norm?.version_number ?? '-'} tanpa pembulatan
                            dini sebelum skor final.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow className="bg-[#DDF4FF]/70">
                                    <TableHead>Kriteria</TableHead>
                                    <TableHead className="text-right">Nilai Asli</TableHead>
                                    <TableHead>Rumus Normalisasi</TableHead>
                                    <TableHead className="text-right">N (0–1)</TableHead>
                                    <TableHead className="text-right">Bobot AHP (W)</TableHead>
                                    <TableHead className="text-right">W × N</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {steps.map((s) => (
                                    <TableRow key={s.code}>
                                        <TableCell className="font-medium text-[#12618F]">
                                            {s.code} — {s.label}
                                        </TableCell>
                                        <TableCell className="text-right font-mono text-xs">
                                            {s.raw !== null ? s.raw.toFixed(4) : '-'}
                                        </TableCell>
                                        <TableCell className="font-mono text-xs text-muted-foreground">
                                            {s.formula}
                                        </TableCell>
                                        <TableCell className="text-right font-mono text-xs">
                                            {s.norm !== null ? s.norm.toFixed(6) : '-'}
                                        </TableCell>
                                        <TableCell className="text-right font-mono text-xs">
                                            {s.weight.toFixed(6)}
                                        </TableCell>
                                        <TableCell className="text-right font-mono text-xs font-bold text-[#08A9E8]">
                                            {s.contrib !== null ? s.contrib.toFixed(6) : '-'}
                                        </TableCell>
                                    </TableRow>
                                ))}
                                <TableRow className="bg-[#F4FAFD] font-bold">
                                    <TableCell colSpan={4} className="text-right text-[#12618F]">
                                        Total Bobot / Total Skor Risk Scoring (Σ W × N)
                                    </TableCell>
                                    <TableCell className="text-right font-mono text-xs text-[#12618F]">
                                        {(
                                            assessment.w1_value +
                                            assessment.w2_value +
                                            assessment.w3_value +
                                            assessment.w4_value
                                        ).toFixed(6)}
                                    </TableCell>
                                    <TableCell className="text-right font-mono text-sm text-[#08A9E8]">
                                        {assessment.risk_score !== null ? assessment.risk_score.toFixed(6) : '-'}
                                    </TableCell>
                                </TableRow>
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>

                <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs">
                    <CardHeader>
                        <CardTitle className="text-base text-[#12618F]">
                            Langkah 4: Penentuan Kategori Risiko
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="flex flex-wrap items-center justify-between gap-4 text-sm">
                        <div className="space-y-1 text-xs text-muted-foreground">
                            <p>• 0,0000 – 0,3333 : Risiko Rendah</p>
                            <p>• 0,3334 – 0,6667 : Risiko Sedang</p>
                            <p>• 0,6668 – 1,0000 : Risiko Tinggi</p>
                        </div>
                        <div className="flex items-center gap-3">
                            <span className="text-xs text-muted-foreground">Kategori Hasil:</span>
                            <RiskCategoryBadge
                                category={assessment.risk_category}
                                analysisStatus={assessment.analysis_status}
                            />
                        </div>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
