import { RealtimeClock, useRealtimeClock } from '@/components/realtime-clock';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Link } from '@inertiajs/react';
import {
    BookOpen,
    CalendarDays,
    Clock,
    Download,
    MapPin,
    Printer,
    Radio,
    School,
    UserCheck,
} from 'lucide-react';
import { useState } from 'react';

export interface ScheduleItem {
    id: number;
    education_unit_id: number;
    unit_code: string;
    unit_name: string;
    academic_year_id: number;
    academic_year_name: string;
    semester_id: number | null;
    semester_name: string;
    classroom_id: number;
    classroom_name: string;
    subject_id: number;
    subject_code: string;
    subject_name: string;
    teacher_id: number | null;
    teacher_name: string;
    day_of_week: number;
    day_label: string;
    start_time: string;
    end_time: string;
    room: string | null;
    notes: string | null;
}

const DAYS: Array<{ day: number; label: string; short: string }> = [
    { day: 1, label: 'Senin', short: 'SEN' },
    { day: 2, label: 'Selasa', short: 'SEL' },
    { day: 3, label: 'Rabu', short: 'RAB' },
    { day: 4, label: 'Kamis', short: 'KAM' },
    { day: 5, label: 'Jumat', short: 'JUM' },
    { day: 6, label: 'Sabtu', short: 'SAB' },
];

const SUBJECT_ACCENTS = [
    'border-l-[#08A9E8] bg-sky-50/70',
    'border-l-indigo-500 bg-indigo-50/60',
    'border-l-teal-500 bg-teal-50/60',
    'border-l-amber-500 bg-amber-50/60',
    'border-l-violet-500 bg-violet-50/60',
    'border-l-cyan-600 bg-cyan-50/60',
];

function toMinutes(hhmm: string): number {
    const [h, m] = hhmm.split(':').map((n) => Number(n));
    return (Number.isFinite(h) ? h : 0) * 60 + (Number.isFinite(m) ? m : 0);
}

