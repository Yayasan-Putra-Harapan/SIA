import { RoleHeroBanner } from '@/components/dashboard/role-ui';
import InputError from '@/components/input-error';
import { ConfirmDialog } from '@/components/master-data/confirm-dialog';
import { FlashBanner } from '@/components/master-data/flash-banner';
import { RealtimeClock } from '@/components/realtime-clock';
import { type ScheduleItem } from '@/components/schedules/weekly-schedule-board';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type EducationUnitSummary } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import {
    CalendarDays,
    Clock,
    Download,
    LayoutGrid,
    List,
    MapPin,
    Pencil,
    Plus,
    Printer,
    School,
    Trash2,
    UserCheck,
} from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface SchedulesIndexProps {
    schedules: ScheduleItem[];
    units: EducationUnitSummary[];
    academicYears: Array<{ id: number; name: string; semesters: Array<{ id: number; name: string }> }>;
    classrooms: Array<{ id: number; education_unit_id: number; academic_year_id: number; name: string; academic_year: string }>;
    subjects: Array<{ id: number; education_unit_id: number; code: string; name: string }>;
    teachers: Array<{ id: number; education_unit_id: number; full_name: string }>;
    days: Array<{ value: number; label: string }>;
    filters: {
        education_unit_id: string;
        academic_year_id: string;
        classroom_id: string;
        day_of_week: string;
        teacher_id: string;
    };
    isFoundationAdmin: boolean;
    canManage: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Jadwal Pelajaran', href: '/jadwal' }];

export default function SchedulesIndex({
    schedules,
    units,
    academicYears,
    classrooms,
    subjects,
    teachers,
    days,
    filters,
    isFoundationAdmin,
    canManage,
}: SchedulesIndexProps) {
    const [unitFilter, setUnitFilter] = useState(filters.education_unit_id || 'all');
    const [yearFilter, setYearFilter] = useState(filters.academic_year_id || '');
    const [classroomFilter, setClassroomFilter] = useState(filters.classroom_id || 'all');
    const [dayFilter, setDayFilter] = useState(filters.day_of_week || 'all');
    const [teacherFilter, setTeacherFilter] = useState(filters.teacher_id || 'all');

    const [showForm, setShowForm] = useState(false);
    const [editingId, setEditingId] = useState<number | null>(null);
    const [deleteTarget, setDeleteTarget] = useState<ScheduleItem | null>(null);
    const [viewMode, setViewMode] = useState<'boxes' | 'table'>('boxes');

    const defaultUnitId = units[0]?.id ? String(units[0].id) : '';
    const defaultYearId = yearFilter || (academicYears[0]?.id ? String(academicYears[0].id) : '');

    const form = useForm({
        education_unit_id: defaultUnitId,
        academic_year_id: defaultYearId,
        semester_id: '',
        classroom_id: '',
        subject_id: '',
        teacher_id: '',
        day_of_week: '1',
        start_time: '07:15',
        end_time: '08:30',
        room: '',
        is_active: true,
    });

    const applyFilter = (overrides: Record<string, string | undefined> = {}) => {
        const next = {
            education_unit_id: unitFilter,
            academic_year_id: yearFilter,
            classroom_id: classroomFilter,
            day_of_week: dayFilter,
            teacher_id: teacherFilter,
            ...overrides,
        };

        router.get(
            route('schedules.index'),
            {
                education_unit_id: next.education_unit_id !== 'all' ? next.education_unit_id : undefined,
                academic_year_id: next.academic_year_id || undefined,
                classroom_id: next.classroom_id !== 'all' ? next.classroom_id : undefined,
                day_of_week: next.day_of_week !== 'all' ? next.day_of_week : undefined,
                teacher_id: next.teacher_id !== 'all' ? next.teacher_id : undefined,
            },
            { preserveState: true, replace: true }
        );
    };

    const formClassrooms = classrooms.filter((c) => String(c.education_unit_id) === form.data.education_unit_id);
    const formSubjects = subjects.filter((s) => String(s.education_unit_id) === form.data.education_unit_id);
    const formTeachers = teachers.filter((t) => String(t.education_unit_id) === form.data.education_unit_id);

    const openCreate = (presetDay?: string) => {
        setEditingId(null);
        const uId = unitFilter !== 'all' ? unitFilter : defaultUnitId;
        const firstCls = classrooms.find((c) => String(c.education_unit_id) === uId);
        const firstSub = subjects.find((s) => String(s.education_unit_id) === uId);
        form.setData({
            education_unit_id: uId,
            academic_year_id: defaultYearId,
            semester_id: '',
            classroom_id: firstCls ? String(firstCls.id) : '',
            subject_id: firstSub ? String(firstSub.id) : '',
            teacher_id: '',
            day_of_week: presetDay ?? (dayFilter !== 'all' ? dayFilter : '1'),
            start_time: '07:15',
            end_time: '08:30',
            room: '',
            is_active: true,
        });
        setShowForm(true);
    };

    const openEdit = (item: ScheduleItem) => {
        setEditingId(item.id);
        form.setData({
            education_unit_id: String(item.education_unit_id),
            academic_year_id: String(item.academic_year_id),
            semester_id: item.semester_id ? String(item.semester_id) : '',
            classroom_id: String(item.classroom_id),
            subject_id: String(item.subject_id),
            teacher_id: item.teacher_id ? String(item.teacher_id) : '',
            day_of_week: String(item.day_of_week),
            start_time: item.start_time,
            end_time: item.end_time,
            room: item.room ?? '',
            is_active: true,
        });
        setShowForm(true);
    };

    const submitForm: FormEventHandler = (e) => {
        e.preventDefault();
        if (editingId !== null) {
            form.put(route('schedules.update', editingId), {
                preserveScroll: true,
                onSuccess: () => {
                    setShowForm(false);
                    setEditingId(null);
                },
            });
            return;
        }

        form.post(route('schedules.store'), {
            preserveScroll: true,
            onSuccess: () => {
                setShowForm(false);
            },
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Jadwal Pelajaran (Senin–Sabtu)" />

            <div className="flex flex-1 flex-col gap-5 p-4 sm:gap-6 md:p-6">
                <FlashBanner />

                <RoleHeroBanner
                    badges={
                        <Badge className="flex items-center gap-1.5 border-0 bg-white/20 text-white backdrop-blur-xs">
                            <CalendarDays className="h-3.5 w-3.5" />
                            <span>Jadwal Senin – Sabtu</span>
                        </Badge>
                    }
                    title="Jadwal Pelajaran Sekolah"
                    description="Kelola jadwal tatap muka Senin–Sabtu untuk setiap kelas dan guru pengampu tanpa bentrok jam mengajar."
                    actions={
                        <div className="flex flex-wrap gap-2">
                            <Button
                                type="button"
                                variant="secondary"
                                onClick={() => window.print()}
                                className="w-full rounded-xl bg-white/95 text-[#0F2D4A] hover:bg-white sm:w-auto"
                            >
                                <Printer className="mr-2 h-4 w-4 text-[#08A9E8]" />
                                Cetak
                            </Button>
                            <Button
                                asChild
                                variant="secondary"
                                className="w-full rounded-xl border border-white/25 bg-white/15 text-white hover:bg-white/25 sm:w-auto"
                            >
                                <a
                                    href={route('schedules.pdf', {
                                        education_unit_id: unitFilter !== 'all' ? unitFilter : undefined,
                                        academic_year_id: yearFilter || undefined,
                                        classroom_id: classroomFilter !== 'all' ? classroomFilter : undefined,
                                        day_of_week: dayFilter !== 'all' ? dayFilter : undefined,
                                        teacher_id: teacherFilter !== 'all' ? teacherFilter : undefined,
                                    })}
                                >
                                    <Download className="mr-2 h-4 w-4" />
                                    Unduh PDF
                                </a>
                            </Button>
                            {canManage && (
                                <Button
                                    type="button"
                                    onClick={() => openCreate()}
                                    className="w-full rounded-xl border border-white/25 bg-[#08A9E8] text-white shadow-sm hover:bg-[#0694cc] sm:w-auto"
                                >
                                    <Plus className="mr-2 h-4 w-4" />
                                    Tambah Jadwal
                                </Button>
                            )}
                        </div>
                    }
                />

                <div className="flex flex-wrap items-center justify-between gap-2 print:hidden">
                    <RealtimeClock variant="banner" />
                    <div className="flex items-center gap-2">
                        <span className="text-xs text-muted-foreground">
                            {schedules.length} sesi terjadwal
                        </span>
                        <div className="inline-flex rounded-xl border border-[#DDF4FF] bg-white p-0.5 shadow-2xs dark:border-sky-900/60 dark:bg-slate-900">
                            <Button
                                type="button"
                                size="sm"
                                variant={viewMode === 'boxes' ? 'default' : 'ghost'}
                                onClick={() => setViewMode('boxes')}
                                className={`h-7 rounded-lg px-2.5 text-xs ${
                                    viewMode === 'boxes' ? 'bg-[#12618F] text-white hover:bg-[#0F2D4A]' : 'text-[#12618F]'
                                }`}
                            >
                                <LayoutGrid className="mr-1.5 h-3.5 w-3.5" />
                                Kotak per Hari
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant={viewMode === 'table' ? 'default' : 'ghost'}
                                onClick={() => setViewMode('table')}
                                className={`h-7 rounded-lg px-2.5 text-xs ${
                                    viewMode === 'table' ? 'bg-[#12618F] text-white hover:bg-[#0F2D4A]' : 'text-[#12618F]'
                                }`}
                            >
                                <List className="mr-1.5 h-3.5 w-3.5" />
                                Tabel
                            </Button>
                        </div>
                    </div>
                </div>

                {/* Filter + Tab Hari Senin-Sabtu */}
                <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs dark:border-sky-900/60 dark:bg-slate-900 print:hidden">
                    <CardContent className="space-y-3 pt-4">
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            {isFoundationAdmin && (
                                <Select
                                    value={unitFilter}
                                    onValueChange={(v) => {
                                        setUnitFilter(v);
                                        setClassroomFilter('all');
                                        setTeacherFilter('all');
                                        applyFilter({ education_unit_id: v, classroom_id: 'all', teacher_id: 'all' });
                                    }}
                                >
                                    <SelectTrigger>
                                        <SelectValue placeholder="Semua Unit" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">Semua Unit</SelectItem>
                                        {units.map((u) => (
                                            <SelectItem key={u.id} value={String(u.id)}>
                                                {u.code} — {u.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            )}

                            <Select
                                value={yearFilter}
                                onValueChange={(v) => {
                                    setYearFilter(v);
                                    applyFilter({ academic_year_id: v });
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Tahun Ajaran" />
                                </SelectTrigger>
                                <SelectContent>
                                    {academicYears.map((y) => (
                                        <SelectItem key={y.id} value={String(y.id)}>
                                            {y.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>

                            <Select
                                value={classroomFilter}
                                onValueChange={(v) => {
                                    setClassroomFilter(v);
                                    applyFilter({ classroom_id: v });
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Semua Kelas" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Semua Kelas</SelectItem>
                                    {classrooms.map((c) => (
                                        <SelectItem key={c.id} value={String(c.id)}>
                                            {c.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>

                            <Select
                                value={teacherFilter}
                                onValueChange={(v) => {
                                    setTeacherFilter(v);
                                    applyFilter({ teacher_id: v });
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Semua Guru" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Semua Guru</SelectItem>
                                    {teachers.map((t) => (
                                        <SelectItem key={t.id} value={String(t.id)}>
                                            {t.full_name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="flex flex-wrap items-center gap-1.5 border-t border-[#DDF4FF]/80 pt-3">
                            <Button
                                type="button"
                                size="sm"
                                variant={dayFilter === 'all' ? 'default' : 'outline'}
                                onClick={() => {
                                    setDayFilter('all');
                                    applyFilter({ day_of_week: 'all' });
                                }}
                                className={`h-8 rounded-lg text-xs ${
                                    dayFilter === 'all'
                                        ? 'bg-[#12618F] text-white hover:bg-[#0F2D4A]'
                                        : 'border-[#DDF4FF] text-[#12618F]'
                                }`}
                            >
                                Semua Hari (Senin–Sabtu)
                            </Button>
                            {days.map((d) => {
                                const val = String(d.value);
                                const active = dayFilter === val;
                                const countForDay = schedules.filter((s) => s.day_of_week === d.value).length;
                                return (
                                    <Button
                                        key={d.value}
                                        type="button"
                                        size="sm"
                                        variant={active ? 'default' : 'outline'}
                                        onClick={() => {
                                            setDayFilter(val);
                                            applyFilter({ day_of_week: val });
                                        }}
                                        className={`h-8 rounded-lg text-xs ${
                                            active
                                                ? 'bg-[#08A9E8] text-white hover:bg-[#12618F]'
                                                : 'border-[#DDF4FF] text-[#0F2D4A]'
                                        }`}
                                    >
                                        <span>{d.label}</span>
                                        {dayFilter === 'all' && (
                                            <span
                                                className={`ml-1.5 rounded px-1.5 py-0 text-[10px] font-semibold ${
                                                    active ? 'bg-white/25 text-white' : 'bg-[#DDF4FF] text-[#12618F]'
                                                }`}
                                            >
                                                {countForDay}
                                            </span>
                                        )}
                                    </Button>
                                );
                            })}
                        </div>
                    </CardContent>
                </Card>

                {/* Tampilan Jadwal: Kotak per Hari (Senin–Sabtu) atau Tabel Ringkas */}
                {schedules.length === 0 ? (
                    <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs dark:border-sky-900/60 dark:bg-slate-900">
                        <CardContent className="p-10 text-center text-sm text-muted-foreground">
                            Belum ada jadwal pelajaran yang sesuai filter ini.
                        </CardContent>
                    </Card>
                ) : viewMode === 'boxes' ? (
                    (() => {
                        const visibleDays =
                            dayFilter !== 'all'
                                ? days.filter((d) => String(d.value) === dayFilter)
                                : days;
                        const todayJs = new Date().getDay();
                        const todayNum = todayJs === 0 ? 7 : todayJs;

                        return (
                            <div
                                className={
                                    visibleDays.length === 1
                                        ? 'grid grid-cols-1 gap-4'
                                        : 'grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3 print:grid-cols-3'
                                }
                            >
                                {visibleDays.map((d) => {
                                    const dayItems = schedules
                                        .filter((s) => s.day_of_week === d.value)
                                        .sort((a, b) => a.start_time.localeCompare(b.start_time));
                                    const isToday = d.value === todayNum;

                                    return (
                                        <div
                                            key={d.value}
                                            className={`flex flex-col overflow-hidden rounded-2xl border bg-white shadow-xs dark:bg-slate-900 print:break-inside-avoid print:rounded-lg print:shadow-none ${
                                                isToday
                                                    ? 'border-[#08A9E8] ring-2 ring-[#08A9E8]/20'
                                                    : 'border-[#DDF4FF] dark:border-sky-900/60'
                                            }`}
                                        >
                                            <div
                                                className={`flex items-center justify-between px-4 py-2.5 text-white ${
                                                    isToday
                                                        ? 'bg-gradient-to-r from-[#08A9E8] to-[#12618F]'
                                                        : 'bg-[#12618F]'
                                                }`}
                                            >
                                                <div className="flex items-center gap-2">
                                                    <span className="text-sm font-bold tracking-wide">
                                                        {d.label}
                                                    </span>
                                                    <Badge className="border-0 bg-white/20 px-1.5 py-0 text-[10px] text-white hover:bg-white/20">
                                                        {dayItems.length} sesi
                                                    </Badge>
                                                    {isToday && (
                                                        <Badge className="border-0 bg-emerald-500 px-1.5 py-0 text-[10px] text-white hover:bg-emerald-500">
                                                            Hari Ini
                                                        </Badge>
                                                    )}
                                                </div>
                                                {canManage && (
                                                    <Button
                                                        type="button"
                                                        size="icon"
                                                        variant="ghost"
                                                        title={`Tambah Jadwal Hari ${d.label}`}
                                                        onClick={() => openCreate(String(d.value))}
                                                        className="h-7 w-7 rounded-lg text-white hover:bg-white/20 hover:text-white print:hidden"
                                                    >
                                                        <Plus className="h-4 w-4" />
                                                    </Button>
                                                )}
                                            </div>

                                            <div
                                                className={`p-3 ${
                                                    visibleDays.length === 1
                                                        ? 'grid grid-cols-1 gap-2.5 md:grid-cols-2 lg:grid-cols-3'
                                                        : 'max-h-[430px] space-y-2.5 overflow-y-auto print:max-h-none print:overflow-visible'
                                                }`}
                                            >
                                                {dayItems.length === 0 ? (
                                                    <div className="rounded-xl border border-dashed border-[#DDF4FF] bg-[#F4FAFD]/60 py-8 text-center text-xs text-muted-foreground">
                                                        Tidak ada jadwal pada hari {d.label}.
                                                    </div>
                                                ) : (
                                                    dayItems.map((item) => (
                                                        <div
                                                            key={item.id}
                                                            className="group rounded-xl border border-[#DDF4FF] border-l-4 border-l-[#08A9E8] bg-[#F4FAFD]/60 p-3 text-xs transition hover:border-[#08A9E8]/50 hover:bg-[#DDF4FF]/35 dark:border-sky-900/50 dark:bg-slate-950/40"
                                                        >
                                                            <div className="flex items-start justify-between gap-2">
                                                                <div className="flex flex-wrap items-center gap-1.5">
                                                                    <span className="inline-flex items-center gap-1 rounded-md bg-white px-1.5 py-0.5 font-mono text-[11px] font-bold text-[#12618F] shadow-2xs dark:bg-slate-900 dark:text-sky-300">
                                                                        <Clock className="h-3 w-3 text-[#08A9E8]" />
                                                                        {item.start_time}–{item.end_time}
                                                                    </span>
                                                                    <Badge
                                                                        variant="outline"
                                                                        className="border-[#08A9E8]/35 bg-white text-[10px] font-semibold text-[#12618F] dark:bg-slate-900 dark:text-sky-200"
                                                                    >
                                                                        <School className="mr-1 h-2.5 w-2.5 text-[#08A9E8]" />
                                                                        {item.classroom_name}
                                                                    </Badge>
                                                                </div>
                                                                {canManage && (
                                                                    <div className="flex shrink-0 items-center gap-0.5 print:hidden">
                                                                        <Button
                                                                            type="button"
                                                                            size="icon"
                                                                            variant="ghost"
                                                                            className="h-6 w-6 rounded-md hover:bg-white"
                                                                            title="Edit Jadwal"
                                                                            onClick={() => openEdit(item)}
                                                                        >
                                                                            <Pencil className="h-3 w-3 text-[#08A9E8]" />
                                                                        </Button>
                                                                        <Button
                                                                            type="button"
                                                                            size="icon"
                                                                            variant="ghost"
                                                                            className="h-6 w-6 rounded-md hover:bg-white"
                                                                            title="Hapus Jadwal"
                                                                            onClick={() => setDeleteTarget(item)}
                                                                        >
                                                                            <Trash2 className="h-3 w-3 text-red-600" />
                                                                        </Button>
                                                                    </div>
                                                                )}
                                                            </div>

                                                            <p className="mt-1.5 text-sm leading-snug font-bold text-[#0F2D4A] dark:text-slate-100">
                                                                {item.subject_name}
                                                            </p>

                                                            <div className="mt-1 flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-600 dark:text-slate-400">
                                                                <span className="inline-flex items-center gap-1 truncate">
                                                                    <UserCheck className="h-3 w-3 shrink-0 text-[#12618F]" />
                                                                    <span className="truncate">{item.teacher_name}</span>
                                                                </span>
                                                                {item.room && (
                                                                    <span className="inline-flex shrink-0 items-center gap-1 text-[10px] text-muted-foreground">
                                                                        <MapPin className="h-3 w-3 text-[#08A9E8]" />
                                                                        {item.room}
                                                                    </span>
                                                                )}
                                                            </div>
                                                        </div>
                                                    ))
                                                )}
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        );
                    })()
                ) : (
                    <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs dark:border-sky-900/60 dark:bg-slate-900">
                        <CardContent className="pt-5">
                            <div className="overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow className="bg-[#DDF4FF]/70">
                                            <TableHead>Hari</TableHead>
                                            <TableHead>Jam</TableHead>
                                            <TableHead>Kelas</TableHead>
                                            <TableHead>Mata Pelajaran</TableHead>
                                            <TableHead>Guru Pengampu</TableHead>
                                            <TableHead>Ruang</TableHead>
                                            {canManage && <TableHead className="text-right">Aksi</TableHead>}
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {schedules.map((item) => (
                                            <TableRow key={item.id}>
                                                <TableCell>
                                                    <Badge variant="outline" className="border-[#08A9E8]/40 text-[#12618F]">
                                                        {item.day_label}
                                                    </Badge>
                                                </TableCell>
                                                <TableCell className="font-mono text-xs font-semibold text-[#0F2D4A]">
                                                    <span className="inline-flex items-center gap-1">
                                                        <Clock className="h-3 w-3 text-[#08A9E8]" />
                                                        {item.start_time} – {item.end_time}
                                                    </span>
                                                </TableCell>
                                                <TableCell>
                                                    <p className="text-xs font-semibold text-[#12618F]">{item.classroom_name}</p>
                                                    <p className="text-[11px] text-muted-foreground">{item.unit_code}</p>
                                                </TableCell>
                                                <TableCell className="text-sm font-medium">{item.subject_name}</TableCell>
                                                <TableCell className="text-xs">{item.teacher_name}</TableCell>
                                                <TableCell className="text-xs text-muted-foreground">{item.room || '-'}</TableCell>
                                                {canManage && (
                                                    <TableCell className="text-right">
                                                        <div className="flex justify-end gap-1">
                                                            <Button
                                                                type="button"
                                                                size="icon"
                                                                variant="ghost"
                                                                className="h-8 w-8"
                                                                onClick={() => openEdit(item)}
                                                            >
                                                                <Pencil className="h-3.5 w-3.5 text-[#08A9E8]" />
                                                            </Button>
                                                            <Button
                                                                type="button"
                                                                size="icon"
                                                                variant="ghost"
                                                                className="h-8 w-8"
                                                                onClick={() => setDeleteTarget(item)}
                                                            >
                                                                <Trash2 className="h-3.5 w-3.5 text-red-600" />
                                                            </Button>
                                                        </div>
                                                    </TableCell>
                                                )}
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                        </CardContent>
                    </Card>
                )}
            </div>

            <Dialog open={showForm} onOpenChange={setShowForm}>
                <DialogContent className="sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle className="text-[#12618F]">
                            {editingId ? 'Edit Jadwal Pelajaran' : 'Tambah Jadwal Pelajaran'}
                        </DialogTitle>
                        <DialogDescription>
                            Sistem otomatis memvalidasi agar jadwal kelas dan guru tidak bentrok pada jam yang sama.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitForm} className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div className="space-y-1.5">
                            <Label>Unit Pendidikan</Label>
                            <Select
                                value={form.data.education_unit_id}
                                disabled={!isFoundationAdmin}
                                onValueChange={(v) => {
                                    const firstCls = classrooms.find((c) => String(c.education_unit_id) === v);
                                    const firstSub = subjects.find((s) => String(s.education_unit_id) === v);
                                    form.setData((prev) => ({
                                        ...prev,
                                        education_unit_id: v,
                                        classroom_id: firstCls ? String(firstCls.id) : '',
                                        subject_id: firstSub ? String(firstSub.id) : '',
                                        teacher_id: '',
                                    }));
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Pilih Unit" />
                                </SelectTrigger>
                                <SelectContent>
                                    {units.map((u) => (
                                        <SelectItem key={u.id} value={String(u.id)}>
                                            {u.code} — {u.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.education_unit_id} />
                        </div>

                        <div className="space-y-1.5">
                            <Label>Kelas</Label>
                            <Select
                                value={form.data.classroom_id}
                                onValueChange={(v) => form.setData('classroom_id', v)}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Pilih Kelas" />
                                </SelectTrigger>
                                <SelectContent>
                                    {formClassrooms.map((c) => (
                                        <SelectItem key={c.id} value={String(c.id)}>
                                            {c.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.classroom_id} />
                        </div>

                        <div className="space-y-1.5">
                            <Label>Mata Pelajaran</Label>
                            <Select
                                value={form.data.subject_id}
                                onValueChange={(v) => form.setData('subject_id', v)}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Pilih Mapel" />
                                </SelectTrigger>
                                <SelectContent>
                                    {formSubjects.map((s) => (
                                        <SelectItem key={s.id} value={String(s.id)}>
                                            {s.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.subject_id} />
                        </div>

                        <div className="space-y-1.5">
                            <Label>Guru Pengampu</Label>
                            <Select
                                value={form.data.teacher_id || 'none'}
                                onValueChange={(v) => form.setData('teacher_id', v === 'none' ? '' : v)}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Pilih Guru" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">Belum Ditentukan</SelectItem>
                                    {formTeachers.map((t) => (
                                        <SelectItem key={t.id} value={String(t.id)}>
                                            {t.full_name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.teacher_id} />
                        </div>

                        <div className="space-y-1.5">
                            <Label>Hari (Senin–Sabtu)</Label>
                            <Select
                                value={form.data.day_of_week}
                                onValueChange={(v) => form.setData('day_of_week', v)}
                            >
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {days.map((d) => (
                                        <SelectItem key={d.value} value={String(d.value)}>
                                            {d.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.day_of_week} />
                        </div>

                        <div className="space-y-1.5">
                            <Label>Ruangan (Opsional)</Label>
                            <Input
                                value={form.data.room}
                                onChange={(e) => form.setData('room', e.target.value)}
                                placeholder="Contoh: Ruang 9A / Lab IPA"
                            />
                        </div>

                        <div className="space-y-1.5">
                            <Label>Jam Mulai</Label>
                            <Input
                                type="time"
                                value={form.data.start_time}
                                onChange={(e) => form.setData('start_time', e.target.value)}
                            />
                            <InputError message={form.errors.start_time} />
                        </div>

                        <div className="space-y-1.5">
                            <Label>Jam Selesai</Label>
                            <Input
                                type="time"
                                value={form.data.end_time}
                                onChange={(e) => form.setData('end_time', e.target.value)}
                            />
                            <InputError message={form.errors.end_time} />
                        </div>

                        <DialogFooter className="sm:col-span-2">
                            <Button type="button" variant="outline" onClick={() => setShowForm(false)}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={form.processing} className="bg-[#08A9E8] text-white hover:bg-[#12618F]">
                                {editingId ? 'Simpan Perubahan' : 'Simpan Jadwal'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <ConfirmDialog
                open={deleteTarget !== null}
                onOpenChange={(open) => !open && setDeleteTarget(null)}
                title="Hapus Jadwal Pelajaran?"
                description={
                    deleteTarget
                        ? `Hapus jadwal ${deleteTarget.subject_name} (${deleteTarget.day_label}, ${deleteTarget.start_time}–${deleteTarget.end_time}) di ${deleteTarget.classroom_name}?`
                        : ''
                }
                confirmLabel="Ya, Hapus"
                onConfirm={() => {
                    if (deleteTarget) {
                        router.delete(route('schedules.destroy', deleteTarget.id), {
                            preserveScroll: true,
                            onSuccess: () => setDeleteTarget(null),
                        });
                    }
                }}
            />
        </AppLayout>
    );
}
