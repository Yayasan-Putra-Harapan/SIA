import { RoleHeroBanner } from '@/components/dashboard/role-ui';
import { ReportCardDocument, type ReportCardDocumentData } from '@/components/report-cards/report-card-document';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { Clock, Download, FileSpreadsheet, Printer } from 'lucide-react';
import { useState } from 'react';

interface SiswaReportCardProps {
    student: {
        id: number;
        nis: string | null;
        full_name: string;
        education_unit: { code: string; name: string } | null;
        classroom: { name: string; academic_year: string } | null;
    } | null;
    academicYears: Array<{
        id: number;
        name: string;
        semesters: Array<{ id: number; name: string }>;
    }>;
    publishedPeriods: Array<{
        id: number;
        academic_year_id: number;
        academic_year_name: string | null;
        semester_id: number;
        semester_name: string | null;
        version: number;
        published_at: string | null;
        is_test_data: boolean;
    }>;
    selection: {
        academic_year_id: string;
        semester_id: string;
    };
    document: ReportCardDocumentData | null;
    isPublished: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard Siswa', href: '/siswa/dashboard' },
    { title: 'Rapor Saya', href: '/siswa/rapor' },
];

export default function SiswaReportCard({
    student,
    academicYears,
    publishedPeriods,
    selection,
    document,
    isPublished,
}: SiswaReportCardProps) {
    const [yearId, setYearId] = useState(selection.academic_year_id);
    const [semesterId, setSemesterId] = useState(selection.semester_id);

    const semesters = academicYears.find((y) => String(y.id) === yearId)?.semesters ?? [];

    const applyFilter = (nextYear: string, nextSem: string) => {
        router.get(
            route('siswa.report-card'),
            {
                academic_year_id: nextYear || undefined,
                semester_id: nextSem || undefined,
            },
            { preserveState: false }
        );
    };

    const pdfUrl =
        student && isPublished && yearId && semesterId
            ? route('report-cards.pdf', {
                  student: student.id,
                  academic_year_id: Number(yearId),
                  semester_id: Number(semesterId),
              })
            : null;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Rapor Resmi Saya" />

            <div className="flex flex-1 flex-col gap-5 p-4 sm:gap-6 md:p-6 print:p-0">
                <RoleHeroBanner
                    className="print:hidden"
                    badges={
                        <Badge className="flex items-center gap-1.5 border-0 bg-white/20 text-white backdrop-blur-xs">
                            <FileSpreadsheet className="h-3.5 w-3.5" />
                            <span>Rapor Resmi Siswa</span>
                        </Badge>
                    }
                    title="Laporan Hasil Belajar (Rapor) Pribadi"
                    description={
                        student
                            ? `${student.full_name} (NIS: ${student.nis || '-'}) • ${student.education_unit?.name ?? '-'} • Kelas ${student.classroom?.name ?? '-'}`
                            : 'Profil siswa belum tersedia.'
                    }
                    actions={
                        isPublished &&
                        document && (
                            <>
                                <Button
                                    type="button"
                                    variant="secondary"
                                    className="w-full rounded-xl bg-white/95 text-[#0F2D4A] hover:bg-white sm:w-auto"
                                    onClick={() => window.print()}
                                >
                                    <Printer className="mr-2 h-4 w-4 text-[#08A9E8]" />
                                    Cetak Rapor
                                </Button>
                                {pdfUrl && (
                                    <Button
                                        asChild
                                        className="w-full rounded-xl border border-white/25 bg-[#08A9E8] text-white shadow-sm hover:bg-[#0694cc] sm:w-auto"
                                    >
                                        <a href={pdfUrl}>
                                            <Download className="mr-2 h-4 w-4" />
                                            Unduh PDF
                                        </a>
                                    </Button>
                                )}
                            </>
                        )
                    }
                />

                <Card className="print:hidden">
                    <CardHeader className="pb-3">
                        <CardTitle className="text-base text-[#12618F] dark:text-sky-200">
                            Pilih Periode Rapor
                        </CardTitle>
                        <CardDescription>
                            Anda dapat melihat, mencetak, dan mengunduh PDF rapor yang telah diterbitkan secara resmi
                            oleh sekolah.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label>Tahun Akademik</Label>
                                <Select
                                    value={yearId}
                                    onValueChange={(v) => {
                                        setYearId(v);
                                        const firstSem = academicYears.find((y) => String(y.id) === v)?.semesters[0]?.id;
                                        const nextSem = firstSem ? String(firstSem) : '';
                                        setSemesterId(nextSem);
                                        applyFilter(v, nextSem);
                                    }}
                                >
                                    <SelectTrigger>
                                        <SelectValue placeholder="Pilih Tahun Akademik" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {academicYears.map((y) => (
                                            <SelectItem key={y.id} value={String(y.id)}>
                                                {y.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                            <div className="space-y-1.5">
                                <Label>Semester</Label>
                                <Select
                                    value={semesterId}
                                    onValueChange={(v) => {
                                        setSemesterId(v);
                                        applyFilter(yearId, v);
                                    }}
                                >
                                    <SelectTrigger>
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
                            </div>
                        </div>

                        {publishedPeriods.length > 0 && (
                            <div className="flex flex-wrap items-center gap-2 border-t pt-3 text-xs">
                                <span className="font-medium text-muted-foreground">Rapor Terbit Tersedia:</span>
                                {publishedPeriods.map((pp) => (
                                    <Button
                                        key={pp.id}
                                        type="button"
                                        size="sm"
                                        variant={
                                            String(pp.academic_year_id) === yearId &&
                                            String(pp.semester_id) === semesterId
                                                ? 'default'
                                                : 'outline'
                                        }
                                        className="h-7 rounded-lg text-xs"
                                        onClick={() => applyFilter(String(pp.academic_year_id), String(pp.semester_id))}
                                    >
                                        {pp.academic_year_name} • {pp.semester_name} (v{pp.version})
                                    </Button>
                                ))}
                            </div>
                        )}
                    </CardContent>
                </Card>

                {!isPublished || !document ? (
                    <Card className="print:hidden">
                        <CardContent className="flex flex-col items-center gap-3 p-10 text-center">
                            <span className="flex h-12 w-12 items-center justify-center rounded-2xl bg-[#DDF4FF] text-[#12618F]">
                                <Clock className="h-6 w-6" />
                            </span>
                            <div className="space-y-2">
                                <h3 className="text-base font-semibold text-[#0F2D4A]">
                                    Rapor Semester Ini Belum Diterbitkan
                                </h3>
                                <p className="max-w-md text-sm text-muted-foreground">
                                    Rapor hanya dapat dilihat, dicetak, atau diunduh setelah diperiksa kelengkapannya
                                    dan diterbitkan oleh pihak sekolah.
                                </p>
                                <div className="pt-2">
                                    <Button asChild size="sm" variant="outline" className="border-[#DDF4FF] text-[#12618F]">
                                        <Link href={route('siswa.grades')}>Lihat Nilai Akademik Sementara</Link>
                                    </Button>
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                ) : (
                    <div className="rounded-2xl border border-[#DDF4FF] bg-slate-100/80 p-3 sm:p-6 dark:bg-slate-900/60 print:border-0 print:bg-white print:p-0">
                        <ReportCardDocument document={document} />
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
