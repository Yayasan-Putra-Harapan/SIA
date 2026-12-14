import AppLogoIcon from '@/components/app-logo-icon';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Separator } from '@/components/ui/separator';
import { type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    BarChart3,
    BookOpen,
    Building2,
    Info,
    Menu,
    ShieldCheck,
    Users,
} from 'lucide-react';

const fiturUtama = [
    {
        title: 'Sistem Informasi Akademik',
        description:
            'Pengelolaan data akademik siswa, catatan pembelajaran, dan pemantauan perkembangan hasil belajar secara terpusat dan terstruktur.',
        badge: 'Akademik',
        icon: BookOpen,
    },
    {
        title: 'Pengelolaan Alumni',
        description:
            'Pendataan lulusan dan penelusuran informasi alumni untuk menjaga keterhubungan berkelanjutan antara sekolah dan para alumni.',
        badge: 'Alumni',
        icon: Users,
    },
    {
        title: 'Analisis Risiko Prestasi Akademik',
        description:
            'Dukungan deteksi dini potensi penurunan prestasi akademik siswa melalui pembobotan Analytical Hierarchy Process (AHP) dan Risk Scoring.',
        badge: 'AHP & Risk Scoring',
        icon: BarChart3,
    },
];

export default function Welcome() {
    const { auth } = usePage<SharedData>().props;

    return (
        <>
            <Head title="Beranda - Sistem Informasi Akademik dan Alumni" />

            <div className="flex min-h-screen flex-col bg-background text-foreground">
                {/* Header / Navbar */}
                <header className="sticky top-0 z-40 border-b border-border/80 bg-background/95 backdrop-blur-sm">
                    <div className="mx-auto flex h-16 max-w-6xl items-center justify-between px-4 sm:px-6 lg:px-8">
                        <Link href={route('home')} className="flex items-center gap-3">
                            <div className="flex h-10 w-10 items-center justify-center rounded-xl bg-white p-1 shadow-xs ring-1 ring-sky-200 dark:bg-slate-900 dark:ring-sky-800">
                                <AppLogoIcon className="h-8 w-8 object-contain" />
                            </div>
                            <div className="flex flex-col">
                                <span className="text-sm font-semibold tracking-tight text-slate-900 sm:text-base dark:text-slate-100">
                                    Sistem Akademik &amp; Alumni
                                </span>
                                <span className="text-xs text-sky-700 dark:text-sky-300">
                                    Yayasan Pendidikan Putra Harapan Purwokerto
                                </span>
                            </div>
                        </Link>

                        {/* Desktop Navigation */}
                        <nav className="hidden items-center gap-6 md:flex">
                            <a
                                href="#beranda"
                                className="text-sm font-medium text-muted-foreground transition-colors hover:text-sky-700 dark:hover:text-sky-300"
                            >
                                Beranda
                            </a>
                            <a
                                href="#fitur"
                                className="text-sm font-medium text-muted-foreground transition-colors hover:text-sky-700 dark:hover:text-sky-300"
                            >
                                Fitur Utama
                            </a>
                            <a
                                href="#tentang"
                                className="text-sm font-medium text-muted-foreground transition-colors hover:text-sky-700 dark:hover:text-sky-300"
                            >
                                Tentang Sistem
                            </a>
                            <Separator orientation="vertical" className="h-5" />
                            {auth.user ? (
                                <Button asChild size="sm" className="bg-sky-600 text-white hover:bg-sky-700">
                                    <Link href={route('dashboard')}>Dashboard</Link>
                                </Button>
                            ) : (
                                <Button asChild size="sm" className="bg-sky-600 text-white hover:bg-sky-700">
                                    <Link href={route('login')}>Masuk ke Sistem</Link>
                                </Button>
                            )}
                        </nav>

                        {/* Mobile Navigation */}
                        <div className="md:hidden">
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button variant="outline" size="icon" aria-label="Buka menu navigasi">
                                        <Menu className="h-5 w-5" />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end" className="w-52">
                                    <DropdownMenuItem asChild>
                                        <a href="#beranda">Beranda</a>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem asChild>
                                        <a href="#fitur">Fitur Utama</a>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem asChild>
                                        <a href="#tentang">Tentang Sistem</a>
                                    </DropdownMenuItem>
                                    <DropdownMenuSeparator />
                                    {auth.user ? (
                                        <DropdownMenuItem asChild>
                                            <Link href={route('dashboard')}>Dashboard</Link>
                                        </DropdownMenuItem>
                                    ) : (
                                        <DropdownMenuItem asChild>
                                            <Link href={route('login')}>Masuk ke Sistem</Link>
                                        </DropdownMenuItem>
                                    )}
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </div>
                    </div>
                </header>

                <main className="flex-1">
                    {/* Hero Section */}
                    <section
                        id="beranda"
                        className="relative overflow-hidden border-b border-sky-100 bg-gradient-to-b from-sky-50/90 via-background to-background dark:border-sky-900/40 dark:from-sky-950/30"
                    >
                        <div className="mx-auto max-w-6xl px-4 py-16 sm:px-6 sm:py-24 lg:px-8">
                            <div className="mx-auto max-w-3xl text-center">
                                <Badge
                                    variant="secondary"
                                    className="mb-5 border border-sky-200 bg-sky-50 px-3 py-1 text-sky-800 dark:border-sky-800 dark:bg-sky-950/60 dark:text-sky-300"
                                >
                                    <Building2 className="mr-1.5 h-3.5 w-3.5" />
                                    Yayasan Pendidikan Putra Harapan Purwokerto
                                </Badge>

                                <h1 className="text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl lg:text-5xl dark:text-slate-100">
                                    Sistem Informasi Akademik dan Alumni
                                </h1>

                                <p className="mt-5 text-base leading-relaxed text-muted-foreground sm:text-lg">
                                    Platform terpadu untuk mendukung pengelolaan informasi akademik siswa,
                                    pendataan alumni, serta analisis risiko penurunan prestasi akademik
                                    menggunakan metode <span className="font-medium text-foreground">Analytical Hierarchy Process (AHP)</span>{' '}
                                    dan <span className="font-medium text-foreground">Risk Scoring</span>.
                                </p>

                                <div className="mt-8 flex flex-col items-center justify-center gap-3 sm:flex-row">
                                    <Button
                                        asChild
                                        size="lg"
                                        className="w-full bg-sky-600 text-white shadow-xs hover:bg-sky-700 sm:w-auto"
                                    >
                                        <Link href={auth.user ? route('dashboard') : route('login')}>
                                            {auth.user ? 'Buka Dashboard' : 'Masuk ke Portal'}
                                            <ArrowRight className="ml-2 h-4 w-4" />
                                        </Link>
                                    </Button>

                                    <Dialog>
                                        <DialogTrigger asChild>
                                            <Button variant="outline" size="lg" className="w-full border-sky-200 bg-white/80 hover:bg-sky-50 sm:w-auto dark:border-sky-800 dark:bg-slate-900">
                                                <Info className="mr-2 h-4 w-4 text-sky-600" />
                                                Tentang Metode Analisis
                                            </Button>
                                        </DialogTrigger>
                                        <DialogContent className="sm:max-w-lg">
                                            <DialogHeader>
                                                <DialogTitle>Pendekatan AHP dan Risk Scoring</DialogTitle>
                                                <DialogDescription>
                                                    Gambaran konsep analisis risiko penurunan prestasi akademik yang akan
                                                    diimplementasikan pada sistem.
                                                </DialogDescription>
                                            </DialogHeader>
                                            <div className="space-y-3 text-sm leading-relaxed text-muted-foreground">
                                                <p>
                                                    <strong className="text-foreground">Analytical Hierarchy Process (AHP)</strong>{' '}
                                                    digunakan untuk menentukan bobot prioritas dari berbagai kriteria faktor
                                                    akademik maupun non-akademik secara terukur dan konsisten.
                                                </p>
                                                <p>
                                                    <strong className="text-foreground">Risk Scoring</strong> kemudian
                                                    mengolah hasil pembobotan tersebut untuk memetakan tingkat risiko
                                                    penurunan prestasi siswa sehingga sekolah dapat melakukan pendampingan
                                                    lebih dini.
                                                </p>
                                            </div>
                                        </DialogContent>
                                    </Dialog>
                                </div>
                            </div>
                        </div>
                    </section>

                    {/* Features Section */}
                    <section id="fitur" className="mx-auto max-w-6xl px-4 py-16 sm:px-6 lg:px-8">
                        <div className="mx-auto max-w-2xl text-center">
                            <h2 className="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl dark:text-slate-100">
                                Pilar Layanan Sistem
                            </h2>
                            <p className="mt-3 text-sm text-muted-foreground sm:text-base">
                                Tiga fokus utama yang dirancang untuk mendukung tata kelola pendidikan dan
                                pendampingan akademik di lingkungan Yayasan Pendidikan Putra Harapan Purwokerto.
                            </p>
                        </div>

                        <div className="mt-10 grid grid-cols-1 gap-6 md:grid-cols-3">
                            {fiturUtama.map((fitur) => {
                                const IconComponent = fitur.icon;
                                return (
                                    <Card
                                        key={fitur.title}
                                        className="flex flex-col justify-between rounded-xl border-sky-100 shadow-xs transition-shadow hover:shadow-md dark:border-sky-900/50"
                                    >
                                        <CardHeader>
                                            <div className="mb-3 flex items-center justify-between">
                                                <div className="flex h-11 w-11 items-center justify-center rounded-xl bg-sky-100 text-sky-700 dark:bg-sky-950 dark:text-sky-300">
                                                    <IconComponent className="h-5 w-5" />
                                                </div>
                                                <Badge variant="outline" className="border-sky-200 text-sky-800 dark:border-sky-800 dark:text-sky-300">
                                                    {fitur.badge}
                                                </Badge>
                                            </div>
                                            <CardTitle className="text-lg text-slate-900 dark:text-slate-100">{fitur.title}</CardTitle>
                                            <CardDescription className="pt-1 text-sm leading-relaxed">
                                                {fitur.description}
                                            </CardDescription>
                                        </CardHeader>
                                    </Card>
                                );
                            })}
                        </div>
                    </section>

                    {/* About / Context Section */}
                    <section id="tentang" className="border-t border-sky-100 bg-sky-50/40 dark:border-sky-900/40 dark:bg-slate-900/40">
                        <div className="mx-auto max-w-6xl px-4 py-14 sm:px-6 lg:px-8">
                            <Card className="rounded-xl border-sky-100 shadow-xs dark:border-sky-900/50">
                                <CardContent className="flex flex-col items-start justify-between gap-6 p-6 sm:p-8 md:flex-row md:items-center">
                                    <div className="space-y-2">
                                        <div className="flex items-center gap-2 text-sm font-medium text-sky-700 dark:text-sky-400">
                                            <ShieldCheck className="h-4 w-4" />
                                            <span>Terintegrasi di Seluruh Unit Pendidikan</span>
                                        </div>
                                        <h3 className="text-xl font-semibold tracking-tight text-slate-900 dark:text-slate-100">
                                            Yayasan Pendidikan Putra Harapan Purwokerto
                                        </h3>
                                        <p className="max-w-2xl text-sm leading-relaxed text-muted-foreground">
                                            Meliputi unit KB, TK, SD, SMP, SMA, dan Boarding School untuk memantau
                                            perkembangan akademik siswa secara lebih terarah serta menjaga koneksi
                                            jangka panjang dengan para alumni.
                                        </p>
                                    </div>
                                    <div className="shrink-0">
                                        <Button asChild variant="outline" className="border-sky-200 hover:bg-sky-50 dark:border-sky-800">
                                            <a href="#beranda">Kembali ke Atas</a>
                                        </Button>
                                    </div>
                                </CardContent>
                            </Card>
                        </div>
                    </section>
                </main>

                {/* Footer */}
                <footer className="border-t border-border/80 bg-background">
                    <div className="mx-auto flex max-w-6xl flex-col items-center justify-between gap-2 px-4 py-6 text-center text-xs text-muted-foreground sm:flex-row sm:px-6 sm:text-left sm:text-sm lg:px-8">
                        <p>
                            &copy; {new Date().getFullYear()} Sistem Informasi Akademik dan Alumni &mdash; Yayasan
                            Pendidikan Putra Harapan Purwokerto.
                        </p>
                        <p>Dikembangkan dengan Laravel, React, dan Inertia.js</p>
                    </div>
                </footer>
            </div>
        </>
    );
}
