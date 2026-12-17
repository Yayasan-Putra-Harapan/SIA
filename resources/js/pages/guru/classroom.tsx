import { ClientPagination, useClientPagination } from '@/components/client-pagination';
import { RoleHeroBanner } from '@/components/dashboard/role-ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';

interface ClassroomDetailProps {
    classroom: {
        id: number;
        name: string;
        grade_level: string | null;
        academic_year: string;
        education_unit: { name: string; code: string };
        students: Array<{
            id: number;
            nis: string | null;
            nisn: string | null;
            user: { id: number; name: string; username: string; email: string };
        }>;
    };
}

export default function GuruClassroom({ classroom }: ClassroomDetailProps) {
    const studentPagination = useClientPagination(classroom.students, 15);
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Dashboard Guru', href: '/guru/dashboard' },
        { title: `Kelas ${classroom.name}`, href: `/guru/kelas/${classroom.id}` },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Kelas ${classroom.name} - Guru`} />

            <div className="flex flex-1 flex-col gap-5 p-4 sm:gap-6 md:p-6">
                <RoleHeroBanner
                    badges={
                        <>
                            <Badge className="border-0 bg-white/20 text-white backdrop-blur-xs">
                                {classroom.education_unit.name}
                            </Badge>
                            <Badge variant="outline" className="border-white/30 bg-white/10 text-white">
                                {classroom.students.length} Siswa
                            </Badge>
                        </>
                    }
                    title={`Kelas ${classroom.name} (${classroom.academic_year})`}
                    description="Daftar siswa aktif pada kelas yang ditugaskan kepada Anda."
                    actions={
                        <Button
                            asChild
                            variant="secondary"
                            className="w-full rounded-xl bg-white/95 text-[#0F2D4A] hover:bg-white sm:w-auto"
                        >
                            <Link href={route('guru.dashboard')}>
                                <ArrowLeft className="mr-2 h-4 w-4 text-[#08A9E8]" />
                                Kembali
                            </Link>
                        </Button>
                    }
                />

                <Card>
                    <CardHeader>
                        <CardTitle className="text-lg text-[#12618F] dark:text-sky-200">Daftar Siswa di Kelas</CardTitle>
                        <CardDescription>
                            Anda memiliki akses ke daftar siswa pada kelas yang ditugaskan kepada Anda.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        {classroom.students.length === 0 ? (
                            <p className="text-sm text-muted-foreground">Belum ada siswa pada kelas ini.</p>
                        ) : (
                            <>
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>NIS</TableHead>
                                        <TableHead>NISN</TableHead>
                                        <TableHead>Nama Siswa</TableHead>
                                        <TableHead>Username</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {studentPagination.pageItems.map((student) => (
                                        <TableRow key={student.id}>
                                            <TableCell>{student.nis ?? '-'}</TableCell>
                                            <TableCell>{student.nisn ?? '-'}</TableCell>
                                            <TableCell className="font-medium">{student.user.name}</TableCell>
                                            <TableCell className="font-mono text-xs">{student.user.username}</TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                            <ClientPagination
                                page={studentPagination.page}
                                totalPages={studentPagination.totalPages}
                                totalItems={studentPagination.totalItems}
                                startItem={studentPagination.startItem}
                                endItem={studentPagination.endItem}
                                pageSize={studentPagination.pageSize}
                                onPageChange={studentPagination.setPage}
                                onPageSizeChange={studentPagination.setPageSize}
                                unitLabel="siswa"
                            />
                        </>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
