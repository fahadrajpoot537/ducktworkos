export interface AuthUser {
    ulid: string;
    name: string;
    email: string;
    is_super_admin?: boolean;
    role?: string | null;
    company_name?: string | null;
    company_ulid?: string | null;
}

export interface Paginated<T> {
    data: T[];
    links: Array<{ url: string | null; label: string; active: boolean }>;
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
}

export interface PageProps {
    name: string;
    flash: {
        success: string | null;
        error: string | null;
        reference: string | null;
        invite_url: string | null;
        quote_url: string | null;
        project: { message: string; href: string; number: string } | null;
    };
    auth: {
        user: AuthUser | null;
        can: string[];
    };
    branding: {
        primary: string;
        accent: string;
        logo_url?: string | null;
        favicon_url?: string | null;
        invoice_footer?: string | null;
    };
    impersonation?: {
        active: boolean;
        expires_at: string | null;
    };
    subscription_lock: {
        locked: boolean;
        allowed_routes: string[];
        message: string;
    };
    subscription_warning: string | null;
    [key: string]: unknown;
}
