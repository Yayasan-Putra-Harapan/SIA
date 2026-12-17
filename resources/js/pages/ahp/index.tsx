import {
    AhpConsistencyBadge,
    type AhpCriterionItem,
    type AhpEvaluatorItem,
} from '@/components/ahp/ahp-types-and-badges';
import { ClientPagination, useClientPagination } from '@/components/client-pagination';
import { RoleHeroBanner } from '@/components/dashboard/role-ui';
import InputError from '@/components/input-error';
import { FlashBanner } from '@/components/master-data/flash-banner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type EducationUnitSummary } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    Award,
    Check,
    CheckCircle2,
    Edit,
    History,
    Layers,
    Printer,
    RefreshCw,
    Save,
    ShieldCheck,
    SlidersHorizontal,
    TrendingDown,
    Users,
    X,
} from 'lucide-react';
import { FormEventHandler, useState } from 'react';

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
    documentation_notes: string;
}

interface AhpFinalConfigItem {
    id: number;
    status: string;
    combination_method: string;
    source_assessment_ids: number[];
    adopted_weights: Record<string, number>;
    methodology_notes: string | null;
    configured_at: string | null;
    configured_by_user?: { id: number; name: string } | null;
}

interface SemesterRiskSummary {
    academic_year_id: number;
    semester_id: number;
    academic_year_name: string;
    semester_name: string;
    total_students: number;
    completed_count: number;
    declined_count: number;
    high_count: number;
    medium_count: number;
    low_count: number;
    incomplete_count: number;
    weights: Record<string, number> | null;
    last_analyzed_at: string | null;
}

interface SemesterDeclineRecord {
    id: number;
    student_id: number;
    student_name: string;
    nis: string;
    unit_code: string;
    classroom_name: string;
    c1_value: number | null;
    c2_value: number | null;
    c3_value: number | null;
    c4_value: number | null;
    risk_score: number | null;
    risk_category: 'rendah' | 'sedang' | 'tinggi' | null;
    analysis_status: string;
    previous_semester_name?: string | null;
    analyzed_at?: string | null;
}

