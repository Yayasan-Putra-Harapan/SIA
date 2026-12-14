import { ConfirmDialog } from '@/components/master-data/confirm-dialog';
import { FlashBanner } from '@/components/master-data/flash-banner';
import { PaginationBar } from '@/components/master-data/pagination-bar';
import { StatusBadge } from '@/components/master-data/status-badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type EducationUnitSummary, type PaginatedData } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { Eye, Pencil, Plus, Power, School, Search, Trash2 } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface ClassroomItem {
    id: number;
    name: string;
    grade_level: string | null;
    academic_year: string;
    is_active: boolean;
    students_count: number;
    teacher_assignments_count: number;
    education_unit: { id: number; code: string; name: string };
    academic_year_relation: { id: number; name: string; is_active: boolean } | null;
    homeroom_teacher: { id: number; full_name: string; nip: string | null } | null;
}

interface AcademicYearOption {
    id: number;
    name: string;
    is_active: boolean;
    education_unit_id: number | null;
}

interface ClassroomsIndexProps {
    classrooms: PaginatedData<ClassroomItem>;
    units: EducationUnitSummary[];
    academicYears: AcademicYearOption[];
    filters: {
        search: string;
        education_unit_id: string;
        academic_year_id: string;
        status: string;
    };
    isFoundationAdmin: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Master Data', href: '/master-data/kelas' },
    { title: 'Data Kelas', href: '/master-data/kelas' },
];

