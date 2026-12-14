import { RiskCategoryBadge } from '@/components/risk/risk-category-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, Calculator, Play, Printer } from 'lucide-react';

interface RiskShowProps {
    assessment: {
        id: number;
        version_number: number;
        is_current: boolean;
        analysis_status: string;
        missing_criteria: string[] | null;
        missing_notes: string[] | null;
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
        explanation: string | null;
        analyzed_at: string;
        is_test_data: boolean;
        student: { id: number; nis: string | null; nisn: string | null; full_name: string } | null;
        education_unit: { code: string; name: string; level: string } | null;
        classroom: { name: string; academic_year: string } | null;
        academic_year: { name: string } | null;
        semester: { name: string } | null;
        previous_semester: { name: string; academic_year: { name: string } | null } | null;
        analyzed_by_user: { name: string } | null;
    };
    canRunAnalysis: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard Risk Scoring', href: '/risiko' },
    { title: 'Hasil Analisis Siswa', href: '#' },
];

export default function RiskShow({ assessment, canRunAnalysis }: RiskShowProps) {
    const criteriaRows = [
        {
            code: 'C1',
            name: 'Rata-rata Nilai Akademik',
            raw: assessment.c1_value !== null ? assessment.c1_value.toFixed(2) : 'Belum Tersedia',
            norm: assessment.n1_value,
            weight: assessment.w1_value,
            contrib: assessment.contrib_c1,
        },
        {
            code: 'C2',
            name: 'Penurunan Rata-rata Nilai',
            raw: assessment.c2_value !== null ? `${assessment.c2_value.toFixed(2)} poin` : 'Belum Tersedia',
            norm: assessment.n2_value,
            weight: assessment.w2_value,
            contrib: assessment.contrib_c2,
        },
        {
            code: 'C3',
            name: 'Persentase Mapel di Bawah KKM',
            raw: assessment.c3_value !== null ? `${assessment.c3_value.toFixed(2)}%` : 'Belum Tersedia',
            norm: assessment.n3_value,
            weight: assessment.w3_value,
            contrib: assessment.contrib_c3,
        },
        {
            code: 'C4',
            name: 'Persentase Kehadiran',
            raw: assessment.c4_value !== null ? `${assessment.c4_value.toFixed(2)}%` : 'Belum Tersedia',
            norm: assessment.n4_value,
            weight: assessment.w4_value,
            contrib: assessment.contrib_c4,
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Hasil Risk Scoring — ${assessment.student?.full_name}`} />

            <div className="flex flex-1 flex-col gap-6 bg-[#F4FAFD] p-4 md:p-6 dark:bg-slate-950">
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-[#DDF4FF] bg-white p-6 shadow-xs dark:border-sky-900/60 dark:bg-slate-900">
                    <div className="space-y-1">
                        <div className="flex flex-wrap items-center gap-2">
                            <RiskCategoryBadge
                                category={assessment.risk_category}
                                analysisStatus={assessment.analysis_status}
                            />
                            <Badge variant="outline">Versi #{assessment.version_number}</Badge>
                            {assessment.is_test_data && (
                                <Badge variant="outline" className="border-amber-300 text-amber-700">
                                    Data Uji
                                </Badge>
                            )}
                        </div>
                        <h1 className="text-2xl font-bold text-[#12618F] dark:text-slate-100">
                            {assessment.student?.full_name}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            NIS: {assessment.student?.nis ?? '-'} • {assessment.education_unit?.name} • Kelas{' '}
                            {assessment.classroom?.name ?? '-'} • {assessment.academic_year?.name} (
                            {assessment.semester?.name})
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2 print:hidden">
                        <Button asChild className="bg-[#08A9E8] text-white hover:bg-[#12618F]">
                            <Link href={route('risk.calculation', assessment.id)}>
                                <Calculator className="mr-2 h-4 w-4" />
                                Detail Perhitungan
                            </Link>
                        </Button>
                        {canRunAnalysis && (
                            <Button asChild variant="outline">
                                <Link href={route('risk.analyze.form')}>
                                    <Play className="mr-2 h-4 w-4 text-[#08A9E8]" />
                                    Analisis Ulang
                                </Link>
                            </Button>
                        )}
                        <Button type="button" variant="outline" onClick={() => window.print()}>
                            <Printer className="mr-2 h-4 w-4 text-[#08A9E8]" />
                            Cetak
                        </Button>
                        <Button asChild variant="outline">
                            <Link href={route('risk.dashboard')}>
                                <ArrowLeft className="mr-2 h-4 w-4" />
                                Dashboard
                            </Link>
                        </Button>
                    </div>
                </div>

                {assessment.analysis_status === 'data_incomplete' && (
                    <Card className="rounded-xl border-amber-300 bg-amber-50/80 shadow-xs">
                        <CardContent className="flex items-start gap-3 p-4 text-sm text-amber-900">
                            <AlertTriangle className="mt-0.5 h-5 w-5 shrink-0 text-amber-600" />
                            <div className="space-y-1">
                                <p className="font-semibold">
                                    Data Belum Lengkap — Skor Akhir Tidak Dihasilkan
                                </p>
                                <p className="text-xs">
                                    Kriteria belum lengkap: <strong>{(assessment.missing_criteria ?? []).join(', ')}</strong>
                                </p>
                                <ul className="list-disc pl-4 text-xs">
                                    {(assessment.missing_notes ?? []).map((note, idx) => (
                                        <li key={idx}>{note}</li>
                                    ))}
                                </ul>
                            </div>
                        </CardContent>
                    </Card>
                )}

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs">
                        <CardHeader>
                            <CardTitle className="text-base text-[#12618F]">Ringkasan Skor &amp; Status</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3 text-sm">
                            <div className="rounded-xl bg-[#F4FAFD] p-4 text-center">
                                <p className="text-xs text-muted-foreground">Skor Risk Scoring</p>
                                <p className="mt-1 text-3xl font-bold text-[#12618F]">
                                    {assessment.risk_score !== null
                                        ? assessment.risk_score.toFixed(4)
                                        : 'Belum Lengkap'}
                                </p>
                                <div className="mt-2">
                                    <RiskCategoryBadge
                                        category={assessment.risk_category}
                                        analysisStatus={assessment.analysis_status}
                                    />
                                </div>
                            </div>
                            <div className="flex justify-between text-xs">
                                <span className="text-muted-foreground">Tanggal Analisis</span>
                                <span className="font-medium">
                                    {new Date(assessment.analyzed_at).toLocaleString('id-ID')}
                                </span>
                            </div>
                            <div className="flex justify-between text-xs">
                                <span className="text-muted-foreground">Dijalankan Oleh</span>
                                <span className="font-medium">{assessment.analyzed_by_user?.name ?? '-'}</span>
                            </div>
                            <div className="flex justify-between text-xs">
                                <span className="text-muted-foreground">Semester Pembanding</span>
                                <span className="font-medium">
                                    {assessment.previous_semester
                                        ? `${assessment.previous_semester.name} (${assessment.previous_semester.academic_year?.name ?? ''})`
                                        : 'Tidak tersedia'}
                                </span>
                            </div>
                            <div className="rounded-lg border border-[#DDF4FF] bg-[#F4FAFD] p-3 text-xs text-muted-foreground">
                                <strong className="text-[#12618F]">Ringkasan Faktor:</strong>
                                <p className="mt-1">{assessment.explanation}</p>
                            </div>
                        </CardContent>
                    </Card>

                    <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs lg:col-span-2">
                        <CardHeader>
                            <CardTitle className="text-base text-[#12618F]">
                                Nilai Kriteria, Normalisasi, Bobot AHP, &amp; Kontribusi
                            </CardTitle>
                            <CardDescription>
                                Setiap kontribusi bernilai <code>Bobot AHP × Nilai Normalisasi</code>.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4 overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow className="bg-[#DDF4FF]/70">
                                        <TableHead>Kriteria</TableHead>
                                        <TableHead className="text-right">Nilai Mentah</TableHead>
                                        <TableHead className="text-right">Normalisasi (N)</TableHead>
                                        <TableHead className="text-right">Bobot AHP (W)</TableHead>
                                        <TableHead className="text-right">Kontribusi (W×N)</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {criteriaRows.map((row) => (
                                        <TableRow key={row.code}>
                                            <TableCell>
                                                <span className="font-semibold text-[#12618F]">{row.code}</span> —{' '}
                                                {row.name}
                                            </TableCell>
                                            <TableCell className="text-right font-mono text-xs">{row.raw}</TableCell>
                                            <TableCell className="text-right font-mono text-xs">
                                                {row.norm !== null ? row.norm.toFixed(4) : '-'}
                                            </TableCell>
                                            <TableCell className="text-right font-mono text-xs">
                                                {row.weight.toFixed(4)}
                                            </TableCell>
                                            <TableCell className="text-right font-mono text-xs font-bold text-[#08A9E8]">
                                                {row.contrib !== null ? row.contrib.toFixed(4) : '-'}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>

                            {assessment.analysis_status === 'completed' && assessment.risk_score !== null && (
                                <div className="space-y-2 pt-2">
                                    <p className="text-xs font-semibold text-[#12618F]">
                                        Visualisasi Kontribusi Kriteria terhadap Skor Risiko
                                    </p>
                                    {criteriaRows.map((row) => {
                                        const contrib = row.contrib ?? 0;
                                        const share =
                                            assessment.risk_score && assessment.risk_score > 0
                                                ? (contrib / assessment.risk_score) * 100
                                                : 0;
                                        return (
                                            <div key={row.code} className="space-y-1 text-xs">
                                                <div className="flex justify-between">
                                                    <span>
                                                        {row.code} — {row.name}
                                                    </span>
                                                    <span className="font-mono">
                                                        {contrib.toFixed(4)} ({share.toFixed(1)}% dari skor)
                                                    </span>
                                                </div>
                                                <div className="h-2.5 w-full overflow-hidden rounded-full bg-[#DDF4FF]">
                                                    <div
                                                        className="h-full rounded-full bg-[#08A9E8]"
                                                        style={{ width: `${Math.min(100, share)}%` }}
                                                    />
                                                </div>
                                            </div>
                                        );
                                    })}
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
