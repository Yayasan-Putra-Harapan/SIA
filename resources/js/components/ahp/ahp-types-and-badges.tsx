import { Badge } from '@/components/ui/badge';

export interface AhpCriterionItem {
    id: number;
    code: string;
    name: string;
    description: string;
    risk_direction: string;
    sort_order: number;
}

export interface AhpPriorityWeightItem {
    id: number;
    criterion_code: string;
    weight: number;
    percentage: number;
    sort_order: number;
}

export interface AhpComparisonItem {
    id: number;
    row_criterion_code: string;
    col_criterion_code: string;
    preferred_side: 'left' | 'right' | 'equal';
    saaty_scale: number;
    numeric_value: number;
    reciprocal_value: number;
}

export interface AhpAssessmentItem {
    id: number;
    ahp_evaluator_id: number;
    version_number: number;
    assessment_date: string;
    evaluator_name_snapshot: string | null;
    notes: string | null;
    is_test_data: boolean;
    is_current: boolean;
    lambda_max: number;
    consistency_index: number;
    random_index: number;
    consistency_ratio: number;
    is_consistent: boolean;
    matrix_snapshot: number[][];
    column_sums_snapshot: number[];
    normalized_snapshot: number[][];
    weights_snapshot: Record<string, { code: string; weight: number; percentage: number }>;
    created_at: string;
    created_by_user?: { id: number; name: string } | null;
    priority_weights?: AhpPriorityWeightItem[];
    comparisons?: AhpComparisonItem[];
}

export interface AhpEvaluatorItem {
    id: number;
    code: string;
    title: string;
    school_level: string;
    education_unit_id: number | null;
    evaluator_name: string | null;
    notes: string | null;
    is_active: boolean;
    assessments_count?: number;
    education_unit?: { id: number; code: string; name: string; level: string } | null;
    current_assessment?: AhpAssessmentItem | null;
    assessments?: AhpAssessmentItem[];
}

export function AhpConsistencyBadge({ isConsistent }: { isConsistent: boolean | null | undefined }) {
    if (isConsistent === null || isConsistent === undefined) {
        return (
            <Badge variant="outline" className="border-slate-300 bg-slate-50 text-slate-600">
                Belum Dinilai
            </Badge>
        );
    }

    if (isConsistent) {
        return (
            <Badge className="border border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-50">
                Konsisten (CR ≤ 0,10)
            </Badge>
        );
    }

    return (
        <Badge className="border border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-50">
            Belum Konsisten (CR &gt; 0,10)
        </Badge>
    );
}

export function formatMatrixNumber(value: number): string {
    if (Math.abs(value - Math.round(value)) < 1e-6) {
        return String(Math.round(value));
    }

    const inv = 1 / value;
    if (Math.abs(inv - Math.round(inv)) < 1e-4 && Math.round(inv) >= 2 && Math.round(inv) <= 9) {
        return `1/${Math.round(inv)} (${value.toFixed(4)})`;
    }

    return value.toFixed(4);
}
