import AppLogoIcon from '@/components/app-logo-icon';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft, ShieldAlert } from 'lucide-react';

interface ForbiddenProps {
    status?: number;
    message?: string;
}

export default function Forbidden({ status = 403, message }: ForbiddenProps) {
    const { auth } = usePage<SharedData>().props;
    const backHref = auth.user ? route('dashboard') : route('home');

    return (
        <>
            <Head title="403 - Akses Ditolak" />

            <div className="flex min-h-screen items-center justify-center bg-gradient-to-b from-sky-50 via-white to-sky-50/60 px-4 py-12 dark:from-slate-950 dark:via-slate-900 dark:to-slate-950">
                <Card className="w-full max-w-lg rounded-2xl border-sky-100 text-center shadow-sm dark:border-sky-900/50">
                    <CardHeader className="space-y-4 pb-3">
                        <div className="mx-auto flex h-14 w-14 items-center justify-center rounded-xl bg-white p-1.5 shadow-xs ring-1 ring-sky-200 dark:bg-slate-900 dark:ring-sky-800">
                            <AppLogoIcon className="h-10 w-10 object-contain" />
                        </div>

                        <div className="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-red-50 text-red-600 dark:bg-red-950/60 dark:text-red-400">
                            <ShieldAlert className="h-6 w-6" />
                        </div>

                        <div className="space-y-1">
                            <p className="text-xs font-semibold tracking-wider text-sky-700 uppercase dark:text-sky-300">
                                Kode Status {status}
                            </p>
                            <CardTitle className="text-2xl font-bold text-slate-900 dark:text-slate-100">
                                Akses Ditolak
                            </CardTitle>
                            <CardDescription className="pt-1 text-sm leading-relaxed">
                                {message || 'Anda tidak memiliki hak akses untuk membuka halaman atau data ini.'}
                            </CardDescription>
                        </div>
                    </CardHeader>

                    <CardContent className="space-y-4 pt-2">
                        {auth.user && (
                            <div className="rounded-lg bg-sky-50/80 px-3.5 py-2.5 text-xs text-muted-foreground dark:bg-slate-800/70">
                                Login saat ini sebagai <strong className="text-foreground">{auth.user.name}</strong> (
                                {auth.user.role_label})
                            </div>
                        )}

                        <Button asChild className="bg-sky-600 text-white hover:bg-sky-700">
                            <Link href={backHref}>
                                <ArrowLeft className="mr-2 h-4 w-4" />
                                <span>{auth.user ? 'Kembali ke Dashboard Saya' : 'Kembali ke Beranda'}</span>
                            </Link>
                        </Button>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}
