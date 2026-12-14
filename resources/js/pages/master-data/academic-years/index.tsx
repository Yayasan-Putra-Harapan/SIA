import { ConfirmDialog } from '@/components/master-data/confirm-dialog';
import { FlashBanner } from '@/components/master-data/flash-banner';
import { PaginationBar } from '@/components/master-data/pagination-bar';
import { StatusBadge } from '@/components/master-data/status-badge';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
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
import { type BreadcrumbItem, type EducationUnitSummary, type PaginatedData } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { CalendarRange, CheckCircle2, LoaderCircle, Pencil, Plus, Search, Trash2 } from 'lucide-react';
import { FormEvent, FormEventHandler, useState } from 'react';

interface SemesterItem {
    id: number;
    type: 'ganjil' | 'genap';
    name: string;
    start_date: string | null;
    end_date: string | null;
    is_active: boolean;
}

interface AcademicYearItem {
    id: number;
    education_unit_id: number | null;
    name: string;
    start_date: string | null;
    end_date: string | null;
    is_active: boolean;
    classrooms_count: number;
    subject_kkms_count: number;
    education_unit: { id: number; code: string; name: string } | null;
    semesters: SemesterItem[];
}

interface AcademicYearsIndexProps {
    academicYears: PaginatedData<AcademicYearItem>;
    units: EducationUnitSummary[];
    filters: {
        search: string;
        education_unit_id: string;
        status: string;
    };
    isFoundationAdmin: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Master Data', href: '/master-data/tahun-ajaran' },
    { title: 'Tahun Ajaran & Semester', href: '/master-data/tahun-ajaran' },
];

