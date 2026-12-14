import { RoleHeroBanner } from '@/components/dashboard/role-ui';
import { type ScheduleItem, WeeklyScheduleBoard } from '@/components/schedules/weekly-schedule-board';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type EducationUnitSummary } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, CalendarDays } from 'lucide-react';

interface SiswaScheduleProps {
    student: {
        id: number;
        full_name: string;
        nis: string | null;
        education_unit: EducationUnitSummary | null;
        classroom: {
            id: number;
            name: string;
            academic_year: string;
            homeroom_teacher?: { full_name: string } | null;
        } | null;
    } | null;
    schedules: ScheduleItem[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard Siswa', href: '/siswa/dashboard' },
    { title: 'Jadwal Pelajaran', href: '/siswa/jadwal' },
];

export default function SiswaSchedule({ student, schedules }: SiswaScheduleProps) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Jadwal Pelajaran (Senin–Sabtu)" />

            <div className="flex flex-1 flex-col gap-5 p-4 sm:gap-6 md:p-6">
                <RoleHeroBanner
                    badges={
                        <>
                            <Badge className="flex items-center gap-1.5 border-0 bg-white/20 text-white backdrop-blur-xs">
                                <CalendarDays className="h-3.5 w-3.5" />
                                <span>Jadwal Senin – Sabtu</span>
                            </Badge>
                            {student?.classroom && (
                                <Badge variant="outline" className="border-white/30 bg-white/10 text-white">
                                    {student.classroom.name}
                                </Badge>
                            )}
                        </>
                    }
                    title="Jadwal Pelajaran Mingguan"
                    description={
                        student
                            ? `${student.full_name} • ${student.education_unit?.name ?? '-'} • Wali Kelas: ${student.classroom?.homeroom_teacher?.full_name ?? '-'}`
                            : 'Jadwal pembelajaran Senin sampai Sabtu.'
                    }
                    actions={
                        <Button
                            asChild
                            variant="secondary"
                            className="w-full rounded-xl bg-white/95 text-[#0F2D4A] hover:bg-white sm:w-auto"
                        >
                            <Link href={route('siswa.dashboard')}>
                                <ArrowLeft className="mr-2 h-4 w-4 text-[#08A9E8]" />
                                Kembali ke Dashboard
                            </Link>
                        </Button>
                    }
                />

                <WeeklyScheduleBoard
                    schedules={schedules}
                    mode="siswa"
                    pdfUrl={route('siswa.schedule.pdf')}
                />
            </div>
        </AppLayout>
    );
}
