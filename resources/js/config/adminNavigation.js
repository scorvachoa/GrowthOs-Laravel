import {
    LayoutDashboard,
    Building2,
    CreditCard,
    Receipt,
    LifeBuoy,
    ShieldCheck,
    ScrollText,
    Settings,
} from 'lucide-vue-next'

/**
 * Menú del modo plataforma (Super Admin sin empresa activa).
 * `comingSoon` marca las secciones que todavía muestran un placeholder.
 */
export default [
    {
        title: 'Dashboard',
        icon: LayoutDashboard,
        route: '/admin',
    },
    {
        title: 'Empresas',
        icon: Building2,
        route: '/admin/companies',
    },
    {
        title: 'Suscripciones',
        icon: CreditCard,
        route: '/admin/subscriptions',
        comingSoon: true,
    },
    {
        title: 'Pagos y facturación',
        icon: Receipt,
        route: '/admin/billing',
        comingSoon: true,
    },
    {
        title: 'Soporte',
        icon: LifeBuoy,
        route: '/admin/support',
        comingSoon: true,
    },
    {
        title: 'Roles y permisos',
        icon: ShieldCheck,
        route: '/admin/roles',
        comingSoon: true,
    },
    {
        title: 'Auditoría',
        icon: ScrollText,
        route: '/admin/audit',
        comingSoon: true,
    },
    {
        title: 'Configuración',
        icon: Settings,
        route: '/admin/settings',
        comingSoon: true,
    },
]
