import { RoleHeroBanner } from '@/components/dashboard/role-ui';
import { type ScheduleItem, WeeklyScheduleBoard } from '@/components/schedules/weekly-schedule-board';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type EducationUnitSummary } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, CalendarDays, ClipboardList } from 'lucide-react';

interface GuruScheduleProps {
    teacher: {
        id: number;
        full_name: string;
        nip: string | null;
        education_unit: EducationUnitSummary | null;
    } | null;
    schedules: ScheduleItem[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard Guru', href: '/guru/dashboard' },
    { title: 'Jadwal Mengajar', href: '/guru/jadwal' },
];

export default function GuruSchedule({ teacher, schedules }: GuruScheduleProps) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Jadwal Mengajar Guru (Senin–Sabtu)" />

            <div className="flex flex-1 flex-col gap-5 p-4 sm:gap-6 md:p-6">
                <RoleHeroBanner
                    badges={
                        <>
                            <Badge className="flex items-center gap-1.5 border-0 bg-white/20 text-white backdrop-blur-xs">
                                <CalendarDays className="h-3.5 w-3.5" />
                                <span>Jadwal Mengajar Senin – Sabtu</span>
                            </Badge>
                            {teacher?.education_unit && (
                                <Badge variant="outline" className="border-white/30 bg-white/10 text-white">
                                    {teacher.education_unit.name}
                                </Badge>
                            )}
                        </>
                    }
                    title="Jadwal Mengajar Sesuai Kelas Ampuan"
                    description={
                        teacher
                            ? `${teacher.full_name}${teacher.nip ? ` (NIP: ${teacher.nip})` : ''} — Rincian hari, jam, mata pelajaran, dan kelas yang diampu.`
                            : 'Rincian jadwal mengajar Senin sampai Sabtu.'
                    }
                    actions={
                        <>
                            <Button
                                asChild
                                variant="secondary"
                                className="w-full rounded-xl bg-white/95 text-[#0F2D4A] hover:bg-white sm:w-auto"
                            >
                                <Link href={route('guru.dashboard')}>
                                    <ArrowLeft className="mr-2 h-4 w-4 text-[#08A9E8]" />
                                    Dashboard
                                </Link>
                            </Button>
                            <Button
                                asChild
                                className="w-full rounded-xl border border-white/25 bg-[#08A9E8] text-white shadow-sm hover:bg-[#0694cc] sm:w-auto"
                            >
                                <Link href={route('attendance.input')}>
                                    <ClipboardList className="mr-2 h-4 w-4" />
                                    Input Absensi
                                </Link>
                            </Button>
                        </>
                    }
                />

                <WeeklyScheduleBoard
                    schedules={schedules}
                    mode="guru"
                    pdfUrl={route('guru.schedule.pdf')}
                />
            </div>
        </AppLayout>
    );
}