export default function AcademicYearsIndex({
    academicYears,
    units,
    filters,
    isFoundationAdmin,
}: AcademicYearsIndexProps) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [unitFilter, setUnitFilter] = useState(filters.education_unit_id || 'all');
    const [status, setStatus] = useState(filters.status || 'all');

    const [yearModalOpen, setYearModalOpen] = useState(false);
    const [editingYear, setEditingYear] = useState<AcademicYearItem | null>(null);
    const [semesterModalYear, setSemesterModalYear] = useState<AcademicYearItem | null>(null);
    const [deleteTarget, setDeleteTarget] = useState<AcademicYearItem | null>(null);
    const [deleting, setDeleting] = useState(false);

    const yearForm = useForm({
        education_unit_id: isFoundationAdmin ? 'global' : String(units[0]?.id ?? ''),
        name: '',
        start_date: '',
        end_date: '',
        is_active: false as boolean,
        create_default_semesters: true as boolean,
    });

    const semesterForm = useForm({
        type: 'ganjil' as 'ganjil' | 'genap',
        name: 'Semester Ganjil',
        start_date: '',
        end_date: '',
        is_active: false as boolean,
    });

    const applyFilters = (nextSearch: string, nextUnit: string, nextStatus: string) => {
        router.get(
            route('master-data.academic-years.index'),
            {
                search: nextSearch || undefined,
                education_unit_id: nextUnit !== 'all' ? nextUnit : undefined,
                status: nextStatus !== 'all' ? nextStatus : undefined,
            },
            { preserveState: true, replace: true }
        );
    };

    const handleSearch = (e: FormEvent) => {
        e.preventDefault();
        applyFilters(search, unitFilter, status);
    };

    const openCreateYear = () => {
        setEditingYear(null);
        yearForm.reset();
        yearForm.setData({
            education_unit_id: isFoundationAdmin ? 'global' : String(units[0]?.id ?? ''),
            name: '',
            start_date: '',
            end_date: '',
            is_active: false,
            create_default_semesters: true,
        });
        yearForm.clearErrors();
        setYearModalOpen(true);
    };

    const openEditYear = (item: AcademicYearItem) => {
        setEditingYear(item);
        yearForm.setData({
            education_unit_id: item.education_unit_id ? String(item.education_unit_id) : 'global',
            name: item.name,
            start_date: item.start_date ?? '',
            end_date: item.end_date ?? '',
            is_active: item.is_active,
            create_default_semesters: false,
        });
        yearForm.clearErrors();
        setYearModalOpen(true);
    };

    const submitYear: FormEventHandler = (e) => {
        e.preventDefault();

        const payload = {
            ...yearForm.data,
            education_unit_id:
                yearForm.data.education_unit_id === 'global' || yearForm.data.education_unit_id === ''
                    ? null
                    : Number(yearForm.data.education_unit_id),
        };

        if (editingYear) {
            router.put(route('master-data.academic-years.update', editingYear.id), payload, {
                onSuccess: () => setYearModalOpen(false),
                onError: (errs) => yearForm.setError(errs as Record<string, string>),
            });
        } else {
            router.post(route('master-data.academic-years.store'), payload, {
                onSuccess: () => setYearModalOpen(false),
                onError: (errs) => yearForm.setError(errs as Record<string, string>),
            });
        }
    };

    const openSemesterModal = (year: AcademicYearItem) => {
        setSemesterModalYear(year);
        semesterForm.setData({
            type: 'ganjil',
            name: 'Semester Ganjil',
            start_date: '',
            end_date: '',
            is_active: false,
        });
        semesterForm.clearErrors();
    };

    const submitSemester: FormEventHandler = (e) => {
        e.preventDefault();
        if (!semesterModalYear) return;

        semesterForm.post(route('master-data.academic-years.semesters.store', semesterModalYear.id), {
            onSuccess: () => setSemesterModalYear(null),
        });
    };

    const handleDeleteYear = () => {
        if (!deleteTarget) return;
        setDeleting(true);
        router.delete(route('master-data.academic-years.destroy', deleteTarget.id), {
            preserveScroll: true,
            onFinish: () => {
                setDeleting(false);
                setDeleteTarget(null);
            },
        });
    };

    const canModifyYear = (item: AcademicYearItem) => isFoundationAdmin || item.education_unit_id !== null;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Tahun Ajaran & Semester" />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <FlashBanner />

                <div className="flex flex-col justify-between gap-4 rounded-2xl border border-sky-100 bg-gradient-to-r from-sky-50 via-white to-sky-50/70 p-6 shadow-xs sm:flex-row sm:items-center dark:border-sky-900/50 dark:from-slate-900 dark:via-slate-900">
                    <div className="space-y-1">
                        <h1 className="flex items-center gap-2 text-2xl font-bold text-slate-900 dark:text-slate-100">
                            <CalendarRange className="h-6 w-6 text-sky-600" />
                            <span>Tahun Ajaran &amp; Semester</span>
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Kelola periode tahun ajaran aktif serta pengaturan Semester Ganjil dan Genap.
                        </p>
                    </div>
                    <Button type="button" onClick={openCreateYear} className="bg-sky-600 text-white hover:bg-sky-700">
                        <Plus className="mr-2 h-4 w-4" />
                        Tambah Tahun Ajaran
                    </Button>
                </div>

                <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                    <CardHeader className="pb-4">
                        <CardTitle className="text-lg">Daftar Tahun Ajaran</CardTitle>
                        <CardDescription>
                            Hanya satu tahun ajaran dan satu semester aktif pada setiap cakupan unit atau yayasan.
                        </CardDescription>

                        <form onSubmit={handleSearch} className="mt-3 grid grid-cols-1 gap-3 md:grid-cols-4">
                            <div className="relative md:col-span-2">
                                <Search className="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="Cari tahun ajaran (misal 2026/2027)..."
                                    className="pl-9"
                                />
                            </div>

                            <Select
                                value={unitFilter}
                                onValueChange={(val) => {
                                    setUnitFilter(val);
                                    applyFilters(search, val, status);
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Semua Cakupan" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Semua Cakupan</SelectItem>
                                    <SelectItem value="global">Umum Yayasan</SelectItem>
                                    {units.map((u) => (
                                        <SelectItem key={u.id} value={String(u.id)}>
                                            {u.code} — {u.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>

                            <div className="flex gap-2">
                                <Select
                                    value={status}
                                    onValueChange={(val) => {
                                        setStatus(val);
                                        applyFilters(search, unitFilter, val);
                                    }}
                                >
                                    <SelectTrigger>
                                        <SelectValue placeholder="Semua Status" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">Semua Status</SelectItem>
                                        <SelectItem value="active">Aktif</SelectItem>
                                        <SelectItem value="inactive">Nonaktif</SelectItem>
                                    </SelectContent>
                                </Select>
                                <Button type="submit" variant="outline">
                                    Cari
                                </Button>
                            </div>
                        </form>
                    </CardHeader>

                    <CardContent className="space-y-4">
                        {academicYears.data.length === 0 ? (
                            <div className="rounded-xl border border-dashed border-sky-200 bg-sky-50/40 p-10 text-center text-sm text-muted-foreground dark:border-sky-900 dark:bg-slate-900/40">
                                Belum ada tahun ajaran yang tercatat.
                            </div>
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Tahun Ajaran</TableHead>
                                        <TableHead>Cakupan Unit</TableHead>
                                        <TableHead>Semester Terhubung</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead className="text-right">Aksi</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {academicYears.data.map((year) => (
                                        <TableRow key={year.id}>
                                            <TableCell>
                                                <div className="font-semibold text-slate-900 dark:text-slate-100">
                                                    {year.name}
                                                </div>
                                                <div className="text-xs text-muted-foreground">
                                                    Kelas: {year.classrooms_count} • KKM: {year.subject_kkms_count}
                                                </div>
                                            </TableCell>
                                            <TableCell>
                                                {year.education_unit ? (
                                                    <Badge variant="outline">
                                                        {year.education_unit.code} — {year.education_unit.name}
                                                    </Badge>
                                                ) : (
                                                    <Badge variant="secondary">Umum Yayasan</Badge>
                                                )}
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex flex-wrap gap-1.5">
                                                    {year.semesters.map((sem) => (
                                                        <div
                                                            key={sem.id}
                                                            className="flex items-center gap-1 rounded-md border border-border/70 px-2 py-1 text-xs"
                                                        >
                                                            <span className="font-medium">{sem.name}</span>
                                                            {sem.is_active ? (
                                                                <Badge className="h-4 bg-sky-600 px-1.5 text-[10px] text-white">
                                                                    Aktif
                                                                </Badge>
                                                            ) : (
                                                                canModifyYear(year) && (
                                                                    <button
                                                                        type="button"
                                                                        onClick={() =>
                                                                            router.patch(
                                                                                route('master-data.semesters.activate', sem.id)
                                                                            )
                                                                        }
                                                                        className="text-sky-700 underline hover:text-sky-900 dark:text-sky-300"
                                                                    >
                                                                        Aktifkan
                                                                    </button>
                                                                )
                                                            )}
                                                        </div>
                                                    ))}
                                                    {canModifyYear(year) && (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="ghost"
                                                            className="h-7 px-2 text-xs"
                                                            onClick={() => openSemesterModal(year)}
                                                        >
                                                            + Semester
                                                        </Button>
                                                    )}
                                                </div>
                                            </TableCell>
                                            <TableCell>
                                                <StatusBadge active={year.is_active} />
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <div className="flex justify-end gap-1.5">
                                                    {canModifyYear(year) && !year.is_active && (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() =>
                                                                router.patch(
                                                                    route('master-data.academic-years.activate', year.id)
                                                                )
                                                            }
                                                        >
                                                            <CheckCircle2 className="mr-1.5 h-3.5 w-3.5 text-sky-600" />
                                                            Aktifkan
                                                        </Button>
                                                    )}
                                                    {canModifyYear(year) && (
                                                        <>
                                                            <Button
                                                                type="button"
                                                                size="icon"
                                                                variant="ghost"
                                                                onClick={() => openEditYear(year)}
                                                                title="Edit Tahun Ajaran"
                                                            >
                                                                <Pencil className="h-4 w-4" />
                                                            </Button>
                                                            <Button
                                                                type="button"
                                                                size="icon"
                                                                variant="ghost"
                                                                onClick={() => setDeleteTarget(year)}
                                                                title="Hapus Tahun Ajaran"
                                                            >
                                                                <Trash2 className="h-4 w-4 text-red-600" />
                                                            </Button>
                                                        </>
                                                    )}
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}

                        <PaginationBar data={academicYears} />
                    </CardContent>
                </Card>
            </div>

            {/* Modal Tambah / Edit Tahun Ajaran */}
            <Dialog open={yearModalOpen} onOpenChange={setYearModalOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>{editingYear ? 'Edit Tahun Ajaran' : 'Tambah Tahun Ajaran'}</DialogTitle>
                        <DialogDescription>
                            Gunakan format tahun ajaran berurutan, misalnya 2026/2027.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitYear} className="space-y-4">
                        <div className="space-y-2">
                            <Label htmlFor="year_unit">Cakupan Unit Pendidikan</Label>
                            <Select
                                value={yearForm.data.education_unit_id}
                                onValueChange={(val) => yearForm.setData('education_unit_id', val)}
                                disabled={!isFoundationAdmin}
                            >
                                <SelectTrigger id="year_unit">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {isFoundationAdmin && <SelectItem value="global">Umum Yayasan (Lintas Unit)</SelectItem>}
                                    {units.map((u) => (
                                        <SelectItem key={u.id} value={String(u.id)}>
                                            {u.code} — {u.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={yearForm.errors.education_unit_id} />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="year_name">Nama Tahun Ajaran</Label>
                            <Input
                                id="year_name"
                                value={yearForm.data.name}
                                onChange={(e) => yearForm.setData('name', e.target.value)}
                                placeholder="Contoh: 2027/2028"
                                required
                            />
                            <InputError message={yearForm.errors.name} />
                        </div>

                        <div className="grid grid-cols-2 gap-3">
                            <div className="space-y-2">
                                <Label htmlFor="start_date">Tanggal Mulai</Label>
                                <Input
                                    id="start_date"
                                    type="date"
                                    value={yearForm.data.start_date}
                                    onChange={(e) => yearForm.setData('start_date', e.target.value)}
                                />
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="end_date">Tanggal Selesai</Label>
                                <Input
                                    id="end_date"
                                    type="date"
                                    value={yearForm.data.end_date}
                                    onChange={(e) => yearForm.setData('end_date', e.target.value)}
                                />
                            </div>
                        </div>
                        <InputError message={yearForm.errors.end_date} />

                        {!editingYear && (
                            <div className="space-y-2">
                                <div className="flex items-center space-x-2">
                                    <Checkbox
                                        id="year_is_active"
                                        checked={yearForm.data.is_active}
                                        onCheckedChange={(checked) => yearForm.setData('is_active', Boolean(checked))}
                                    />
                                    <Label htmlFor="year_is_active" className="cursor-pointer font-normal">
                                        Jadikan tahun ajaran aktif
                                    </Label>
                                </div>
                                <div className="flex items-center space-x-2">
                                    <Checkbox
                                        id="create_default_semesters"
                                        checked={yearForm.data.create_default_semesters}
                                        onCheckedChange={(checked) =>
                                            yearForm.setData('create_default_semesters', Boolean(checked))
                                        }
                                    />
                                    <Label htmlFor="create_default_semesters" className="cursor-pointer font-normal">
                                        Buat otomatis Semester Ganjil &amp; Genap
                                    </Label>
                                </div>
                            </div>
                        )}

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setYearModalOpen(false)}>
                                Batal
                            </Button>
                            <Button type="submit" className="bg-sky-600 text-white hover:bg-sky-700">
                                Simpan
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Modal Tambah / Edit Semester */}
            <Dialog open={semesterModalYear !== null} onOpenChange={(open) => !open && setSemesterModalYear(null)}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Kelola Semester ({semesterModalYear?.name})</DialogTitle>
                        <DialogDescription>Pilih semester Ganjil atau Genap pada tahun ajaran ini.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitSemester} className="space-y-4">
                        <div className="space-y-2">
                            <Label htmlFor="sem_type">Jenis Semester</Label>
                            <Select
                                value={semesterForm.data.type}
                                onValueChange={(val: 'ganjil' | 'genap') => {
                                    semesterForm.setData('type', val);
                                    semesterForm.setData('name', val === 'ganjil' ? 'Semester Ganjil' : 'Semester Genap');
                                }}
                            >
                                <SelectTrigger id="sem_type">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="ganjil">Ganjil</SelectItem>
                                    <SelectItem value="genap">Genap</SelectItem>
                                </SelectContent>
                            </Select>
                            <InputError message={semesterForm.errors.type} />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="sem_name">Label Semester</Label>
                            <Input
                                id="sem_name"
                                value={semesterForm.data.name}
                                onChange={(e) => semesterForm.setData('name', e.target.value)}
                                required
                            />
                            <InputError message={semesterForm.errors.name} />
                        </div>

                        <div className="flex items-center space-x-2">
                            <Checkbox
                                id="sem_active"
                                checked={semesterForm.data.is_active}
                                onCheckedChange={(checked) => semesterForm.setData('is_active', Boolean(checked))}
                            />
                            <Label htmlFor="sem_active" className="cursor-pointer font-normal">
                                Aktifkan semester ini sekarang
                            </Label>
                        </div>

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setSemesterModalYear(null)}>
                                Batal
                            </Button>
                            <Button type="submit" className="bg-sky-600 text-white hover:bg-sky-700" disabled={semesterForm.processing}>
                                {semesterForm.processing && <LoaderCircle className="mr-2 h-4 w-4 animate-spin" />}
                                Simpan Semester
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <ConfirmDialog
                open={deleteTarget !== null}
                onOpenChange={(open) => !open && setDeleteTarget(null)}
                title="Hapus Tahun Ajaran?"
                description={`Apakah Anda yakin ingin menghapus tahun ajaran ${deleteTarget?.name ?? ''}? Tahun ajaran aktif atau yang sudah digunakan tidak dapat dihapus.`}
                confirmLabel="Hapus"
                destructive
                processing={deleting}
                onConfirm={handleDeleteYear}
            />
        </AppLayout>
    );
}
