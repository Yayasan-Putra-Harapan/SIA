import { RoleHeroBanner } from '@/components/dashboard/role-ui';
import InputError from '@/components/input-error';
import { ConfirmDialog } from '@/components/master-data/confirm-dialog';
import { FlashBanner } from '@/components/master-data/flash-banner';
import { RealtimeClock } from '@/components/realtime-clock';
import { type ScheduleItem } from '@/components/schedules/weekly-schedule-board';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type EducationUnitSummary } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { CalendarDays, Clock, Download, Pencil, Plus, Printer, Trash2, X } from 'lucide-react';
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

    const openCreate = () => {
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
            day_of_week: dayFilter !== 'all' ? dayFilter : '1',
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
                                    onClick={openCreate}
                                    className="w-full rounded-xl border border-white/25 bg-[#08A9E8] text-white shadow-sm hover:bg-[#0694cc] sm:w-auto"
                                >
                                    <Plus className="mr-2 h-4 w-4" />
                                    Tambah Jadwal
                                </Button>
                            )}
                        </div>
                    }
                />

                <div className="flex flex-wrap items-center justify-between gap-2">
                    <RealtimeClock variant="banner" />
                    <span className="text-xs text-muted-foreground">{schedules.length} sesi terjadwal ditampilkan</span>
                </div>

                {showForm && (
                    <Card className="rounded-xl border-[#08A9E8]/40 bg-white shadow-xs">
                        <CardHeader className="flex flex-row items-center justify-between pb-3">
                            <div>
                                <CardTitle className="text-base text-[#12618F]">
                                    {editingId ? 'Edit Jadwal Pelajaran' : 'Tambah Jadwal Pelajaran'}
                                </CardTitle>
                                <CardDescription>Sistem otomatis memvalidasi agar jadwal kelas dan guru tidak bentrok.</CardDescription>
                            </div>
                            <Button type="button" size="icon" variant="ghost" onClick={() => setShowForm(false)}>
                                <X className="h-4 w-4" />
                            </Button>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={submitForm} className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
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

                                <div className="space-y-1.5">
                                    <Label>Ruangan (Opsional)</Label>
                                    <Input
                                        value={form.data.room}
                                        onChange={(e) => form.setData('room', e.target.value)}
                                        placeholder="Contoh: Ruang 9A / Lab IPA"
                                    />
                                </div>

                                <div className="flex items-end gap-2 sm:col-span-2 lg:col-span-4">
                                    <Button type="submit" disabled={form.processing} className="bg-[#08A9E8] text-white hover:bg-[#12618F]">
                                        {editingId ? 'Simpan Perubahan' : 'Simpan Jadwal'}
                                    </Button>
                                    <Button type="button" variant="outline" onClick={() => setShowForm(false)}>
                                        Batal
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                )}

                {/* Filter */}
                <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs">
                    <CardContent className="grid grid-cols-1 gap-3 pt-5 sm:grid-cols-2 lg:grid-cols-5">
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
                            value={dayFilter}
                            onValueChange={(v) => {
                                setDayFilter(v);
                                applyFilter({ day_of_week: v });
                            }}
                        >
                            <SelectTrigger>
                                <SelectValue placeholder="Semua Hari" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">Senin – Sabtu</SelectItem>
                                {days.map((d) => (
                                    <SelectItem key={d.value} value={String(d.value)}>
                                        {d.label}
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
                    </CardContent>
                </Card>

                {/* Tabel Jadwal */}
                <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs">
                    <CardContent className="pt-5">
                        {schedules.length === 0 ? (
                            <div className="rounded-xl border border-dashed border-[#DDF4FF] bg-[#F4FAFD] p-10 text-center text-sm text-muted-foreground">
                                Belum ada jadwal pelajaran yang sesuai filter ini.
                            </div>
                        ) : (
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
                        )}
                    </CardContent>
                </Card>
            </div>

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
