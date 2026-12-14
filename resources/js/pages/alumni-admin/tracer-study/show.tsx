import { FlashBanner } from '@/components/master-data/flash-banner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type EducationUnitSummary } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, BarChart3, Download, Printer, RotateCcw } from 'lucide-react';

interface QuestionSummary {
    question_id: number;
    question_text: string;
    question_type: string;
    answered_count: number;
    average_score: number | null;
    distribution: Array<{ label: string; value: string; count: number; percentage: number }>;
    sample_texts: string[];
}

interface RespondentRow {
    id: number;
    alumnus_id: number;
    alumnus_name: string | null;
    nis: string | null;
    unit_code: string | null;
    graduation_year: string | null;
    status: string;
    allow_revision: boolean;
    submitted_at: string | null;
}

interface TracerStudyReportProps {
    period: {
        id: number;
        title: string;
        description: string | null;
        is_active: boolean;
        target_graduation_years: string[] | null;
        education_unit: { code: string; name: string } | null;
    };
    report: {
        target_count: number;
        submitted_count: number;
        draft_count: number;
        not_filled_count: number;
        response_rate: number | null;
        has_responses: boolean;
        question_summaries: QuestionSummary[];
        responses: RespondentRow[];
    };
    units: EducationUnitSummary[];
    filters: {
        education_unit_id: string;
    };
    isFoundationAdmin: boolean;
    canManage: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Tracer Study', href: '/kelola-alumni/tracer-study' },
    { title: 'Rekap & Hasil Survei', href: '#' },
];

