<script setup>
import { computed } from 'vue'
import { Link } from '@inertiajs/vue3'
import { ChevronLeft, ChevronRight } from 'lucide-vue-next'

const props = defineProps({
    links: Array,
})

const links = computed(() => props.links || [])
const len = computed(() => links.value.length)
</script>

<template>
    <nav class="flex items-center justify-center gap-1.5 flex-wrap" aria-label="Paginación">
        <template
            v-for="(link, i) in links"
            :key="link.label"
        >

            <Link
                v-if="i === 0 && link.url"
                :href="link.url"
                class="px-3 py-2 rounded-xl border text-sm transition bg-white dark:bg-gray-800 border-gray-300 dark:border-gray-700 text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700"
                aria-label="Página anterior"
            >
                <ChevronLeft class="w-4 h-4" />
            </Link>

            <span
                v-else-if="i === 0"
                class="px-3 py-2 rounded-xl border border-gray-200 dark:border-gray-800 text-gray-300 dark:text-gray-600 text-sm cursor-not-allowed"
                aria-disabled="true"
                aria-label="Página anterior"
            >
                <ChevronLeft class="w-4 h-4" />
            </span>

            <Link
                v-else-if="i === len - 1 && link.url"
                :href="link.url"
                class="px-3 py-2 rounded-xl border text-sm transition bg-white dark:bg-gray-800 border-gray-300 dark:border-gray-700 text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700"
                aria-label="Página siguiente"
            >
                <ChevronRight class="w-4 h-4" />
            </Link>

            <span
                v-else-if="i === len - 1"
                class="px-3 py-2 rounded-xl border border-gray-200 dark:border-gray-800 text-gray-300 dark:text-gray-600 text-sm cursor-not-allowed"
                aria-disabled="true"
                aria-label="Página siguiente"
            >
                <ChevronRight class="w-4 h-4" />
            </span>

            <Link
                v-else-if="link.url"
                :href="link.url"
                class="px-3.5 py-2 rounded-xl border text-sm transition font-medium min-w-[36px] text-center"
                :class="[
                    link.active
                        ? 'bg-indigo-600 text-white border-indigo-600 shadow-sm shadow-indigo-600/30'
                        : 'bg-white dark:bg-gray-800 border-gray-300 dark:border-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700'
                ]"
                :aria-current="link.active ? 'page' : undefined"
                v-text="link.label"
            />

            <span
                v-else
                class="px-3.5 py-2 rounded-xl border border-gray-200 dark:border-gray-800 text-gray-400 dark:text-gray-600 text-sm min-w-[36px] text-center"
                aria-disabled="true"
                v-text="link.label"
            />

        </template>
    </nav>
</template>
