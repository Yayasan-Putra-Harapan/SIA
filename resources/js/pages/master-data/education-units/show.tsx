import { StatusBadge } from '@/components/master-data/status-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type EducationUnitSummary } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Pencil } from 'lucide-react';

export default function EducationUnitShow({ unit, canEdit }: { unit: EducationUnitSummary; canEdit: boolean }) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Master Data', href: '/master-data/unit-pendidikan' },
        { title: 'Unit Pendidikan', href: '/master-data/unit-pendidikan' },
        { title: unit.code, href: '#' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Detail Unit - ${unit.name}`} />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <div className="mb-1 flex items-center gap-2">
                            <Badge className="bg-sky-600 text-white">{unit.code}</Badge>
                            <StatusBadge active={Boolean(unit.is_active)} />
                        </div>
                        <h1 className="text-2xl font-bold text-slate-900 dark:text-slate-100">{unit.name}</h1>
                    </div>
                    <div className="flex gap-2">
                        {canEdit && (
                            <Button asChild className="bg-sky-600 text-white hover:bg-sky-700">
                                <Link href={route('master-data.education-units.edit', unit.id)}>
                                    <Pencil className="mr-2 h-4 w-4" />
                                    Edit Unit
                                </Link>
                            </Button>
                        )}
                        <Button asChild variant="outline">
                            <Link href={route('master-data.education-units.index')}>
                                <ArrowLeft className="mr-2 h-4 w-4" />
                                Kembali
                            </Link>
                        </Button>
                    </div>
                </div>

                <div className="grid grid-cols-1 gap-4 sm:grid-cols-4">
                    <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                        <CardHeader className="pb-2">
                            <CardDescription>Total Guru</CardDescription>
                            <CardTitle className="text-2xl">{unit.teachers_count ?? 0}</CardTitle>
                        </CardHeader>
                    </Card>
                    <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                        <CardHeader className="pb-2">
                            <CardDescription>Total Kelas</CardDescription>
                            <CardTitle className="text-2xl">{unit.classrooms_count ?? 0}</CardTitle>
                        </CardHeader>
                    </Card>
                    <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                        <CardHeader className="pb-2">
                            <CardDescription>Mata Pelajaran</CardDescription>
                            <CardTitle className="text-2xl">{unit.subjects_count ?? 0}</CardTitle>
                        </CardHeader>
                    </Card>
                    <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                        <CardHeader className="pb-2">
                            <CardDescription>Siswa Fondasi</CardDescription>
                            <CardTitle className="text-2xl">{unit.students_count ?? 0}</CardTitle>
                        </CardHeader>
                    </Card>
                </div>

                <Card className="max-w-2xl rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                    <CardHeader>
                        <CardTitle>Informasi Lengkap Unit</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-3 text-sm">
                        <div className="flex justify-between border-b border-border/60 pb-2">
                            <span className="text-muted-foreground">Jenjang</span>
                            <span className="font-medium uppercase">{unit.level}</span>
                        </div>
                        <div className="flex justify-between border-b border-border/60 pb-2">
                            <span className="text-muted-foreground">Analisis Risiko (AHP)</span>
                            <span className="font-medium">{unit.has_risk_analysis ? 'Didukung (SD/SMP/SMA)' : 'Tidak Berlaku'}</span>
                        </div>
                        <div className="flex justify-between border-b border-border/60 pb-2">
                            <span className="text-muted-foreground">Nomor Telepon</span>
                            <span className="font-medium">{unit.phone || '-'}</span>
                        </div>
                        <div className="flex justify-between gap-4">
                            <span className="text-muted-foreground">Alamat</span>
                            <span className="text-right font-medium">{unit.address || '-'}</span>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
