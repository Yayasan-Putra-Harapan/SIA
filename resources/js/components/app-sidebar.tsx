import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem, type SharedData, type UserRoleSlug } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import {
    Award,
    BarChart3,
    BookOpen,
    Building2,
    CalendarCheck2,
    CalendarDays,
    CalendarRange,
    ClipboardList,
    FileCheck2,
    FileSpreadsheet,
    GraduationCap,
    KeyRound,
    LayoutGrid,
    PlugZap,
    School,
    Sparkles,
    UserCheck,
    UserCog,
    Users,
} from 'lucide-react';
import AppLogo from './app-logo';

interface SidebarSection {
    label: string;
    items: NavItem[];
}

function getRoleNavSections(role: UserRoleSlug | null, hasRiskAnalysis: boolean): SidebarSection[] {
    switch (role) {
        case 'admin_yayasan':
            return [
                {
                    label: 'Menu Utama',
                    items: [
                        { title: 'Dashboard', url: '/admin-yayasan/dashboard', icon: LayoutGrid },
                        { title: 'Kriteria Risiko', url: '/ahp', icon: Award },
                        { title: 'Analisis Risiko', url: '/risiko', icon: BarChart3 },
                    ],
                },
                {
                    label: 'Akademik',
                    items: [
                        { title: 'Nilai Siswa', url: '/nilai', icon: ClipboardList },
                        { title: 'Absensi Siswa', url: '/absensi', icon: CalendarCheck2 },
                        { title: 'Jadwal Pelajaran', url: '/jadwal', icon: CalendarDays },
                        { title: 'Rapor Siswa', url: '/rapor', icon: FileSpreadsheet },
                        { title: 'Approval Ekstrakurikuler', url: '/ekstrakurikuler', icon: Sparkles },
                    ],
                },
                {
                    label: 'Data Master',
                    items: [
                        { title: 'Unit Pendidikan', url: '/master-data/unit-pendidikan', icon: Building2 },
                        { title: 'Tahun Ajaran', url: '/master-data/tahun-ajaran', icon: CalendarRange },
                        { title: 'Data Kelas', url: '/master-data/kelas', icon: School },
                        { title: 'Data Guru', url: '/master-data/guru', icon: UserCheck },
                        { title: 'Data Siswa', url: '/data-siswa', icon: GraduationCap },
                        { title: 'Mata Pelajaran', url: '/master-data/mata-pelajaran', icon: BookOpen },
                    ],
                },
                {
                    label: 'Alumni & Sistem',
                    items: [
                        { title: 'Data Alumni', url: '/kelola-alumni', icon: Users },
                        { title: 'Approval Legalisasi', url: '/kelola-alumni/legalisasi', icon: FileCheck2 },
                        { title: 'Tracer Study', url: '/kelola-alumni/tracer-study', icon: ClipboardList },
                        { title: 'Pengguna & Peran', url: '/admin-yayasan/pengguna', icon: UserCog },
                        { title: 'Sinkronisasi MDM', url: '/admin-yayasan/integrasi-master-data', icon: PlugZap },
                    ],
                },
            ];
        case 'admin_sekolah': {
            const overviewItems: NavItem[] = [
                { title: 'Dashboard Sekolah', url: '/admin-sekolah/dashboard', icon: LayoutGrid },
            ];

            if (hasRiskAnalysis) {
                overviewItems.push(
                    { title: 'Kriteria Risiko', url: '/ahp', icon: Award },
                    { title: 'Analisis Risiko', url: '/risiko', icon: BarChart3 }
                );
            }

            return [
                {
                    label: 'Menu Utama',
                    items: overviewItems,
                },
                {
                    label: 'Akademik',
                    items: [
                        { title: 'Nilai Siswa', url: '/nilai', icon: ClipboardList },
                        { title: 'Absensi Siswa', url: '/absensi', icon: CalendarCheck2 },
                        { title: 'Jadwal Pelajaran', url: '/jadwal', icon: CalendarDays },
                        { title: 'Rapor Siswa', url: '/rapor', icon: FileSpreadsheet },
                        { title: 'Approval Ekstrakurikuler', url: '/ekstrakurikuler', icon: Sparkles },
                    ],
                },
                {
                    label: 'Data Sekolah',
                    items: [
                        { title: 'Data Kelas', url: '/master-data/kelas', icon: School },
                        { title: 'Data Guru', url: '/master-data/guru', icon: UserCheck },
                        { title: 'Data Siswa', url: '/data-siswa', icon: GraduationCap },
                        { title: 'Mata Pelajaran', url: '/master-data/mata-pelajaran', icon: BookOpen },
                        { title: 'Data Alumni', url: '/kelola-alumni', icon: Users },
                        { title: 'Approval Legalisasi', url: '/kelola-alumni/legalisasi', icon: FileCheck2 },
                        { title: 'Tracer Study', url: '/kelola-alumni/tracer-study', icon: ClipboardList },
                    ],
                },
            ];
        }
        case 'guru':
            return [
                {
                    label: 'Menu Guru',
                    items: [
                        { title: 'Dashboard', url: '/guru/dashboard', icon: LayoutGrid },
                        { title: 'Jadwal Mengajar', url: '/guru/jadwal', icon: CalendarDays },
                        { title: 'Siswa Ampuan', url: '/data-siswa', icon: GraduationCap },
                        { title: 'Nilai Siswa', url: '/nilai', icon: Award },
                        { title: 'Absensi Siswa', url: '/absensi', icon: CalendarCheck2 },
                        { title: 'Rapor Siswa', url: '/rapor', icon: FileSpreadsheet },
                        { title: 'Approval Ekstrakurikuler', url: '/ekstrakurikuler', icon: Sparkles },
                        ...(hasRiskAnalysis
                            ? [{ title: 'Analisis Risiko', url: '/risiko', icon: BarChart3 }]
                            : []),
                    ],
                },
            ];
        case 'siswa':
            return [
                {
                    label: 'Menu Siswa',
                    items: [
                        { title: 'Dashboard', url: '/siswa/dashboard', icon: LayoutGrid },
                        { title: 'Jadwal Pelajaran', url: '/siswa/jadwal', icon: CalendarDays },
                        { title: 'Nilai Akademik', url: '/siswa/nilai', icon: Award },
                        { title: 'Absensi', url: '/siswa/absensi', icon: CalendarCheck2 },
                        { title: 'Rapor Saya', url: '/siswa/rapor', icon: FileSpreadsheet },
                        { title: 'Ekstrakurikuler', url: '/siswa/ekstrakurikuler', icon: Sparkles },
                    ],
                },
            ];
        case 'alumni':
            return [
                {
                    label: 'Menu Alumni',
                    items: [
                        { title: 'Dashboard', url: '/alumni/dashboard', icon: LayoutGrid },
                        { title: 'Profil Alumni', url: '/alumni/profil', icon: UserCheck },
                        { title: 'Legalisasi Dokumen', url: '/alumni/legalisasi', icon: FileCheck2 },
                        { title: 'Tracer Study', url: '/alumni/tracer-study', icon: ClipboardList },
                    ],
                },
            ];
        default:
            return [
                {
                    label: 'Menu Utama',
                    items: [{ title: 'Dashboard', url: '/dashboard', icon: LayoutGrid }],
                },
            ];
    }
}

