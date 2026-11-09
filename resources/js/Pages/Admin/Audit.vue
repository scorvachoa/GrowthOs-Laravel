<script setup>
import { ref } from 'vue'
import { router } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import PageHeader from '@/Components/UI/PageHeader.vue'
import StatCard from '@/Components/UI/StatCard.vue'
import SearchInput from '@/Components/Forms/SearchInput.vue'
import Pagination from '@/Components/UI/Pagination.vue'
import { useDebounce } from '@/Composables/useDebounce'
import { useFormat } from '@/Composables/useFormat'
import { Activity, ChevronDown, ChevronRight, ScrollText, X } from 'lucide-vue-next'

const props = defineProps({
    activities: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    organizationOptions: { type: Array, default: () => [] },
    eventOptions: { type: Array, default: () => [] },
    logOptions: { type: Array, default: () => [] },
    summary: { type: Object, default: () => ({}) },
})

const { formatNumber } = useFormat()

const search = ref(props.filters?.search || '')
const organizationId = ref(props.filters?.organization_id || '')
const event = ref(props.filters?.event || '')
const log = ref(props.filters?.log || '')
const from = ref(props.filters?.from || '')
const to = ref(props.filters?.to || '')

const expandedId = ref(null)

const eventColors = {
    created: 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300',
    updated: 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300',
    deleted: 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300',
    restored: 'bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300',
}

const applyFilters = () => {
    router.get('/admin/audit', {
        search: search.value || undefined,
        organization_id: organizationId.value || undefined,
        event: event.value || undefined,
        log: log.value || undefined,
        from: from.value || undefined,
        to: to.value || undefined,
    }, { preserveState: true, replace: true })
}

useDebounce(search, applyFilters)

const clearFilters = () => {
    search.value = ''
    organizationId.value = ''
    event.value = ''
    log.value = ''
    from.value = ''
    to.value = ''
    applyFilters()
}

const hasFilters = () => !!(search.value || organizationId.value || event.value || log.value || from.value || to.value)

