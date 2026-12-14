import { StatusBadge } from '@/components/master-data/status-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Pencil } from 'lucide-react';

interface ClassroomShowProps {
    classroom: {
        id: number;
        name: string;
        grade_level: string | null;
        academic_year: string;
        is_active: boolean;
        students_count: number;
        education_unit: { id: number; code: string; name: string };
        academic_year_relation: { id: number; name: string } | null;
        homeroom_teacher: { id: number; full_name: string; nip: string | null; phone: string | null } | null;
        teacher_assignments: Array<{
            id: number;
            is_homeroom: boolean;
            teacher: { id: number; full_name: string; nip: string | null };
            subject: { id: number; code: string; name: string };
        }>;
    };
}

export default function ClassroomShow({ classroom }: ClassroomShowProps) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Master Data', href: '/master-data/kelas' },
        { title: 'Data Kelas', href: '/master-data/kelas' },
        { title: classroom.name, href: '#' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Detail Kelas - ${classroom.name}`} />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <div className="mb-1 flex items-center gap-2">
                            <Badge variant="outline">{classroom.education_unit.code}</Badge>
                            <StatusBadge active={classroom.is_active} />
                        </div>
                        <h1 className="text-2xl font-bold text-slate-900 dark:text-slate-100">
                            Kelas {classroom.name}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {classroom.education_unit.name} • Tahun Ajaran{' '}
                            {classroom.academic_year_relation?.name ?? classroom.academic_year}
                        </p>
                    </div>
                    <div className="flex gap-2">
                        <Button asChild className="bg-sky-600 text-white hover:bg-sky-700">
                            <Link href={route('master-data.classrooms.edit', classroom.id)}>
                                <Pencil className="mr-2 h-4 w-4" />
                                Edit Kelas
                            </Link>
                        </Button>
                        <Button asChild variant="outline">
                            <Link href={route('master-data.classrooms.index')}>
                                <ArrowLeft className="mr-2 h-4 w-4" />
                                Kembali
                            </Link>
                        </Button>
                    </div>
                </div>

                <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                    <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                        <CardHeader>
                            <CardTitle className="text-lg">Informasi Kelas</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3 text-sm">
                            <div className="flex justify-between border-b border-border/60 pb-2">
                                <span className="text-muted-foreground">Tingkat</span>
                                <span className="font-medium">{classroom.grade_level || '-'}</span>
                            </div>
                            <div className="flex justify-between border-b border-border/60 pb-2">
                                <span className="text-muted-foreground">Wali Kelas</span>
                                <span className="font-medium">
                                    {classroom.homeroom_teacher?.full_name ?? 'Belum ditetapkan'}
                                </span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Siswa Terhubung (Fondasi)</span>
                                <span className="font-medium">{classroom.students_count} siswa</span>
                            </div>
                        </CardContent>
                    </Card>

                    <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                        <CardHeader>
                            <CardTitle className="text-lg">Penugasan Guru &amp; Mata Pelajaran</CardTitle>
                            <CardDescription>Daftar guru yang terjadwal mengajar di kelas ini.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            {classroom.teacher_assignments.length === 0 ? (
                                <p className="text-sm text-muted-foreground">Belum ada penugasan guru pada kelas ini.</p>
                            ) : (
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Mata Pelajaran</TableHead>
                                            <TableHead>Guru Pengampu</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {classroom.teacher_assignments.map((item) => (
                                            <TableRow key={item.id}>
                                                <TableCell className="font-medium">
                                                    {item.subject.name} ({item.subject.code})
                                                </TableCell>
                                                <TableCell>{item.teacher.full_name}</TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
