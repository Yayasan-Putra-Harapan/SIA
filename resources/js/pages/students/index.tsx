import { RoleHeroBanner } from '@/components/dashboard/role-ui';
import { ConfirmDialog } from '@/components/master-data/confirm-dialog';
import { FlashBanner } from '@/components/master-data/flash-banner';
import { PaginationBar } from '@/components/master-data/pagination-bar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type EducationUnitSummary, type PaginatedData } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { Download, Eye, GraduationCap, Pencil, Plus, Search, Trash2, Upload } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface StudentRow {
    id: number;
    nis: string | null;
    nisn: string | null;
    full_name: string;
    status: string;
    education_unit: { id: number; code: string; name: string };
    classroom: { id: number; name: string; academic_year: string } | null;
    entry_academic_year: { id: number; name: string } | null;
    user: { id: number; username: string; is_active: boolean } | null;
}

interface StudentsIndexProps {
    students: PaginatedData<StudentRow>;
    units: EducationUnitSummary[];
    classrooms: Array<{ id: number; education_unit_id: number; name: string; academic_year: string }>;
    academicYears: Array<{ id: number; name: string }>;
    statuses: Array<{ value: string; label: string }>;
    filters: {
        search: string;
        education_unit_id: string;
        classroom_id: string;
        entry_academic_year_id: string;
        status: string;
        sort_by: string;
        sort_dir: string;
    };
    canManage: boolean;
    isFoundationAdmin: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Data Siswa', href: '/data-siswa' },
];

export function studentStatusBadge(status: string, statuses: Array<{ value: string; label: string }>) {
    const label = statuses.find((s) => s.value === status)?.label ?? status;
    const classes: Record<string, string> = {
        aktif: 'bg-sky-600 text-white hover:bg-sky-700',
        tidak_aktif: 'border-slate-300 text-slate-600 bg-slate-50',
        lulus: 'bg-emerald-600 text-white hover:bg-emerald-700',
        pindah: 'bg-amber-500 text-white hover:bg-amber-600',
        keluar: 'bg-red-600 text-white hover:bg-red-700',
    };

    return <Badge className={classes[status] ?? ''}>{label}</Badge>;
}

