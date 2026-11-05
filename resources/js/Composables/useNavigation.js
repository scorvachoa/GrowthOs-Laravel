import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'
import navigation from '@/config/navigation'

/**
 * Entradas del menú visibles para el usuario actual, filtradas por permiso
 * y/o rol. Fuente única para el Sidebar y el command palette (Ctrl+K).
 *
 * Un grupo con hijos sólo es visible si el padre pasa su regla y al menos uno
 * de sus hijos es visible (p. ej. "Ausencias", que no tiene permiso propio).
 */
export function useNavigation() {
    const page = usePage()

    const items = computed(() => {
        const permissions = page.props.auth?.user?.permissions ?? []
        const permissionList = Array.isArray(permissions)
            ? permissions
            : Object.values(permissions)

        const roles = page.props.auth?.user?.roles ?? []
        const roleList = Array.isArray(roles) ? roles : Object.values(roles)

        const passes = entry => {
            const allowedByPermission = !entry.permission || permissionList.includes(entry.permission)
            const allowedByRole = !entry.roles || entry.roles.some(role => roleList.includes(role))
            return allowedByPermission && allowedByRole
        }

        return navigation
            .filter(item => {
                if (item.children?.length) {
                    return passes(item) && item.children.some(passes)
                }
                return passes(item)
            })
            .map(item => ({
                ...item,
                children: item.children ? item.children.filter(passes) : undefined,
            }))
    })

    return { items }
}
