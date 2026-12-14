import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Transition } from '@headlessui/react';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { FormEventHandler } from 'react';

interface ProfileProps {
    mustVerifyEmail: boolean;
    status?: string;
    accountSummary?: {
        role: string;
        role_description: string | null;
        education_unit: { code: string; name: string } | null;
    };
}

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Profil Akun',
        href: '/settings/profile',
    },
];

export default function Profile({ mustVerifyEmail, status, accountSummary }: ProfileProps) {
    const { auth } = usePage<SharedData>().props;
    const user = auth.user;

    const { data, setData, patch, errors, processing, recentlySuccessful } = useForm({
        name: user.name,
        username: user.username,
        email: user.email,
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        patch(route('profile.update'));
    };

    const roleLabel = accountSummary?.role ?? user.role_label;
    const unitInfo = accountSummary?.education_unit ?? user.education_unit;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Profil Akun" />

            <SettingsLayout>
                <Card className="rounded-xl border-sky-100 bg-sky-50/40 shadow-xs dark:border-sky-900/50 dark:bg-slate-900/60">
                    <CardHeader className="pb-3">
                        <div className="flex items-center justify-between gap-2">
                            <CardTitle className="flex items-center gap-2 text-base">
                                <ShieldCheck className="h-4 w-4 text-sky-600" />
                                Informasi Peran &amp; Kewenangan
                            </CardTitle>
                            <Badge className="bg-sky-600 text-white hover:bg-sky-700">{roleLabel}</Badge>
                        </div>
                        <CardDescription>
                            Peran dan cakupan unit pendidikan ditetapkan oleh administrator dan tidak dapat diubah sendiri.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-2 text-sm">
                        <div className="flex justify-between border-b border-border/60 pb-2">
                            <span className="text-muted-foreground">Nama Pemilik Akun</span>
                            <span className="font-medium">{user.name}</span>
                        </div>
                        <div className="flex justify-between border-b border-border/60 pb-2">
                            <span className="text-muted-foreground">Peran (Role)</span>
                            <span className="font-medium">{roleLabel}</span>
                        </div>
                        <div className="flex justify-between">
                            <span className="text-muted-foreground">Unit Pendidikan</span>
                            <span className="font-medium">
                                {unitInfo ? `${unitInfo.code} — ${unitInfo.name}` : 'Seluruh Unit Yayasan'}
                            </span>
                        </div>
                    </CardContent>
                </Card>

                <div className="space-y-6">
                    <HeadingSmall
                        title="Informasi Akun"
                        description="Perbarui nama lengkap, username, dan alamat email yang digunakan pada akun Anda."
                    />

                    <form onSubmit={submit} className="space-y-5">
                        <div className="grid gap-2">
                            <Label htmlFor="name">Nama Lengkap</Label>
                            <Input
                                id="name"
                                className="mt-1 block w-full"
                                value={data.name}
                                onChange={(e) => setData('name', e.target.value)}
                                required
                                autoComplete="name"
                                placeholder="Nama lengkap"
                            />
                            <InputError className="mt-1" message={errors.name} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="username">Username</Label>
                            <Input
                                id="username"
                                className="mt-1 block w-full"
                                value={data.username}
                                onChange={(e) => setData('username', e.target.value)}
                                required
                                autoComplete="username"
                                placeholder="Username"
                            />
                            <InputError className="mt-1" message={errors.username} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="email">Alamat Email</Label>
                            <Input
                                id="email"
                                type="email"
                                className="mt-1 block w-full"
                                value={data.email}
                                onChange={(e) => setData('email', e.target.value)}
                                required
                                autoComplete="email"
                                placeholder="Alamat email"
                            />
                            <InputError className="mt-1" message={errors.email} />
                        </div>

                        {mustVerifyEmail && user.email_verified_at === null && (
                            <div>
                                <p className="mt-2 text-sm text-muted-foreground">
                                    Alamat email Anda belum terverifikasi.{' '}
                                    <Link
                                        href={route('verification.send')}
                                        method="post"
                                        as="button"
                                        className="rounded-md text-sm text-sky-700 underline hover:text-sky-900"
                                    >
                                        Kirim ulang tautan verifikasi.
                                    </Link>
                                </p>

                                {status === 'verification-link-sent' && (
                                    <div className="mt-2 text-sm font-medium text-sky-700">
                                        Tautan verifikasi baru telah dikirim ke alamat email Anda.
                                    </div>
                                )}
                            </div>
                        )}

                        <div className="flex items-center gap-4">
                            <Button className="bg-sky-600 text-white hover:bg-sky-700" disabled={processing}>
                                Simpan Perubahan
                            </Button>

                            <Transition
                                show={recentlySuccessful}
                                enter="transition ease-in-out"
                                enterFrom="opacity-0"
                                leave="transition ease-in-out"
                                leaveTo="opacity-0"
                            >
                                <p className="text-sm text-sky-700 dark:text-sky-300">Tersimpan.</p>
                            </Transition>
                        </div>
                    </form>
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
