<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue'
import { router } from '@inertiajs/vue3'
import axios from 'axios'
import {
    ArrowRight,
    Bell,
    Building2,
    ClipboardList,
    FileText,
    Lightbulb,
    Loader2,
    Search,
    User,
    Users,
} from 'lucide-vue-next'
import { useModalA11y } from '@/Composables/useModalA11y'
import { useNavigation } from '@/Composables/useNavigation'
import { statusColors } from '@/config/statusConstants'

const { items: navigationItems, platformMode } = useNavigation()

const open = ref(false)
const query = ref('')
const loading = ref(false)
const groups = ref([])
const activeKey = ref(null)
const dialogRef = ref(null)
const inputRef = ref(null)

let debounceTimer = null
let requestSeq = 0

useModalA11y(dialogRef, () => open.value, close)

const RESULT_ICONS = {
    task: FileText,
    extra: ClipboardList,
    idea: Lightbulb,
    user: Users,
    channel: Building2,
}

// Páginas visibles del sidebar + accesos que no viven en él. Se filtran en
// cliente porque ya vienen podadas por permiso/rol.
const pageEntries = computed(() => {
    const entries = []

    for (const item of navigationItems.value) {
        entries.push({
            key: `page:${item.route}`,
            type: 'page',
            title: item.title,
            subtitle: 'Página',
            url: item.route,
            icon: item.icon,
        })

        for (const child of item.children ?? []) {
            entries.push({
                key: `page:${child.route}`,
                type: 'page',
                title: `${item.title} · ${child.title}`,
                subtitle: 'Página',
                url: child.route,
                icon: item.icon,
            })
        }
    }

    entries.push(
        { key: 'page:/notifications', type: 'page', title: 'Notificaciones', subtitle: 'Página', url: '/notifications', icon: Bell },
        { key: 'page:/profile', type: 'page', title: 'Mi perfil', subtitle: 'Página', url: '/profile', icon: User },
    )

    const q = query.value.trim().toLowerCase()
    if (!q) return entries

    return entries.filter(entry => entry.title.toLowerCase().includes(q))
})

const sections = computed(() => {
    const list = []

    if (pageEntries.value.length) {
        list.push({
            key: 'pages',
            label: 'Páginas',
            items: pageEntries.value.slice(0, 8),
        })
    }

    for (const group of groups.value) {
        list.push({
            key: group.key,
            label: group.label,
            items: group.items.map(item => ({
                ...item,
                key: `${group.key}:${item.id}`,
                icon: RESULT_ICONS[item.type] ?? Search,
            })),
        })
    }

    return list
})

const flatItems = computed(() => sections.value.flatMap(section => section.items))

const isSearching = computed(() => query.value.trim().length >= 2)

watch(
    flatItems,
    items => {
        if (!items.some(item => item.key === activeKey.value)) {
            activeKey.value = items[0]?.key ?? null
        }
    },
    { immediate: true },
)

function move(step) {
    const items = flatItems.value
    if (!items.length) return

    const index = items.findIndex(item => item.key === activeKey.value)
    const next = index === -1 ? 0 : (index + step + items.length) % items.length
    activeKey.value = items[next].key

    nextTick(() => {
        document
            .querySelector(`[data-search-key="${CSS.escape(activeKey.value)}"]`)
            ?.scrollIntoView({ block: 'nearest' })
    })
}

function choose(item) {
    if (!item?.url) return

    close()
    router.visit(item.url)
}

function chooseActive() {
    choose(flatItems.value.find(item => item.key === activeKey.value) ?? flatItems.value[0])
}

function openPalette() {
    if (open.value) return

    open.value = true
    query.value = ''
    groups.value = []
    activeKey.value = null
    nextTick(() => inputRef.value?.focus())
}

function close() {
    open.value = false
    query.value = ''
    groups.value = []
    loading.value = false
    clearTimeout(debounceTimer)
    requestSeq++ // descarta respuestas en vuelo
}

watch(query, value => {
    const q = value.trim()

    clearTimeout(debounceTimer)

    // En modo plataforma no se buscan datos tenant: sólo páginas del menú.
    if (platformMode.value) {
        groups.value = []
        loading.value = false
        return
    }

    if (q.length < 2) {
        groups.value = []
        loading.value = false
        return
    }

    loading.value = true

    debounceTimer = setTimeout(async () => {
        const seq = ++requestSeq

        try {
            const { data } = await axios.get('/search', { params: { q } })
            if (seq !== requestSeq) return
            groups.value = data.groups ?? []
        } catch (e) {
            if (seq === requestSeq) groups.value = []
        } finally {
            if (seq === requestSeq) loading.value = false
        }
    }, 250)
})

function onGlobalKeydown(e) {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault()
        open.value ? close() : openPalette()
    }
}

onMounted(() => {
    window.addEventListener('keydown', onGlobalKeydown)
    window.addEventListener('global-search:open', openPalette)
})

onUnmounted(() => {
    window.removeEventListener('keydown', onGlobalKeydown)
    window.removeEventListener('global-search:open', openPalette)
    clearTimeout(debounceTimer)
})
</script>

