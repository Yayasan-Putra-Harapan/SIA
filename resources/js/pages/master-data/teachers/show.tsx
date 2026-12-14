import { StatusBadge } from '@/components/master-data/status-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Pencil } from 'lucide-react';

interface TeacherShowProps {
    teacher: {
        id: number;
        full_name: string;
        nip: string | null;
        nuptk: string | null;
        gender: string | null;
        birth_place: string | null;
        birth_date: string | null;
        address: string | null;
        phone: string | null;
        email: string | null;
        is_active: boolean;
        education_unit: { id: number; code: string; name: string };
        user: { id: number; username: string; email: string } | null;
        homeroom_classrooms: Array<{ id: number; name: string; academic_year: string }>;
        assignments: Array<{
            id: number;
            classroom: { id: number; name: string; academic_year: string };
            subject: { id: number; code: string; name: string };
        }>;
    };
}

export default function TeacherShow({ teacher }: TeacherShowProps) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Master Data', href: '/master-data/guru' },
        { title: 'Data Guru', href: '/master-data/guru' },
        { title: teacher.full_name, href: '#' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Detail Guru - ${teacher.full_name}`} />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <div className="mb-1 flex items-center gap-2">
                            <Badge variant="outline">{teacher.education_unit.code}</Badge>
                            <StatusBadge active={teacher.is_active} />
                        </div>
                        <h1 className="text-2xl font-bold text-slate-900 dark:text-slate-100">{teacher.full_name}</h1>
                        <p className="text-sm text-muted-foreground">{teacher.education_unit.name}</p>
                    </div>
                    <div className="flex gap-2">
                        <Button asChild className="bg-sky-600 text-white hover:bg-sky-700">
                            <Link href={route('master-data.teachers.edit', teacher.id)}>
                                <Pencil className="mr-2 h-4 w-4" />
                                Edit Guru
                            </Link>
                        </Button>
                        <Button asChild variant="outline">
                            <Link href={route('master-data.teachers.index')}>
                                <ArrowLeft className="mr-2 h-4 w-4" />
                                Kembali
                            </Link>
                        </Button>
                    </div>
                </div>

                <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                    <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                        <CardHeader>
                            <CardTitle className="text-lg">Biodata &amp; Kontak</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-2.5 text-sm">
                            <div className="flex justify-between border-b border-border/60 pb-2">
                                <span className="text-muted-foreground">NIP</span>
                                <span className="font-medium">{teacher.nip || '-'}</span>
                            </div>
                            <div className="flex justify-between border-b border-border/60 pb-2">
                                <span className="text-muted-foreground">NUPTK</span>
                                <span className="font-medium">{teacher.nuptk || '-'}</span>
                            </div>
                            <div className="flex justify-between border-b border-border/60 pb-2">
                                <span className="text-muted-foreground">Jenis Kelamin</span>
                                <span className="font-medium">
                                    {teacher.gender === 'L' ? 'Laki-laki' : teacher.gender === 'P' ? 'Perempuan' : '-'}
                                </span>
                            </div>
                            <div className="flex justify-between border-b border-border/60 pb-2">
                                <span className="text-muted-foreground">Tempat, Tanggal Lahir</span>
                                <span className="font-medium">
                                    {teacher.birth_place || '-'}
                                    {teacher.birth_date ? `, ${teacher.birth_date}` : ''}
                                </span>
                            </div>
                            <div className="flex justify-between border-b border-border/60 pb-2">
                                <span className="text-muted-foreground">Telepon / Email</span>
                                <span className="text-right font-medium">
                                    {teacher.phone || '-'} / {teacher.email || '-'}
                                </span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Alamat</span>
                                <span className="text-right font-medium">{teacher.address || '-'}</span>
                            </div>
                        </CardContent>
                    </Card>

                    <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                        <CardHeader>
                            <CardTitle className="text-lg">Akun Login &amp; Penugasan</CardTitle>
                            <CardDescription>Keterhubungan akun dan kelas ampu guru.</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4 text-sm">
                            <div className="rounded-lg bg-sky-50/70 p-3 dark:bg-slate-900">
                                <p className="text-xs text-muted-foreground">Akun Login Terhubung</p>
                                <p className="mt-0.5 font-medium">
                                    {teacher.user ? `@${teacher.user.username} (${teacher.user.email})` : 'Belum ditautkan'}
                                </p>
                            </div>

                            <div>
                                <p className="mb-1.5 font-medium">Wali Kelas</p>
                                {teacher.homeroom_classrooms.length === 0 ? (
                                    <p className="text-xs text-muted-foreground">Bukan wali kelas.</p>
                                ) : (
                                    <div className="flex flex-wrap gap-1.5">
                                        {teacher.homeroom_classrooms.map((c) => (
                                            <Badge key={c.id} variant="secondary">
                                                {c.name} ({c.academic_year})
                                            </Badge>
                                        ))}
                                    </div>
                                )}
                            </div>

                            <div>
                                <p className="mb-1.5 font-medium">Penugasan Mengajar</p>
                                {teacher.assignments.length === 0 ? (
                                    <p className="text-xs text-muted-foreground">Belum ada penugasan mengajar.</p>
                                ) : (
                                    <ul className="space-y-1.5 text-xs">
                                        {teacher.assignments.map((a) => (
                                            <li key={a.id} className="rounded-md border border-border/60 px-2.5 py-1.5">
                                                Kelas <strong>{a.classroom.name}</strong> — {a.subject.name} (
                                                {a.classroom.academic_year})
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </div>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
