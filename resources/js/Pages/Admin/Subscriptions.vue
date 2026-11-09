<script setup>
import { ref } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import PageHeader from '@/Components/UI/PageHeader.vue'
import StatCard from '@/Components/UI/StatCard.vue'
import SearchInput from '@/Components/Forms/SearchInput.vue'
import Pagination from '@/Components/UI/Pagination.vue'
import { useDebounce } from '@/Composables/useDebounce'
import { useFormat } from '@/Composables/useFormat'
import {
    Building2,
    Clock,
    CreditCard,
    History,
    ShieldAlert,
    X,
} from 'lucide-vue-next'

const props = defineProps({
    organizations: { type: Array, default: () => [] },
    summary: { type: Object, default: () => ({}) },
    events: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    statusOptions: { type: Array, default: () => [] },
    planOptions: { type: Array, default: () => [] },
    typeOptions: { type: Array, default: () => [] },
})

const { formatDate, formatNumber } = useFormat()

const search = ref(props.filters?.search || '')
const status = ref(props.filters?.status || '')
const plan = ref(props.filters?.plan || '')
const type = ref(props.filters?.type || '')

const statusColors = {
    active: 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300',
    trial: 'bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300',
    suspended: 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300',
    expired: 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300',
}

const eventColors = {
    created: 'bg-indigo-500',
    trial_started: 'bg-blue-500',
    trial_expired: 'bg-amber-500',
    plan_changed: 'bg-violet-500',
    suspended: 'bg-red-500',
    reactivated: 'bg-green-500',
}

const applyFilters = () => {
    router.get('/admin/subscriptions', {
        search: search.value || undefined,
        status: status.value || undefined,
        plan: plan.value || undefined,
        type: type.value || undefined,
    }, { preserveState: true, replace: true })
}

useDebounce(search, applyFilters)

const clearFilters = () => {
    search.value = ''
    status.value = ''
    plan.value = ''
    type.value = ''
    applyFilters()
}

const hasFilters = () => !!(search.value || status.value || plan.value || type.value)

const trialBadge = org => {
    if (org.trial_days_left === null) return null
    if (org.trial_days_left <= 0) return { text: 'vence hoy', class: 'text-red-500' }
    if (org.trial_days_left <= 3) return { text: `vence en ${org.trial_days_left} d`, class: 'text-red-500' }
    if (org.trial_days_left <= 7) return { text: `vence en ${org.trial_days_left} d`, class: 'text-amber-500' }
    return { text: `quedan ${org.trial_days_left} d`, class: 'text-gray-400' }
}

