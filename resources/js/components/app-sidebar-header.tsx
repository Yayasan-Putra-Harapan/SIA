import { Breadcrumbs } from '@/components/breadcrumbs';
import { RealtimeClock } from '@/components/realtime-clock';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { useAppearance } from '@/hooks/use-appearance';
import { type BreadcrumbItem as BreadcrumbItemType, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { LogOut, Moon, Sun, UserCog } from 'lucide-react';

export function AppSidebarHeader({ breadcrumbs = [] }: { breadcrumbs?: BreadcrumbItemType[] }) {
    const { auth } = usePage<SharedData>().props;
    const user = auth.user;
    const { isDark, toggleAppearance } = useAppearance();

    return (
        <header className="sticky top-0 z-20 flex h-16 shrink-0 items-center justify-between gap-2 border-b border-[#DDF4FF] bg-white/95 px-3 backdrop-blur-md transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-13 sm:gap-3 sm:px-5 md:rounded-t-2xl md:px-6 dark:border-slate-800 dark:bg-slate-950/95 print:hidden">
            <div className="flex min-w-0 flex-1 items-center gap-2">
                <SidebarTrigger className="-ml-1 shrink-0 text-[#12618F] hover:bg-[#DDF4FF]/60 dark:text-sky-300" />
                <div className="min-w-0 flex-1 overflow-hidden">
                    <Breadcrumbs breadcrumbs={breadcrumbs} />
                </div>
            </div>

            {user && (
                <div className="flex shrink-0 items-center gap-1.5 sm:gap-2.5">
                    <RealtimeClock variant="header" />
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        onClick={toggleAppearance}
                        title={isDark ? 'Beralih ke Mode Terang' : 'Beralih ke Mode Gelap'}
                        aria-label={isDark ? 'Beralih ke Mode Terang' : 'Beralih ke Mode Gelap'}
                        className="h-9 w-9 rounded-xl border border-[#DDF4FF] bg-[#F4FAFD] text-[#12618F] transition-colors hover:bg-[#DDF4FF] dark:border-slate-700 dark:bg-slate-800/90 dark:text-amber-300 dark:hover:bg-slate-800"
                    >
                        {isDark ? <Sun className="h-4 w-4" /> : <Moon className="h-4 w-4" />}
                    </Button>
                    <div className="hidden items-center gap-2.5 text-right md:flex">
                        <div className="leading-tight">
                            <p className="max-w-[180px] truncate text-sm font-semibold text-[#0F2D4A] dark:text-slate-100">
                                {user.name}
                            </p>
                            <p className="max-w-[180px] truncate text-xs text-[#5B738B] dark:text-slate-400">
                                {user.education_unit ? user.education_unit.name : 'Yayasan Putra Harapan'}
                            </p>
                        </div>
                        <Badge
                            variant="secondary"
                            className="border border-[#08A9E8]/25 bg-[#DDF4FF]/70 font-medium text-[#12618F] dark:border-sky-800 dark:bg-sky-950/70 dark:text-sky-200"
                        >
                            {user.role_label}
                        </Badge>
                    </div>

                    <Badge
                        variant="secondary"
                        className="border border-[#08A9E8]/25 bg-[#DDF4FF]/70 px-2 py-0.5 text-[11px] font-medium text-[#12618F] md:hidden dark:border-sky-800 dark:bg-sky-950/70 dark:text-sky-200"
                    >
                        {user.role_label}
                    </Badge>

                    <Button
                        asChild
                        variant="ghost"
                        size="icon"
                        title="Profil Akun"
                        className="h-9 w-9 rounded-xl text-[#12618F] hover:bg-[#DDF4FF]/60 dark:text-sky-300"
                    >
                        <Link href={route('profile.edit')} aria-label="Profil Akun">
                            <UserCog className="h-4 w-4" />
                        </Link>
                    </Button>

                    <Button
                        asChild
                        variant="outline"
                        size="sm"
                        className="h-9 rounded-xl border-[#DDF4FF] text-[#12618F] hover:border-[#08A9E8]/40 hover:bg-[#F4FAFD] dark:border-sky-800 dark:text-sky-200"
                    >
                        <Link href={route('logout')} method="post" as="button">
                            <LogOut className="h-4 w-4 sm:mr-1.5" />
                            <span className="hidden sm:inline">Keluar</span>
                        </Link>
                    </Button>
                </div>
            )}
        </header>
    );
}
