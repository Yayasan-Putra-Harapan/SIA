import { RoleHeroBanner } from '@/components/dashboard/role-ui';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type EducationUnitSummary } from '@/types';
import { Head } from '@inertiajs/react';
import { Building2, GraduationCap, School, UserCheck } from 'lucide-react';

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

                <div className="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
                    {units.map((unit) => (
                        <Card
                            key={unit.id}
                            className="flex flex-col justify-between overflow-hidden rounded-2xl border-[#DDF4FF] bg-white shadow-xs transition hover:-translate-y-0.5 hover:border-[#08A9E8]/50 dark:border-sky-900/50 dark:bg-slate-900"
                        >
                            <CardHeader className="border-b border-[#DDF4FF]/80 bg-[#F4FAFD]/70 pb-3 dark:border-sky-900/40 dark:bg-slate-950/40">
                                <div className="flex items-center justify-between gap-2">
                                    <Badge className="bg-[#12618F] font-semibold text-white hover:bg-[#12618F]">
                                        {unit.code}
                                    </Badge>
                                    <Badge
                                        variant={unit.has_risk_analysis ? 'default' : 'outline'}
                                        className={
                                            unit.has_risk_analysis
                                                ? 'bg-[#08A9E8] text-white hover:bg-[#08A9E8]'
                                                : 'border-[#DDF4FF] text-muted-foreground'
                                        }
                                    >
                                        {unit.has_risk_analysis ? 'Analisis Risiko Aktif' : `Jenjang ${unit.level.toUpperCase()}`}
                                    </Badge>
                                </div>
                                <CardTitle className="flex items-center gap-2 pt-2 text-base text-[#0F2D4A] dark:text-sky-100">
                                    <Building2 className="h-4 w-4 shrink-0 text-[#08A9E8]" />
                                    <span className="leading-snug">{unit.name}</span>
                                </CardTitle>
                                <CardDescription className="text-xs uppercase">
                                    Jenjang: {unit.level}
                                </CardDescription>
                            </CardHeader>

                            <CardContent className="grid grid-cols-3 gap-2 pt-4 text-center">
                                <div className="rounded-xl border border-[#DDF4FF] bg-[#F4FAFD]/60 px-2 py-2.5">
                                    <UserCheck className="mx-auto mb-1 h-4 w-4 text-[#08A9E8]" />
                                    <p className="text-lg font-bold text-[#12618F]">{unit.teachers_count ?? 0}</p>
                                    <p className="text-[11px] text-muted-foreground">Guru</p>
                                </div>
                                <div className="rounded-xl border border-[#DDF4FF] bg-[#F4FAFD]/60 px-2 py-2.5">
                                    <GraduationCap className="mx-auto mb-1 h-4 w-4 text-[#12618F]" />
                                    <p className="text-lg font-bold text-[#12618F]">{unit.students_count ?? 0}</p>
                                    <p className="text-[11px] text-muted-foreground">Siswa</p>
                                </div>
                                <div className="rounded-xl border border-[#DDF4FF] bg-[#F4FAFD]/60 px-2 py-2.5">
                                    <School className="mx-auto mb-1 h-4 w-4 text-[#08A9E8]" />
                                    <p className="text-lg font-bold text-[#12618F]">{unit.classrooms_count ?? 0}</p>
                                    <p className="text-[11px] text-muted-foreground">Kelas</p>
                                </div>
                            </CardContent>
                        </Card>
                    ))}
                </div>
            </div>
        </AppLayout>
    );
}
