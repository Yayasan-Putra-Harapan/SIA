import { LucideIcon } from 'lucide-react';

export type UserRoleSlug = 'admin_yayasan' | 'admin_sekolah' | 'guru' | 'siswa' | 'alumni';

export interface EducationUnitSummary {
    id: number;
    code: string;
    name: string;
    level: string;
    has_risk_analysis: boolean;
    address?: string | null;
    phone?: string | null;
    is_active?: boolean;
    teachers_count?: number;
    students_count?: number;
    classrooms_count?: number;
    subjects_count?: number;
    alumni_count?: number;
}

export interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

export interface PaginatedData<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: PaginationLink[];
}

export interface RoleSummary {
    id: number;
    name: string;
    display_name: string;
    description: string | null;
    users_count?: number;
}

export interface Auth {
    user: User;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface NavItem {
    title: string;
    url: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
}

export interface SharedData {
    name: string;
    auth: Auth;
    flash?: {
        success?: string | null;
        error?: string | null;
    };
    [key: string]: unknown;
}

export interface User {
    id: number;
    name: string;
    username: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    is_active: boolean;
    role: UserRoleSlug | null;
    role_label: string;
    dashboard_route: string;
    education_unit: EducationUnitSummary | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
}