export function WeeklyScheduleBoard({
    schedules,
    mode,
    compact = false,
    pdfUrl = null,
}: {
    schedules: ScheduleItem[];
    mode: 'siswa' | 'guru';
    compact?: boolean;
    pdfUrl?: string | null;
}) {
    const { dayOfWeek, currentMinutes } = useRealtimeClock();
    const defaultTab = compact && dayOfWeek >= 1 && dayOfWeek <= 6 ? String(dayOfWeek) : 'matrix';
    const [selectedDay, setSelectedDay] = useState<string>(defaultTab);

    const todaySessions = schedules.filter((s) => s.day_of_week === dayOfWeek);
    const liveSession = todaySessions.find((s) => {
        const start = toMinutes(s.start_time);
        const end = toMinutes(s.end_time);
        return currentMinutes >= start && currentMinutes < end;
    });
    const nextSession = !liveSession
        ? todaySessions.find((s) => toMinutes(s.start_time) > currentMinutes)
        : undefined;

    const visibleDays =
        selectedDay === 'matrix' ? DAYS : DAYS.filter((d) => String(d.day) === selectedDay);

    return (
        <div className="space-y-4">
            {/* Bar Waktu Nyata + Aktivitas Berlangsung + Aksi Unduh/Cetak */}
            <Card className="rounded-2xl border-[#DDF4FF] bg-white shadow-xs dark:border-sky-900/60 dark:bg-slate-900 print:hidden">
                <CardContent className="space-y-3 p-4">
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div className="space-y-1.5">
                            <RealtimeClock variant="banner" />
                            {dayOfWeek === 0 ? (
                                <p className="text-xs text-muted-foreground">
                                    Hari Minggu — tidak ada jadwal pembelajaran reguler (Senin–Sabtu).
                                </p>
                            ) : liveSession ? (
                                <div className="flex flex-wrap items-center gap-2 text-xs">
                                    <Badge className="bg-emerald-600 text-white hover:bg-emerald-600">
                                        <Radio className="mr-1 h-3 w-3 animate-pulse" />
                                        Sedang Berlangsung
                                    </Badge>
                                    <span className="font-semibold text-[#0F2D4A] dark:text-slate-100">
                                        {liveSession.start_time}–{liveSession.end_time} • {liveSession.subject_name}
                                    </span>
                                    <span className="text-muted-foreground">
                                        {mode === 'guru'
                                            ? `di ${liveSession.classroom_name}`
                                            : `bersama ${liveSession.teacher_name}`}
                                    </span>
                                </div>
                            ) : nextSession ? (
                                <div className="flex flex-wrap items-center gap-2 text-xs">
                                    <Badge className="bg-[#08A9E8] text-white hover:bg-[#08A9E8]">Berikutnya</Badge>
                                    <span className="font-semibold text-[#0F2D4A] dark:text-slate-100">
                                        {nextSession.start_time}–{nextSession.end_time} • {nextSession.subject_name}
                                    </span>
                                    <span className="text-muted-foreground">
                                        {mode === 'guru'
                                            ? `di ${nextSession.classroom_name}`
                                            : `bersama ${nextSession.teacher_name}`}
                                    </span>
                                </div>
                            ) : (
                                <p className="text-xs text-muted-foreground">
                                    {todaySessions.length > 0
                                        ? 'Seluruh jadwal hari ini telah selesai.'
                                        : 'Tidak ada jadwal pembelajaran pada hari ini.'}
                                </p>
                            )}
                        </div>

                        {pdfUrl && (
                            <div className="flex flex-wrap items-center gap-2">
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={() => window.print()}
                                    className="h-8 border-[#DDF4FF] text-xs text-[#12618F]"
                                >
                                    <Printer className="mr-1.5 h-3.5 w-3.5 text-[#08A9E8]" />
                                    Cetak
                                </Button>
                                <Button
                                    asChild
                                    size="sm"
                                    className="h-8 bg-[#08A9E8] text-xs text-white hover:bg-[#12618F]"
                                >
                                    <a href={pdfUrl}>
                                        <Download className="mr-1.5 h-3.5 w-3.5" />
                                        Unduh PDF Jadwal
                                    </a>
                                </Button>
                            </div>
                        )}
                    </div>

                    <div className="flex flex-wrap items-center gap-1.5 border-t border-[#DDF4FF]/80 pt-3">
                        <Button
                            type="button"
                            size="sm"
                            variant={selectedDay === 'matrix' ? 'default' : 'outline'}
                            className={`h-8 rounded-lg text-xs ${
                                selectedDay === 'matrix'
                                    ? 'bg-[#12618F] text-white hover:bg-[#0F2D4A]'
                                    : 'border-[#DDF4FF]'
                            }`}
                            onClick={() => setSelectedDay('matrix')}
                        >
                            <CalendarDays className="mr-1.5 h-3.5 w-3.5" />
                            Tabel Senin–Sabtu
                        </Button>
                        {DAYS.map((d) => {
                            const isToday = d.day === dayOfWeek;
                            const isActive = selectedDay === String(d.day);
                            return (
                                <Button
                                    key={d.day}
                                    type="button"
                                    size="sm"
                                    variant={isActive ? 'default' : 'outline'}
                                    className={`h-8 rounded-lg text-xs ${
                                        isActive
                                            ? 'bg-[#08A9E8] text-white hover:bg-[#12618F]'
                                            : isToday
                                              ? 'border-[#08A9E8] bg-[#F4FAFD] font-semibold text-[#12618F]'
                                              : 'border-[#DDF4FF]'
                                    }`}
                                    onClick={() => setSelectedDay(String(d.day))}
                                >
                                    {d.label}
                                    {isToday && (
                                        <span className="ml-1.5 inline-block h-1.5 w-1.5 rounded-full bg-emerald-500" />
                                    )}
                                </Button>
                            );
                        })}
                    </div>
                </CardContent>
            </Card>

            {/* Timetable Matrix (Senin-Sabtu) atau Tampilan Hari */}
            {schedules.length === 0 ? (
                <Card className="rounded-2xl border-[#DDF4FF] bg-white shadow-xs">
                    <CardContent className="p-8 text-center text-sm text-muted-foreground">
                        {mode === 'guru'
                            ? 'Belum ada jadwal mengajar Senin–Sabtu yang tercatat untuk akun Anda.'
                            : 'Belum ada jadwal pelajaran Senin–Sabtu untuk kelas Anda.'}
                    </CardContent>
                </Card>
            ) : selectedDay === 'matrix' ? (
                <div className="grid grid-cols-1 gap-3.5 md:grid-cols-2 lg:grid-cols-3 print:grid-cols-3 print:gap-2">
                    {DAYS.map((d) => {
                        const dayItems = schedules.filter((s) => s.day_of_week === d.day);
                        const isToday = d.day === dayOfWeek;

                        return (
                            <div
                                key={d.day}
                                className={`flex flex-col overflow-hidden rounded-2xl border bg-white shadow-xs dark:bg-slate-900 print:rounded-lg print:shadow-none ${
                                    isToday
                                        ? 'border-[#08A9E8] ring-2 ring-[#08A9E8]/20'
                                        : 'border-[#DDF4FF] dark:border-sky-900/60'
                                }`}
                            >
                                <div
                                    className={`flex items-center justify-between px-3.5 py-2.5 text-white ${
                                        isToday
                                            ? 'bg-gradient-to-r from-[#08A9E8] to-[#12618F]'
                                            : 'bg-[#12618F]'
                                    }`}
                                >
                                    <span className="text-sm font-bold tracking-wide">{d.label}</span>
                                    <Badge className="border-0 bg-white/20 px-1.5 py-0 text-[10px] text-white">
                                        {isToday ? 'Hari Ini' : `${dayItems.length} sesi`}
                                    </Badge>
                                </div>

                                <div className="flex flex-1 flex-col gap-2 p-2.5">
                                    {dayItems.length === 0 ? (
                                        <p className="py-8 text-center text-xs text-muted-foreground">Kosong</p>
                                    ) : (
                                        dayItems.map((item) => {
                                            const isNow = isToday && liveSession?.id === item.id;
                                            const isNext = isToday && nextSession?.id === item.id;
                                            const accent =
                                                SUBJECT_ACCENTS[item.subject_id % SUBJECT_ACCENTS.length];

                                            return (
                                                <div
                                                    key={item.id}
                                                    className={`rounded-xl border border-slate-200/80 border-l-4 p-2.5 text-xs transition ${
                                                        isNow
                                                            ? 'border-l-emerald-500 bg-emerald-50/85 ring-1 ring-emerald-300'
                                                            : isNext
                                                              ? 'border-l-[#08A9E8] bg-[#DDF4FF]/65'
                                                              : `${accent}`
                                                    }`}
                                                >
                                                    <div className="flex items-center justify-between gap-1">
                                                        <span className="inline-flex items-center gap-1 font-mono text-[11px] font-bold text-[#12618F]">
                                                            <Clock className="h-3 w-3 text-[#08A9E8]" />
                                                            {item.start_time}–{item.end_time}
                                                        </span>
                                                        {isNow && (
                                                            <span className="rounded bg-emerald-600 px-1.5 py-0.5 text-[9px] font-bold text-white uppercase">
                                                                Live
                                                            </span>
                                                        )}
                                                    </div>

                                                    <p className="mt-1.5 leading-snug font-bold text-[#0F2D4A] dark:text-slate-100">
                                                        {item.subject_name}
                                                    </p>

                                                    <div className="mt-1.5 space-y-0.5 text-[11px] text-slate-600 dark:text-slate-300">
                                                        {mode === 'siswa' ? (
                                                            <p className="flex items-center gap-1 truncate">
                                                                <UserCheck className="h-3 w-3 shrink-0 text-[#12618F]" />
                                                                <span className="truncate">{item.teacher_name}</span>
                                                            </p>
                                                        ) : (
                                                            <p className="flex items-center gap-1 font-medium text-[#12618F]">
                                                                <School className="h-3 w-3 shrink-0 text-[#08A9E8]" />
                                                                <span className="truncate">{item.classroom_name}</span>
                                                            </p>
                                                        )}
                                                        {item.room && (
                                                            <p className="flex items-center gap-1 truncate text-slate-500">
                                                                <MapPin className="h-3 w-3 shrink-0" />
                                                                <span className="truncate">{item.room}</span>
                                                            </p>
                                                        )}
                                                    </div>
                                                </div>
                                            );
                                        })
                                    )}
                                </div>
                            </div>
                        );
                    })}
                </div>
            ) : (
                <div className="space-y-3">
                    {visibleDays.map((d) => {
                        const dayItems = schedules.filter((s) => s.day_of_week === d.day);
                        const isToday = d.day === dayOfWeek;

                        return (
                            <Card
                                key={d.day}
                                className="overflow-hidden rounded-2xl border-[#DDF4FF] bg-white shadow-xs dark:border-sky-900/60 dark:bg-slate-900"
                            >
                                <div
                                    className={`flex items-center justify-between px-4 py-3 text-white ${
                                        isToday ? 'bg-gradient-to-r from-[#08A9E8] to-[#12618F]' : 'bg-[#12618F]'
                                    }`}
                                >
                                    <div className="flex items-center gap-2">
                                        <CalendarDays className="h-4 w-4" />
                                        <span className="font-bold">Jadwal Hari {d.label}</span>
                                    </div>
                                    <Badge className="border-0 bg-white/20 text-white">
                                        {isToday ? 'Hari Ini' : `${dayItems.length} sesi`}
                                    </Badge>
                                </div>
                                <CardContent className="p-0">
                                    {dayItems.length === 0 ? (
                                        <p className="p-8 text-center text-xs text-muted-foreground">
                                            Tidak ada jadwal pembelajaran pada hari {d.label}.
                                        </p>
                                    ) : (
                                        <div className="divide-y divide-slate-100 dark:divide-slate-800">
                                            {dayItems.map((item) => {
                                                const isNow = isToday && liveSession?.id === item.id;
                                                const isNext = isToday && nextSession?.id === item.id;

                                                return (
                                                    <div
                                                        key={item.id}
                                                        className={`flex flex-col gap-2 px-4 py-3 text-xs sm:flex-row sm:items-center sm:justify-between ${
                                                            isNow
                                                                ? 'border-l-4 border-l-emerald-500 bg-emerald-50/70'
                                                                : isNext
                                                                  ? 'border-l-4 border-l-[#08A9E8] bg-[#F4FAFD]'
                                                                  : ''
                                                        }`}
                                                    >
                                                        <div className="flex flex-wrap items-center gap-3">
                                                            <span className="inline-flex min-w-[105px] items-center gap-1.5 rounded-lg bg-[#DDF4FF]/70 px-2.5 py-1.5 font-mono font-bold text-[#12618F]">
                                                                <Clock className="h-3.5 w-3.5 text-[#08A9E8]" />
                                                                {item.start_time}–{item.end_time}
                                                            </span>
                                                            <div>
                                                                <div className="flex items-center gap-2">
                                                                    <p className="flex items-center gap-1.5 text-sm font-bold text-[#0F2D4A]">
                                                                        <BookOpen className="h-3.5 w-3.5 text-[#08A9E8]" />
                                                                        <span>{item.subject_name}</span>
                                                                    </p>
                                                                    {isNow && (
                                                                        <Badge className="bg-emerald-600 text-[10px] text-white">
                                                                            Berlangsung
                                                                        </Badge>
                                                                    )}
                                                                    {isNext && (
                                                                        <Badge variant="outline" className="border-[#08A9E8] text-[10px] text-[#12618F]">
                                                                            Berikutnya
                                                                        </Badge>
                                                                    )}
                                                                </div>
                                                                <div className="mt-0.5 flex flex-wrap items-center gap-x-3 text-[11px] text-muted-foreground">
                                                                    {mode === 'siswa' ? (
                                                                        <span>Guru: {item.teacher_name}</span>
                                                                    ) : (
                                                                        <span className="font-medium text-[#12618F]">
                                                                            {item.classroom_name} ({item.unit_code})
                                                                        </span>
                                                                    )}
                                                                    {item.room && <span>• {item.room}</span>}
                                                                </div>
                                                            </div>
                                                        </div>

                                                        {mode === 'guru' && (
                                                            <Button
                                                                asChild
                                                                size="sm"
                                                                variant="outline"
                                                                className="h-7 self-end border-[#DDF4FF] bg-white text-[11px] sm:self-center"
                                                            >
                                                                <Link href={route('guru.classroom.show', item.classroom_id)}>
                                                                    Detail Kelas
                                                                </Link>
                                                            </Button>
                                                        )}
                                                    </div>
                                                );
                                            })}
                                        </div>
                                    )}
                                </CardContent>
                            </Card>
                        );
                    })}
                </div>
            )}
        </div>
    );
}