const accountNavItems: NavItem[] = [
    { title: 'Profil Akun', url: '/settings/profile', icon: UserCog },
    { title: 'Ubah Password', url: '/settings/password', icon: KeyRound },
];

export function AppSidebar() {
    const { auth } = usePage<SharedData>().props;
    const user = auth.user;
    const hasRiskAnalysis = Boolean(user?.education_unit?.has_risk_analysis);
    const sections = getRoleNavSections(user?.role ?? null, hasRiskAnalysis);

    return (
        <Sidebar collapsible="icon" variant="inset" className="print:hidden">
            <SidebarHeader className="border-b border-[#DDF4FF]/80 pb-3 dark:border-sky-900/40">
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild className="hover:bg-white/90 dark:hover:bg-slate-900">
                            <Link href={route('dashboard')} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
                {user && (
                    <div className="mx-1 mt-1 flex items-center justify-between gap-2 rounded-xl border border-[#DDF4FF] bg-white/85 px-2.5 py-1.5 text-[11px] shadow-2xs group-data-[collapsible=icon]:hidden dark:border-sky-900/50 dark:bg-slate-900/80">
                        <span className="truncate font-semibold text-[#12618F] dark:text-sky-300">{user.role_label}</span>
                        <span className="truncate rounded-md bg-[#DDF4FF]/80 px-1.5 py-0.5 font-medium text-[#0F2D4A] dark:bg-sky-950 dark:text-sky-200">
                            {user.education_unit?.code ?? 'YPH'}
                        </span>
                    </div>
                )}
            </SidebarHeader>

            <SidebarContent className="py-1.5">
                {sections.map((section) => (
                    <NavMain key={section.label} items={section.items} label={section.label} />
                ))}
                <NavMain items={accountNavItems} label="Akun" />
            </SidebarContent>

            <SidebarFooter className="border-t border-[#DDF4FF]/80 pt-2 dark:border-sky-900/40">
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