interface AhpIndexProps {
    criteria: AhpCriterionItem[];
    evaluators: AhpEvaluatorItem[];
    finalConfigurations?: AhpFinalConfigItem[];
    riskScoringStatus: {
        ready: boolean;
        status: string;
        message: string;
        weights?: Record<string, number> | null;
    };
    normalizationConfig: NormalizationConfigItem;
    academicYears?: Array<{
        id: number;
        name: string;
        semesters: Array<{ id: number; name: string; type: string }>;
    }>;
    units?: EducationUnitSummary[];
    semesterFilters?: {
        academic_year_id: number | null;
        semester_id: number | null;
        education_unit_id: string;
        filter_mode: 'declining' | 'all';
        tab: string;
    };
    semesterSummaries?: SemesterRiskSummary[];
    semesterDeclineRecords?: SemesterDeclineRecord[];
    canManage: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Kriteria & AHP', href: '/ahp' }];

export default function AhpIndex({
    criteria,
    evaluators,
    finalConfigurations = [],
    riskScoringStatus,
    normalizationConfig,
    academicYears = [],
    units = [],
    semesterFilters,
    semesterSummaries = [],
    semesterDeclineRecords = [],
    canManage,
}: AhpIndexProps) {
    const [activeTab, setActiveTab] = useState<'evaluators' | 'criteria' | 'categories' | 'recap'>(
        semesterFilters?.tab === 'recap' ? 'recap' : 'evaluators',
    );
    const [editingCriterionId, setEditingCriterionId] = useState<number | null>(null);
    const [criterionName, setCriterionName] = useState('');
    const [criterionDescription, setCriterionDescription] = useState('');
    const [savingCriterion, setSavingCriterion] = useState(false);
    const [adoptingWeights, setAdoptingWeights] = useState(false);
    const [syncingSemester, setSyncingSemester] = useState(false);
    const [yearFilter, setYearFilter] = useState(
        semesterFilters?.academic_year_id ? String(semesterFilters.academic_year_id) : '',
    );
    const [semesterFilter, setSemesterFilter] = useState(
        semesterFilters?.semester_id ? String(semesterFilters.semester_id) : '',
    );
    const [unitFilter, setUnitFilter] = useState(semesterFilters?.education_unit_id || 'all');
    const [filterMode, setFilterMode] = useState<'declining' | 'all'>(semesterFilters?.filter_mode ?? 'declining');
    const declinePagination = useClientPagination(semesterDeclineRecords, 12);

    const selectedYearObj = academicYears.find((y) => String(y.id) === yearFilter);
    const semesters = selectedYearObj?.semesters ?? [];

    const applyRecapFilter = (overrides: Record<string, string | undefined> = {}) => {
        const next = {
            tab: 'recap',
            academic_year_id: yearFilter || undefined,
            semester_id: semesterFilter || undefined,
            education_unit_id: unitFilter !== 'all' ? unitFilter : undefined,
            filter_mode: filterMode,
            ...overrides,
        };
        router.get(route('ahp.index'), next, { preserveState: true, replace: true });
    };

    const syncRiskToSemester = () => {
        if (!yearFilter || !semesterFilter) return;
        setSyncingSemester(true);
        router.post(
            route('ahp.sync-semester'),
            {
                academic_year_id: Number(yearFilter),
                semester_id: Number(semesterFilter),
                education_unit_id: unitFilter !== 'all' ? Number(unitFilter) : undefined,
            },
            {
                preserveScroll: true,
                onFinish: () => setSyncingSemester(false),
            },
        );
    };

    const normForm = useForm({
        c1_min: String(normalizationConfig.c1_min ?? 0),
        c1_max: String(normalizationConfig.c1_max ?? 100),
        c2_min: String(normalizationConfig.c2_min ?? 0),
        c2_max: String(normalizationConfig.c2_max ?? 20),
        c2_is_research_approved: Boolean(normalizationConfig.c2_is_research_approved ?? true),
        c3_min: String(normalizationConfig.c3_min ?? 0),
        c3_max: String(normalizationConfig.c3_max ?? 100),
        c3_is_research_approved: Boolean(normalizationConfig.c3_is_research_approved ?? true),
        c4_min: String(normalizationConfig.c4_min ?? 0),
        c4_max: String(normalizationConfig.c4_max ?? 100),
        documentation_notes:
            normalizationConfig.documentation_notes ||
            'Penetapan kategori dan rentang penilaian kriteria risiko akademik.',
    });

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

    const consistentAssessmentIds = evaluators
        .map((e) => e.current_assessment)
        .filter((a): a is NonNullable<typeof a> => Boolean(a && a.is_consistent && !a.is_test_data))
        .map((a) => a.id);

    const adoptCombinedWeights = () => {
        if (consistentAssessmentIds.length === 0) return;
        setAdoptingWeights(true);
        router.post(
            route('risk.config.adopt-ahp'),
            {
                combination_method: 'geometric_mean',
                assessment_ids: consistentAssessmentIds,
                methodology_notes: 'Penetapan bobot gabungan Geometric Mean dari Kepala Sekolah SD, SMP, dan SMA.',
            },
            {
                preserveScroll: true,
                onFinish: () => setAdoptingWeights(false),
            }
        );
    };

    const submitNormalization: FormEventHandler = (e) => {
        e.preventDefault();
        normForm.post(route('risk.config.normalization'), {
            preserveScroll: true,
        });
    };

    const activeWeights = riskScoringStatus.weights ?? null;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Kriteria & Pembobotan AHP" />

            <div className="flex flex-1 flex-col gap-5 p-4 sm:gap-6 md:p-6">
                <FlashBanner />

                <RoleHeroBanner
                    badges={
                        <Badge className="flex items-center gap-1.5 border-0 bg-white/20 text-white backdrop-blur-xs">
                            <Award className="h-3.5 w-3.5" />
                            <span>Kriteria, Kategori &amp; Pembobotan AHP</span>
                        </Badge>
                    }
                    title="Pengaturan Kriteria &amp; Pembobotan"
                    description="Kelola isian kategori &amp; rentang penilaian risiko, 4 kriteria utama (C1–C4), serta penilaian dari 3 Kepala Sekolah (SD, SMP, SMA)."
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

                {/* Ringkasan Bobot Aktif + Tab Navigasi Horizontal */}
                <div className="flex flex-col gap-3 rounded-2xl border border-[#DDF4FF] bg-white p-4 shadow-xs lg:flex-row lg:items-center lg:justify-between dark:border-slate-800 dark:bg-slate-900">
                    <div className="flex flex-wrap items-center gap-2">
                        <Button
                            type="button"
                            size="sm"
                            variant={activeTab === 'evaluators' ? 'default' : 'outline'}
                            onClick={() => setActiveTab('evaluators')}
                            className={`rounded-xl text-xs ${
                                activeTab === 'evaluators'
                                    ? 'bg-[#12618F] text-white hover:bg-[#0F2D4A] dark:bg-sky-700'
                                    : 'border-[#DDF4FF] text-[#12618F] dark:border-slate-700 dark:text-sky-300'
                            }`}
                        >
                            <Users className="mr-1.5 h-3.5 w-3.5" />
                            3 Kepala Sekolah (SD/SMP/SMA)
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant={activeTab === 'criteria' ? 'default' : 'outline'}
                            onClick={() => setActiveTab('criteria')}
                            className={`rounded-xl text-xs ${
                                activeTab === 'criteria'
                                    ? 'bg-[#12618F] text-white hover:bg-[#0F2D4A] dark:bg-sky-700'
                                    : 'border-[#DDF4FF] text-[#12618F] dark:border-slate-700 dark:text-sky-300'
                            }`}
                        >
                            <Layers className="mr-1.5 h-3.5 w-3.5" />
                            4 Kriteria (C1–C4)
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant={activeTab === 'categories' ? 'default' : 'outline'}
                            onClick={() => setActiveTab('categories')}
                            className={`rounded-xl text-xs ${
                                activeTab === 'categories'
                                    ? 'bg-[#12618F] text-white hover:bg-[#0F2D4A] dark:bg-sky-700'
                                    : 'border-[#DDF4FF] text-[#12618F] dark:border-slate-700 dark:text-sky-300'
                            }`}
                        >
                            <SlidersHorizontal className="mr-1.5 h-3.5 w-3.5" />
                            Isian Kategori &amp; Batas Nilai
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            variant={activeTab === 'recap' ? 'default' : 'outline'}
                            onClick={() => setActiveTab('recap')}
                            className={`rounded-xl text-xs ${
                                activeTab === 'recap'
                                    ? 'bg-[#12618F] text-white hover:bg-[#0F2D4A] dark:bg-sky-700'
                                    : 'border-[#DDF4FF] text-[#12618F] dark:border-slate-700 dark:text-sky-300'
                            }`}
                        >
                            <TrendingDown className="mr-1.5 h-3.5 w-3.5" />
                            Rekap Penurunan &amp; Hasil AHP
                        </Button>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        {riskScoringStatus.ready && activeWeights ? (
                            <div className="flex flex-wrap items-center gap-1.5 text-xs">
                                <Badge className="border border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-50 dark:border-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300">
                                    <CheckCircle2 className="mr-1 h-3.5 w-3.5" />
                                    Bobot Aktif:
                                </Badge>
                                {(['C1', 'C2', 'C3', 'C4'] as const).map((code) => (
                                    <Badge
                                        key={code}
                                        variant="outline"
                                        className="bg-[#F4FAFD] font-mono text-[#12618F] dark:border-slate-700 dark:bg-slate-800 dark:text-sky-300"
                                    >
                                        {code}: {((activeWeights[code] ?? 0) * 100).toFixed(1)}%
                                    </Badge>
                                ))}
                            </div>
                        ) : (
                            <Badge variant="outline" className="border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-800 dark:bg-amber-950/60 dark:text-amber-300">
                                Bobot AHP Belum Disahkan
                            </Badge>
                        )}
                        {canManage && consistentAssessmentIds.length > 0 && (
                            <Button
                                type="button"
                                size="sm"
                                disabled={adoptingWeights}
                                onClick={adoptCombinedWeights}
                                className="h-8 rounded-xl bg-[#08A9E8] text-xs text-white hover:bg-[#12618F]"
                            >
                                <ShieldCheck className="mr-1.5 h-3.5 w-3.5" />
                                {adoptingWeights ? 'Menetapkan...' : 'Tetapkan Bobot Gabungan'}
                            </Button>
                        )}
                    </div>
                </div>

                {/* Tab 1: Penilaian 3 Kepala Sekolah (Sudah Terisi & Dapat Diedit) */}
                {activeTab === 'evaluators' && (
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
                                            {evaluator.evaluator_name || 'Nama kepala sekolah belum diisi'}
                                            {assessment ? ` • Diperbarui ${assessment.assessment_date}` : ''}
                                        </CardDescription>
                                    </CardHeader>

                                    <CardContent className="space-y-3 pt-4 text-sm">
                                        {assessment ? (
                                            <div className="space-y-1.5 rounded-xl border border-[#DDF4FF] bg-[#F4FAFD] p-3 dark:border-slate-800 dark:bg-slate-800/70">
                                                {(assessment.priority_weights ?? []).map((pw) => {
                                                    const crit = criteria.find((c) => c.code === pw.criterion_code);
                                                    return (
                                                        <div key={pw.criterion_code} className="flex items-center justify-between gap-2 text-xs">
                                                            <span className="truncate font-medium text-[#12618F] dark:text-sky-300">
                                                                {pw.criterion_code} — {crit?.name ?? pw.criterion_code}
                                                            </span>
                                                            <span className="shrink-0 font-mono font-semibold text-[#0F2D4A] dark:text-slate-100">
                                                                {pw.percentage.toFixed(1)}%
                                                            </span>
                                                        </div>
                                                    );
                                                })}
                                            </div>
                                        ) : (
                                            <div className="rounded-lg border border-dashed border-[#DDF4FF] bg-[#F4FAFD] p-4 text-center text-xs text-muted-foreground dark:border-slate-700 dark:bg-slate-800/50">
                                                Belum ada penilaian yang diisi.
                                            </div>
                                        )}

                                        {canManage && (
                                            <div className="flex flex-wrap gap-2">
                                                <Button
                                                    asChild
                                                    size="sm"
                                                    className="flex-1 bg-[#08A9E8] text-white hover:bg-[#12618F]"
                                                >
                                                    <Link href={route('ahp.input', evaluator.id)}>
                                                        <Edit className="mr-1.5 h-3.5 w-3.5" />
                                                        Edit {evaluator.school_level.toUpperCase()}
                                                    </Link>
                                                </Button>
                                                <Button
                                                    asChild
                                                    size="sm"
                                                    variant="outline"
                                                    className="border-[#DDF4FF] text-[#12618F] dark:border-slate-700 dark:text-sky-300"
                                                >
                                                    <Link href={route('ahp.history', evaluator.id)}>
                                                        <History className="mr-1 h-3.5 w-3.5" />
                                                        Riwayat ({evaluator.assessments_count ?? evaluator.assessments?.length ?? 0})
                                                    </Link>
                                                </Button>
                                            </div>
                                        )}
                                    </CardContent>
                                </Card>
                            );
                        })}
                    </div>
                )}

                {/* Tab 2: 4 Kriteria Risiko (C1-C4) */}
                {activeTab === 'criteria' && (
                    <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs dark:border-sky-900/60 dark:bg-slate-900">
                        <CardHeader>
                            <CardTitle className="text-base text-[#12618F] dark:text-slate-100">
                                4 Kriteria Analisis Risiko (C1–C4)
                            </CardTitle>
                            <CardDescription>
                                Nama dan deskripsi kriteria dapat diedit sesuai kebutuhan kebijakan sekolah.
                            </CardDescription>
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
                )}

                {/* Tab 3: Isian Kategori Risiko & Rentang Penilaian */}
                {activeTab === 'categories' && (
                    <div className="space-y-4">
                        {/* 3 Kategori Risiko (Aman / Warning / Bahaya) */}
                        <div className="grid grid-cols-1 gap-3.5 md:grid-cols-3">
                            <Card className="rounded-xl border-emerald-200 bg-emerald-50/70 shadow-xs">
                                <CardHeader className="pb-2">
                                    <div className="flex items-center justify-between">
                                        <Badge className="bg-emerald-600 text-white hover:bg-emerald-600">Aman (Hijau)</Badge>
                                        <span className="font-mono text-xs font-bold text-emerald-800">0,00 – 0,33</span>
                                    </div>
                                    <CardTitle className="pt-1 text-sm text-emerald-900">Risiko Rendah</CardTitle>
                                </CardHeader>
                                <CardContent className="text-xs text-emerald-900/90">
                                    Capaian nilai dan kehadiran siswa stabil di atas KKM. Pertahankan bimbingan rutin.
                                </CardContent>
                            </Card>

                            <Card className="rounded-xl border-amber-200 bg-amber-50/75 shadow-xs">
                                <CardHeader className="pb-2">
                                    <div className="flex items-center justify-between">
                                        <Badge className="bg-amber-500 text-white hover:bg-amber-500">Warning (Kuning)</Badge>
                                        <span className="font-mono text-xs font-bold text-amber-900">0,34 – 0,67</span>
                                    </div>
                                    <CardTitle className="pt-1 text-sm text-amber-900">Risiko Sedang</CardTitle>
                                </CardHeader>
                                <CardContent className="text-xs text-amber-900/90">
                                    Terdeteksi penurunan nilai, mata pelajaran mendekati/di bawah KKM, atau presensi menurun. Perlu tindakan preventif terarah.
                                </CardContent>
                            </Card>

                            <Card className="rounded-xl border-red-200 bg-red-50/75 shadow-xs">
                                <CardHeader className="pb-2">
                                    <div className="flex items-center justify-between">
                                        <Badge className="bg-red-600 text-white hover:bg-red-600">Bahaya (Merah)</Badge>
                                        <span className="font-mono text-xs font-bold text-red-900">0,68 – 1,00</span>
                                    </div>
                                    <CardTitle className="pt-1 text-sm text-red-900">Risiko Tinggi</CardTitle>
                                </CardHeader>
                                <CardContent className="text-xs text-red-900/90">
                                    Membutuhkan pendampingan intensif wali kelas, remedial segera, dan komunikasi langsung dengan orang tua/wali.
                                </CardContent>
                            </Card>
                        </div>

                        {/* Form Isian Rentang Penilaian Kriteria C1-C4 */}
                        <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs dark:border-sky-900/60 dark:bg-slate-900">
                            <CardHeader>
                                <CardTitle className="text-base text-[#12618F]">
                                    Isian Batas Penilaian Kriteria (Versi #{normalizationConfig.version_number})
                                </CardTitle>
                                <CardDescription>
                                    Tentukan batas minimum dan maksimum tiap kriteria sebagai acuan konversi nilai siswa ke skala risiko 0–1.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form onSubmit={submitNormalization} className="space-y-4">
                                    <div className="grid grid-cols-1 gap-3.5 md:grid-cols-2 lg:grid-cols-4">
                                        <div className="space-y-2 rounded-xl border border-[#DDF4FF] bg-[#F4FAFD] p-3.5">
                                            <p className="text-xs font-bold text-[#12618F]">C1 — Rata-rata Nilai</p>
                                            <div className="grid grid-cols-2 gap-2">
                                                <div className="space-y-1">
                                                    <Label className="text-[11px]">Min</Label>
                                                    <Input
                                                        type="number"
                                                        step="0.01"
                                                        disabled={!canManage}
                                                        value={normForm.data.c1_min}
                                                        onChange={(e) => normForm.setData('c1_min', e.target.value)}
                                                        className="h-8 bg-white text-xs"
                                                    />
                                                </div>
                                                <div className="space-y-1">
                                                    <Label className="text-[11px]">Maks</Label>
                                                    <Input
                                                        type="number"
                                                        step="0.01"
                                                        disabled={!canManage}
                                                        value={normForm.data.c1_max}
                                                        onChange={(e) => normForm.setData('c1_max', e.target.value)}
                                                        className="h-8 bg-white text-xs"
                                                    />
                                                </div>
                                            </div>
                                            <InputError message={normForm.errors.c1_min || normForm.errors.c1_max} />
                                        </div>

                                        <div className="space-y-2 rounded-xl border border-[#DDF4FF] bg-[#F4FAFD] p-3.5">
                                            <p className="text-xs font-bold text-[#12618F]">C2 — Penurunan Nilai (Poin)</p>
                                            <div className="grid grid-cols-2 gap-2">
                                                <div className="space-y-1">
                                                    <Label className="text-[11px]">Min</Label>
                                                    <Input
                                                        type="number"
                                                        step="0.01"
                                                        disabled={!canManage}
                                                        value={normForm.data.c2_min}
                                                        onChange={(e) => normForm.setData('c2_min', e.target.value)}
                                                        className="h-8 bg-white text-xs"
                                                    />
                                                </div>
                                                <div className="space-y-1">
                                                    <Label className="text-[11px]">Batas Maks</Label>
                                                    <Input
                                                        type="number"
                                                        step="0.01"
                                                        disabled={!canManage}
                                                        value={normForm.data.c2_max}
                                                        onChange={(e) => normForm.setData('c2_max', e.target.value)}
                                                        className="h-8 bg-white text-xs"
                                                    />
                                                </div>
                                            </div>
                                            <InputError message={normForm.errors.c2_min || normForm.errors.c2_max} />
                                        </div>

                                        <div className="space-y-2 rounded-xl border border-[#DDF4FF] bg-[#F4FAFD] p-3.5">
                                            <p className="text-xs font-bold text-[#12618F]">C3 — Mapel &lt; KKM (%)</p>
                                            <div className="grid grid-cols-2 gap-2">
                                                <div className="space-y-1">
                                                    <Label className="text-[11px]">Min (%)</Label>
                                                    <Input
                                                        type="number"
                                                        step="0.01"
                                                        disabled={!canManage}
                                                        value={normForm.data.c3_min}
                                                        onChange={(e) => normForm.setData('c3_min', e.target.value)}
                                                        className="h-8 bg-white text-xs"
                                                    />
                                                </div>
                                                <div className="space-y-1">
                                                    <Label className="text-[11px]">Maks (%)</Label>
                                                    <Input
                                                        type="number"
                                                        step="0.01"
                                                        disabled={!canManage}
                                                        value={normForm.data.c3_max}
                                                        onChange={(e) => normForm.setData('c3_max', e.target.value)}
                                                        className="h-8 bg-white text-xs"
                                                    />
                                                </div>
                                            </div>
                                            <InputError message={normForm.errors.c3_min || normForm.errors.c3_max} />
                                        </div>

                                        <div className="space-y-2 rounded-xl border border-[#DDF4FF] bg-[#F4FAFD] p-3.5">
                                            <p className="text-xs font-bold text-[#12618F]">C4 — Kehadiran (%)</p>
                                            <div className="grid grid-cols-2 gap-2">
                                                <div className="space-y-1">
                                                    <Label className="text-[11px]">Min (%)</Label>
                                                    <Input
                                                        type="number"
                                                        step="0.01"
                                                        disabled={!canManage}
                                                        value={normForm.data.c4_min}
                                                        onChange={(e) => normForm.setData('c4_min', e.target.value)}
                                                        className="h-8 bg-white text-xs"
                                                    />
                                                </div>
                                                <div className="space-y-1">
                                                    <Label className="text-[11px]">Maks (%)</Label>
                                                    <Input
                                                        type="number"
                                                        step="0.01"
                                                        disabled={!canManage}
                                                        value={normForm.data.c4_max}
                                                        onChange={(e) => normForm.setData('c4_max', e.target.value)}
                                                        className="h-8 bg-white text-xs"
                                                    />
                                                </div>
                                            </div>
                                            <InputError message={normForm.errors.c4_min || normForm.errors.c4_max} />
                                        </div>
                                    </div>

                                    <div className="flex flex-col gap-3 sm:flex-row sm:items-end">
                                        <div className="flex-1 space-y-1">
                                            <Label htmlFor="doc_notes" className="text-xs">
                                                Catatan Kebijakan Kategori
                                            </Label>
                                            <Input
                                                id="doc_notes"
                                                disabled={!canManage}
                                                value={normForm.data.documentation_notes}
                                                onChange={(e) => normForm.setData('documentation_notes', e.target.value)}
                                            />
                                            <InputError message={normForm.errors.documentation_notes} />
                                        </div>
                                        {canManage && (
                                            <Button
                                                type="submit"
                                                disabled={normForm.processing}
                                                className="bg-[#08A9E8] text-white hover:bg-[#12618F]"
                                            >
                                                <Save className="mr-2 h-4 w-4" />
                                                Simpan Kategori &amp; Batas
                                            </Button>
                                        )}
                                    </div>
                                </form>
                            </CardContent>
                        </Card>
                    </div>
                )}

                {/* Tab 4: Rekap Penurunan Siswa per Semester & Hasil AHP Tersimpan */}
                {activeTab === 'recap' && (
                    <div className="space-y-4">
                        {/* Ringkasan Semester Tersimpan di Database */}
                        <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900">
                            <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                <div>
                                    <CardTitle className="text-base text-[#12618F] dark:text-sky-300">
                                        Rekap Hasil Analisis AHP Tersimpan per Semester
                                    </CardTitle>
                                    <CardDescription>
                                        Pilih semester untuk melihat rekap siswa yang mengalami penurunan prestasi dan bobot AHP yang tersimpan di database.
                                    </CardDescription>
                                </div>
                                <div className="flex flex-wrap items-center gap-2 print:hidden">
                                    {canManage && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            disabled={!riskScoringStatus.ready || syncingSemester || !yearFilter || !semesterFilter}
                                            onClick={syncRiskToSemester}
                                            className="rounded-xl bg-[#08A9E8] text-xs text-white hover:bg-[#12618F]"
                                        >
                                            <RefreshCw className={`mr-1.5 h-3.5 w-3.5 ${syncingSemester ? 'animate-spin' : ''}`} />
                                            {syncingSemester ? 'Menyimpan...' : 'Hitung & Simpan Hasil AHP ke Semester'}
                                        </Button>
                                    )}
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() => window.print()}
                                        className="rounded-xl border-[#DDF4FF] text-xs text-[#12618F] dark:border-slate-700 dark:text-sky-300"
                                    >
                                        <Printer className="mr-1.5 h-3.5 w-3.5" />
                                        Cetak Rekap
                                    </Button>
                                </div>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                {semesterSummaries.length === 0 ? (
                                    <div className="rounded-xl border border-dashed border-[#DDF4FF] bg-[#F4FAFD] p-5 text-center text-xs text-muted-foreground dark:border-slate-700 dark:bg-slate-800/50">
                                        Belum ada rekap semester yang tersimpan di database. Klik &ldquo;Hitung &amp; Simpan Hasil AHP ke Semester&rdquo; untuk menyimpan hasil semester aktif.
                                    </div>
                                ) : (
                                    <div className="grid grid-cols-1 gap-3 md:grid-cols-2 lg:grid-cols-3">
                                        {semesterSummaries.map((sum) => {
                                            const isSelected =
                                                String(sum.academic_year_id) === yearFilter &&
                                                String(sum.semester_id) === semesterFilter;

                                            return (
                                                <button
                                                    key={`${sum.academic_year_id}-${sum.semester_id}`}
                                                    type="button"
                                                    onClick={() => {
                                                        const nextY = String(sum.academic_year_id);
                                                        const nextS = String(sum.semester_id);
                                                        setYearFilter(nextY);
                                                        setSemesterFilter(nextS);
                                                        applyRecapFilter({
                                                            academic_year_id: nextY,
                                                            semester_id: nextS,
                                                        });
                                                    }}
                                                    className={`rounded-xl border p-3.5 text-left transition ${
                                                        isSelected
                                                            ? 'border-[#08A9E8] bg-[#F4FAFD] ring-2 ring-[#08A9E8]/25 dark:border-sky-500 dark:bg-slate-800'
                                                            : 'border-[#DDF4FF] bg-white hover:bg-[#F4FAFD]/70 dark:border-slate-800 dark:bg-slate-900 dark:hover:bg-slate-800/70'
                                                    }`}
                                                >
                                                    <div className="flex items-start justify-between gap-2">
                                                        <div>
                                                            <p className="text-sm font-semibold text-[#0F2D4A] dark:text-slate-100">
                                                                {sum.semester_name}
                                                            </p>
                                                            <p className="text-[11px] text-muted-foreground">
                                                                TA {sum.academic_year_name} • {sum.total_students} siswa tersimpan
                                                            </p>
                                                        </div>
                                                        <Badge className="bg-rose-600 text-white">
                                                            {sum.declined_count} Turun
                                                        </Badge>
                                                    </div>
                                                    <div className="mt-2.5 flex flex-wrap gap-1.5 text-[11px]">
                                                        <Badge className="bg-red-100 text-red-700 hover:bg-red-100 dark:bg-red-950/60 dark:text-red-300">
                                                            Bahaya: {sum.high_count}
                                                        </Badge>
                                                        <Badge className="bg-amber-100 text-amber-800 hover:bg-amber-100 dark:bg-amber-950/60 dark:text-amber-300">
                                                            Warning: {sum.medium_count}
                                                        </Badge>
                                                        <Badge className="bg-emerald-100 text-emerald-700 hover:bg-emerald-100 dark:bg-emerald-950/60 dark:text-emerald-300">
                                                            Aman: {sum.low_count}
                                                        </Badge>
                                                    </div>
                                                    {sum.weights && (
                                                        <p className="mt-2 text-[11px] font-mono text-muted-foreground">
                                                            Bobot: C1 {sum.weights.C1}% • C2 {sum.weights.C2}% • C3 {sum.weights.C3}% • C4 {sum.weights.C4}%
                                                        </p>
                                                    )}
                                                </button>
                                            );
                                        })}
                                    </div>
                                )}

                                {/* Filter Periode & Daftar Siswa Mengalami Penurunan */}
                                <div className="grid grid-cols-1 gap-2.5 rounded-xl border border-[#DDF4FF] bg-[#F4FAFD]/60 p-3 sm:grid-cols-2 lg:grid-cols-4 dark:border-slate-800 dark:bg-slate-800/50 print:hidden">
                                    <Select
                                        value={yearFilter}
                                        onValueChange={(val) => {
                                            setYearFilter(val);
                                            const firstSem = academicYears.find((y) => String(y.id) === val)?.semesters[0]?.id;
                                            const nextSem = firstSem ? String(firstSem) : '';
                                            setSemesterFilter(nextSem);
                                            applyRecapFilter({ academic_year_id: val, semester_id: nextSem });
                                        }}
                                    >
                                        <SelectTrigger className="h-9 bg-white text-xs dark:bg-slate-900">
                                            <SelectValue placeholder="Pilih Tahun Ajaran" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {academicYears.map((y) => (
                                                <SelectItem key={y.id} value={String(y.id)}>
                                                    {y.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>

                                    <Select
                                        value={semesterFilter}
                                        onValueChange={(val) => {
                                            setSemesterFilter(val);
                                            applyRecapFilter({ semester_id: val });
                                        }}
                                    >
                                        <SelectTrigger className="h-9 bg-white text-xs dark:bg-slate-900">
                                            <SelectValue placeholder="Pilih Semester" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {semesters.map((s) => (
                                                <SelectItem key={s.id} value={String(s.id)}>
                                                    {s.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>

                                    <Select
                                        value={unitFilter}
                                        onValueChange={(val) => {
                                            setUnitFilter(val);
                                            applyRecapFilter({ education_unit_id: val !== 'all' ? val : undefined });
                                        }}
                                    >
                                        <SelectTrigger className="h-9 bg-white text-xs dark:bg-slate-900">
                                            <SelectValue placeholder="Semua Jenjang" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="all">Semua Jenjang (SD/SMP/SMA)</SelectItem>
                                            {units.map((u) => (
                                                <SelectItem key={u.id} value={String(u.id)}>
                                                    {u.code} — {u.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>

                                    <Select
                                        value={filterMode}
                                        onValueChange={(val: 'declining' | 'all') => {
                                            setFilterMode(val);
                                            applyRecapFilter({ filter_mode: val });
                                        }}
                                    >
                                        <SelectTrigger className="h-9 bg-white text-xs dark:bg-slate-900">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="declining">Siswa Mengalami Penurunan / Berisiko</SelectItem>
                                            <SelectItem value="all">Semua Siswa Dianalisis</SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>

                                {semesterDeclineRecords.length === 0 ? (
                                    <div className="rounded-xl border border-dashed border-[#DDF4FF] bg-[#F4FAFD]/50 p-6 text-center text-xs text-muted-foreground dark:border-slate-700 dark:bg-slate-800/40">
                                        Tidak ada catatan siswa pada filter semester ini.
                                    </div>
                                ) : (
                                    <div className="overflow-x-auto rounded-xl border border-[#DDF4FF] dark:border-slate-800">
                                        <Table>
                                            <TableHeader>
                                                <TableRow className="bg-[#F4FAFD] dark:bg-slate-800/70">
                                                    <TableHead className="w-10 text-xs">No</TableHead>
                                                    <TableHead className="text-xs">Siswa &amp; NIS</TableHead>
                                                    <TableHead className="text-xs">Kelas / Unit</TableHead>
                                                    <TableHead className="text-right text-xs">Rata-rata (C1)</TableHead>
                                                    <TableHead className="text-right text-xs">Penurunan (C2)</TableHead>
                                                    <TableHead className="text-right text-xs">&lt; KKM (C3)</TableHead>
                                                    <TableHead className="text-right text-xs">Hadir (C4)</TableHead>
                                                    <TableHead className="text-right text-xs">Skor AHP</TableHead>
                                                    <TableHead className="text-xs">Status</TableHead>
                                                    <TableHead className="text-xs">Tersimpan</TableHead>
                                                </TableRow>
                                            </TableHeader>
                                            <TableBody>
                                                {declinePagination.pageItems.map((rec, idx) => (
                                                    <TableRow key={rec.id}>
                                                        <TableCell className="text-xs text-muted-foreground">
                                                            {declinePagination.startItem + idx}
                                                        </TableCell>
                                                        <TableCell className="text-xs">
                                                            <p className="font-semibold text-[#0F2D4A] dark:text-slate-100">
                                                                {rec.student_name}
                                                            </p>
                                                            <p className="font-mono text-[11px] text-muted-foreground">
                                                                NIS: {rec.nis}
                                                            </p>
                                                        </TableCell>
                                                        <TableCell className="text-xs">
                                                            <span className="font-medium">{rec.classroom_name}</span>
                                                            <span className="ml-1 text-muted-foreground">({rec.unit_code})</span>
                                                        </TableCell>
                                                        <TableCell className="text-right font-mono text-xs">
                                                            {rec.c1_value !== null ? rec.c1_value.toFixed(1) : '-'}
                                                        </TableCell>
                                                        <TableCell className="text-right font-mono text-xs">
                                                            {rec.c2_value !== null ? (
                                                                <span className={rec.c2_value > 0 ? 'font-semibold text-rose-600 dark:text-rose-400' : ''}>
                                                                    {rec.c2_value > 0 ? `-${rec.c2_value.toFixed(1)}` : '0.0'}
                                                                </span>
                                                            ) : (
                                                                '-'
                                                            )}
                                                        </TableCell>
                                                        <TableCell className="text-right font-mono text-xs">
                                                            {rec.c3_value !== null ? `${rec.c3_value.toFixed(0)}%` : '-'}
                                                        </TableCell>
                                                        <TableCell className="text-right font-mono text-xs">
                                                            {rec.c4_value !== null ? `${rec.c4_value.toFixed(1)}%` : '-'}
                                                        </TableCell>
                                                        <TableCell className="text-right font-mono text-xs font-semibold">
                                                            {rec.risk_score !== null ? rec.risk_score.toFixed(3) : '-'}
                                                        </TableCell>
                                                        <TableCell className="text-xs">
                                                            {rec.analysis_status === 'data_incomplete' ? (
                                                                <Badge variant="outline">Belum Lengkap</Badge>
                                                            ) : rec.risk_category === 'tinggi' ? (
                                                                <Badge className="bg-red-600 text-white">Bahaya</Badge>
                                                            ) : rec.risk_category === 'sedang' ? (
                                                                <Badge className="bg-amber-500 text-white">Warning</Badge>
                                                            ) : (
                                                                <Badge className="bg-emerald-600 text-white">Aman</Badge>
                                                            )}
                                                        </TableCell>
                                                        <TableCell className="text-[11px] text-muted-foreground">
                                                            {rec.analyzed_at ?? '-'}
                                                        </TableCell>
                                                    </TableRow>
                                                ))}
                                            </TableBody>
                                        </Table>
                                        <div className="px-3 pb-3">
                                            <ClientPagination
                                                page={declinePagination.page}
                                                totalPages={declinePagination.totalPages}
                                                totalItems={declinePagination.totalItems}
                                                startItem={declinePagination.startItem}
                                                endItem={declinePagination.endItem}
                                                pageSize={declinePagination.pageSize}
                                                onPageChange={declinePagination.setPage}
                                                onPageSizeChange={declinePagination.setPageSize}
                                                unitLabel="siswa"
                                            />
                                        </div>
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        {/* Riwayat Konfigurasi Bobot Final di Database Lokal (ahp_final_configurations) */}
                        {finalConfigurations.length > 0 && (
                            <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs dark:border-slate-800 dark:bg-slate-900">
                                <CardHeader>
                                    <CardTitle className="text-base text-[#12618F] dark:text-sky-300">
                                        Riwayat Penetapan Bobot AHP di Database Lokal
                                    </CardTitle>
                                    <CardDescription>
                                        Catatan histori bobot gabungan yang tersimpan pada tabel konfigurasi AHP lokal.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="overflow-x-auto">
                                    <Table>
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead className="text-xs">ID</TableHead>
                                                <TableHead className="text-xs">Metode</TableHead>
                                                <TableHead className="text-xs">Bobot C1–C4</TableHead>
                                                <TableHead className="text-xs">Ditetapkan Oleh</TableHead>
                                                <TableHead className="text-xs">Status</TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {finalConfigurations.map((cfg, idx) => (
                                                <TableRow key={cfg.id}>
                                                    <TableCell className="font-mono text-xs">#{cfg.id}</TableCell>
                                                    <TableCell className="text-xs capitalize">
                                                        {cfg.combination_method.replace('_', ' ')}
                                                    </TableCell>
                                                    <TableCell className="font-mono text-xs">
                                                        {(['C1', 'C2', 'C3', 'C4'] as const)
                                                            .map((code) => `${code}: ${((cfg.adopted_weights?.[code] ?? 0) * 100).toFixed(1)}%`)
                                                            .join(' | ')}
                                                    </TableCell>
                                                    <TableCell className="text-xs text-muted-foreground">
                                                        {cfg.configured_by_user?.name ?? 'Admin'}
                                                    </TableCell>
                                                    <TableCell>
                                                        <Badge
                                                            className={
                                                                idx === 0
                                                                    ? 'bg-emerald-600 text-white'
                                                                    : 'bg-slate-200 text-slate-700 dark:bg-slate-800 dark:text-slate-300'
                                                            }
                                                        >
                                                            {idx === 0 ? 'Aktif Digunakan' : 'Riwayat'}
                                                        </Badge>
                                                    </TableCell>
                                                </TableRow>
                                            ))}
                                        </TableBody>
                                    </Table>
                                </CardContent>
                            </Card>
                        )}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
