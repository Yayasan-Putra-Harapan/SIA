import { ClientPagination, useClientPagination } from '@/components/client-pagination';
import { RoleHeroBanner } from '@/components/dashboard/role-ui';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useMemo, useState } from 'react';

interface UserRow {
    id: number;
    name: string;
    username: string;
    email: string;
    is_active: boolean;
    role: { id: number; name: string; display_name: string } | null;
    education_unit: { id: number; code: string; name: string } | null;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard Admin Yayasan', href: '/admin-yayasan/dashboard' },
    { title: 'Pengguna & Peran', href: '/admin-yayasan/pengguna' },
];

export default function AdminYayasanUsers({ users }: { users: UserRow[] }) {
    const [search, setSearch] = useState('');
    const [roleFilter, setRoleFilter] = useState('all');

    const roles = useMemo(() => {
        const map = new Map<string, string>();
        users.forEach((u) => {
            if (u.role) {
                map.set(u.role.name, u.role.display_name);
            }
        });
        return Array.from(map.entries()).map(([name, displayName]) => ({ name, displayName }));
    }, [users]);

    const filteredUsers = useMemo(() => {
        const q = search.trim().toLowerCase();
        return users.filter((u) => {
            if (roleFilter !== 'all' && u.role?.name !== roleFilter) {
                return false;
            }
            if (!q) return true;
            return (
                u.name.toLowerCase().includes(q) ||
                u.username.toLowerCase().includes(q) ||
                u.email.toLowerCase().includes(q) ||
                (u.education_unit?.name ?? '').toLowerCase().includes(q)
            );
        });
    }, [users, search, roleFilter]);

    const userPagination = useClientPagination(filteredUsers, 15);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Pengguna & Peran - Admin Yayasan" />

            <div className="flex flex-1 flex-col gap-5 p-4 sm:gap-6 md:p-6">
                <RoleHeroBanner
                    badges={
                        <Badge className="border-0 bg-white/20 text-white backdrop-blur-xs">
                            {users.length} Pengguna Terdaftar
                        </Badge>
                    }
                    title="Daftar Akun Pengguna Sistem"
                    description="Pemantauan akun terdaftar beserta peran dan cakupan unit pendidikan di lingkungan Yayasan Pendidikan Putra Harapan."
                />

                <Card className="rounded-xl border-[#DDF4FF] bg-white shadow-xs dark:border-sky-900/50 dark:bg-slate-900">
                    <CardHeader className="space-y-3 pb-4">
                        <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <CardTitle className="text-lg text-[#12618F] dark:text-sky-200">
                                    Direktori Akun &amp; Peran
                                </CardTitle>
                                <CardDescription>
                                    Menampilkan {filteredUsers.length} dari {users.length} akun pengguna lintas unit.
                                </CardDescription>
                            </div>
                            <div className="relative w-full sm:w-72">
                                <Search className="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="Cari nama, username, email..."
                                    className="pl-9"
                                />
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center gap-1.5">
                            <Button
                                type="button"
                                size="sm"
                                variant={roleFilter === 'all' ? 'default' : 'outline'}
                                onClick={() => setRoleFilter('all')}
                                className={`h-7 rounded-lg text-xs ${
                                    roleFilter === 'all' ? 'bg-[#12618F] text-white' : 'border-[#DDF4FF]'
                                }`}
                            >
                                Semua ({users.length})
                            </Button>
                            {roles.map((r) => {
                                const count = users.filter((u) => u.role?.name === r.name).length;
                                const active = roleFilter === r.name;
                                return (
                                    <Button
                                        key={r.name}
                                        type="button"
                                        size="sm"
                                        variant={active ? 'default' : 'outline'}
                                        onClick={() => setRoleFilter(r.name)}
                                        className={`h-7 rounded-lg text-xs ${
                                            active ? 'bg-[#08A9E8] text-white' : 'border-[#DDF4FF]'
                                        }`}
                                    >
                                        {r.displayName} ({count})
                                    </Button>
                                );
                            })}
                        </div>
                    </CardHeader>
                    <CardContent>
                        {filteredUsers.length === 0 ? (
                            <div className="rounded-xl border border-dashed border-[#DDF4FF] bg-[#F4FAFD] p-8 text-center text-sm text-muted-foreground">
                                Tidak ada pengguna yang cocok dengan pencarian atau peran ini.
                            </div>
                        ) : (
                            <div className="overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow className="bg-[#DDF4FF]/60">
                                            <TableHead>Nama</TableHead>
                                            <TableHead>Username</TableHead>
                                            <TableHead>Email</TableHead>
                                            <TableHead>Peran</TableHead>
                                            <TableHead>Unit Pendidikan</TableHead>
                                            <TableHead>Status</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {userPagination.pageItems.map((user) => (
                                            <TableRow key={user.id}>
                                                <TableCell className="font-medium">{user.name}</TableCell>
                                                <TableCell className="font-mono text-xs">{user.username}</TableCell>
                                                <TableCell className="text-xs">{user.email}</TableCell>
                                                <TableCell>
                                                    <Badge variant="secondary">
                                                        {user.role?.display_name ?? 'Belum Ditetapkan'}
                                                    </Badge>
                                                </TableCell>
                                                <TableCell className="text-xs">
                                                    {user.education_unit ? user.education_unit.name : 'Seluruh Unit Yayasan'}
                                                </TableCell>
                                                <TableCell>
                                                    <Badge variant={user.is_active ? 'default' : 'destructive'}>
                                                        {user.is_active ? 'Aktif' : 'Nonaktif'}
                                                    </Badge>
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                                <ClientPagination
                                    page={userPagination.page}
                                    totalPages={userPagination.totalPages}
                                    totalItems={userPagination.totalItems}
                                    startItem={userPagination.startItem}
                                    endItem={userPagination.endItem}
                                    pageSize={userPagination.pageSize}
                                    onPageChange={userPagination.setPage}
                                    onPageSizeChange={userPagination.setPageSize}
                                    unitLabel="akun"
                                />
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
