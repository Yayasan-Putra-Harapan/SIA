import { FlashBanner } from '@/components/master-data/flash-banner';
import { PaginationBar } from '@/components/master-data/pagination-bar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type PaginatedData } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { BarChart3, ClipboardList, Plus, Power } from 'lucide-react';

interface PeriodRow {
    id: number;
    title: string;
    description: string | null;
    target_graduation_years: string[] | null;
    starts_at: string | null;
    ends_at: string | null;
    is_active: boolean;
    questions_count: number;
    submitted_responses_count: number;
    education_unit: { code: string; name: string } | null;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Data Alumni Yayasan', href: '/kelola-alumni' },
    { title: 'Tracer Study', href: '/kelola-alumni/tracer-study' },
];

export default function TracerStudyAdminIndex({
    periods,
    canManage,
}: {
    periods: PaginatedData<PeriodRow>;
    canManage: boolean;
}) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Manajemen Tracer Study" />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <FlashBanner />

                <div className="flex flex-col justify-between gap-4 rounded-2xl border border-sky-100 bg-gradient-to-r from-sky-50 via-white to-sky-50/70 p-6 shadow-xs md:flex-row md:items-center dark:border-sky-900/50 dark:from-slate-900 dark:via-slate-900 dark:to-sky-950/30">
                    <div className="space-y-1">
                        <div className="flex items-center gap-2 text-sky-700 dark:text-sky-300">
                            <ClipboardList className="h-5 w-5" />
                            <span className="text-xs font-semibold uppercase tracking-wider">Tracer Study Alumni</span>
                        </div>
                        <h1 className="text-2xl font-bold text-slate-900 dark:text-slate-100">
                            Periode &amp; Rekap Tracer Study
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Kelola kuesioner penelusuran lulusan, tentukan angkatan sasaran, dan pantau hasil respons.
                        </p>
                    </div>
                    {canManage && (
                        <Button asChild className="bg-sky-600 text-white hover:bg-sky-700">
                            <Link href={route('alumni-admin.tracer.create')}>
                                <Plus className="mr-2 h-4 w-4" />
                                Buat Periode Baru
                            </Link>
                        </Button>
                    )}
                </div>

                <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                    <CardHeader className="pb-3">
                        <CardTitle className="text-base">Daftar Periode Tracer Study ({periods.total})</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {periods.data.length === 0 ? (
                            <p className="py-8 text-center text-sm text-muted-foreground">
                                Belum ada periode tracer study yang dibuat.
                            </p>
                        ) : (
                            <div className="overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow className="bg-sky-50/60 dark:bg-slate-900/60">
                                            <TableHead>Judul Periode</TableHead>
                                            <TableHead>Cakupan Unit &amp; Angkatan</TableHead>
                                            <TableHead className="text-right">Pertanyaan</TableHead>
                                            <TableHead className="text-right">Responden Final</TableHead>
                                            <TableHead>Status</TableHead>
                                            <TableHead className="text-right">Aksi</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {periods.data.map((row) => (
                                            <TableRow key={row.id}>
                                                <TableCell>
                                                    <div className="font-medium">{row.title}</div>
                                                    <div className="text-xs text-muted-foreground">
                                                        {row.starts_at || row.ends_at
                                                            ? `${row.starts_at ?? '-'} s.d. ${row.ends_at ?? '-'}`
                                                            : 'Tanpa batas tanggal'}
                                                    </div>
                                                </TableCell>
                                                <TableCell className="text-xs">
                                                    <div>{row.education_unit?.name ?? 'Semua Unit Yayasan'}</div>
                                                    <div className="text-muted-foreground">
                                                        Lulusan:{' '}
                                                        {row.target_graduation_years && row.target_graduation_years.length > 0
                                                            ? row.target_graduation_years.join(', ')
                                                            : 'Semua Angkatan'}
                                                    </div>
                                                </TableCell>
                                                <TableCell className="text-right">{row.questions_count}</TableCell>
                                                <TableCell className="text-right font-semibold">
                                                    {row.submitted_responses_count}
                                                </TableCell>
                                                <TableCell>
                                                    <Badge variant={row.is_active ? 'default' : 'outline'}>
                                                        {row.is_active ? 'Aktif' : 'Nonaktif'}
                                                    </Badge>
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    <div className="flex justify-end gap-1">
                                                        <Button asChild size="sm" variant="ghost">
                                                            <Link href={route('alumni-admin.tracer.show', row.id)}>
                                                                <BarChart3 className="mr-1 h-4 w-4 text-sky-600" />
                                                                Rekap
                                                            </Link>
                                                        </Button>
                                                        {canManage && (
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="ghost"
                                                                onClick={() =>
                                                                    router.patch(route('alumni-admin.tracer.toggle', row.id))
                                                                }
                                                            >
                                                                <Power className="mr-1 h-4 w-4 text-amber-600" />
                                                                {row.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                                                            </Button>
                                                        )}
                                                    </div>
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                        )}
                        <div className="mt-4">
                            <PaginationBar links={periods.links} />
                        </div>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
