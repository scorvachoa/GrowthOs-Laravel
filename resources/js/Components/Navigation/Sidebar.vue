<script setup>
import { computed, inject, provide, ref, watch } from 'vue'
import { Link, usePage } from '@inertiajs/vue3'
import { X, ChevronLeft, ChevronRight } from 'lucide-vue-next'

import { useNavigation } from '@/Composables/useNavigation'
import SidebarItem from './SidebarItem.vue'

const page = usePage()
// Nombre editable desde /admin/settings; el .env queda como fallback.
const appName = computed(() => page.props.platform?.name || import.meta.env.VITE_APP_NAME || 'GrowthOS')
const appInitial = computed(() => (appName.value || 'G').charAt(0).toUpperCase())
// Marca clicable: lleva al dashboard de la empresa activa. En modo plataforma
// (Super Admin sin empresa) el dashboard vive en /admin.
const platformMode = computed(() => !!page.props.platform_mode)
const homeUrl = computed(() => (platformMode.value ? '/admin' : '/dashboard'))
const collapsed = inject('sidebarCollapsed')
const toggle = inject('toggleSidebar')
const mobileOpen = inject('mobileSidebarOpen')
const closeMobile = inject('closeMobileSidebar')

// En móvil el drawer siempre se muestra expandido, aunque en escritorio
// el usuario haya dejado la barra colapsada.
const isCollapsed = computed(() => !!collapsed.value && !mobileOpen.value)

// SidebarItem lee este valor: evita iconos sin etiqueta en el drawer móvil.
provide('sidebarCollapsed', isCollapsed)

const EXPANDED_KEY = 'sidebar_expanded'

const loadExpanded = () => {
    try {
        return new Set(JSON.parse(localStorage.getItem(EXPANDED_KEY) || '[]'))
    } catch {
        return new Set()
    }
}

const expandedRoutes = ref(loadExpanded())

const persistExpanded = () => {
    localStorage.setItem(EXPANDED_KEY, JSON.stringify([...expandedRoutes.value]))
}

const toggleExpanded = (route) => {
    if (expandedRoutes.value.has(route)) {
        expandedRoutes.value.delete(route)
    } else {
        // Acordeón: al abrir un grupo se cierran los demás
        expandedRoutes.value = new Set([route])
    }
    persistExpanded()
}

const { items } = useNavigation()

// Ruta activa: la entrada que coincide con el prefijo MÁS LARGO
// (incluye subentradas: en /youtube/comments se resalta el hijo "Comentarios").
const path = computed(() => {
    const clean = page.url.split('?')[0].replace(/\/+$/, '')
    return clean || '/'
})

const activeRoute = computed(() => {
    let best = null
    let bestLength = -1

    for (const item of items.value) {
        for (const route of [item.route, ...(item.children?.map(child => child.route) ?? [])]) {
            if (path.value === route || path.value.startsWith(route + '/')) {
                if (route.length > bestLength) {
                    best = route
                    bestLength = route.length
                }
            }
        }
    }

    return best
})

// Auto-expandir el grupo cuando su hijo es la ruta activa (acordeón: cierra los demás)
watch(activeRoute, (route) => {
    if (!route) return
    const parent = items.value.find(item => item.children?.some(child => child.route === route))
    if (parent && !expandedRoutes.value.has(parent.route)) {
        expandedRoutes.value = new Set([parent.route])
        persistExpanded()
    }
}, { immediate: true })

const isExpanded = (item) => expandedRoutes.value.has(item.route)
</script>

<template>
    <aside
        class="fixed left-0 top-0 h-screen bg-white dark:bg-gray-900 border-r border-gray-200 dark:border-gray-800 z-50 flex flex-col transition-all duration-300"
        :class="[
            isCollapsed ? 'lg:w-16 w-64' : 'w-64',
            'max-lg:fixed max-lg:z-50 max-lg:transition-transform max-lg:duration-300',
            mobileOpen ? 'max-lg:translate-x-0' : 'max-lg:-translate-x-full',
        ]">

        <div class="flex items-center h-[72px] sm:h-[88px] px-3 border-b border-gray-200 dark:border-gray-800 shrink-0 gap-2">
            <Link :href="homeUrl" @click="closeMobile" class="flex items-center gap-3 min-w-0 flex-1 rounded-xl"
                :class="isCollapsed ? 'justify-center' : ''">
                <div class="w-9 h-9 rounded-xl bg-gradient-to-br from-indigo-500 to-purple-600 text-white font-bold flex items-center justify-center shrink-0 shadow-lg shadow-indigo-600/25">
                    {{ appInitial }}
                </div>
                <div v-if="!isCollapsed" class="min-w-0">
                    <p class="text-sm font-bold text-gray-900 dark:text-white truncate leading-tight">
                        {{ appName }}
                    </p>
                    <p class="text-[10px] uppercase tracking-wider text-gray-400 truncate">
                        Panel de producción
                    </p>
                </div>
            </Link>
            <button @click="closeMobile"
                class="lg:hidden p-1.5 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-800 transition shrink-0"
                aria-label="Cerrar menú">
                <X class="w-5 h-5 text-gray-500 dark:text-gray-400" />
            </button>
        </div>

        <nav class="flex-1 overflow-y-auto p-3 space-y-1" aria-label="Navegación principal">
            <SidebarItem
                v-for="item in items"
                :key="item.title"
                :item="item"
                :active="item.route === activeRoute && !(item.children?.some(child => child.route === activeRoute) ?? false)"
                :active-route="activeRoute"
                :expanded="isExpanded(item)"
                @toggle="toggleExpanded(item.route)"
                @close="closeMobile"
            />
        </nav>

        <div class="border-t border-gray-200 dark:border-gray-800 p-3 shrink-0 max-lg:hidden">
            <button @click="toggle"
                class="w-full flex items-center justify-center p-2 rounded-xl text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800 transition"
                :aria-label="isCollapsed ? 'Expandir menú lateral' : 'Colapsar menú lateral'"
                :title="isCollapsed ? 'Expandir menú' : 'Colapsar menú'">
                <ChevronLeft v-if="!isCollapsed" class="w-5 h-5" />
                <ChevronRight v-else class="w-5 h-5" />
            </button>
        </div>

    </aside>
</template>