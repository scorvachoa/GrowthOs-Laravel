<script setup>
import { inject, computed } from 'vue'
import { Link } from '@inertiajs/vue3'
import { ChevronDown } from 'lucide-vue-next'

const props = defineProps({
    item: Object,
    active: { type: Boolean, default: false },
    activeRoute: { type: String, default: '' },
    expanded: { type: Boolean, default: false },
})

const emit = defineEmits(['toggle', 'close'])

const collapsed = inject('sidebarCollapsed')

const hasChildren = computed(() => (props.item.children?.length ?? 0) > 0)

const hasActiveChild = computed(() =>
    hasChildren.value && props.item.children.some(child => child.route === props.activeRoute)
)

// Clics que burbujean al raíz: cierran el drawer móvil salvo cuando
// provienen de la fila de un grupo (que solo alterna el submenú).
const onRootClick = (event) => {
    if (event.target.closest('[data-parent-row]')) return
    emit('close')
}
</script>

<template>
    <div @click="onRootClick">
        <!-- Fila de grupo: enlaza al hub y alterna el submenú -->
        <template v-if="hasChildren">
            <div
                data-parent-row
                class="flex items-center rounded-xl transition-colors duration-150"
                :class="[
                    collapsed
                        ? 'justify-center p-3'
                        : 'gap-1 pl-4 pr-2 py-2.5',
                    active
                        ? 'bg-indigo-600 text-white shadow-sm shadow-indigo-600/30'
                        : hasActiveChild
                            ? 'bg-indigo-50 text-indigo-700 dark:bg-indigo-500/10 dark:text-indigo-300'
                            : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800/70',
                ]"
                @click="emit('toggle')"
            >
                <Link
                    :href="item.route"
                    class="flex items-center gap-3 min-w-0 flex-1 rounded-lg"
                    :title="collapsed ? item.title : undefined"
                    :aria-label="collapsed ? item.title : undefined"
                    :aria-current="active ? 'page' : undefined"
                >
                    <component
                        :is="item.icon"
                        class="w-5 h-5 shrink-0"
                    />

                    <span v-if="!collapsed" class="font-medium truncate">
                        {{ item.title }}
                    </span>
                </Link>

                <button
                    v-if="!collapsed"
                    type="button"
                    class="p-1 shrink-0 rounded-md hover:bg-black/5 dark:hover:bg-white/10 transition"
                    :aria-expanded="expanded"
                    :aria-label="expanded ? `Colapsar ${item.title}` : `Expandir ${item.title}`"
                    @click.stop="emit('toggle')"
                >
                    <ChevronDown
                        class="w-4 h-4 transition-transform duration-200"
                        :class="expanded ? 'rotate-180' : ''"
                    />
                </button>
            </div>
        </template>

        <!-- Entrada simple -->
        <Link
            v-else
            :href="item.route"
            class="flex items-center rounded-xl transition-colors duration-150"
            :class="[
                collapsed
                    ? 'justify-center p-3'
                    : 'gap-3 px-4 py-2.5',
                active
                    ? 'bg-indigo-600 text-white shadow-sm shadow-indigo-600/30'
                    : 'text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800/70',
            ]"
            :title="collapsed ? item.title : undefined"
            :aria-label="collapsed ? item.title : undefined"
            :aria-current="active ? 'page' : undefined"
        >
            <component
                :is="item.icon"
                class="w-5 h-5 shrink-0"
            />

            <span v-if="!collapsed" class="font-medium truncate flex-1">
                {{ item.title }}
            </span>

            <span
                v-if="!collapsed && item.comingSoon"
                class="shrink-0 text-[10px] font-semibold uppercase tracking-wide px-1.5 py-0.5 rounded-md bg-gray-100 text-gray-500 dark:bg-gray-800 dark:text-gray-400"
            >
                Pronto
            </span>
        </Link>

        <!-- Submenú desplegable -->
        <div
            v-if="hasChildren && expanded && !collapsed"
            class="relative mt-1 space-y-1 pl-11 before:absolute before:left-[26px] before:top-0 before:bottom-0 before:w-px before:bg-gray-200 dark:before:bg-gray-700 before:content-['']"
        >
            <Link
                v-for="child in item.children"
                :key="child.route"
                :href="child.route"
                class="relative flex items-center rounded-lg transition-colors duration-150 text-sm pr-3 py-2"
                :class="child.route === activeRoute
                    ? 'bg-indigo-50 text-indigo-700 font-medium dark:bg-indigo-500/10 dark:text-indigo-300'
                    : 'text-gray-500 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-800/70 hover:text-gray-900 dark:hover:text-gray-200'"
                :aria-current="child.route === activeRoute ? 'page' : undefined"
            >
                <span
                    v-if="child.route === activeRoute"
                    class="absolute -left-[22px] h-2 w-2 rounded-full bg-indigo-500 ring-4 ring-white dark:ring-gray-900"
                    aria-hidden="true"
                ></span>
                <span class="truncate">{{ child.title }}</span>
            </Link>
        </div>
    </div>
</template>
