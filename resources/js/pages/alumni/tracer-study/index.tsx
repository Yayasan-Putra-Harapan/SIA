import { RoleHeroBanner } from '@/components/dashboard/role-ui';
import { FlashBanner } from '@/components/master-data/flash-banner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { ArrowRight, CheckCircle2, ClipboardList, Clock } from 'lucide-react';

interface PeriodItem {
    id: number;
    title: string;
    description: string | null;
    education_unit: { code: string; name: string } | null;
    target_graduation_years: string[] | null;
    starts_at: string | null;
    ends_at: string | null;
    questions_count: number;
    response_status: 'unfilled' | 'draft' | 'submitted';
    allow_revision: boolean;
    submitted_at: string | null;
}

interface AlumniTracerStudyIndexProps {
    alumnus: {
        full_name: string | null;
        graduation_year: string | null;
        education_unit: { code: string; name: string } | null;
    };
    periods: PeriodItem[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard Alumni', href: '/alumni/dashboard' },
    { title: 'Tracer Study', href: '/alumni/tracer-study' },
];

export default function AlumniTracerStudyIndex({ alumnus, periods }: AlumniTracerStudyIndexProps) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Tracer Study Alumni" />

            <div className="flex flex-1 flex-col gap-5 p-4 sm:gap-6 md:p-6">
                <FlashBanner />

                <RoleHeroBanner
                    badges={
                        <Badge className="flex items-center gap-1.5 border-0 bg-white/20 text-white backdrop-blur-xs">
                            <ClipboardList className="h-3.5 w-3.5" />
                            <span>Penelusuran Lulusan</span>
                        </Badge>
                    }
                    title="Kuesioner Tracer Study Alumni"
                    description={`${alumnus.education_unit?.name ?? '-'} • Angkatan Lulus ${alumnus.graduation_year ?? '-'}. Partisipasi Anda membantu yayasan meningkatkan mutu pendidikan dan layanan karier.`}
                />

                {periods.length === 0 ? (
                    <Card className="rounded-xl border-sky-100 shadow-xs">
                        <CardContent className="p-10 text-center text-sm text-muted-foreground">
                            Saat ini belum ada periode tracer study aktif yang ditujukan untuk unit dan angkatan Anda.
                        </CardContent>
                    </Card>
                ) : (
                    <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                        {periods.map((period) => {
                            const isCompleted = period.response_status === 'submitted' && !period.allow_revision;

                            return (
                                <Card
                                    key={period.id}
                                    className="flex flex-col justify-between rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50"
                                >
                                    <CardHeader>
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <Badge variant="outline">
                                                {period.education_unit ? period.education_unit.name : 'Seluruh Unit Yayasan'}
                                            </Badge>
                                            {isCompleted ? (
                                                <Badge className="bg-emerald-600 text-white">
                                                    <CheckCircle2 className="mr-1 h-3.5 w-3.5" />
                                                    Sudah Dikirim Final
                                                </Badge>
                                            ) : period.allow_revision ? (
                                                <Badge className="bg-amber-500 text-white">Revisi Diizinkan</Badge>
                                            ) : period.response_status === 'draft' ? (
                                                <Badge variant="outline" className="border-sky-300 text-sky-700">
                                                    <Clock className="mr-1 h-3.5 w-3.5" />
                                                    Draf Tersimpan
                                                </Badge>
                                            ) : (
                                                <Badge variant="outline">Belum Diisi</Badge>
                                            )}
                                        </div>
                                        <CardTitle className="pt-2 text-lg">{period.title}</CardTitle>
                                        <CardDescription>
                                            {period.description || `${period.questions_count} pertanyaan tersedia`}
                                        </CardDescription>
                                    </CardHeader>
                                    <CardContent className="space-y-3">
                                        <div className="text-xs text-muted-foreground">
                                            Jumlah Pertanyaan: <strong>{period.questions_count}</strong>
                                            {period.starts_at || period.ends_at
                                                ? ` • Periode: ${period.starts_at ?? '-'} s.d. ${period.ends_at ?? '-'}`
                                                : ''}
                                        </div>
                                        <Button
                                            asChild
                                            className={
                                                isCompleted
                                                    ? 'w-full'
                                                    : 'w-full bg-sky-600 text-white hover:bg-sky-700'
                                            }
                                            variant={isCompleted ? 'outline' : 'default'}
                                        >
                                            <Link href={route('alumni.tracer-study.show', period.id)}>
                                                {isCompleted
                                                    ? 'Lihat Ringkasan Jawaban'
                                                    : period.response_status === 'draft'
                                                      ? 'Lanjutkan Pengisian'
                                                      : 'Isi Kuesioner Sekarang'}
                                                <ArrowRight className="ml-2 h-4 w-4" />
                                            </Link>
                                        </Button>
                                    </CardContent>
                                </Card>
                            );
                        })}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
