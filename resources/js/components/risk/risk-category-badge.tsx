import { Badge } from '@/components/ui/badge';

export function RiskCategoryBadge({
    category,
    analysisStatus,
}: {
    category: string | null | undefined;
    analysisStatus?: string | null;
}) {
    if (analysisStatus === 'not_analyzed') {
        return (
            <Badge variant="outline" className="border-slate-300 bg-slate-50 text-slate-600">
                Belum Dianalisis
            </Badge>
        );
    }

    if (analysisStatus === 'data_incomplete' || category === null || category === undefined) {
        return (
            <Badge variant="outline" className="border-amber-300 bg-amber-50 text-amber-800">
                Data Belum Lengkap
            </Badge>
        );
    }

    if (category === 'rendah') {
        return (
            <Badge className="border border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-50">
                Aman (Risiko Rendah)
            </Badge>
        );
    }

    if (category === 'sedang') {
        return (
            <Badge className="border border-amber-200 bg-amber-50 text-amber-800 hover:bg-amber-50">
                Warning (Risiko Sedang)
            </Badge>
        );
    }

    return (
        <Badge className="border border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-50">
            Bahaya (Risiko Tinggi)
        </Badge>
    );
}
