import { RoleHeroBanner } from '@/components/dashboard/role-ui';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';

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

                <Card>
                    <CardHeader>
                        <CardTitle className="text-lg text-[#12618F] dark:text-sky-200">
                            Direktori Akun &amp; Peran
                        </CardTitle>
                        <CardDescription>
                            Tabel pengguna lintas unit beserta status aktivasi akun.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Nama</TableHead>
                                    <TableHead>Username</TableHead>
                                    <TableHead>Email</TableHead>
                                    <TableHead>Peran</TableHead>
                                    <TableHead>Unit Pendidikan</TableHead>
                                    <TableHead>Status</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {users.map((user) => (
                                    <TableRow key={user.id}>
                                        <TableCell className="font-medium">{user.name}</TableCell>
                                        <TableCell className="font-mono text-xs">{user.username}</TableCell>
                                        <TableCell>{user.email}</TableCell>
                                        <TableCell>
                                            <Badge variant="secondary">
                                                {user.role?.display_name ?? 'Belum Ditetapkan'}
                                            </Badge>
                                        </TableCell>
                                        <TableCell>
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
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
