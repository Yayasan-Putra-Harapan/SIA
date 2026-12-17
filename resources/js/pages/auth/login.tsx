import AppLogoIcon from '@/components/app-logo-icon';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useAppearance } from '@/hooks/use-appearance';
import { Head, useForm } from '@inertiajs/react';
import { AlertCircle, ArrowRight, Eye, EyeOff, KeyRound, LoaderCircle, Lock, Moon, ShieldCheck, Sun, User } from 'lucide-react';
import { FormEventHandler, useEffect, useState } from 'react';

interface LoginProps {
    status?: string;
    error?: string;
    canResetPassword: boolean;
    sso?: {
        enabled: boolean;
        configured: boolean;
        redirectUrl: string;
        portalUrl: string;
    };
}

export default function Login({ status, error, sso }: LoginProps) {
    const [showPassword, setShowPassword] = useState(false);
    const [mounted, setMounted] = useState(false);
    const { isDark, toggleAppearance } = useAppearance();

    useEffect(() => {
        const timer = requestAnimationFrame(() => setMounted(true));
        return () => cancelAnimationFrame(timer);
    }, []);

    const { data, setData, post, processing, errors, reset } = useForm({
        login: '',
        password: '',
        remember: false as boolean,
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        if (processing) {
            return;
        }
        post(route('login'), {
            onFinish: () => reset('password'),
        });
    };

    const currentYear = new Date().getFullYear();

    return (
        <>
            <Head title="Masuk - Sistem Informasi Akademik dan Alumni" />

            <div className="min-h-screen bg-[#F4FAFD] text-[#0F2D4A] md:grid md:grid-cols-12 dark:bg-slate-950 dark:text-slate-100">
                {/* Panel Kiri: Branding & Identitas Yayasan (Tablet & Desktop Split Screen) */}
                <aside className="relative hidden flex-col justify-between overflow-hidden bg-gradient-to-br from-[#0F5280] via-[#1279B5] to-[#08A9E8] p-8 text-white md:col-span-5 md:flex lg:col-span-6 lg:p-12 dark:from-[#082B44] dark:via-[#0E547F] dark:to-[#0784B5]">
                    {/* Elemen Dekoratif Geometris Halus */}
                    <div className="pointer-events-none absolute -top-24 -left-24 h-80 w-80 rounded-full bg-white/10 blur-3xl" />
                    <div className="pointer-events-none absolute -right-28 -bottom-28 h-96 w-96 rounded-full bg-[#DDF4FF]/15 blur-3xl" />
                    <div className="pointer-events-none absolute top-1/4 right-10 h-44 w-44 rounded-3xl border border-white/15 bg-white/[0.06] rotate-12" />
                    <div className="pointer-events-none absolute bottom-16 left-12 h-24 w-24 rounded-full border border-white/15 bg-white/[0.04]" />
                    <div
                        className="pointer-events-none absolute inset-0 opacity-[0.06]"
                        style={{
                            backgroundImage:
                                'radial-gradient(circle at 1px 1px, rgba(255,255,255,0.8) 1px, transparent 0)',
                            backgroundSize: '28px 28px',
                        }}
                    />

                    {/* Header Identitas */}
                    <div
                        className={`relative z-10 flex items-center gap-4 transition-all duration-500 ${
                            mounted ? 'translate-y-0 opacity-100' : '-translate-y-2 opacity-0'
                        }`}
                    >
                        <div className="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl bg-white/95 p-2 shadow-lg ring-1 ring-white/40">
                            <AppLogoIcon className="h-10 w-10 object-contain" />
                        </div>
                        <div>
                            <p className="text-xs font-semibold uppercase tracking-[0.16em] text-[#DDF4FF]">
                                Purwokerto • Jawa Tengah
                            </p>
                            <p className="text-sm font-semibold text-white">
                                Yayasan Pendidikan Putra Harapan
                            </p>
                        </div>
                    </div>

                    {/* Konten Utama Branding */}
                    <div
                        className={`relative z-10 my-auto max-w-xl space-y-6 py-8 transition-all delay-75 duration-700 ${
                            mounted ? 'translate-y-0 opacity-100' : 'translate-y-3 opacity-0'
                        }`}
                    >
                        <div className="inline-flex items-center gap-2 rounded-full border border-white/20 bg-white/10 px-3.5 py-1.5 text-xs font-medium tracking-wide text-[#DDF4FF] backdrop-blur-xs">
                            <ShieldCheck className="h-3.5 w-3.5 text-[#DDF4FF]" />
                            <span>Sistem Informasi Akademik Terpadu</span>
                        </div>

                        <div className="space-y-2">
                            <h1 className="text-2xl leading-tight font-bold tracking-tight text-white lg:text-3xl xl:text-4xl">
                                SISTEM INFORMASI AKADEMIK DAN ALUMNI
                            </h1>
                            <p className="text-base font-semibold tracking-wide text-[#DDF4FF] lg:text-lg">
                                YAYASAN PENDIDIKAN PUTRA HARAPAN
                            </p>
                        </div>

                        <div className="h-px w-20 rounded-full bg-white/35" />

                        <p className="text-base font-medium text-white/95 lg:text-lg">
                            &ldquo;Terintegrasi, Informatif, dan Mendukung Kemajuan Pendidikan.&rdquo;
                        </p>

                        <p className="max-w-lg text-sm leading-relaxed text-[#DDF4FF]/90">
                            Platform informasi akademik dan alumni untuk mendukung pengelolaan pendidikan,
                            pemantauan perkembangan siswa, serta layanan alumni secara terpadu.
                        </p>
                    </div>

                    {/* Footer Panel Kiri */}
                    <div className="relative z-10 flex items-center justify-between border-t border-white/15 pt-5 text-xs text-[#DDF4FF]/80">
                        <span>KB • TK • SD • SMP • SMA • Boarding School</span>
                        <span>&copy; {currentYear} Putra Harapan</span>
                    </div>
                </aside>

                {/* Panel Kanan: Form Login & Branding Ringkas Mobile */}
                <main className="relative flex min-h-screen flex-col justify-between overflow-hidden bg-[#F4FAFD] px-4 py-6 sm:px-8 md:col-span-7 md:px-10 lg:col-span-6 lg:px-16 dark:bg-slate-950">
                    {/* Tombol Pengalih Tema Terang/Gelap */}
                    <div className="relative z-10 flex justify-end pb-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={toggleAppearance}
                            className="h-9 gap-1.5 rounded-xl border-[#DDF4FF] bg-white px-3 text-xs font-medium text-[#12618F] shadow-xs hover:bg-[#DDF4FF]/50 dark:border-slate-800 dark:bg-slate-900 dark:text-amber-300 dark:hover:bg-slate-800"
                        >
                            {isDark ? <Sun className="h-3.5 w-3.5" /> : <Moon className="h-3.5 w-3.5" />}
                            <span>{isDark ? 'Mode Terang' : 'Mode Gelap'}</span>
                        </Button>
                    </div>

                    {/* Header Branding Ringkas khusus Mobile */}
                    <div className="relative z-10 mb-6 overflow-hidden rounded-2xl bg-gradient-to-br from-[#0F5280] via-[#1279B5] to-[#08A9E8] p-5 text-white shadow-md md:hidden dark:from-[#082B44] dark:via-[#0E547F] dark:to-[#0784B5]">
                        <div className="flex items-center gap-3.5">
                            <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-white p-1.5 shadow-sm">
                                <AppLogoIcon className="h-9 w-9 object-contain" />
                            </div>
                            <div className="min-w-0">
                                <p className="text-[11px] font-semibold uppercase tracking-wider text-[#DDF4FF]">
                                    Yayasan Pendidikan Putra Harapan
                                </p>
                                <p className="truncate text-sm font-bold text-white">
                                    Sistem Informasi Akademik &amp; Alumni
                                </p>
                                <p className="mt-0.5 text-[11px] text-[#DDF4FF]/90">
                                    Terintegrasi, Informatif, dan Mendukung Kemajuan Pendidikan.
                                </p>
                            </div>
                        </div>
                    </div>

                    {/* Kartu Form Login Terpusat */}
                    <div className="relative z-10 my-auto flex w-full items-center justify-center py-4">
                        <div
                            className={`w-full max-w-[440px] rounded-2xl border border-[#DDF4FF] bg-white p-6 shadow-sm transition-all duration-500 sm:p-8 dark:border-slate-800 dark:bg-slate-900 ${
                                mounted ? 'translate-y-0 opacity-100' : 'translate-y-4 opacity-0'
                            }`}
                        >
                            {/* Header Form */}
                            <div className="mb-7 space-y-2">
                                <div className="hidden items-center gap-2.5 md:flex">
                                    <div className="flex h-9 w-9 items-center justify-center rounded-xl bg-[#F4FAFD] p-1 ring-1 ring-[#DDF4FF] dark:bg-slate-800 dark:ring-slate-700">
                                        <AppLogoIcon className="h-7 w-7 object-contain" />
                                    </div>
                                    <span className="text-xs font-semibold tracking-wider text-[#08A9E8] uppercase">
                                        Akses Portal Pengguna
                                    </span>
                                </div>
                                <h2 className="text-2xl font-bold tracking-tight text-[#0F2D4A] dark:text-slate-100">
                                    Selamat Datang Kembali
                                </h2>
                                <p className="text-sm text-[#5B738B] dark:text-slate-400">
                                    Silakan masuk untuk mengakses sistem informasi.
                                </p>
                            </div>

                            {/* Status & Pesan Error Global */}
                            {status && (
                                <div className="mb-5 rounded-xl border border-[#08A9E8]/30 bg-[#DDF4FF]/60 px-4 py-3 text-sm font-medium text-[#12618F]">
                                    {status}
                                </div>
                            )}

                            {(errors.login || errors.password || error) && (
                                <div className="mb-5 flex items-start gap-2.5 rounded-xl border border-rose-200 bg-rose-50/90 px-4 py-3 text-xs text-rose-700">
                                    <AlertCircle className="mt-0.5 h-4 w-4 shrink-0 text-rose-600" />
                                    <div className="space-y-0.5">
                                        <p className="font-semibold">Autentikasi Gagal</p>
                                        <p>{errors.login || errors.password || error}</p>
                                    </div>
                                </div>
                            )}

                            {sso?.enabled && (
                                <div className="mb-5 space-y-3">
                                    <Button
                                        asChild
                                        className="h-11 w-full rounded-xl bg-[#12618F] text-sm font-semibold text-white shadow-md shadow-[#12618F]/20 transition-all duration-200 hover:bg-[#0A3A5C]"
                                    >
                                        <a href={sso.redirectUrl}>
                                            <KeyRound className="mr-2 h-4 w-4" />
                                            <span>Masuk dengan SSO Yayasan</span>
                                            <ArrowRight className="ml-2 h-4 w-4" />
                                        </a>
                                    </Button>

                                    {!sso.configured && (
                                        <p className="rounded-lg border border-amber-200 bg-amber-50/90 px-3 py-2 text-[11px] leading-relaxed text-amber-800">
                                            Client ID/Secret SSO belum terisi pada <code>.env</code>. Daftarkan aplikasi ini
                                            di Portal SSO Yayasan untuk mengaktifkan login sekali klik.
                                        </p>
                                    )}

                                    <div className="relative py-1">
                                        <div className="absolute inset-0 flex items-center">
                                            <span className="w-full border-t border-[#DDF4FF] dark:border-slate-800" />
                                        </div>
                                        <div className="relative flex justify-center text-[11px] uppercase tracking-wider">
                                            <span className="bg-white px-3 text-[#5B738B] dark:bg-slate-900 dark:text-slate-400">
                                                Atau masuk dengan kredensial
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            )}

                            <form onSubmit={submit} className="space-y-5">
                                <div className="space-y-1.5">
                                    <Label htmlFor="login" className="text-sm font-medium text-[#0F2D4A] dark:text-slate-200">
                                        Username atau Email
                                    </Label>
                                    <div className="relative">
                                        <User className="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-[#5B738B] transition-colors dark:text-slate-400" />
                                        <Input
                                            id="login"
                                            type="text"
                                            required
                                            autoFocus
                                            autoComplete="username"
                                            value={data.login}
                                            onChange={(e) => setData('login', e.target.value)}
                                            placeholder="Masukkan username atau email"
                                            className="h-11 rounded-xl border-slate-200 bg-[#F4FAFD]/45 pl-10 text-sm text-[#0F2D4A] placeholder:text-[#5B738B]/70 transition-all duration-200 focus-visible:border-[#08A9E8] focus-visible:bg-white focus-visible:ring-2 focus-visible:ring-[#08A9E8]/25 dark:border-slate-700 dark:bg-slate-800/70 dark:text-slate-100 dark:placeholder:text-slate-500 dark:focus-visible:bg-slate-800"
                                        />
                                    </div>
                                    <InputError message={errors.login} />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="password" className="text-sm font-medium text-[#0F2D4A] dark:text-slate-200">
                                        Password
                                    </Label>
                                    <div className="relative">
                                        <Lock className="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-[#5B738B] dark:text-slate-400" />
                                        <Input
                                            id="password"
                                            type={showPassword ? 'text' : 'password'}
                                            required
                                            autoComplete="current-password"
                                            value={data.password}
                                            onChange={(e) => setData('password', e.target.value)}
                                            placeholder="Masukkan kata sandi"
                                            className="h-11 rounded-xl border-slate-200 bg-[#F4FAFD]/45 pr-11 pl-10 text-sm text-[#0F2D4A] placeholder:text-[#5B738B]/70 transition-all duration-200 focus-visible:border-[#08A9E8] focus-visible:bg-white focus-visible:ring-2 focus-visible:ring-[#08A9E8]/25 dark:border-slate-700 dark:bg-slate-800/70 dark:text-slate-100 dark:placeholder:text-slate-500 dark:focus-visible:bg-slate-800"
                                        />
                                        <button
                                            type="button"
                                            onClick={() => setShowPassword((prev) => !prev)}
                                            className="absolute inset-y-0 right-0 flex items-center px-3.5 text-[#5B738B] transition-colors duration-150 hover:text-[#12618F] focus:outline-none"
                                            aria-label={showPassword ? 'Sembunyikan password' : 'Tampilkan password'}
                                        >
                                            {showPassword ? (
                                                <EyeOff className="h-4 w-4 transition-transform duration-150" />
                                            ) : (
                                                <Eye className="h-4 w-4 transition-transform duration-150" />
                                            )}
                                        </button>
                                    </div>
                                    <InputError message={errors.password} />
                                </div>

                                <div className="flex items-center justify-between">
                                    <div className="flex items-center space-x-2.5">
                                        <Checkbox
                                            id="remember"
                                            checked={data.remember}
                                            onCheckedChange={(checked) => setData('remember', Boolean(checked))}
                                            className="border-slate-300 data-[state=checked]:border-[#08A9E8] data-[state=checked]:bg-[#08A9E8]"
                                        />
                                        <Label
                                            htmlFor="remember"
                                            className="cursor-pointer text-sm font-normal text-[#5B738B] select-none dark:text-slate-400"
                                        >
                                            Ingat saya
                                        </Label>
                                    </div>
                                </div>

                                <Button
                                    type="submit"
                                    disabled={processing}
                                    className="h-11 w-full rounded-xl bg-[#08A9E8] text-sm font-semibold text-white shadow-md shadow-[#08A9E8]/25 transition-all duration-200 hover:bg-[#12618F] hover:shadow-lg hover:shadow-[#12618F]/20 disabled:cursor-not-allowed disabled:opacity-70"
                                >
                                    {processing ? (
                                        <>
                                            <LoaderCircle className="mr-2 h-4 w-4 animate-spin" />
                                            <span>Memverifikasi Akses...</span>
                                        </>
                                    ) : (
                                        <>
                                            <span>Masuk ke Sistem</span>
                                            <ArrowRight className="ml-2 h-4 w-4" />
                                        </>
                                    )}
                                </Button>
                            </form>

                            <div className="mt-6 border-t border-[#DDF4FF] pt-5 text-center text-xs leading-relaxed text-[#5B738B] dark:border-slate-800 dark:text-slate-400">
                                Akun pengguna dikelola resmi oleh administrator{' '}
                                <strong className="font-medium text-[#12618F] dark:text-sky-300">
                                    Yayasan Pendidikan Putra Harapan Purwokerto
                                </strong>
                                .
                            </div>
                        </div>
                    </div>

                    {/* Footer Kanan */}
                    <footer className="relative z-10 pt-4 text-center text-xs text-[#5B738B] dark:text-slate-400">
                        &copy; {currentYear} Yayasan Pendidikan Putra Harapan Purwokerto. Seluruh hak cipta dilindungi.
                    </footer>
                </main>
            </div>
        </>
    );
}