export default function StudentsIndex({
    students,
    units,
    classrooms,
    academicYears,
    statuses,
    filters,
    canManage,
    isFoundationAdmin,
}: StudentsIndexProps) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [unitFilter, setUnitFilter] = useState(filters.education_unit_id || 'all');
    const [classroomFilter, setClassroomFilter] = useState(filters.classroom_id || 'all');
    const [yearFilter, setYearFilter] = useState(filters.entry_academic_year_id || 'all');
    const [statusFilter, setStatusFilter] = useState(filters.status || 'all');
    const [sortBy, setSortBy] = useState(filters.sort_by || 'full_name');
    const [sortDir, setSortDir] = useState(filters.sort_dir || 'asc');
    const [archiveTarget, setArchiveTarget] = useState<StudentRow | null>(null);
    const [processingArchive, setProcessingArchive] = useState(false);

    const buildQueryParams = (overrides: Record<string, string | undefined> = {}) => {
        const next = {
            search,
            education_unit_id: unitFilter,
            classroom_id: classroomFilter,
            entry_academic_year_id: yearFilter,
            status: statusFilter,
            sort_by: sortBy,
            sort_dir: sortDir,
            ...overrides,
        };

        return {
            search: next.search || undefined,
            education_unit_id: next.education_unit_id !== 'all' ? next.education_unit_id : undefined,
            classroom_id: next.classroom_id !== 'all' ? next.classroom_id : undefined,
            entry_academic_year_id: next.entry_academic_year_id !== 'all' ? next.entry_academic_year_id : undefined,
            status: next.status !== 'all' ? next.status : undefined,
            sort_by: next.sort_by,
            sort_dir: next.sort_dir,
        };
    };

    const applyFilters = (overrides: Record<string, string | undefined> = {}) => {
        router.get(route('students.index'), buildQueryParams(overrides), {
            preserveState: true,
            replace: true,
        });
    };

    const handleSearch = (e: FormEvent) => {
        e.preventDefault();
        applyFilters();
    };

    const handleArchive = () => {
        if (!archiveTarget) return;
        setProcessingArchive(true);
        router.delete(route('students.destroy', archiveTarget.id), {
            preserveScroll: true,
            onFinish: () => {
                setProcessingArchive(false);
                setArchiveTarget(null);
            },
        });
    };

    const visibleClassrooms =
        unitFilter !== 'all'
            ? classrooms.filter((c) => c.education_unit_id === Number(unitFilter))
            : classrooms;

    const exportHref = route('students.export', buildQueryParams());

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Data Siswa" />

            <div className="flex flex-1 flex-col gap-5 p-4 sm:gap-6 md:p-6">
                <FlashBanner />

                <RoleHeroBanner
                    badges={
                        <Badge className="flex items-center gap-1.5 border-0 bg-white/20 text-white backdrop-blur-xs">
                            <GraduationCap className="h-3.5 w-3.5" />
                            <span>Manajemen Data Siswa</span>
                        </Badge>
                    }
                    title="Data Siswa Yayasan Putra Harapan"
                    description={
                        canManage
                            ? 'Kelola biodata siswa, status akademik, penempatan kelas, dan akun login siswa.'
                            : 'Daftar siswa pada kelas yang ditugaskan kepada Anda.'
                    }
                    actions={
                        <>
                            <Button
                                asChild
                                variant="secondary"
                                className="w-full rounded-xl bg-white/95 text-[#0F2D4A] hover:bg-white sm:w-auto"
                            >
                                <a href={exportHref}>
                                    <Download className="mr-2 h-4 w-4 text-[#08A9E8]" />
                                    Export CSV
                                </a>
                            </Button>
                            {canManage && (
                                <>
                                    <Button
                                        asChild
                                        variant="secondary"
                                        className="w-full rounded-xl border border-white/25 bg-white/15 text-white hover:bg-white/25 sm:w-auto"
                                    >
                                        <Link href={route('students.import.index')}>
                                            <Upload className="mr-2 h-4 w-4" />
                                            Import CSV
                                        </Link>
                                    </Button>
                                    <Button
                                        asChild
                                        className="w-full rounded-xl border border-white/25 bg-[#08A9E8] text-white shadow-sm hover:bg-[#0694cc] sm:w-auto"
                                    >
                                        <Link href={route('students.create')}>
                                            <Plus className="mr-2 h-4 w-4" />
                                            Tambah Siswa
                                        </Link>
                                    </Button>
                                </>
                            )}
                        </>
                    }
                />

                <Card>
                    <CardHeader className="pb-4">
                        <CardTitle className="text-lg text-[#12618F] dark:text-sky-200">Daftar Siswa</CardTitle>
                        <CardDescription>
                            Cari berdasarkan nama, NIS, atau NISN dan saring sesuai unit, kelas, tahun ajaran, atau
                            status.
                        </CardDescription>

                        <form onSubmit={handleSearch} className="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-6">
                            <div className="relative md:col-span-2">
                                <Search className="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="Cari nama, NIS, atau NISN..."
                                    className="pl-9"
                                />
                            </div>

                            {isFoundationAdmin && (
                                <Select
                                    value={unitFilter}
                                    onValueChange={(val) => {
                                        setUnitFilter(val);
                                        setClassroomFilter('all');
                                        applyFilters({ education_unit_id: val, classroom_id: 'all' });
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
                                value={classroomFilter}
                                onValueChange={(val) => {
                                    setClassroomFilter(val);
                                    applyFilters({ classroom_id: val });
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Semua Kelas" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Semua Kelas</SelectItem>
                                    {visibleClassrooms.map((c) => (
                                        <SelectItem key={c.id} value={String(c.id)}>
                                            {c.name} ({c.academic_year})
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>

                            {canManage && (
                                <Select
                                    value={yearFilter}
                                    onValueChange={(val) => {
                                        setYearFilter(val);
                                        applyFilters({ entry_academic_year_id: val });
                                    }}
                                >
                                    <SelectTrigger>
                                        <SelectValue placeholder="Tahun Masuk" />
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
                            )}

                            <div className="flex gap-2">
                                <Select
                                    value={statusFilter}
                                    onValueChange={(val) => {
                                        setStatusFilter(val);
                                        applyFilters({ status: val });
                                    }}
                                >
                                    <SelectTrigger>
                                        <SelectValue placeholder="Status" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">Semua Status</SelectItem>
                                        {statuses.map((s) => (
                                            <SelectItem key={s.value} value={s.value}>
                                                {s.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <Button type="submit" variant="outline">
                                    Cari
                                </Button>
                            </div>
                        </form>

                        <div className="mt-2 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                            <span>Urutkan:</span>
                            <Select
                                value={`${sortBy}:${sortDir}`}
                                onValueChange={(val) => {
                                    const [nextBy, nextDir] = val.split(':');
                                    setSortBy(nextBy);
                                    setSortDir(nextDir);
                                    applyFilters({ sort_by: nextBy, sort_dir: nextDir });
                                }}
                            >
                                <SelectTrigger className="h-8 w-52 text-xs">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="full_name:asc">Nama (A–Z)</SelectItem>
                                    <SelectItem value="full_name:desc">Nama (Z–A)</SelectItem>
                                    <SelectItem value="nis:asc">NIS (Naik)</SelectItem>
                                    <SelectItem value="nis:desc">NIS (Turun)</SelectItem>
                                    <SelectItem value="created_at:desc">Terbaru Ditambahkan</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </CardHeader>

                    <CardContent className="space-y-4">
                        {students.data.length === 0 ? (
                            <div className="rounded-xl border border-dashed border-sky-200 bg-sky-50/40 p-10 text-center text-sm text-muted-foreground dark:border-sky-900 dark:bg-slate-900/40">
                                Belum ada data siswa yang sesuai dengan kriteria pencarian atau filter.
                            </div>
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead className="w-12">No.</TableHead>
                                        <TableHead>NIS</TableHead>
                                        <TableHead>NISN</TableHead>
                                        <TableHead>Nama Siswa</TableHead>
                                        <TableHead>Unit Pendidikan</TableHead>
                                        <TableHead>Kelas</TableHead>
                                        <TableHead>Tahun Ajaran</TableHead>
                                        <TableHead>Status Siswa</TableHead>
                                        <TableHead className="text-right">Aksi</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {students.data.map((student, index) => {
                                        const rowNo = (students.from ?? 1) + index;

                                        return (
                                            <TableRow key={student.id}>
                                                <TableCell className="text-muted-foreground">{rowNo}</TableCell>
                                                <TableCell className="font-mono text-xs">{student.nis || '-'}</TableCell>
                                                <TableCell className="font-mono text-xs">{student.nisn || '-'}</TableCell>
                                                <TableCell>
                                                    <div className="font-medium">{student.full_name}</div>
                                                    {student.user && (
                                                        <div className="font-mono text-[11px] text-sky-700 dark:text-sky-300">
                                                            @{student.user.username}
                                                        </div>
                                                    )}
                                                </TableCell>
                                                <TableCell>
                                                    <Badge variant="outline">{student.education_unit.code}</Badge>
                                                </TableCell>
                                                <TableCell>{student.classroom?.name ?? '-'}</TableCell>
                                                <TableCell>
                                                    {student.entry_academic_year?.name ??
                                                        student.classroom?.academic_year ??
                                                        '-'}
                                                </TableCell>
                                                <TableCell>{studentStatusBadge(student.status, statuses)}</TableCell>
                                                <TableCell className="text-right">
                                                    <div className="flex justify-end gap-1">
                                                        <Button asChild size="icon" variant="ghost" title="Detail Siswa">
                                                            <Link href={route('students.show', student.id)}>
                                                                <Eye className="h-4 w-4" />
                                                            </Link>
                                                        </Button>
                                                        {canManage && (
                                                            <>
                                                                <Button asChild size="icon" variant="ghost" title="Edit Siswa">
                                                                    <Link href={route('students.edit', student.id)}>
                                                                        <Pencil className="h-4 w-4" />
                                                                    </Link>
                                                                </Button>
                                                                <Button
                                                                    type="button"
                                                                    size="icon"
                                                                    variant="ghost"
                                                                    title="Nonaktifkan & Arsipkan"
                                                                    onClick={() => setArchiveTarget(student)}
                                                                >
                                                                    <Trash2 className="h-4 w-4 text-red-600" />
                                                                </Button>
                                                            </>
                                                        )}
                                                    </div>
                                                </TableCell>
                                            </TableRow>
                                        );
                                    })}
                                </TableBody>
                            </Table>
                        )}

                        <PaginationBar data={students} />
                    </CardContent>
                </Card>
            </div>

            <ConfirmDialog
                open={archiveTarget !== null}
                onOpenChange={(open) => !open && setArchiveTarget(null)}
                title="Nonaktifkan & Arsipkan Siswa?"
                description={`Apakah Anda yakin ingin menonaktifkan dan mengarsipkan data ${archiveTarget?.full_name ?? ''}? Siswa berstatus Lulus atau Pindah dilindungi dari penghapusan.`}
                confirmLabel="Ya, Arsipkan"
                destructive
                processing={processingArchive}
                onConfirm={handleArchive}
            />
        </AppLayout>
    );
}