const toggle = id => {
    expandedId.value = expandedId.value === id ? null : id
}
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <PageHeader title="Auditoría" subtitle="Registro de acciones realizadas en la plataforma y sus empresas" :icon="ScrollText" />

            <!-- Resumen -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <StatCard title="Eventos registrados" :value="formatNumber(summary.total)" color="#6366f1" />
                <StatCard title="Hoy" :value="formatNumber(summary.today)" color="#0ea5e9" />
                <StatCard title="Últimos 7 días" :value="formatNumber(summary.last_week)" color="#22c55e" />
            </div>

            <!-- Filtros -->
            <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-800 p-4">
                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-6 gap-3">
                    <div class="xl:col-span-2">
                        <SearchInput v-model="search" placeholder="Buscar descripción o usuario..." />
                    </div>

                    <select v-model="organizationId" @change="applyFilters"
                        class="rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">Todas las empresas</option>
                        <option v-for="opt in organizationOptions" :key="opt.value" :value="opt.value">
                            {{ opt.label }}
                        </option>
                    </select>

                    <select v-model="log" @change="applyFilters"
                        class="rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">Todos los canales</option>
                        <option v-for="opt in logOptions" :key="opt.value" :value="opt.value">
                            {{ opt.label }}
                        </option>
                    </select>

                    <select v-model="event" @change="applyFilters"
                        class="rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">Todos los eventos</option>
                        <option v-for="opt in eventOptions" :key="opt.value" :value="opt.value">
                            {{ opt.label }}
                        </option>
                    </select>

                    <div class="flex items-center gap-2">
                        <input v-model="from" type="date" @change="applyFilters" aria-label="Desde"
                            class="w-full rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:border-indigo-500 focus:ring-indigo-500" />
                        <span class="text-gray-400 text-sm">–</span>
                        <input v-model="to" type="date" @change="applyFilters" aria-label="Hasta"
                            class="w-full rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:border-indigo-500 focus:ring-indigo-500" />
                    </div>
                </div>

                <div v-if="hasFilters()" class="mt-3 flex justify-end">
                    <button @click="clearFilters"
                        class="inline-flex items-center gap-1.5 text-sm text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200 transition">
                        <X class="w-4 h-4" /> Limpiar filtros
                    </button>
                </div>
            </div>

            <!-- Tabla -->
            <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-800 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 dark:border-gray-700">
                                <th class="w-8 px-2 py-4"></th>
                                <th class="text-left px-4 py-4 font-semibold text-gray-500 dark:text-gray-400 w-[130px]">Fecha</th>
                                <th class="text-left px-4 py-4 font-semibold text-gray-500 dark:text-gray-400 w-[110px]">Evento</th>
                                <th class="text-left px-4 py-4 font-semibold text-gray-500 dark:text-gray-400">Descripción</th>
                                <th class="text-left px-4 py-4 font-semibold text-gray-500 dark:text-gray-400 w-[170px]">Usuario</th>
                                <th class="text-left px-4 py-4 font-semibold text-gray-500 dark:text-gray-400 w-[170px]">Empresa</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template v-for="activity in activities.data" :key="activity.id">
                                <tr class="border-b border-gray-100 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-700/50 transition">
                                    <td class="px-2 py-4">
                                        <button v-if="activity.changes.length" @click="toggle(activity.id)"
                                            class="p-1 rounded-lg text-gray-400 hover:text-indigo-600 dark:hover:text-indigo-400 transition"
                                            :title="expandedId === activity.id ? 'Ocultar detalle' : 'Ver detalle'">
                                            <ChevronDown v-if="expandedId === activity.id" class="w-4 h-4" />
                                            <ChevronRight v-else class="w-4 h-4" />
                                        </button>
                                    </td>
                                    <td class="px-4 py-4 whitespace-nowrap">
                                        <p class="text-gray-900 dark:text-white">{{ activity.created_at }}</p>
                                        <p class="text-xs text-gray-400">{{ activity.created_at_human }}</p>
                                    </td>
                                    <td class="px-4 py-4">
                                        <span class="inline-flex items-center text-xs font-medium px-2.5 py-1 rounded-full whitespace-nowrap"
                                            :class="eventColors[activity.event] || 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300'">
                                            {{ activity.event_label || activity.log_label }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-4">
                                        <p class="text-gray-900 dark:text-white">{{ activity.description }}</p>
                                        <p v-if="activity.subject" class="text-xs text-gray-400">{{ activity.subject }}</p>
                                    </td>
                                    <td class="px-4 py-4 text-gray-600 dark:text-gray-300">
                                        {{ activity.causer || 'Sistema' }}
                                    </td>
                                    <td class="px-4 py-4 text-gray-600 dark:text-gray-300">
                                        {{ activity.organization || '—' }}
                                    </td>
                                </tr>

                                <tr v-if="expandedId === activity.id" class="border-b border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-800/50">
                                    <td></td>
                                    <td colspan="5" class="px-4 py-4">
                                        <p class="text-xs font-semibold uppercase tracking-wider text-gray-400 mb-2">
                                            Datos registrados
                                        </p>
                                        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-1.5">
                                            <div v-for="change in activity.changes" :key="change.key" class="flex gap-2 text-sm">
                                                <dt class="font-medium text-gray-500 dark:text-gray-400 shrink-0">{{ change.key }}:</dt>
                                                <dd class="text-gray-900 dark:text-white break-words min-w-0">{{ change.value }}</dd>
                                            </div>
                                        </dl>
                                    </td>
                                </tr>
                            </template>

                            <tr v-if="!activities.data.length">
                                <td colspan="6" class="text-center py-12 text-gray-400 dark:text-gray-500 text-sm">
                                    <ScrollText class="w-10 h-10 mx-auto mb-2 opacity-40" />
                                    No hay eventos para los filtros seleccionados
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    <Activity class="w-4 h-4 inline -mt-0.5" />
                    {{ activities.total }} eventos
                    <span v-if="activities.from && activities.to"> · mostrando {{ activities.from }}–{{ activities.to }}</span>
                </p>
                <Pagination v-if="activities.links" :links="activities.links" />
            </div>
        </div>
    </AppLayout>
</template>
