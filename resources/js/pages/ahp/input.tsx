import {
    formatMatrixNumber,
    type AhpAssessmentItem,
    type AhpCriterionItem,
    type AhpEvaluatorItem,
} from '@/components/ahp/ahp-types-and-badges';
import InputError from '@/components/input-error';
import { ConfirmDialog } from '@/components/master-data/confirm-dialog';
import { FlashBanner } from '@/components/master-data/flash-banner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Calculator, Save } from 'lucide-react';
import { FormEvent, useMemo, useState } from 'react';

interface PairDraft {
    row_criterion_code: string;
    col_criterion_code: string;
    preferred_side: 'left' | 'right' | 'equal';
    saaty_scale: number;
}

interface AhpInputProps {
    evaluator: AhpEvaluatorItem;
    criteria: AhpCriterionItem[];
    requiredPairs: Array<[string, string]>;
    saatyScale: Record<number, string>;
    currentAssessment: AhpAssessmentItem | null;
    initialPairs: Record<string, PairDraft>;
}

const CODE_INDEX: Record<string, number> = { C1: 0, C2: 1, C3: 2, C4: 3 };

export default function AhpInput({
    evaluator,
    criteria,
    requiredPairs,
    saatyScale,
    currentAssessment,
    initialPairs,
}: AhpInputProps) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Pembobotan AHP', href: '/ahp' },
        { title: `Input Matriks — ${evaluator.title}`, href: '#' },
    ];

    const criteriaByCode = useMemo(
        () => Object.fromEntries(criteria.map((c) => [c.code, c])),
        [criteria]
    );

    const [evaluatorName, setEvaluatorName] = useState(evaluator.evaluator_name ?? '');
    const [assessmentDate, setAssessmentDate] = useState(
        currentAssessment?.assessment_date ?? new Date().toISOString().slice(0, 10)
    );
    const [notes, setNotes] = useState('');
    const [isTestData, setIsTestData] = useState(false);
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    const [pairs, setPairs] = useState<Record<string, PairDraft>>(() => {
        const map: Record<string, PairDraft> = {};
        for (const [row, col] of requiredPairs) {
            const key = `${row}_${col}`;
            const existing = initialPairs[key];
            map[key] = existing
                ? { ...existing }
                : {
                      row_criterion_code: row,
                      col_criterion_code: col,
                      preferred_side: 'equal',
                      saaty_scale: 1,
                  };
        }
        return map;
    });

    const updatePair = (key: string, patch: Partial<PairDraft>) => {
        setPairs((prev) => {
            const next = { ...prev[key], ...patch };
            if (next.saaty_scale === 1) {
                next.preferred_side = 'equal';
            } else if (next.preferred_side === 'equal') {
                next.preferred_side = 'left';
            }
            return { ...prev, [key]: next };
        });
    };

    const previewMatrix = useMemo(() => {
        const m = [
            [1, 1, 1, 1],
            [1, 1, 1, 1],
            [1, 1, 1, 1],
            [1, 1, 1, 1],
        ];
        for (const pair of Object.values(pairs)) {
            const i = CODE_INDEX[pair.row_criterion_code];
            const j = CODE_INDEX[pair.col_criterion_code];
            if (pair.saaty_scale === 1 || pair.preferred_side === 'equal') {
                m[i][j] = 1;
                m[j][i] = 1;
            } else if (pair.preferred_side === 'left') {
                m[i][j] = pair.saaty_scale;
                m[j][i] = 1 / pair.saaty_scale;
            } else {
                m[i][j] = 1 / pair.saaty_scale;
                m[j][i] = pair.saaty_scale;
            }
        }
        return m;
    }, [pairs]);

    const handleSubmit = (e: FormEvent) => {
        e.preventDefault();
        setConfirmOpen(true);
    };

    const handleConfirmSave = () => {
        setProcessing(true);
        setErrors({});
        router.post(
            route('ahp.store', evaluator.id),
            {
                evaluator_name: evaluatorName || null,
                assessment_date: assessmentDate,
                notes: notes || null,
                is_test_data: isTestData,
                comparisons: Object.values(pairs),
            },
            {
                onError: (err) => {
                    setErrors(err);
                    setConfirmOpen(false);
                },
                onFinish: () => setProcessing(false),
            }
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Input Matriks AHP — ${evaluator.title}`} />

            <div className="flex flex-1 flex-col gap-6 bg-[#F4FAFD] p-4 md:p-6 dark:bg-slate-950">
                <FlashBanner />

                <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-[#DDF4FF] bg-white p-6 shadow-xs dark:border-sky-900/60 dark:bg-slate-900">
                    <div>
                        <div className="flex items-center gap-2 text-[#12618F] dark:text-sky-300">
                            <Calculator className="h-5 w-5 text-[#08A9E8]" />
                            <span className="text-xs font-semibold uppercase tracking-wider">
                                Form Wawancara Skala Saaty 1–9
                            </span>
                        </div>
                        <h1 className="mt-1 text-2xl font-bold text-[#12618F] dark:text-slate-100">
                            {evaluator.title}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Isi 6 perbandingan berpasangan; nilai diagonal (1) dan posisi kebalikan (resiprokal 1/x)
                            dihitung otomatis oleh sistem.
                        </p>
                    </div>
                    <Button asChild variant="outline">
                        <Link href={route('ahp.index')}>
                            <ArrowLeft className="mr-2 h-4 w-4" />
                            Kembali
                        </Link>
                    </Button>
                </div>

                <form onSubmit={handleSubmit} className="space-y-6">
                    <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs dark:border-sky-900/60 dark:bg-slate-900">
                        <CardHeader>
                            <CardTitle className="text-base text-[#12618F]">Identitas &amp; Catatan Wawancara</CardTitle>
                            <CardDescription>
                                Setiap penyimpanan menciptakan versi baru dan tetap mempertahankan riwayat penilaian sebelumnya.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid grid-cols-1 gap-4 md:grid-cols-3">
                            <div className="space-y-1.5">
                                <Label htmlFor="evaluator_name">Nama Kepala Sekolah / Evaluator</Label>
                                <Input
                                    id="evaluator_name"
                                    value={evaluatorName}
                                    onChange={(e) => setEvaluatorName(e.target.value)}
                                    placeholder="Nama lengkap kepala sekolah"
                                />
                                <InputError message={errors.evaluator_name} />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="assessment_date">Tanggal Penilaian / Wawancara</Label>
                                <Input
                                    id="assessment_date"
                                    type="date"
                                    value={assessmentDate}
                                    onChange={(e) => setAssessmentDate(e.target.value)}
                                    required
                                />
                                <InputError message={errors.assessment_date} />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="notes">Catatan Penilaian / Alasan Revisi</Label>
                                <Input
                                    id="notes"
                                    value={notes}
                                    onChange={(e) => setNotes(e.target.value)}
                                    placeholder="Contoh: Hasil wawancara tahap 1 / perbaikan konsistensi"
                                />
                            </div>
                            <Label className="flex items-center gap-2 text-xs font-normal md:col-span-3">
                                <Checkbox
                                    checked={isTestData}
                                    onCheckedChange={(checked) => setIsTestData(Boolean(checked))}
                                />
                                <span>
                                    Tandai sebagai <strong>Data Uji / Simulasi</strong> (tidak dianggap hasil wawancara
                                    asli penelitian)
                                </span>
                            </Label>
                        </CardContent>
                    </Card>

                    <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                        <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs lg:col-span-2 dark:border-sky-900/60 dark:bg-slate-900">
                            <CardHeader>
                                <CardTitle className="text-base text-[#12618F]">
                                    Perbandingan Berpasangan Antar Kriteria (6 Pasangan)
                                </CardTitle>
                                <CardDescription>
                                    Pilih kriteria mana yang lebih penting dan tentukan tingkat kepentingannya pada skala 1–9.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <InputError message={errors.comparisons} />
                                {requiredPairs.map(([rowCode, colCode]) => {
                                    const key = `${rowCode}_${colCode}`;
                                    const pair = pairs[key];
                                    const leftCrit = criteriaByCode[rowCode];
                                    const rightCrit = criteriaByCode[colCode];

                                    return (
                                        <div
                                            key={key}
                                            className="space-y-3 rounded-xl border border-[#DDF4FF] bg-[#F4FAFD] p-4 dark:border-sky-900/50 dark:bg-slate-950"
                                        >
                                            <div className="flex flex-wrap items-center justify-between gap-2 text-sm font-semibold text-[#12618F]">
                                                <span>
                                                    {rowCode} ({leftCrit?.name}) vs {colCode} ({rightCrit?.name})
                                                </span>
                                                <Badge variant="outline">
                                                    {pair.saaty_scale === 1
                                                        ? '1 (Sama penting)'
                                                        : pair.preferred_side === 'left'
                                                          ? `${rowCode} ${pair.saaty_scale}x lebih penting`
                                                          : `${colCode} ${pair.saaty_scale}x lebih penting`}
                                                </Badge>
                                            </div>

                                            <div className="grid grid-cols-1 gap-3 md:grid-cols-2">
                                                <div className="space-y-1">
                                                    <Label className="text-xs">Kriteria Lebih Penting</Label>
                                                    <div className="flex flex-wrap gap-1.5">
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            className={
                                                                pair.preferred_side === 'left'
                                                                    ? 'border-[#08A9E8] bg-[#08A9E8] text-white hover:bg-[#12618F]'
                                                                    : ''
                                                            }
                                                            onClick={() =>
                                                                updatePair(key, {
                                                                    preferred_side: 'left',
                                                                    saaty_scale: pair.saaty_scale === 1 ? 3 : pair.saaty_scale,
                                                                })
                                                            }
                                                        >
                                                            {rowCode} Lebih Penting
                                                        </Button>
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            className={
                                                                pair.preferred_side === 'equal'
                                                                    ? 'border-[#12618F] bg-[#12618F] text-white hover:bg-[#12618F]'
                                                                    : ''
                                                            }
                                                            onClick={() =>
                                                                updatePair(key, {
                                                                    preferred_side: 'equal',
                                                                    saaty_scale: 1,
                                                                })
                                                            }
                                                        >
                                                            Sama Penting (1)
                                                        </Button>
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            className={
                                                                pair.preferred_side === 'right'
                                                                    ? 'border-[#08A9E8] bg-[#08A9E8] text-white hover:bg-[#12618F]'
                                                                    : ''
                                                            }
                                                            onClick={() =>
                                                                updatePair(key, {
                                                                    preferred_side: 'right',
                                                                    saaty_scale: pair.saaty_scale === 1 ? 3 : pair.saaty_scale,
                                                                })
                                                            }
                                                        >
                                                            {colCode} Lebih Penting
                                                        </Button>
                                                    </div>
                                                </div>

                                                <div className="space-y-1">
                                                    <Label className="text-xs">Skala Saaty (1–9)</Label>
                                                    <Select
                                                        value={String(pair.saaty_scale)}
                                                        onValueChange={(value) =>
                                                            updatePair(key, { saaty_scale: Number(value) })
                                                        }
                                                    >
                                                        <SelectTrigger>
                                                            <SelectValue />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            {Object.entries(saatyScale).map(([num, desc]) => (
                                                                <SelectItem key={num} value={num}>
                                                                    {num} — {desc}
                                                                </SelectItem>
                                                            ))}
                                                        </SelectContent>
                                                    </Select>
                                                </div>
                                            </div>
                                        </div>
                                    );
                                })}
                            </CardContent>
                        </Card>

                        <div className="space-y-6">
                            <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs dark:border-sky-900/60 dark:bg-slate-900">
                                <CardHeader>
                                    <CardTitle className="text-base text-[#12618F]">
                                        Pratinjau Matriks 4 × 4 (Otomatis)
                                    </CardTitle>
                                    <CardDescription>
                                        Diagonal utama bernilai 1 dan sisi berlawanan bernilai resiprokal (1/n).
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="overflow-x-auto">
                                    <Table>
                                        <TableHeader>
                                            <TableRow className="bg-[#DDF4FF]/60">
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
                                                        <TableCell key={colCrit.code} className="text-center text-xs">
                                                            {formatMatrixNumber(previewMatrix[i][j])}
                                                        </TableCell>
                                                    ))}
                                                </TableRow>
                                            ))}
                                        </TableBody>
                                    </Table>
                                </CardContent>
                            </Card>

                            <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs dark:border-sky-900/60 dark:bg-slate-900">
                                <CardHeader className="pb-2">
                                    <CardTitle className="text-sm text-[#12618F]">Panduan Skala Saaty 1–9</CardTitle>
                                </CardHeader>
                                <CardContent className="space-y-1 text-xs text-muted-foreground">
                                    {Object.entries(saatyScale).map(([num, desc]) => (
                                        <div key={num} className="flex gap-2">
                                            <span className="w-4 font-semibold text-[#12618F]">{num}</span>
                                            <span>{desc}</span>
                                        </div>
                                    ))}
                                </CardContent>
                            </Card>
                        </div>
                    </div>

                    <div className="flex justify-end">
                        <Button type="submit" disabled={processing} className="bg-[#08A9E8] text-white hover:bg-[#12618F]">
                            <Save className="mr-2 h-4 w-4" />
                            Hitung &amp; Simpan Penilaian AHP
                        </Button>
                    </div>
                </form>

                <ConfirmDialog
                    open={confirmOpen}
                    onOpenChange={setConfirmOpen}
                    title="Hitung & Simpan Penilaian AHP"
                    description={`Sistem akan menghitung priority vector, lambda maksimum, CI, dan CR (RI = 0,90) untuk ${evaluator.title}. Lanjutkan?`}
                    confirmLabel="Ya, Hitung & Simpan"
                    processing={processing}
                    onConfirm={handleConfirmSave}
                />
            </div>
        </AppLayout>
    );
}
