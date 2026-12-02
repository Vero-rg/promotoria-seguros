import type { LucideIcon } from 'lucide-vue-next';

export interface Auth {
    user: User;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavItem {
    title: string;
    href?: string;
    url?: string;
    icon?: LucideIcon;
    isActive?: boolean;
    /** Permiso necesario para mostrar el elemento en el menú */
    permission?: string;
}

export interface SharedData {
    name: string;
    quote: { message: string; author: string };
    auth: Auth;
    flash?: {
        success?: string | null;
        error?: string | null;
        import_result?: unknown;
    };
    ziggy: {
        location: string;
        url: string;
        port: null | number;
        defaults: Record<string, unknown>;
        routes: Record<string, string>;
    };
}

export interface UserRole {
    id: number;
    name: string;
    slug: string;
    data_scope: 'all' | 'team' | 'own';
    is_system?: boolean;
}

export interface User {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    role?: UserRole | null;
    permissions?: string[];
    is_super_admin?: boolean;
    must_change_password?: boolean;
}

export type BreadcrumbItemType = BreadcrumbItem;
