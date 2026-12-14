import {
    AhpConsistencyBadge,
    type AhpCriterionItem,
    type AhpEvaluatorItem,
} from '@/components/ahp/ahp-types-and-badges';
import { RoleHeroBanner } from '@/components/dashboard/role-ui';
import { FlashBanner } from '@/components/master-data/flash-banner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { Award, Check, CheckCircle2, Edit, X } from 'lucide-react';
import { useState } from 'react';

interface AhpIndexProps {
    criteria: AhpCriterionItem[];
    evaluators: AhpEvaluatorItem[];
    riskScoringStatus: {
        ready: boolean;
        status: string;
        message: string;
        weights?: Record<string, number> | null;
    };
    canManage: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Kriteria Risiko', href: '/ahp' }];

export default function AhpIndex({
    criteria,
    evaluators,
    riskScoringStatus,
    canManage,
}: AhpIndexProps) {
    const [editingCriterionId, setEditingCriterionId] = useState<number | null>(null);
    const [criterionName, setCriterionName] = useState('');
    const [criterionDescription, setCriterionDescription] = useState('');
    const [savingCriterion, setSavingCriterion] = useState(false);

    const startEditCriterion = (c: AhpCriterionItem) => {
        setEditingCriterionId(c.id);
        setCriterionName(c.name);
        setCriterionDescription(c.description);
    };

    const saveCriterion = (criterionId: number) => {
        setSavingCriterion(true);
        router.put(
            route('ahp.criteria.update', criterionId),
            { name: criterionName, description: criterionDescription },
            {
                preserveScroll: true,
                onSuccess: () => setEditingCriterionId(null),
                onFinish: () => setSavingCriterion(false),
            }
        );
    };

    const activeWeights = riskScoringStatus.weights ?? null;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Kriteria Penilaian Risiko" />

            <div className="flex flex-1 flex-col gap-5 p-4 sm:gap-6 md:p-6">
                <FlashBanner />

                <RoleHeroBanner
                    badges={
                        <Badge className="flex items-center gap-1.5 border-0 bg-white/20 text-white backdrop-blur-xs">
                            <Award className="h-3.5 w-3.5" />
                            <span>Kriteria &amp; Pembobotan</span>
                        </Badge>
                    }
                    title="Kriteria Penilaian &amp; Kepala Sekolah"
                    description="Atur 4 kriteria penilaian risiko (C1–C4) serta perbandingan tingkat kepentingan dari 3 Kepala Sekolah (SD, SMP, SMA)."
                    actions={
                        <Button
                            asChild
                            variant="secondary"
                            className="w-full rounded-xl bg-white/95 text-[#0F2D4A] hover:bg-white sm:w-auto"
                        >
                            <Link href={route('risk.dashboard')}>Lihat Analisis Risiko</Link>
                        </Button>
                    }
                />

                {/* 4 Kriteria Risiko (C1-C4) + Bobot Aktif */}
                <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs dark:border-sky-900/60 dark:bg-slate-900">
                    <CardHeader className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <CardTitle className="text-base text-[#12618F] dark:text-slate-100">
                                4 Kriteria Analisis Risiko (C1–C4)
                            </CardTitle>
                            <CardDescription>
                                Nama dan deskripsi kriteria dapat diedit sesuai kebutuhan sekolah.
                            </CardDescription>
                        </div>
                        {riskScoringStatus.ready && (
                            <Badge className="w-fit border border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-50">
                                <CheckCircle2 className="mr-1.5 h-3.5 w-3.5" />
                                Bobot Aktif Siap Digunakan
                            </Badge>
                        )}
                    </CardHeader>
                    <CardContent className="grid grid-cols-1 gap-3 md:grid-cols-2">
                        {criteria.map((c) => {
                            const isEditing = editingCriterionId === c.id;
                            const weightPct =
                                activeWeights && activeWeights[c.code] !== undefined
                                    ? (Number(activeWeights[c.code]) * 100).toFixed(1)
                                    : null;

                            return (
                                <div
                                    key={c.code}
                                    className="rounded-xl border border-[#DDF4FF] bg-[#F4FAFD] p-4 dark:border-sky-900/50 dark:bg-slate-950"
                                >
                                    {isEditing ? (
                                        <div className="space-y-2.5">
                                            <div className="flex items-center justify-between">
                                                <Badge className="bg-[#12618F] text-white">{c.code}</Badge>
                                                <span className="text-[11px] text-muted-foreground">Edit Kriteria</span>
                                            </div>
                                            <div className="space-y-1">
                                                <Label className="text-xs">Nama Kriteria</Label>
                                                <Input
                                                    value={criterionName}
                                                    onChange={(e) => setCriterionName(e.target.value)}
                                                    className="h-8 bg-white text-xs"
                                                />
                                            </div>
                                            <div className="space-y-1">
                                                <Label className="text-xs">Keterangan</Label>
                                                <Input
                                                    value={criterionDescription}
                                                    onChange={(e) => setCriterionDescription(e.target.value)}
                                                    className="h-8 bg-white text-xs"
                                                />
                                            </div>
                                            <div className="flex gap-2">
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    disabled={savingCriterion}
                                                    onClick={() => saveCriterion(c.id)}
                                                    className="h-7 bg-[#08A9E8] text-xs text-white hover:bg-[#12618F]"
                                                >
                                                    <Check className="mr-1 h-3 w-3" />
                                                    Simpan
                                                </Button>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() => setEditingCriterionId(null)}
                                                    className="h-7 text-xs"
                                                >
                                                    <X className="mr-1 h-3 w-3" />
                                                    Batal
                                                </Button>
                                            </div>
                                        </div>
                                    ) : (
                                        <>
                                            <div className="flex items-center justify-between gap-2">
                                                <div className="flex items-center gap-2">
                                                    <Badge className="bg-[#12618F] text-white">{c.code}</Badge>
                                                    <h3 className="font-semibold text-[#12618F] dark:text-sky-200">{c.name}</h3>
                                                </div>
                                                <div className="flex items-center gap-1.5">
                                                    {weightPct !== null && (
                                                        <Badge variant="outline" className="bg-white font-mono text-xs text-[#08A9E8]">
                                                            {weightPct}%
                                                        </Badge>
                                                    )}
                                                    {canManage && (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="ghost"
                                                            onClick={() => startEditCriterion(c)}
                                                            className="h-7 px-2 text-xs text-[#12618F]"
                                                        >
                                                            <Edit className="mr-1 h-3 w-3" />
                                                            Edit
                                                        </Button>
                                                    )}
                                                </div>
                                            </div>
                                            <p className="mt-1.5 text-xs text-muted-foreground">{c.description}</p>
                                        </>
                                    )}
                                </div>
                            );
                        })}
                    </CardContent>
                </Card>