<template>
    <Teleport to="body">
        <Transition name="palette">
            <div
                v-if="open"
                class="fixed inset-0 z-[70] flex items-start justify-center bg-black/50 backdrop-blur-sm p-4 sm:p-6"
                @click.self="close"
            >
                <div
                    ref="dialogRef"
                    role="dialog"
                    aria-modal="true"
                    aria-label="Búsqueda global"
                    tabindex="-1"
                    class="w-full max-w-2xl mt-[6vh] sm:mt-[8vh] bg-white dark:bg-gray-800 rounded-2xl shadow-2xl border border-gray-200 dark:border-gray-700 overflow-hidden outline-none"
                >
                    <div class="flex items-center gap-3 px-4 py-3 border-b border-gray-200 dark:border-gray-700">
                        <Search class="w-5 h-5 text-gray-400 shrink-0" />
                        <input
                            ref="inputRef"
                            v-model="query"
                            type="text"
                            role="combobox"
                            aria-controls="global-search-results"
                            aria-autocomplete="list"
                            :aria-expanded="true"
                            :aria-activedescendant="activeKey ? `search-${activeKey}` : undefined"
                            :placeholder="platformMode ? 'Ir a una sección de la plataforma...' : 'Buscar tareas, ideas, personas o páginas...'"
                            class="flex-1 min-w-0 bg-transparent text-sm sm:text-base text-gray-900 dark:text-white placeholder-gray-400 focus:outline-none"
                            @keydown.down.prevent="move(1)"
                            @keydown.up.prevent="move(-1)"
                            @keydown.enter.prevent="chooseActive"
                        />
                        <kbd class="hidden sm:inline-flex items-center px-2 py-0.5 text-[10px] font-semibold text-gray-500 dark:text-gray-400 bg-gray-100 dark:bg-gray-700 rounded shrink-0">
                            Esc
                        </kbd>
                    </div>

                    <div id="global-search-results" role="listbox" class="max-h-[60vh] overflow-y-auto py-2">
                        <div v-if="loading" class="flex items-center justify-center gap-2 py-10 text-sm text-gray-400">
                            <Loader2 class="w-4 h-4 animate-spin" />
                            Buscando...
                        </div>

                        <template v-else>
                            <div v-for="section in sections" :key="section.key">
                                <p class="px-4 pt-2 pb-1 text-[10px] font-semibold uppercase tracking-wider text-gray-400">
                                    {{ section.label }}
                                </p>

                                <button
                                    v-for="item in section.items"
                                    :id="`search-${item.key}`"
                                    :key="item.key"
                                    :data-search-key="item.key"
                                    role="option"
                                    :aria-selected="activeKey === item.key"
                                    class="w-full flex items-center gap-3 px-4 py-2.5 text-left transition"
                                    :class="activeKey === item.key
                                        ? 'bg-indigo-50 dark:bg-indigo-900/30'
                                        : 'hover:bg-gray-50 dark:hover:bg-gray-700/40'"
                                    @click="choose(item)"
                                    @mouseenter="activeKey = item.key"
                                >
                                    <span
                                        class="w-8 h-8 rounded-lg flex items-center justify-center shrink-0"
                                        :class="item.type === 'page'
                                            ? 'bg-gray-100 dark:bg-gray-700 text-gray-500 dark:text-gray-300'
                                            : 'bg-indigo-100 dark:bg-indigo-900/50 text-indigo-600 dark:text-indigo-300'"
                                    >
                                        <component :is="item.icon" class="w-4 h-4" />
                                    </span>

                                    <span class="min-w-0 flex-1">
                                        <span class="block text-sm font-medium text-gray-900 dark:text-white truncate">
                                            {{ item.title }}
                                        </span>
                                        <span v-if="item.subtitle" class="block text-xs text-gray-500 dark:text-gray-400 truncate">
                                            {{ item.subtitle }}
                                        </span>
                                    </span>

                                    <span
                                        v-if="item.status_label"
                                        class="hidden sm:inline text-[10px] font-medium px-2 py-0.5 rounded-full shrink-0"
                                        :class="statusColors[item.status] || 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300'"
                                    >
                                        {{ item.status_label }}
                                    </span>
                                    <span
                                        v-else-if="item.color"
                                        class="w-2.5 h-2.5 rounded-full shrink-0"
                                        :style="{ backgroundColor: item.color }"
                                    ></span>

                                    <ArrowRight
                                        class="w-4 h-4 shrink-0"
                                        :class="activeKey === item.key ? 'text-indigo-500' : 'text-gray-300 dark:text-gray-600'"
                                    />
                                </button>
                            </div>

                            <p v-if="query.trim().length === 1" class="px-4 py-8 text-center text-sm text-gray-400">
                                Escribe al menos 2 caracteres
                            </p>
                            <p
                                v-else-if="isSearching && !sections.length"
                                class="px-4 py-8 text-center text-sm text-gray-400"
                            >
                                Sin resultados para "{{ query.trim() }}"
                            </p>
                        </template>
                    </div>

                    <div class="flex items-center justify-between gap-3 px-4 py-2 border-t border-gray-200 dark:border-gray-700 text-[11px] text-gray-400">
                        <div class="flex items-center gap-3 shrink-0">
                            <span class="hidden sm:inline">↑ ↓ navegar</span>
                            <span class="hidden sm:inline">↵ abrir</span>
                            <span class="hidden sm:inline">esc cerrar</span>
                        </div>
                        <span class="truncate">
                            {{ platformMode ? 'Secciones de la plataforma' : 'Tareas, extras, ideas, usuarios y canales' }}
                        </span>
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>

<style scoped>
.palette-enter-active,
.palette-leave-active {
    transition: opacity .15s ease;
}

.palette-enter-active > div,
.palette-leave-active > div {
    transition: transform .15s ease, opacity .15s ease;
}

.palette-enter-from,
.palette-leave-to {
    opacity: 0;
}

.palette-enter-from > div,
.palette-leave-to > div {
    transform: translateY(-8px) scale(.98);
    opacity: 0;
}
</style>
