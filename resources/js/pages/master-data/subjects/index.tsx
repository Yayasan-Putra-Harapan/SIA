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
import { BookOpen, Eye, Pencil, Plus, Power, Search, Trash2 } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface SubjectItem {
    id: number;
    code: string;
    name: string;
    default_kkm: number;
    is_active: boolean;
    teacher_assignments_count: number;
    kkm_histories_count: number;
    education_unit: { id: number; code: string; name: string };
    kkm_histories: Array<{
        id: number;
        kkm: number;
        academic_year: { id: number; name: string; is_active: boolean };
    }>;
}

interface SubjectsIndexProps {
    subjects: PaginatedData<SubjectItem>;
    units: EducationUnitSummary[];
    filters: {
        search: string;
        education_unit_id: string;
        status: string;
    };
    isFoundationAdmin: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Master Data', href: '/master-data/mata-pelajaran' },
    { title: 'Mata Pelajaran & KKM', href: '/master-data/mata-pelajaran' },
];

export default function SubjectsIndex({ subjects, units, filters, isFoundationAdmin }: SubjectsIndexProps) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [unitFilter, setUnitFilter] = useState(filters.education_unit_id || 'all');
    const [status, setStatus] = useState(filters.status || 'all');
    const [deleteTarget, setDeleteTarget] = useState<SubjectItem | null>(null);
    const [deleting, setDeleting] = useState(false);

    const applyFilters = (nextSearch: string, nextUnit: string, nextStatus: string) => {
        router.get(
            route('master-data.subjects.index'),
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

    const handleDelete = () => {
        if (!deleteTarget) return;
        setDeleting(true);
        router.delete(route('master-data.subjects.destroy', deleteTarget.id), {
            preserveScroll: true,
            onFinish: () => {
                setDeleting(false);
                setDeleteTarget(null);
            },
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Mata Pelajaran & KKM - Master Data" />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <FlashBanner />

                <div className="flex flex-col justify-between gap-4 rounded-2xl border border-sky-100 bg-gradient-to-r from-sky-50 via-white to-sky-50/70 p-6 shadow-xs sm:flex-row sm:items-center dark:border-sky-900/50 dark:from-slate-900 dark:via-slate-900">
                    <div className="space-y-1">
                        <h1 className="flex items-center gap-2 text-2xl font-bold text-slate-900 dark:text-slate-100">
                            <BookOpen className="h-6 w-6 text-sky-600" />
                            <span>Mata Pelajaran &amp; KKM</span>
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Kelola mata pelajaran per unit pendidikan beserta nilai KKM dan riwayat KKM per tahun ajaran.
                        </p>
                    </div>
                    <Button asChild className="bg-sky-600 text-white hover:bg-sky-700">
                        <Link href={route('master-data.subjects.create')}>
                            <Plus className="mr-2 h-4 w-4" />
                            Tambah Mata Pelajaran
                        </Link>
                    </Button>
                </div>

                <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                    <CardHeader className="pb-4">
                        <CardTitle className="text-lg">Daftar Mata Pelajaran</CardTitle>
                        <CardDescription>
                            Setiap mata pelajaran dapat memiliki nilai KKM berbeda per unit maupun per tahun ajaran.
                        </CardDescription>

                        <form onSubmit={handleSearch} className="mt-3 grid grid-cols-1 gap-3 md:grid-cols-4">
                            <div className="relative md:col-span-2">
                                <Search className="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="Cari kode atau nama mata pelajaran..."
                                    className="pl-9"
                                />
                            </div>

                            {isFoundationAdmin && (
                                <Select
                                    value={unitFilter}
                                    onValueChange={(val) => {
                                        setUnitFilter(val);
                                        applyFilters(search, val, status);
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

                            <div className="flex gap-2">
                                <Select
                                    value={status}
                                    onValueChange={(val) => {
                                        setStatus(val);
                                        applyFilters(search, unitFilter, val);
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
                        {subjects.data.length === 0 ? (
                            <div className="rounded-xl border border-dashed border-sky-200 bg-sky-50/40 p-10 text-center text-sm text-muted-foreground dark:border-sky-900 dark:bg-slate-900/40">
                                Belum ada data mata pelajaran yang sesuai dengan filter.
                            </div>
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Kode</TableHead>
                                        <TableHead>Nama Mata Pelajaran</TableHead>
                                        <TableHead>Unit Pendidikan</TableHead>
                                        <TableHead>KKM Default</TableHead>
                                        <TableHead>Riwayat KKM</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead className="text-right">Aksi</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {subjects.data.map((subject) => (
                                        <TableRow key={subject.id}>
                                            <TableCell className="font-mono text-xs font-semibold text-sky-700 dark:text-sky-300">
                                                {subject.code}
                                            </TableCell>
                                            <TableCell className="font-medium">{subject.name}</TableCell>
                                            <TableCell>
                                                <Badge variant="outline">{subject.education_unit.code}</Badge>
                                            </TableCell>
                                            <TableCell>
                                                <Badge variant="secondary" className="font-semibold">
                                                    {subject.default_kkm}
                                                </Badge>
                                            </TableCell>
                                            <TableCell className="text-xs text-muted-foreground">
                                                {subject.kkm_histories.length > 0
                                                    ? subject.kkm_histories
                                                          .slice(0, 2)
                                                          .map((h) => `${h.academic_year.name}: ${h.kkm}`)
                                                          .join(' • ')
                                                    : 'Belum diatur per tahun'}
                                            </TableCell>
                                            <TableCell>
                                                <StatusBadge active={subject.is_active} />
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <div className="flex justify-end gap-1">
                                                    <Button asChild size="icon" variant="ghost" title="Detail & Atur KKM">
                                                        <Link href={route('master-data.subjects.show', subject.id)}>
                                                            <Eye className="h-4 w-4" />
                                                        </Link>
                                                    </Button>
                                                    <Button asChild size="icon" variant="ghost" title="Edit Mata Pelajaran">
                                                        <Link href={route('master-data.subjects.edit', subject.id)}>
                                                            <Pencil className="h-4 w-4" />
                                                        </Link>
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="icon"
                                                        variant="ghost"
                                                        title={subject.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                                                        onClick={() =>
                                                            router.patch(route('master-data.subjects.toggle-active', subject.id))
                                                        }
                                                    >
                                                        <Power className="h-4 w-4 text-sky-600" />
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="icon"
                                                        variant="ghost"
                                                        title="Hapus Mata Pelajaran"
                                                        onClick={() => setDeleteTarget(subject)}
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

                        <PaginationBar data={subjects} />
                    </CardContent>
                </Card>
            </div>

            <ConfirmDialog
                open={deleteTarget !== null}
                onOpenChange={(open) => !open && setDeleteTarget(null)}
                title="Hapus Mata Pelajaran?"
                description={`Apakah Anda yakin ingin menghapus ${deleteTarget?.name ?? ''}? Mata pelajaran yang sudah digunakan pada penugasan guru atau riwayat KKM tidak dapat dihapus.`}
                confirmLabel="Hapus"
                destructive
                processing={deleting}
                onConfirm={handleDelete}
            />
        </AppLayout>
    );
}
