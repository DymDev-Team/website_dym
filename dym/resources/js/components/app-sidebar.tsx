import { Link, usePage } from '@inertiajs/react';
import {
    Briefcase,
    Calculator,
    ExternalLink,
    Factory,
    Gauge,
    Hammer,
    Handshake,
    Images,
    Tag,
    ImageIcon,
    Inbox,
    LayoutGrid,
    Library,
    MessageSquareQuote,
    Newspaper,
    Scale,
    Settings,
    SlidersHorizontal,
    Type,
    Users,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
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
import { dashboard, home } from '@/routes';
import admin from '@/routes/admin';
import type { NavItem } from '@/types';

const overviewItems: NavItem[] = [
    { title: 'Vue d’ensemble', href: admin.dashboard(), icon: Gauge },
];

const contentItems: NavItem[] = [
    { title: 'Textes du site', href: admin.texts.edit(), icon: Type },
    { title: 'Médiathèque', href: admin.media.index(), icon: Images },
    {
        title: 'Actualités',
        href: admin.posts.index(),
        icon: Newspaper,
        matchChildren: true,
    },
    {
        title: 'Réalisations',
        href: admin.projects.index(),
        icon: ImageIcon,
        matchChildren: true,
    },
    {
        title: 'Activités',
        href: admin.activities.index(),
        icon: Hammer,
        matchChildren: true,
    },
    {
        title: 'Équipements',
        href: admin.equipment.index(),
        icon: Factory,
        matchChildren: true,
    },
    {
        title: 'Partenaires',
        href: admin.partners.index(),
        icon: Handshake,
        matchChildren: true,
    },
    {
        title: 'Marques',
        href: admin.brands.index(),
        icon: Tag,
        matchChildren: true,
    },
    {
        title: 'Témoignages',
        href: admin.testimonials.index(),
        icon: MessageSquareQuote,
        matchChildren: true,
    },
];

const requestItems: NavItem[] = [
    {
        title: 'Demandes de devis',
        href: admin.quotes.index(),
        icon: Calculator,
        matchChildren: true,
    },
];

const recruitmentItems: NavItem[] = [
    {
        title: 'Pipeline',
        href: admin.applications.index(),
        icon: Inbox,
        matchChildren: true,
    },
    {
        title: 'Base de CV',
        href: admin.candidates.index(),
        icon: Library,
        matchChildren: true,
    },
    {
        title: 'Offres d’emploi',
        href: admin.jobOffers.index(),
        icon: Briefcase,
        matchChildren: true,
    },
    {
        title: 'Réglages',
        href: admin.recruitment.settings.edit(),
        icon: SlidersHorizontal,
    },
    {
        title: 'Permissions recrutement',
        href: admin.recruitment.access.index(),
        icon: Users,
    },
];

const configItems: NavItem[] = [
    {
        title: 'Pages légales',
        href: admin.legalPages.index(),
        icon: Scale,
        matchChildren: true,
    },
    { title: 'Paramètres', href: admin.settings.edit(), icon: Settings },
    { title: 'Utilisateurs', href: admin.users.index(), icon: Users },
];

const footerItems: NavItem[] = [
    { title: 'Voir le site', href: home(), icon: ExternalLink },
];

export function AppSidebar() {
    const page = usePage();
    const isAdmin = page.props.auth.user?.is_admin === true;
    const permissions = page.props.auth.recruitmentPermissions ?? [];
    const can = (permission: string) =>
        isAdmin || permissions.includes(permission);
    const permittedRecruitmentItems = recruitmentItems.filter((item) => {
        if (item.title === 'Pipeline') {
            return (
                can('applications.view_all') ||
                can('applications.view_assigned') ||
                can('applications.send_links')
            );
        }
        if (item.title === 'Base de CV') {
            return (
                can('candidates.view') || can('candidates.view_profile_only')
            );
        }
        if (item.title === 'Offres d’emploi') {
            return can('recruitment.offers');
        }
        if (item.title === 'Réglages') {
            return can('recruitment.settings');
        }
        return can('recruitment.permissions.manage');
    });
    const teamDashboard = page.props.currentTeam
        ? dashboard(page.props.currentTeam.slug)
        : home();
    const homeUrl = isAdmin
        ? admin.dashboard()
        : (permittedRecruitmentItems[0]?.href ?? teamDashboard);

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader className="pt-4 pb-3">
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton
                            size="lg"
                            asChild
                            className="hover:bg-transparent active:bg-transparent"
                        >
                            <Link href={homeUrl} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent className="gap-1">
                {isAdmin ? (
                    <>
                        <NavMain items={overviewItems} />
                        <NavMain items={contentItems} label="Contenu du site" />
                        <NavMain items={requestItems} label="Demandes" />
                        <NavMain items={recruitmentItems} label="Recrutement" />
                        <NavMain items={configItems} label="Configuration" />
                    </>
                ) : permittedRecruitmentItems.length > 0 ? (
                    <NavMain
                        items={permittedRecruitmentItems}
                        label="Recrutement"
                    />
                ) : (
                    <NavMain
                        items={[
                            {
                                title: 'Tableau de bord',
                                href: teamDashboard,
                                icon: LayoutGrid,
                            },
                        ]}
                    />
                )}
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerItems} />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