export default function ClassroomsIndex({
    classrooms,
    units,
    academicYears,
    filters,
    isFoundationAdmin,
}: ClassroomsIndexProps) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [unitFilter, setUnitFilter] = useState(filters.education_unit_id || 'all');
    const [yearFilter, setYearFilter] = useState(filters.academic_year_id || 'all');
    const [status, setStatus] = useState(filters.status || 'all');
    const [deleteTarget, setDeleteTarget] = useState<ClassroomItem | null>(null);
    const [deleting, setDeleting] = useState(false);

    const applyFilters = (nextSearch: string, nextUnit: string, nextYear: string, nextStatus: string) => {
        router.get(
            route('master-data.classrooms.index'),
            {
                search: nextSearch || undefined,
                education_unit_id: nextUnit !== 'all' ? nextUnit : undefined,
                academic_year_id: nextYear !== 'all' ? nextYear : undefined,
                status: nextStatus !== 'all' ? nextStatus : undefined,
            },
            { preserveState: true, replace: true }
        );
    };

    const handleSearch = (e: FormEvent) => {
        e.preventDefault();
        applyFilters(search, unitFilter, yearFilter, status);
    };

    const handleDelete = () => {
        if (!deleteTarget) return;
        setDeleting(true);
        router.delete(route('master-data.classrooms.destroy', deleteTarget.id), {
            preserveScroll: true,
            onFinish: () => {
                setDeleting(false);
                setDeleteTarget(null);
            },
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Data Kelas - Master Data" />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <FlashBanner />

                <div className="flex flex-col justify-between gap-4 rounded-2xl border border-sky-100 bg-gradient-to-r from-sky-50 via-white to-sky-50/70 p-6 shadow-xs sm:flex-row sm:items-center dark:border-sky-900/50 dark:from-slate-900 dark:via-slate-900">
                    <div className="space-y-1">
                        <h1 className="flex items-center gap-2 text-2xl font-bold text-slate-900 dark:text-slate-100">
                            <School className="h-6 w-6 text-sky-600" />
                            <span>Data Kelas</span>
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Kelola rombongan belajar sesuai penamaan jenjang unit pendidikan dan tahun ajaran.
                        </p>
                    </div>
                    <Button asChild className="bg-sky-600 text-white hover:bg-sky-700">
                        <Link href={route('master-data.classrooms.create')}>
                            <Plus className="mr-2 h-4 w-4" />
                            Tambah Kelas
                        </Link>
                    </Button>
                </div>

                <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                    <CardHeader className="pb-4">
                        <CardTitle className="text-lg">Daftar Kelas</CardTitle>
                        <CardDescription>Filter kelas berdasarkan unit pendidikan, tahun ajaran, atau status.</CardDescription>

                        <form onSubmit={handleSearch} className="mt-3 grid grid-cols-1 gap-3 md:grid-cols-5">
                            <div className="relative md:col-span-2">
                                <Search className="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="Cari nama kelas atau tingkat..."
                                    className="pl-9"
                                />
                            </div>

                            {isFoundationAdmin && (
                                <Select
                                    value={unitFilter}
                                    onValueChange={(val) => {
                                        setUnitFilter(val);
                                        applyFilters(search, val, yearFilter, status);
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
                                onValueChange={(val) => {
                                    setYearFilter(val);
                                    applyFilters(search, unitFilter, val, status);
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Semua Tahun Ajaran" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Semua Tahun Ajaran</SelectItem>
                                    {academicYears.map((y) => (
                                        <SelectItem key={y.id} value={String(y.id)}>
                                            {y.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>

                            <div className="flex gap-2">
                                <Select
                                    value={status}
                                    onValueChange={(val) => {
                                        setStatus(val);
                                        applyFilters(search, unitFilter, yearFilter, val);
                                    }}
                                >
                                    <SelectTrigger>
                                        <SelectValue placeholder="Status" />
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
                        {classrooms.data.length === 0 ? (
                            <div className="rounded-xl border border-dashed border-sky-200 bg-sky-50/40 p-10 text-center text-sm text-muted-foreground dark:border-sky-900 dark:bg-slate-900/40">
                                Belum ada data kelas yang sesuai dengan filter.
                            </div>
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Nama Kelas</TableHead>
                                        <TableHead>Unit Pendidikan</TableHead>
                                        <TableHead>Tingkat</TableHead>
                                        <TableHead>Tahun Ajaran</TableHead>
                                        <TableHead>Wali Kelas</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead className="text-right">Aksi</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {classrooms.data.map((cls) => (
                                        <TableRow key={cls.id}>
                                            <TableCell className="font-semibold text-slate-900 dark:text-slate-100">
                                                {cls.name}
                                            </TableCell>
                                            <TableCell>
                                                <Badge variant="outline">{cls.education_unit.code}</Badge>
                                                <span className="ml-2 text-xs text-muted-foreground">
                                                    {cls.education_unit.name}
                                                </span>
                                            </TableCell>
                                            <TableCell>{cls.grade_level || '-'}</TableCell>
                                            <TableCell>{cls.academic_year_relation?.name ?? cls.academic_year}</TableCell>
                                            <TableCell>{cls.homeroom_teacher?.full_name ?? 'Belum ditetapkan'}</TableCell>
                                            <TableCell>
                                                <StatusBadge active={cls.is_active} />
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <div className="flex justify-end gap-1">
                                                    <Button asChild size="icon" variant="ghost" title="Detail Kelas">
                                                        <Link href={route('master-data.classrooms.show', cls.id)}>
                                                            <Eye className="h-4 w-4" />
                                                        </Link>
                                                    </Button>
                                                    <Button asChild size="icon" variant="ghost" title="Edit Kelas">
                                                        <Link href={route('master-data.classrooms.edit', cls.id)}>
                                                            <Pencil className="h-4 w-4" />
                                                        </Link>
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="icon"
                                                        variant="ghost"
                                                        title={cls.is_active ? 'Nonaktifkan Kelas' : 'Aktifkan Kelas'}
                                                        onClick={() =>
                                                            router.patch(route('master-data.classrooms.toggle-active', cls.id))
                                                        }
                                                    >
                                                        <Power className="h-4 w-4 text-sky-600" />
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="icon"
                                                        variant="ghost"
                                                        title="Hapus Kelas"
                                                        onClick={() => setDeleteTarget(cls)}
                                                    >
                                                        <Trash2 className="h-4 w-4 text-red-600" />
                                                    </Button>
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}

                        <PaginationBar data={classrooms} />
                    </CardContent>
                </Card>
            </div>

            <ConfirmDialog
                open={deleteTarget !== null}
                onOpenChange={(open) => !open && setDeleteTarget(null)}
                title="Hapus Data Kelas?"
                description={`Apakah Anda yakin ingin menghapus kelas ${deleteTarget?.name ?? ''}? Kelas yang sudah memiliki siswa atau penugasan guru tidak dapat dihapus.`}
                confirmLabel="Hapus"
                destructive
                processing={deleting}
                onConfirm={handleDelete}
            />
        </AppLayout>
    );
}