export default function TracerStudyAdminShow({
    period,
    report,
    units,
    filters,
    isFoundationAdmin,
    canManage,
}: TracerStudyReportProps) {
    const unitFilter = filters.education_unit_id || 'all';

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Rekap ${period.title}`} />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <FlashBanner />

                <div className="flex flex-col justify-between gap-4 rounded-2xl border border-sky-100 bg-gradient-to-r from-sky-50 via-white to-sky-50/70 p-6 shadow-xs md:flex-row md:items-center dark:border-sky-900/50 dark:from-slate-900 dark:via-slate-900 dark:to-sky-950/30">
                    <div className="space-y-1">
                        <div className="flex items-center gap-2 text-sky-700 dark:text-sky-300">
                            <BarChart3 className="h-5 w-5" />
                            <span className="text-xs font-semibold uppercase tracking-wider">Rekapitulasi Tracer Study</span>
                        </div>
                        <h1 className="text-2xl font-bold text-slate-900 dark:text-slate-100">{period.title}</h1>
                        <p className="text-sm text-muted-foreground">
                            {period.education_unit?.name ?? 'Seluruh Unit Yayasan'} • Sasaran:{' '}
                            {period.target_graduation_years && period.target_graduation_years.length > 0
                                ? `Lulusan ${period.target_graduation_years.join(', ')}`
                                : 'Semua Angkatan'}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2 print:hidden">
                        <Button asChild variant="outline">
                            <Link href={route('alumni-admin.tracer.index')}>
                                <ArrowLeft className="mr-2 h-4 w-4" />
                                Kembali
                            </Link>
                        </Button>
                        <Button asChild variant="outline" className="border-sky-200 bg-white hover:bg-sky-50">
                            <a
                                href={route('alumni-admin.tracer.show', {
                                    period: period.id,
                                    education_unit_id: unitFilter !== 'all' ? unitFilter : undefined,
                                    export: 'csv',
                                })}
                            >
                                <Download className="mr-2 h-4 w-4 text-sky-600" />
                                Export CSV
                            </a>
                        </Button>
                        <Button type="button" variant="outline" onClick={() => window.print()}>
                            <Printer className="mr-2 h-4 w-4 text-sky-600" />
                            Cetak
                        </Button>
                    </div>
                </div>

                {isFoundationAdmin && (
                    <Card className="rounded-xl border-sky-100 shadow-xs print:hidden dark:border-sky-900/50">
                        <CardContent className="pt-5">
                            <div className="max-w-xs space-y-1.5">
                                <Label>Filter Unit Pendidikan</Label>
                                <Select
                                    value={unitFilter}
                                    onValueChange={(value) =>
                                        router.get(
                                            route('alumni-admin.tracer.show', period.id),
                                            { education_unit_id: value !== 'all' ? value : undefined },
                                            { preserveState: true }
                                        )
                                    }
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">Semua Unit</SelectItem>
                                        {units.map((u) => (
                                            <SelectItem key={u.id} value={String(u.id)}>
                                                {u.code} - {u.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                        </CardContent>
                    </Card>
                )}

                <div className="grid grid-cols-2 gap-4 md:grid-cols-4">
                    <Card className="rounded-xl border-sky-100 shadow-xs">
                        <CardContent className="p-4">
                            <p className="text-xs text-muted-foreground">Alumni Sasaran</p>
                            <p className="mt-1 text-2xl font-bold">{report.target_count}</p>
                        </CardContent>
                    </Card>
                    <Card className="rounded-xl border-emerald-100 shadow-xs">
                        <CardContent className="p-4">
                            <p className="text-xs text-muted-foreground">Telah Mengisi Final</p>
                            <p className="mt-1 text-2xl font-bold text-emerald-700">{report.submitted_count}</p>
                        </CardContent>
                    </Card>
                    <Card className="rounded-xl border-amber-100 shadow-xs">
                        <CardContent className="p-4">
                            <p className="text-xs text-muted-foreground">Belum Mengisi</p>
                            <p className="mt-1 text-2xl font-bold text-amber-700">{report.not_filled_count}</p>
                        </CardContent>
                    </Card>
                    <Card className="rounded-xl border-sky-100 shadow-xs">
                        <CardContent className="p-4">
                            <p className="text-xs text-muted-foreground">Persentase Respons</p>
                            <p className="mt-1 text-2xl font-bold text-sky-700">
                                {report.response_rate !== null ? `${report.response_rate}%` : 'Belum Tersedia'}
                            </p>
                        </CardContent>
                    </Card>
                </div>

                {!report.has_responses ? (
                    <Card className="rounded-xl border-sky-100 shadow-xs">
                        <CardContent className="p-8 text-center text-sm text-muted-foreground">
                            Belum ada alumni yang mengirimkan jawaban final pada periode dan cakupan ini.
                        </CardContent>
                    </Card>
                ) : (
                    <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                        {report.question_summaries.map((qs) => (
                            <Card key={qs.question_id} className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                                <CardHeader className="pb-2">
                                    <CardTitle className="text-sm font-semibold">{qs.question_text}</CardTitle>
                                    <CardDescription className="text-xs">
                                        Total menjawab: {qs.answered_count} responden
                                        {qs.average_score !== null ? ` • Rata-rata skor: ${qs.average_score}/5` : ''}
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="space-y-2.5 text-xs">
                                    {qs.distribution.length > 0 ? (
                                        qs.distribution.map((item) => (
                                            <div key={item.value} className="space-y-1">
                                                <div className="flex justify-between">
                                                    <span className="font-medium">{item.label}</span>
                                                    <span className="text-muted-foreground">
                                                        {item.count} ({item.percentage}%)
                                                    </span>
                                                </div>
                                                <div className="h-2.5 w-full overflow-hidden rounded-full bg-sky-100 dark:bg-slate-800">
                                                    <div
                                                        className="h-full rounded-full bg-sky-600 transition-all"
                                                        style={{ width: `${item.percentage}%` }}
                                                    />
                                                </div>
                                            </div>
                                        ))
                                    ) : qs.sample_texts.length > 0 ? (
                                        <ul className="list-disc space-y-1 pl-4 text-muted-foreground">
                                            {qs.sample_texts.map((text, idx) => (
                                                <li key={idx}>{text}</li>
                                            ))}
                                        </ul>
                                    ) : (
                                        <p className="text-muted-foreground">Belum ada jawaban tercatat.</p>
                                    )}
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                )}

                <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                    <CardHeader>
                        <CardTitle className="text-base">Daftar Partisipan ({report.responses.length})</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {report.responses.length === 0 ? (
                            <p className="text-sm text-muted-foreground">Belum ada pengisian tersimpan.</p>
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow className="bg-sky-50/60 dark:bg-slate-900/60">
                                        <TableHead>Alumni</TableHead>
                                        <TableHead>Unit / Angkatan</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead>Waktu Kirim</TableHead>
                                        <TableHead className="text-right print:hidden">Aksi</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {report.responses.map((row) => (
                                        <TableRow key={row.id}>
                                            <TableCell>
                                                <div className="font-medium">{row.alumnus_name ?? '-'}</div>
                                                <div className="text-xs text-muted-foreground">NIS: {row.nis ?? '-'}</div>
                                            </TableCell>
                                            <TableCell className="text-xs">
                                                {row.unit_code ?? '-'} • {row.graduation_year ?? '-'}
                                            </TableCell>
                                            <TableCell>
                                                <Badge variant={row.status === 'submitted' ? 'default' : 'outline'}>
                                                    {row.status === 'submitted' ? 'Final' : 'Draf'}
                                                </Badge>
                                                {row.allow_revision && (
                                                    <Badge variant="outline" className="ml-1 border-amber-300 text-amber-700">
                                                        Revisi Dibuka
                                                    </Badge>
                                                )}
                                            </TableCell>
                                            <TableCell className="text-xs">{row.submitted_at ?? '-'}</TableCell>
                                            <TableCell className="text-right print:hidden">
                                                {canManage && row.status === 'submitted' && !row.allow_revision && (
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            router.patch(
                                                                route('alumni-admin.tracer.grant-revision', {
                                                                    period: period.id,
                                                                    response: row.id,
                                                                })
                                                            )
                                                        }
                                                    >
                                                        <RotateCcw className="mr-1 h-3.5 w-3.5 text-sky-600" />
                                                        Izinkan Revisi
                                                    </Button>
                                                )}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
