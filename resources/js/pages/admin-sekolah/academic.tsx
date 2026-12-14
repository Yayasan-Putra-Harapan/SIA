import { RoleHeroBanner } from '@/components/dashboard/role-ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type EducationUnitSummary } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { ArrowRight, BookOpen, CalendarRange, School, UserCheck } from 'lucide-react';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard Admin Sekolah', href: '/admin-sekolah/dashboard' },
    { title: 'Data Akademik Unit', href: '/admin-sekolah/akademik' },
];

export default function AdminSekolahAcademic({ unit }: { unit: EducationUnitSummary }) {
    const modules = [
        {
            title: 'Tahun Ajaran & Semester',
            description: 'Kelola tahun ajaran unit dan semester aktif.',
            href: route('master-data.academic-years.index'),
            icon: CalendarRange,
            stat: 'Pengaturan Periode',
        },
        {
            title: 'Data Kelas',
            description: 'Kelola rombongan belajar dan wali kelas pada unit ini.',
            href: route('master-data.classrooms.index'),
            icon: School,
            stat: `${unit.classrooms_count ?? 0} kelas`,
        },
        {
            title: 'Data Guru',
            description: 'Kelola profil guru unit dan tautan akun login.',
            href: route('master-data.teachers.index'),
            icon: UserCheck,
            stat: `${unit.teachers_count ?? 0} guru`,
        },
        {
            title: 'Mata Pelajaran & KKM',
            description: 'Kelola mata pelajaran dan KKM per tahun ajaran.',
            href: route('master-data.subjects.index'),
            icon: BookOpen,
            stat: `${unit.subjects_count ?? 0} mata pelajaran`,
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Data Akademik Unit - ${unit.code}`} />

            <div className="flex flex-1 flex-col gap-5 p-4 sm:gap-6 md:p-6">
                <RoleHeroBanner
                    badges={
                        <Badge className="border-0 bg-white/20 text-white backdrop-blur-xs">{unit.code}</Badge>
                    }
                    title={`Master Data Akademik — ${unit.name}`}
                    description="Pilih modul master data yang ingin dikelola untuk unit pendidikan Anda."
                />

                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    {modules.map((item) => {
                        const Icon = item.icon;
                        return (
                            <Card
                                key={item.title}
                                className="transition-all duration-200 hover:-translate-y-0.5 hover:border-[#08A9E8]/40 hover:shadow-[0_10px_24px_rgba(8,169,232,0.09)]"
                            >
                                <CardHeader className="flex flex-row items-start justify-between gap-3">
                                    <div className="space-y-1.5">
                                        <CardTitle className="flex items-center gap-2.5 text-lg text-[#12618F] dark:text-sky-200">
                                            <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-[#DDF4FF] text-[#08A9E8] dark:bg-sky-950 dark:text-sky-300">
                                                <Icon className="h-5 w-5" />
                                            </span>
                                            <span>{item.title}</span>
                                        </CardTitle>
                                        <CardDescription>{item.description}</CardDescription>
                                    </div>
                                    <Badge variant="outline" className="shrink-0 border-[#DDF4FF] text-[#12618F]">
                                        {item.stat}
                                    </Badge>
                                </CardHeader>
                                <CardContent>
                                    <Button
                                        asChild
                                        variant="outline"
                                        className="w-full rounded-xl border-[#DDF4FF] hover:bg-[#F4FAFD] sm:w-auto dark:border-sky-800"
                                    >
                                        <Link href={item.href}>
                                            Buka Modul
                                            <ArrowRight className="ml-2 h-4 w-4" />
                                        </Link>
                                    </Button>
                                </CardContent>
                            </Card>
                        );
                    })}
                </div>
            </div>
        </AppLayout>
    );
}
