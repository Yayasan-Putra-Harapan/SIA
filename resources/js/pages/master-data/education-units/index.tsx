import { RoleHeroBanner } from '@/components/dashboard/role-ui';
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
import { Building2, Eye, Pencil, Plus, Power, Search } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface UnitsIndexProps {
    units: PaginatedData<EducationUnitSummary>;
    filters: {
        search: string;
        level: string;
        status: string;
    };
    canCreate: boolean;
    isFoundationAdmin: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Master Data', href: '/master-data/unit-pendidikan' },
    { title: 'Unit Pendidikan', href: '/master-data/unit-pendidikan' },
];

export default function EducationUnitsIndex({ units, filters, canCreate, isFoundationAdmin }: UnitsIndexProps) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [level, setLevel] = useState(filters.level || 'all');
    const [status, setStatus] = useState(filters.status || 'all');
    const [toggleTarget, setToggleTarget] = useState<EducationUnitSummary | null>(null);
    const [processingToggle, setProcessingToggle] = useState(false);

    const applyFilters = (nextSearch: string, nextLevel: string, nextStatus: string) => {
        router.get(
            route('master-data.education-units.index'),
            {
                search: nextSearch || undefined,
                level: nextLevel !== 'all' ? nextLevel : undefined,
                status: nextStatus !== 'all' ? nextStatus : undefined,
            },
            { preserveState: true, replace: true }
        );
    };

    const handleSearch = (e: FormEvent) => {
        e.preventDefault();
        applyFilters(search, level, status);
    };

    const handleToggleActive = () => {
        if (!toggleTarget) return;
        setProcessingToggle(true);
        router.patch(
            route('master-data.education-units.toggle-active', toggleTarget.id),
            {},
            {
                preserveScroll: true,
                onFinish: () => {
                    setProcessingToggle(false);
                    setToggleTarget(null);
                },
            }
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Unit Pendidikan - Master Data" />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <FlashBanner />

                <RoleHeroBanner
                    badges={
                        <Badge className="flex items-center gap-1.5 border-0 bg-white/20 text-white backdrop-blur-xs">
                            <Building2 className="h-3.5 w-3.5" />
                            <span>Master Data</span>
                        </Badge>
                    }
                    title="Unit Pendidikan"
                    description={
                        isFoundationAdmin
                            ? 'Kelola seluruh unit pendidikan Yayasan Putra Harapan (KB, TK, SD, SMP, SMA, dan Boarding School).'
                            : 'Informasi unit pendidikan yang menjadi tanggung jawab Anda.'
                    }
                    actions={
                        canCreate ? (
                            <Button
                                asChild
                                className="w-full rounded-xl border border-white/25 bg-[#08A9E8] text-white shadow-sm hover:bg-[#0694cc] sm:w-auto"
                            >
                                <Link href={route('master-data.education-units.create')}>
                                    <Plus className="mr-2 h-4 w-4" />
                                    Tambah Unit Pendidikan
                                </Link>
                            </Button>
                        ) : undefined
                    }
                />

                <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                    <CardHeader className="pb-4">
                        <CardTitle className="text-lg">Daftar Unit Pendidikan</CardTitle>
                        <CardDescription>Gunakan pencarian dan filter untuk menelusuri unit pendidikan.</CardDescription>

                        <form onSubmit={handleSearch} className="mt-3 grid grid-cols-1 gap-3 md:grid-cols-4">
                            <div className="relative md:col-span-2">
                                <Search className="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="Cari nama, kode, atau alamat unit..."
                                    className="pl-9"
                                />
                            </div>

                            <Select
                                value={level}
                                onValueChange={(val) => {
                                    setLevel(val);
                                    applyFilters(search, val, status);
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Semua Jenjang" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Semua Jenjang</SelectItem>
                                    <SelectItem value="kb">KB</SelectItem>
                                    <SelectItem value="tk">TK</SelectItem>
                                    <SelectItem value="sd">SD</SelectItem>
                                    <SelectItem value="smp">SMP</SelectItem>
                                    <SelectItem value="sma">SMA</SelectItem>
                                    <SelectItem value="boarding">Boarding School</SelectItem>
                                </SelectContent>
                            </Select>

                            <div className="flex gap-2">
                                <Select
                                    value={status}
                                    onValueChange={(val) => {
                                        setStatus(val);
                                        applyFilters(search, level, val);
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
                        {units.data.length === 0 ? (
                            <div className="rounded-xl border border-dashed border-sky-200 bg-sky-50/40 p-10 text-center text-sm text-muted-foreground dark:border-sky-900 dark:bg-slate-900/40">
                                Belum ada unit pendidikan yang sesuai dengan filter.
                            </div>
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Kode</TableHead>
                                        <TableHead>Nama Unit Pendidikan</TableHead>
                                        <TableHead>Jenjang</TableHead>
                                        <TableHead>Telepon / Alamat</TableHead>
                                        <TableHead>AHP</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead className="text-right">Aksi</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {units.data.map((unit) => (
                                        <TableRow key={unit.id}>
                                            <TableCell className="font-semibold text-sky-700 dark:text-sky-300">
                                                {unit.code}
                                            </TableCell>
                                            <TableCell>
                                                <div className="font-medium">{unit.name}</div>
                                                <div className="text-xs text-muted-foreground">
                                                    Guru: {unit.teachers_count ?? 0} • Kelas: {unit.classrooms_count ?? 0} • Mapel: {unit.subjects_count ?? 0}
                                                </div>
                                            </TableCell>
                                            <TableCell className="uppercase">{unit.level}</TableCell>
                                            <TableCell className="max-w-xs text-xs text-muted-foreground">
                                                <div>{unit.phone || '-'}</div>
                                                <div className="truncate">{unit.address || '-'}</div>
                                            </TableCell>
                                            <TableCell>
                                                <Badge variant={unit.has_risk_analysis ? 'secondary' : 'outline'}>
                                                    {unit.has_risk_analysis ? 'Didukung' : 'Non-AHP'}
                                                </Badge>
                                            </TableCell>
                                            <TableCell>
                                                <StatusBadge active={Boolean(unit.is_active)} />
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <div className="flex justify-end gap-1.5">
                                                    <Button asChild size="icon" variant="ghost" title="Detail Unit">
                                                        <Link href={route('master-data.education-units.show', unit.id)}>
                                                            <Eye className="h-4 w-4" />
                                                        </Link>
                                                    </Button>
                                                    <Button asChild size="icon" variant="ghost" title="Edit Unit">
                                                        <Link href={route('master-data.education-units.edit', unit.id)}>
                                                            <Pencil className="h-4 w-4" />
                                                        </Link>
                                                    </Button>
                                                    {isFoundationAdmin && (
                                                        <Button
                                                            type="button"
                                                            size="icon"
                                                            variant="ghost"
                                                            title={unit.is_active ? 'Nonaktifkan Unit' : 'Aktifkan Unit'}
                                                            onClick={() => setToggleTarget(unit)}
                                                        >
                                                            <Power className="h-4 w-4 text-sky-600" />
                                                        </Button>
                                                    )}
                                                </div>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}

                        <PaginationBar data={units} />
                    </CardContent>
                </Card>
            </div>

            <ConfirmDialog
                open={toggleTarget !== null}
                onOpenChange={(open) => !open && setToggleTarget(null)}
                title={toggleTarget?.is_active ? 'Nonaktifkan Unit Pendidikan?' : 'Aktifkan Unit Pendidikan?'}
                description={`Apakah Anda yakin ingin ${toggleTarget?.is_active ? 'menonaktifkan' : 'mengaktifkan'} ${toggleTarget?.name ?? ''}?`}
                confirmLabel={toggleTarget?.is_active ? 'Ya, Nonaktifkan' : 'Ya, Aktifkan'}
                processing={processingToggle}
                onConfirm={handleToggleActive}
            />
        </AppLayout>
    );
}