const eventDetails = event => {
    const details = []

    if (event.from_plan !== event.to_plan) {
        details.push(`Plan: ${event.from_plan || 'sin plan'} → ${event.to_plan || 'sin plan'}`)
    }

    if (event.from_status !== event.to_status) {
        details.push(`Estado: ${event.from_status_label || '—'} → ${event.to_status_label || '—'}`)
    }

    if (event.trial_ends_at) {
        details.push(`Trial hasta ${formatDate(event.trial_ends_at)}`)
    }

    return details
}
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <PageHeader title="Suscripciones" :icon="CreditCard"
                subtitle="Estado comercial de las empresas, trials y historial de cambios" />

            <!-- Resumen -->
            <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
                <StatCard title="Empresas" :value="formatNumber(summary.total)" color="#6366f1" :icon="Building2" />
                <StatCard title="Activas" :value="formatNumber(summary.active)" color="#22c55e" :icon="CreditCard" />
                <StatCard title="En trial" :value="formatNumber(summary.trial)" color="#0ea5e9" :icon="Clock" />
                <StatCard title="Sin acceso" :value="formatNumber((summary.suspended || 0) + (summary.expired || 0))" color="#ef4444" :icon="ShieldAlert" />
                <StatCard title="Trials por vencer (7 d)" :value="formatNumber(summary.trial_ending_soon)" color="#f59e0b" :icon="History" />
            </div>

            <!-- Filtros -->
            <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-800 p-4">
                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
                    <SearchInput v-model="search" placeholder="Buscar empresa..." />

                    <select v-model="status" @change="applyFilters"
                        class="rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">Todos los estados</option>
                        <option v-for="opt in statusOptions" :key="opt.value" :value="opt.value">
                            {{ opt.label }}
                        </option>
                    </select>

                    <select v-model="plan" @change="applyFilters"
                        class="rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="">Todos los planes</option>
                        <option v-for="opt in planOptions" :key="opt.value" :value="opt.value">
                            {{ opt.label }}
                        </option>
                    </select>

                    <select v-model="type" @change="applyFilters"
                        class="rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:border-indigo-500 focus:ring-indigo-500"
                        aria-label="Tipo de evento">
                        <option value="">Todos los eventos</option>
                        <option v-for="opt in typeOptions" :key="opt.value" :value="opt.value">
                            {{ opt.label }}
                        </option>
                    </select>
                </div>

                <div v-if="hasFilters()" class="mt-3 flex justify-end">
                    <button @click="clearFilters"
                        class="inline-flex items-center gap-1.5 text-sm text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-200 transition">
                        <X class="w-4 h-4" /> Limpiar filtros
                    </button>
                </div>
            </div>

            <!-- Empresas -->
            <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-800 overflow-hidden">
                <div class="flex items-center gap-2 px-6 py-4 border-b border-gray-100 dark:border-gray-800">
                    <Building2 class="w-4 h-4 text-indigo-500" />
                    <h2 class="text-base font-semibold text-gray-900 dark:text-white">Estado de las empresas</h2>
                    <span class="ml-auto text-xs text-gray-400">{{ organizations.length }} empresas</span>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 dark:border-gray-700">
                                <th class="text-left px-6 py-3 font-semibold text-gray-500 dark:text-gray-400">Empresa</th>
                                <th class="text-left px-4 py-3 font-semibold text-gray-500 dark:text-gray-400 w-[120px]">Estado</th>
                                <th class="text-left px-4 py-3 font-semibold text-gray-500 dark:text-gray-400 w-[150px]">Plan</th>
                                <th class="text-left px-4 py-3 font-semibold text-gray-500 dark:text-gray-400 w-[190px]">Trial</th>
                                <th class="text-left px-4 py-3 font-semibold text-gray-500 dark:text-gray-400 w-[100px]">Usuarios</th>
                                <th class="text-right px-6 py-3 font-semibold text-gray-500 dark:text-gray-400 w-[110px]">Ficha</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="org in organizations" :key="org.id"
                                class="border-b border-gray-100 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-700/50 transition">
                                <td class="px-6 py-4">
                                    <Link :href="`/admin/companies/${org.id}`"
                                        class="font-medium text-gray-900 dark:text-white hover:text-indigo-600 dark:hover:text-indigo-400">
                                        {{ org.name }}
                                    </Link>
                                    <p class="text-xs text-gray-400">Desde {{ formatDate(org.created_at) }}</p>
                                </td>
                                <td class="px-4 py-4">
                                    <span class="inline-flex items-center text-xs font-medium px-2.5 py-1 rounded-full whitespace-nowrap"
                                        :class="statusColors[org.status] || 'bg-gray-100 text-gray-700'">
                                        {{ org.status_label }}
                                    </span>
                                </td>
                                <td class="px-4 py-4 text-gray-600 dark:text-gray-300">
                                    <span v-if="org.plan" class="font-medium">{{ org.plan }}</span>
                                    <span v-else class="text-gray-400">Sin plan</span>
                                </td>
                                <td class="px-4 py-4">
                                    <template v-if="org.trial_ends_at">
                                        <p class="text-gray-600 dark:text-gray-300">{{ formatDate(org.trial_ends_at) }}</p>
                                        <p v-if="trialBadge(org)" class="text-xs" :class="trialBadge(org).class">
                                            {{ trialBadge(org).text }}
                                        </p>
                                    </template>
                                    <span v-else class="text-gray-400">—</span>
                                </td>
                                <td class="px-4 py-4 text-gray-600 dark:text-gray-300">{{ org.users_count }}</td>
                                <td class="px-6 py-4 text-right">
                                    <Link :href="`/admin/companies/${org.id}`"
                                        class="inline-flex items-center gap-1.5 text-xs font-medium text-indigo-600 dark:text-indigo-400 hover:underline">
                                        <CreditCard class="w-3.5 h-3.5" /> Gestionar
                                    </Link>
                                </td>
                            </tr>

                            <tr v-if="!organizations.length">
                                <td colspan="6" class="text-center py-12 text-gray-400 dark:text-gray-500 text-sm">
                                    <Building2 class="w-10 h-10 mx-auto mb-2 opacity-40" />
                                    No hay empresas para los filtros seleccionados
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Historial -->
            <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-800 overflow-hidden">
                <div class="flex items-center gap-2 px-6 py-4 border-b border-gray-100 dark:border-gray-800">
                    <History class="w-4 h-4 text-indigo-500" />
                    <h2 class="text-base font-semibold text-gray-900 dark:text-white">Historial de eventos</h2>
                    <span class="ml-auto text-xs text-gray-400">
                        {{ summary.events_this_month || 0 }} este mes · {{ events.total }} en total
                    </span>
                </div>

                <div v-if="!events.data.length" class="px-6 py-12 text-center text-sm text-gray-400">
                    <Clock class="w-10 h-10 mx-auto mb-2 opacity-40" />
                    Sin eventos de suscripción para los filtros seleccionados
                </div>

                <ul v-else class="divide-y divide-gray-100 dark:divide-gray-800">
                    <li v-for="event in events.data" :key="event.id" class="px-6 py-4 flex gap-3">
                        <span class="mt-1.5 w-2 h-2 rounded-full shrink-0"
                            :class="eventColors[event.type] || 'bg-gray-400'"></span>

                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                <p class="text-sm font-medium text-gray-900 dark:text-white">{{ event.type_label }}</p>
                                <Link v-if="event.organization"
                                    :href="`/admin/companies/${event.organization_id}`"
                                    class="text-sm text-indigo-600 dark:text-indigo-400 hover:underline">
                                    {{ event.organization }}
                                </Link>
                                <span class="text-xs text-gray-400">{{ event.created_at }} · {{ event.created_at_human }}</span>
                            </div>

                            <div v-if="eventDetails(event).length" class="mt-1 flex flex-wrap gap-1.5">
                                <span v-for="detail in eventDetails(event)" :key="detail"
                                    class="inline-flex items-center text-[11px] font-medium px-2 py-0.5 rounded-full bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                                    {{ detail }}
                                </span>
                            </div>

                            <p v-if="event.note" class="mt-1.5 text-sm text-gray-600 dark:text-gray-400">{{ event.note }}</p>

                            <p class="mt-1 text-xs text-gray-400">por {{ event.causer || 'Sistema' }}</p>
                        </div>
                    </li>
                </ul>

                <div v-if="events.links" class="px-6 py-4 border-t border-gray-100 dark:border-gray-800">
                    <Pagination :links="events.links" />
                </div>
            </div>

            <!-- Nota de alcance -->
            <p class="text-xs text-gray-400 dark:text-gray-500 flex items-start gap-1.5">
                <ShieldAlert class="w-3.5 h-3.5 mt-0.5 shrink-0" />
                <span>
                    Los trials vencidos se marcan como expirados automáticamente (a diario y al abrir este panel).
                    Los cambios de plan, suspensiones y reactivaciones se registran desde la ficha de cada empresa.
                </span>
            </p>
        </div>
    </AppLayout>
</template>
