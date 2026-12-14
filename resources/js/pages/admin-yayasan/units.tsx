import { RoleHeroBanner } from '@/components/dashboard/role-ui';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type EducationUnitSummary } from '@/types';
import { Head } from '@inertiajs/react';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard Admin Yayasan', href: '/admin-yayasan/dashboard' },
    { title: 'Unit Pendidikan', href: '/admin-yayasan/unit-pendidikan' },
];

export default function AdminYayasanUnits({ units }: { units: EducationUnitSummary[] }) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Unit Pendidikan - Admin Yayasan" />

            <div className="flex flex-1 flex-col gap-5 p-4 sm:gap-6 md:p-6">
                <RoleHeroBanner
                    badges={
                        <Badge className="border-0 bg-white/20 text-white backdrop-blur-xs">
                            {units.length} Unit Pendidikan
                        </Badge>
                    }
                    title="Unit Pendidikan Yayasan Putra Harapan"
                    description="Seluruh jenjang dan unit pendidikan (KB, TK, SD, SMP, SMA, dan Boarding School) di bawah naungan yayasan."
                />

                <Card>
                    <CardHeader>
                        <CardTitle className="text-lg text-[#12618F] dark:text-sky-200">
                            Rekapitulasi Unit Pendidikan
                        </CardTitle>
                        <CardDescription>
                            Statistik guru, siswa, kelas, serta dukungan modul analisis risiko (AHP &amp; Risk Scoring).
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Kode</TableHead>
                                    <TableHead>Nama Unit Pendidikan</TableHead>
                                    <TableHead>Jenjang</TableHead>
                                    <TableHead>Analisis Risiko (AHP)</TableHead>
                                    <TableHead className="text-right">Guru</TableHead>
                                    <TableHead className="text-right">Siswa</TableHead>
                                    <TableHead className="text-right">Kelas</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {units.map((unit) => (
                                    <TableRow key={unit.id}>
                                        <TableCell className="font-semibold text-sky-700 dark:text-sky-300">
                                            {unit.code}
                                        </TableCell>
                                        <TableCell className="font-medium">{unit.name}</TableCell>
                                        <TableCell className="uppercase">{unit.level}</TableCell>
                                        <TableCell>
                                            <Badge variant={unit.has_risk_analysis ? 'default' : 'outline'}>
                                                {unit.has_risk_analysis ? 'Didukung (SD/SMP/SMA)' : 'Tidak Berlaku'}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="text-right">{unit.teachers_count ?? 0}</TableCell>
                                        <TableCell className="text-right">{unit.students_count ?? 0}</TableCell>
                                        <TableCell className="text-right">{unit.classrooms_count ?? 0}</TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