                {/* Penilaian 3 Kepala Sekolah (SD, SMP, SMA) */}
                <div className="grid grid-cols-1 gap-4 lg:grid-cols-3">
                    {evaluators.map((evaluator) => {
                        const assessment = evaluator.current_assessment;

                        return (
                            <Card
                                key={evaluator.id}
                                className="flex flex-col justify-between rounded-xl border-[#DDF4FF] bg-white shadow-xs dark:border-sky-900/60 dark:bg-slate-900"
                            >
                                <CardHeader className="border-b border-[#DDF4FF] pb-3 dark:border-sky-900/50">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <Badge className="bg-[#DDF4FF] text-[#12618F] hover:bg-[#DDF4FF]">
                                            {evaluator.school_level.toUpperCase()}
                                        </Badge>
                                        <AhpConsistencyBadge isConsistent={assessment?.is_consistent ?? null} />
                                    </div>
                                    <CardTitle className="pt-2 text-base text-[#12618F] dark:text-slate-100">
                                        {evaluator.title}
                                    </CardTitle>
                                    <CardDescription className="text-xs">
                                        {evaluator.evaluator_name || 'Nama evaluator belum diisi'}
                                    </CardDescription>
                                </CardHeader>

                                <CardContent className="space-y-3 pt-4 text-sm">
                                    {assessment ? (
                                        <div className="space-y-1.5 rounded-lg bg-[#F4FAFD] p-3">
                                            {(assessment.priority_weights ?? []).map((pw) => (
                                                <div key={pw.criterion_code} className="flex justify-between text-xs">
                                                    <span className="font-medium text-[#12618F]">{pw.criterion_code}</span>
                                                    <span className="font-mono font-semibold">{pw.percentage.toFixed(1)}%</span>
                                                </div>
                                            ))}
                                        </div>
                                    ) : (
                                        <div className="rounded-lg border border-dashed border-[#DDF4FF] bg-[#F4FAFD] p-4 text-center text-xs text-muted-foreground">
                                            Belum ada penilaian yang diisi.
                                        </div>
                                    )}

                                    {canManage && (
                                        <Button
                                            asChild
                                            size="sm"
                                            className="w-full bg-[#08A9E8] text-white hover:bg-[#12618F]"
                                        >
                                            <Link href={route('ahp.input', evaluator.id)}>
                                                <Edit className="mr-1.5 h-3.5 w-3.5" />
                                                Edit Penilaian
                                            </Link>
                                        </Button>
                                    )}
                                </CardContent>
                            </Card>
                        );
                    })}
                </div>
            </div>
        </AppLayout>
    );
}
