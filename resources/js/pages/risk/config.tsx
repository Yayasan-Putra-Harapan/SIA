import InputError from '@/components/input-error';
import { FlashBanner } from '@/components/master-data/flash-banner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, Save, Settings } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface ConsistentAssessmentOption {
    id: number;
    version_number: number;
    assessment_date: string;
    consistency_ratio: number;
    evaluator: { title: string; school_level: string } | null;
    priority_weights: Array<{ criterion_code: string; weight: number }>;
}

interface NormalizationConfigItem {
    id: number;
    version_number: number;
    c1_min: number;
    c1_max: number;
    c2_min: number;
    c2_max: number;
    c2_is_research_approved: boolean;
    c3_min: number;
    c3_max: number;
    c3_is_research_approved: boolean;
    c4_min: number;
    c4_max: number;
    documentation_notes: string | null;
}

interface RiskConfigProps {
    activeConfig: NormalizationConfigItem;
    configHistory: NormalizationConfigItem[];
    ahpStatus: {
        ready: boolean;
        status: string;
        message: string;
        weights: Record<string, number> | null;
        combination_method?: string;
    };
    consistentAssessments: ConsistentAssessmentOption[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard Risk Scoring', href: '/risiko' },
    { title: 'Konfigurasi Normalisasi & Bobot AHP', href: '/risiko/konfigurasi' },
];

export default function RiskConfig({
    activeConfig,
    ahpStatus,
    consistentAssessments,
}: RiskConfigProps) {
    const normForm = useForm({
        c1_min: String(activeConfig.c1_min),
        c1_max: String(activeConfig.c1_max),
        c2_min: String(activeConfig.c2_min),
        c2_max: String(activeConfig.c2_max),
        c2_is_research_approved: activeConfig.c2_is_research_approved,
        c3_min: String(activeConfig.c3_min),
        c3_max: String(activeConfig.c3_max),
        c3_is_research_approved: activeConfig.c3_is_research_approved,
        c4_min: String(activeConfig.c4_min),
        c4_max: String(activeConfig.c4_max),
        documentation_notes: activeConfig.documentation_notes ?? '',
    });

    const [method, setMethod] = useState<'single_evaluator' | 'geometric_mean' | 'arithmetic_mean'>('geometric_mean');
    const [selectedIds, setSelectedIds] = useState<number[]>([]);
    const [methodologyNotes, setMethodologyNotes] = useState('');
    const [ahpErrors, setAhpErrors] = useState<Record<string, string>>({});
    const [adopting, setAdopting] = useState(false);

    const submitNorm: FormEventHandler = (e) => {
        e.preventDefault();
        normForm.post(route('risk.config.normalization'), { preserveScroll: true });
    };

    const toggleAssessmentId = (id: number) => {
        setSelectedIds((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));
    };

    const submitAhpAdopt: FormEventHandler = (e) => {
        e.preventDefault();
        setAdopting(true);
        setAhpErrors({});
        router.post(
            route('risk.config.adopt-ahp'),
            {
                combination_method: method,
                assessment_ids: selectedIds,
                methodology_notes: methodologyNotes,
            },
            {
                preserveScroll: true,
                onError: (err) => setAhpErrors(err),
                onFinish: () => setAdopting(false),
            }
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Konfigurasi Normalisasi & Bobot Risk Scoring" />

            <div className="flex flex-1 flex-col gap-6 bg-[#F4FAFD] p-4 md:p-6 dark:bg-slate-950">
                <FlashBanner />

                <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-[#DDF4FF] bg-white p-6 shadow-xs">
                    <div>
                        <div className="flex items-center gap-2 text-[#12618F]">
                            <Settings className="h-5 w-5 text-[#08A9E8]" />
                            <span className="text-xs font-semibold uppercase tracking-wider">Admin Yayasan</span>
                        </div>
                        <h1 className="mt-1 text-2xl font-bold text-[#12618F]">
                            Konfigurasi Normalisasi &amp; Penetapan Bobot AHP Aktif
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Atur rentang normalisasi C1–C4 dan tetapkan bobot AHP sah (hanya dari penilaian konsisten CR ≤
                            0,10 dan bukan data uji).
                        </p>
                    </div>
                    <Button asChild variant="outline">
                        <Link href={route('risk.dashboard')}>
                            <ArrowLeft className="mr-2 h-4 w-4" />
                            Dashboard
                        </Link>
                    </Button>
                </div>

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                    <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs">
                        <CardHeader>
                            <CardTitle className="text-base text-[#12618F]">
                                Rentang Normalisasi Kriteria (Versi Aktif #{activeConfig.version_number})
                            </CardTitle>
                            <CardDescription>
                                Setiap perubahan membuat versi konfigurasi baru demi keterlacakan historis.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={submitNorm} className="space-y-4">
                                <div className="grid grid-cols-2 gap-3">
                                    <div className="space-y-1">
                                        <Label>C1 Min (Nilai Akademik)</Label>
                                        <Input
                                            type="number"
                                            step="0.01"
                                            value={normForm.data.c1_min}
                                            onChange={(e) => normForm.setData('c1_min', e.target.value)}
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label>C1 Max (Nilai Akademik)</Label>
                                        <Input
                                            type="number"
                                            step="0.01"
                                            value={normForm.data.c1_max}
                                            onChange={(e) => normForm.setData('c1_max', e.target.value)}
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label>C2 Min (Penurunan Nilai)</Label>
                                        <Input
                                            type="number"
                                            step="0.01"
                                            value={normForm.data.c2_min}
                                            onChange={(e) => normForm.setData('c2_min', e.target.value)}
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label>C2 Max (Penurunan Nilai)</Label>
                                        <Input
                                            type="number"
                                            step="0.01"
                                            value={normForm.data.c2_max}
                                            onChange={(e) => normForm.setData('c2_max', e.target.value)}
                                        />
                                    </div>
                                </div>

                                <Label className="flex items-center gap-2 text-xs font-normal">
                                    <Checkbox
                                        checked={normForm.data.c2_is_research_approved}
                                        onCheckedChange={(c) =>
                                            normForm.setData('c2_is_research_approved', Boolean(c))
                                        }
                                    />
                                    <span>Rentang normalisasi C2 telah disahkan berdasarkan metodologi penelitian</span>
                                </Label>

                                <div className="grid grid-cols-2 gap-3">
                                    <div className="space-y-1">
                                        <Label>C3 Min (% Bawah KKM)</Label>
                                        <Input
                                            type="number"
                                            step="0.01"
                                            value={normForm.data.c3_min}
                                            onChange={(e) => normForm.setData('c3_min', e.target.value)}
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label>C3 Max (% Bawah KKM)</Label>
                                        <Input
                                            type="number"
                                            step="0.01"
                                            value={normForm.data.c3_max}
                                            onChange={(e) => normForm.setData('c3_max', e.target.value)}
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label>C4 Min (% Kehadiran)</Label>
                                        <Input
                                            type="number"
                                            step="0.01"
                                            value={normForm.data.c4_min}
                                            onChange={(e) => normForm.setData('c4_min', e.target.value)}
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label>C4 Max (% Kehadiran)</Label>
                                        <Input
                                            type="number"
                                            step="0.01"
                                            value={normForm.data.c4_max}
                                            onChange={(e) => normForm.setData('c4_max', e.target.value)}
                                        />
                                    </div>
                                </div>

                                <Label className="flex items-center gap-2 text-xs font-normal">
                                    <Checkbox
                                        checked={normForm.data.c3_is_research_approved}
                                        onCheckedChange={(c) =>
                                            normForm.setData('c3_is_research_approved', Boolean(c))
                                        }
                                    />
                                    <span>Rentang normalisasi C3 telah disahkan berdasarkan metodologi penelitian</span>
                                </Label>

                                <div className="space-y-1">
                                    <Label htmlFor="doc_notes">Dokumentasi Dasar Penetapan Rentang</Label>
                                    <Input
                                        id="doc_notes"
                                        value={normForm.data.documentation_notes}
                                        onChange={(e) => normForm.setData('documentation_notes', e.target.value)}
                                        required
                                    />
                                    <InputError message={normForm.errors.documentation_notes} />
                                </div>

                                <Button
                                    type="submit"
                                    disabled={normForm.processing}
                                    className="bg-[#08A9E8] text-white hover:bg-[#12618F]"
                                >
                                    <Save className="mr-2 h-4 w-4" />
                                    Simpan Versi Konfigurasi Normalisasi
                                </Button>
                            </form>
                        </CardContent>
                    </Card>

                    <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs">
                        <CardHeader>
                            <CardTitle className="text-base text-[#12618F]">
                                Penetapan Bobot AHP Aktif untuk Risk Scoring
                            </CardTitle>
                            <CardDescription>
                                Hanya menerima hasil wawancara AHP asli yang konsisten (CR ≤ 0,10).
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {ahpStatus.ready && ahpStatus.weights ? (
                                <div className="rounded-xl border border-emerald-200 bg-emerald-50/60 p-3 text-xs text-emerald-900">
                                    <p className="flex items-center gap-1.5 font-semibold">
                                        <CheckCircle2 className="h-4 w-4 text-emerald-600" />
                                        Bobot Aktif Saat Ini ({ahpStatus.combination_method})
                                    </p>
                                    <div className="mt-2 grid grid-cols-4 gap-2 font-mono">
                                        {Object.entries(ahpStatus.weights).map(([k, v]) => (
                                            <div key={k} className="rounded bg-white p-1.5 text-center">
                                                {k}: {Number(v).toFixed(4)}
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            ) : (
                                <Badge variant="outline" className="border-amber-300 text-amber-800">
                                    Status: {ahpStatus.message}
                                </Badge>
                            )}

                            {consistentAssessments.length === 0 ? (
                                <p className="text-xs text-muted-foreground">
                                    Belum ada penilaian AHP wawancara asli yang konsisten (CR ≤ 0,10). Silakan input
                                    matriks AHP terlebih dahulu pada menu Pembobotan AHP.
                                </p>
                            ) : (
                                <form onSubmit={submitAhpAdopt} className="space-y-4">
                                    <div className="space-y-1.5">
                                        <Label>Metode Penetapan Bobot</Label>
                                        <Select
                                            value={method}
                                            onValueChange={(val) =>
                                                setMethod(
                                                    val as 'single_evaluator' | 'geometric_mean' | 'arithmetic_mean'
                                                )
                                            }
                                        >
                                            <SelectTrigger>
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="geometric_mean">
                                                    Rata-rata Geometrik (Geometric Mean AHP Standar)
                                                </SelectItem>
                                                <SelectItem value="arithmetic_mean">
                                                    Rata-rata Aritmetika
                                                </SelectItem>
                                                <SelectItem value="single_evaluator">
                                                    Penilaian Satu Evaluator / Konsensus
                                                </SelectItem>
                                            </SelectContent>
                                        </Select>
                                    </div>

                                    <div className="space-y-2">
                                        <Label>Pilih Sumber Penilaian Konsisten (CR ≤ 0,10)</Label>
                                        {consistentAssessments.map((item) => (
                                            <Label
                                                key={item.id}
                                                className="flex cursor-pointer items-center justify-between rounded-lg border border-[#DDF4FF] p-2.5 text-xs font-normal"
                                            >
                                                <span className="flex items-center gap-2">
                                                    <Checkbox
                                                        checked={selectedIds.includes(item.id)}
                                                        onCheckedChange={() => toggleAssessmentId(item.id)}
                                                    />
                                                    <span>
                                                        <strong>{item.evaluator?.title}</strong> (v{item.version_number} •{' '}
                                                        {item.assessment_date})
                                                    </span>
                                                </span>
                                                <Badge variant="outline">
                                                    CR: {item.consistency_ratio.toFixed(4)}
                                                </Badge>
                                            </Label>
                                        ))}
                                        <InputError message={ahpErrors.assessment_ids} />
                                    </div>

                                    <div className="space-y-1">
                                        <Label htmlFor="meth_notes">Catatan Metodologi Penetapan</Label>
                                        <Input
                                            id="meth_notes"
                                            value={methodologyNotes}
                                            onChange={(e) => setMethodologyNotes(e.target.value)}
                                            placeholder="Sesuai ketetapan bab metodologi penelitian"
                                            required
                                        />
                                        <InputError message={ahpErrors.methodology_notes} />
                                    </div>

                                    <Button
                                        type="submit"
                                        disabled={adopting || selectedIds.length === 0}
                                        className="bg-[#08A9E8] text-white hover:bg-[#12618F]"
                                    >
                                        <CheckCircle2 className="mr-2 h-4 w-4" />
                                        Sahkan &amp; Aktifkan Bobot AHP
                                    </Button>
                                </form>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
