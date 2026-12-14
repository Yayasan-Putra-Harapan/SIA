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
import { Eye, Pencil, Plus, Power, Search, Trash2, UserCheck } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface TeacherItem {
    id: number;
    full_name: string;
    nip: string | null;
    nuptk: string | null;
    phone: string | null;
    email: string | null;
    is_active: boolean;
    education_unit: { id: number; code: string; name: string };
    user: { id: number; username: string; email: string } | null;
}

interface TeachersIndexProps {
    teachers: PaginatedData<TeacherItem>;
    units: EducationUnitSummary[];
    filters: {
        search: string;
        education_unit_id: string;
        status: string;
    };
    isFoundationAdmin: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Master Data', href: '/master-data/guru' },
    { title: 'Data Guru', href: '/master-data/guru' },
];

export default function TeachersIndex({ teachers, units, filters, isFoundationAdmin }: TeachersIndexProps) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [unitFilter, setUnitFilter] = useState(filters.education_unit_id || 'all');
    const [status, setStatus] = useState(filters.status || 'all');
    const [deleteTarget, setDeleteTarget] = useState<TeacherItem | null>(null);
    const [deleting, setDeleting] = useState(false);

    const applyFilters = (nextSearch: string, nextUnit: string, nextStatus: string) => {
        router.get(
            route('master-data.teachers.index'),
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
        router.delete(route('master-data.teachers.destroy', deleteTarget.id), {
            preserveScroll: true,
            onFinish: () => {
                setDeleting(false);
                setDeleteTarget(null);
            },
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Data Guru - Master Data" />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <FlashBanner />

                <div className="flex flex-col justify-between gap-4 rounded-2xl border border-sky-100 bg-gradient-to-r from-sky-50 via-white to-sky-50/70 p-6 shadow-xs sm:flex-row sm:items-center dark:border-sky-900/50 dark:from-slate-900 dark:via-slate-900">
                    <div className="space-y-1">
                        <h1 className="flex items-center gap-2 text-2xl font-bold text-slate-900 dark:text-slate-100">
                            <UserCheck className="h-6 w-6 text-sky-600" />
                            <span>Data Guru</span>
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Kelola data induk guru serta keterkaitan dengan unit pendidikan dan akun login guru.
                        </p>
                    </div>
                    <Button asChild className="bg-sky-600 text-white hover:bg-sky-700">
                        <Link href={route('master-data.teachers.create')}>
                            <Plus className="mr-2 h-4 w-4" />
                            Tambah Guru
                        </Link>
                    </Button>
                </div>

                <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                    <CardHeader className="pb-4">
                        <CardTitle className="text-lg">Daftar Guru</CardTitle>
                        <CardDescription>Cari guru berdasarkan nama lengkap, NIP, NUPTK, atau email.</CardDescription>

                        <form onSubmit={handleSearch} className="mt-3 grid grid-cols-1 gap-3 md:grid-cols-4">
                            <div className="relative md:col-span-2">
                                <Search className="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="Cari nama guru atau NIP..."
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
                        {teachers.data.length === 0 ? (
                            <div className="rounded-xl border border-dashed border-sky-200 bg-sky-50/40 p-10 text-center text-sm text-muted-foreground dark:border-sky-900 dark:bg-slate-900/40">
                                Belum ada data guru yang sesuai dengan filter.
                            </div>
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Nama Lengkap</TableHead>
                                        <TableHead>NIP / NUPTK</TableHead>
                                        <TableHead>Unit Pendidikan</TableHead>
                                        <TableHead>Kontak</TableHead>
                                        <TableHead>Akun Login</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead className="text-right">Aksi</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {teachers.data.map((teacher) => (
                                        <TableRow key={teacher.id}>
                                            <TableCell className="font-medium">{teacher.full_name}</TableCell>
                                            <TableCell className="text-xs">
                                                <div>NIP: {teacher.nip || '-'}</div>
                                                <div className="text-muted-foreground">NUPTK: {teacher.nuptk || '-'}</div>
                                            </TableCell>
                                            <TableCell>
                                                <Badge variant="outline">{teacher.education_unit.code}</Badge>
                                            </TableCell>
                                            <TableCell className="text-xs">
                                                <div>{teacher.phone || '-'}</div>
                                                <div className="text-muted-foreground">{teacher.email || '-'}</div>
                                            </TableCell>
                                            <TableCell>
                                                {teacher.user ? (
                                                    <Badge variant="secondary" className="font-mono text-xs">
                                                        {teacher.user.username}
                                                    </Badge>
                                                ) : (
                                                    <span className="text-xs text-muted-foreground">Belum ditautkan</span>
                                                )}
                                            </TableCell>
                                            <TableCell>
                                                <StatusBadge active={teacher.is_active} />
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <div className="flex justify-end gap-1">
                                                    <Button asChild size="icon" variant="ghost" title="Detail Guru">
                                                        <Link href={route('master-data.teachers.show', teacher.id)}>
                                                            <Eye className="h-4 w-4" />
                                                        </Link>
                                                    </Button>
                                                    <Button asChild size="icon" variant="ghost" title="Edit Guru">
                                                        <Link href={route('master-data.teachers.edit', teacher.id)}>
                                                            <Pencil className="h-4 w-4" />
                                                        </Link>
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="icon"
                                                        variant="ghost"
                                                        title={teacher.is_active ? 'Nonaktifkan Guru' : 'Aktifkan Guru'}
                                                        onClick={() =>
                                                            router.patch(route('master-data.teachers.toggle-active', teacher.id))
                                                        }
                                                    >
                                                        <Power className="h-4 w-4 text-sky-600" />
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="icon"
                                                        variant="ghost"
                                                        title="Hapus Guru"
                                                        onClick={() => setDeleteTarget(teacher)}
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

                        <PaginationBar data={teachers} />
                    </CardContent>
                </Card>
            </div>

            <ConfirmDialog
                open={deleteTarget !== null}
                onOpenChange={(open) => !open && setDeleteTarget(null)}
                title="Hapus Data Guru?"
                description={`Apakah Anda yakin ingin menghapus data guru ${deleteTarget?.full_name ?? ''}? Guru yang masih menjadi wali kelas atau memiliki penugasan mengajar tidak dapat dihapus.`}
                confirmLabel="Hapus"
                destructive
                processing={deleting}
                onConfirm={handleDelete}
            />
        </AppLayout>
    );
}
