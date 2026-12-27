import { Link, usePage } from '@inertiajs/react';
import {
    Download,
    Globe,
    Guitar,
    Library,
    ListMusic,
    Music,
    PackageCheck,
    Rocket,
    Shield,
    ShoppingCart,
    SlidersHorizontal,
    Tags,
    User,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { LocaleSwitcher } from '@/components/locale-switcher';
import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useTranslation } from '@/hooks/use-translation';
import type { NavItem } from '@/types';

export function AppSidebar() {
    const { auth, adminUrl } = usePage().props;
    const { t } = useTranslation();
    const roles: string[] = auth.roles ?? [];
    const isEditor = roles.includes('admin') || roles.includes('muziekbeheer');
    const isDirigent = roles.includes('dirigent');
    const canSeeAllPieces = isEditor || isDirigent;

    const navItems: NavItem[] = [
        {
            title: t('My Music'),
            href: '/',
            icon: Music,
        },
    ];

    if (canSeeAllPieces) {
        const orchestraChildren: NavItem[] = (auth.orchestras ?? []).map(
            (o) => ({
                title: o.name,
                href: `/muziekstukken?orchestra=${o.id}`,
            }),
        );

        navItems.push({
            title: t('All Pieces'),
            href: '/muziekstukken',
            icon: Library,
            ...(isDirigent && orchestraChildren.length > 0
                ? { children: orchestraChildren }
                : {}),
        });
    }

    const adminItems: NavItem[] = [];

    const permissions: string[] = auth.permissions ?? [];

    if (roles.includes('admin')) {
        adminItems.push({
            title: t('Roles & permissions'),
            href: '/admin/roles',
            icon: Shield,
        });
    }

    if (permissions.includes('manage-instrument-types')) {
        adminItems.push({
            title: t('Instrument types'),
            href: '/admin/instrument-types',
            icon: Guitar,
        });
    }

    if (permissions.includes('manage-genres')) {
        adminItems.push({
            title: t('Genres'),
            href: '/admin/genres',
            icon: Tags,
        });
    }

    if (permissions.includes('manage-music-types')) {
        adminItems.push({
            title: t('Music types'),
            href: '/admin/music-types',
            icon: ListMusic,
        });
    }

    if (permissions.includes('manage-instrument-aliases')) {
        adminItems.push({
            title: t('Instrument aliases'),
            href: '/admin/instrument-aliases',
            icon: SlidersHorizontal,
        });
    }

    if (permissions.includes('view-download-logs')) {
        adminItems.push({
            title: t('Download logs'),
            href: '/admin/download-logs',
            icon: Download,
        });
    }

    if (roles.includes('admin')) {
        adminItems.push({
            title: t('Updates'),
            href: '/admin/updates',
            icon: PackageCheck,
        });
    }

    const footerNavItems: NavItem[] = [
        {
            title: 'soli.nl',
            href: 'https://soli.nl',
            icon: Globe,
        },
        {
            title: t('My page'),
            href: 'https://soli.nl/mijn-pagina',
            icon: User,
        },
        {
            title: t('Shop'),
            href: 'https://winkel.soli.nl',
            icon: ShoppingCart,
        },
        {
            title: t('Portal'),
            href: adminUrl,
            icon: Rocket,
        },
    ];

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader className="group-data-[collapsible=icon]:pb-4">
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href="/">
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={navItems} label={t('Library')} />
                {adminItems.length > 0 && (
                    <NavMain items={adminItems} label={t('Admin')} />
                )}
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <LocaleSwitcher />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
