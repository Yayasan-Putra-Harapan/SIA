import { ClientPagination, useClientPagination } from '@/components/client-pagination';
import { RoleHeroBanner } from '@/components/dashboard/role-ui';
import { FlashBanner } from '@/components/master-data/flash-banner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type EducationUnitSummary } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, BarChart3, ClipboardList, Download, Eye, Printer, RotateCcw } from 'lucide-react';
import { useState } from 'react';

interface QuestionSummary {
    question_id: number;
    question_text: string;
    question_type: string;
    answered_count: number;
    average_score: number | null;
    distribution: Array<{ label: string; value: string; count: number; percentage: number }>;
    sample_texts: string[];
}

interface RespondentAnswerItem {
    question_id: number;
    question_text: string;
    question_type: string;
    answer_display: string;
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
    answers?: RespondentAnswerItem[];
}

interface TracerStudyReportProps {
    period: {
        id: number;
        title: string;
        description: string | null;
        is_active: boolean;
        target_graduation_years: string[] | null;
        education_unit: { code: string; name: string } | null;
        questions?: Array<{
            id: number;
            question_text: string;
            question_type: string;
            is_required: boolean;
            sort_order: number;
        }>;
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
    const [selectedRespondent, setSelectedRespondent] = useState<RespondentRow | null>(null);
    const respondentPagination = useClientPagination(report.responses, 12);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Rekap ${period.title}`} />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <FlashBanner />

                <RoleHeroBanner
                    className="print:hidden"
                    badges={
                        <Badge className="flex items-center gap-1.5 border-0 bg-white/20 text-white backdrop-blur-xs">
                            <BarChart3 className="h-3.5 w-3.5" />
                            <span>Isian &amp; Rekap Tracer Study</span>
                        </Badge>
                    }
                    title={period.title}
                    description={`${period.education_unit?.name ?? 'Seluruh Unit Yayasan'} • Sasaran: ${
                        period.target_graduation_years && period.target_graduation_years.length > 0
                            ? `Lulusan ${period.target_graduation_years.join(', ')}`
                            : 'Semua Angkatan'
                    }`}
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <Button
                                asChild
                                variant="secondary"
                                className="w-full rounded-xl border border-white/25 bg-white/15 text-white hover:bg-white/25 sm:w-auto"
                            >
                                <Link href={route('alumni-admin.tracer.index')}>
                                    <ArrowLeft className="mr-2 h-4 w-4" />
                                    Kembali
                                </Link>
                            </Button>
                            <Button
                                asChild
                                variant="secondary"
                                className="w-full rounded-xl bg-white/95 text-[#0F2D4A] hover:bg-white sm:w-auto"
                            >
                                <a
                                    href={route('alumni-admin.tracer.show', {
                                        period: period.id,
                                        education_unit_id: unitFilter !== 'all' ? unitFilter : undefined,
                                        export: 'csv',
                                    })}
                                >
                                    <Download className="mr-2 h-4 w-4 text-[#08A9E8]" />
                                    Download CSV Isian
                                </a>
                            </Button>
                            <Button
                                type="button"
                                onClick={() => window.print()}
                                className="w-full rounded-xl border border-white/25 bg-[#08A9E8] text-white shadow-sm hover:bg-[#0694cc] sm:w-auto"
                            >
                                <Printer className="mr-2 h-4 w-4" />
                                Cetak / PDF
                            </Button>
                        </div>
                    }
                />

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

                {period.questions && period.questions.length > 0 && (
                    <Card className="rounded-xl border-[#DDF4FF] shadow-xs dark:border-slate-800 dark:bg-slate-900">
                        <CardHeader className="pb-2">
                            <CardTitle className="flex items-center gap-2 text-base text-[#12618F] dark:text-sky-300">
                                <ClipboardList className="h-4 w-4 text-[#08A9E8]" />
                                <span>Daftar Pertanyaan Kuesioner ({period.questions.length} Item)</span>
                            </CardTitle>
                            <CardDescription>
                                Pertanyaan ini muncul pada menu Tracer Study di akun masing-masing alumni.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <ol className="grid grid-cols-1 gap-2 md:grid-cols-2">
                                {period.questions.map((q, idx) => (
                                    <li
                                        key={q.id}
                                        className="rounded-lg border border-[#DDF4FF] bg-[#F4FAFD]/70 px-3 py-2 text-xs dark:border-slate-800 dark:bg-slate-800/60"
                                    >
                                        <span className="font-semibold text-[#0F2D4A] dark:text-slate-100">
                                            {idx + 1}. {q.question_text}
                                        </span>
                                        {q.is_required && (
                                            <span className="ml-1.5 text-[10px] font-medium text-rose-600">*Wajib</span>
                                        )}
                                    </li>
                                ))}
                            </ol>
                        </CardContent>
                    </Card>
                )}

                <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                    <CardHeader className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <CardTitle className="text-base">
                                Daftar Partisipan &amp; Isian Responden ({report.responses.length})
                            </CardTitle>
                            <CardDescription>
                                Klik &ldquo;Lihat Isian&rdquo; untuk membaca seluruh jawaban alumni atau unduh CSV di atas.
                            </CardDescription>
                        </div>
                    </CardHeader>
                    <CardContent>
                        {report.responses.length === 0 ? (
                            <p className="text-sm text-muted-foreground">Belum ada pengisian tersimpan.</p>
                        ) : (
                            <div className="overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow className="bg-sky-50/60 dark:bg-slate-900/60">
                                            <TableHead>Alumni</TableHead>
                                            <TableHead>Unit / Angkatan</TableHead>
                                            <TableHead>Ringkasan Isian</TableHead>
                                            <TableHead>Status</TableHead>
                                            <TableHead>Waktu Kirim</TableHead>
                                            <TableHead className="text-right print:hidden">Aksi</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {respondentPagination.pageItems.map((row) => (
                                            <TableRow key={row.id}>
                                                <TableCell>
                                                    <div className="font-medium">{row.alumnus_name ?? '-'}</div>
                                                    <div className="text-xs text-muted-foreground">NIS: {row.nis ?? '-'}</div>
                                                </TableCell>
                                                <TableCell className="text-xs">
                                                    {row.unit_code ?? '-'} • {row.graduation_year ?? '-'}
                                                </TableCell>
                                                <TableCell className="max-w-xs text-xs text-muted-foreground">
                                                    {row.answers && row.answers.length > 0 ? (
                                                        <div className="space-y-0.5">
                                                            {row.answers.slice(0, 2).map((ans) => (
                                                                <p key={ans.question_id} className="truncate">
                                                                    <strong className="text-[#0F2D4A] dark:text-slate-200">
                                                                        {ans.question_text}:
                                                                    </strong>{' '}
                                                                    {ans.answer_display}
                                                                </p>
                                                            ))}
                                                        </div>
                                                    ) : (
                                                        '-'
                                                    )}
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
                                                    <div className="flex justify-end gap-1">
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() => setSelectedRespondent(row)}
                                                            className="h-8 px-2.5 text-xs"
                                                        >
                                                            <Eye className="mr-1 h-3.5 w-3.5 text-[#08A9E8]" />
                                                            Lihat Isian
                                                        </Button>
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
                                                                        }),
                                                                    )
                                                                }
                                                            >
                                                                <RotateCcw className="mr-1 h-3.5 w-3.5 text-sky-600" />
                                                                Izinkan Revisi
                                                            </Button>
                                                        )}
                                                    </div>
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                                <ClientPagination
                                    page={respondentPagination.page}
                                    totalPages={respondentPagination.totalPages}
                                    totalItems={respondentPagination.totalItems}
                                    startItem={respondentPagination.startItem}
                                    endItem={respondentPagination.endItem}
                                    pageSize={respondentPagination.pageSize}
                                    onPageChange={respondentPagination.setPage}
                                    onPageSizeChange={respondentPagination.setPageSize}
                                    unitLabel="responden"
                                />
                            </div>
                        )}
                    </CardContent>
                </Card>

                <Dialog open={selectedRespondent !== null} onOpenChange={(open) => !open && setSelectedRespondent(null)}>
                    <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-xl">
                        <DialogHeader>
                            <DialogTitle>Isian Tracer Study — {selectedRespondent?.alumnus_name}</DialogTitle>
                            <DialogDescription>
                                {selectedRespondent?.unit_code ?? '-'} • Angkatan {selectedRespondent?.graduation_year ?? '-'} • Dikirim{' '}
                                {selectedRespondent?.submitted_at ?? 'Draf'}
                            </DialogDescription>
                        </DialogHeader>
                        <div className="space-y-3 py-2 text-sm">
                            {(selectedRespondent?.answers ?? []).map((ans, idx) => (
                                <div
                                    key={ans.question_id}
                                    className="rounded-xl border border-[#DDF4FF] bg-[#F4FAFD]/70 p-3 dark:border-slate-800 dark:bg-slate-900"
                                >
                                    <p className="text-xs font-semibold text-[#12618F] dark:text-sky-300">
                                        {idx + 1}. {ans.question_text}
                                    </p>
                                    <p className="mt-1 text-sm font-medium text-[#0F2D4A] dark:text-slate-100">
                                        {ans.answer_display}
                                    </p>
                                </div>
                            ))}
                        </div>
                    </DialogContent>
                </Dialog>
            </div>
        </AppLayout>
    );
}
