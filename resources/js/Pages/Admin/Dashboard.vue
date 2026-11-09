<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import PageHeader from '@/Components/UI/PageHeader.vue'
import StatCard from '@/Components/UI/StatCard.vue'
import { Link } from '@inertiajs/vue3'
import { useFormat } from '@/Composables/useFormat'
import {
    Building2,
    Users,
    CheckCircle2,
    Sparkles,
    ArrowRight,
    Plus,
    Activity,
    Gauge,
} from 'lucide-vue-next'

const props = defineProps({
    stats: { type: Object, required: true },
})

const { formatNumber } = useFormat()

const statusStyles = {
    active: 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300',
    trial: 'bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300',
    suspended: 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300',
    expired: 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300',
}
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <PageHeader title="Plataforma" subtitle="Resumen general de GrowthOS" :icon="Gauge">
                <Link href="/company/create"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium shadow-sm transition">
                    <Plus class="w-4 h-4" /> Nueva empresa
                </Link>
                <Link href="/admin/companies"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-xl border border-gray-300 dark:border-gray-600 text-sm font-medium text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-800 transition">
                    <Building2 class="w-4 h-4" /> Ver empresas
                </Link>
            </PageHeader>

            <!-- KPIs -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
                <StatCard title="Empresas" :value="formatNumber(props.stats.organizations_total)" color="#6366f1" :icon="Building2" />
                <StatCard title="Usuarios" :value="formatNumber(props.stats.users_total)" color="#0ea5e9" :icon="Users" />
                <StatCard title="Publicadas este mes" :value="formatNumber(props.stats.tasks_published_this_month)" color="#22c55e" :icon="CheckCircle2" />
                <StatCard title="Uso IA este mes" :value="formatNumber(props.stats.ai_usage_this_month)" color="#a855f7" :icon="Sparkles" />
            </div>

            <!-- Estado de las empresas -->
            <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-800 p-6">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-base font-semibold text-gray-900 dark:text-white">Estado de las empresas</h2>
                    <span class="text-xs text-gray-400">
                        {{ formatNumber(props.stats.organizations_new_this_month) }} nuevas este mes
                    </span>
                </div>

                <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                    <div v-for="item in props.stats.organizations_by_status" :key="item.status"
                        class="rounded-xl border border-gray-100 dark:border-gray-800 p-4">
                        <span class="inline-flex items-center text-xs font-medium px-2.5 py-1 rounded-full"
                            :class="statusStyles[item.status] || 'bg-gray-100 text-gray-700'">
                            {{ item.label }}
                        </span>
                        <p class="mt-3 text-2xl font-bold text-gray-900 dark:text-white">{{ item.count }}</p>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
                <!-- Empresas recientes -->
                <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-800 overflow-hidden">
                    <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100 dark:border-gray-800">
                        <h2 class="text-base font-semibold text-gray-900 dark:text-white">Empresas recientes</h2>
                        <Link href="/admin/companies"
                            class="inline-flex items-center gap-1 text-sm text-indigo-600 dark:text-indigo-400 hover:text-indigo-700">
                            Ver todas <ArrowRight class="w-4 h-4" />
                        </Link>
                    </div>

                    <div v-if="!props.stats.recent_organizations.length" class="px-6 py-10 text-center text-sm text-gray-400">
                        <Building2 class="w-10 h-10 mx-auto mb-2 opacity-40" />
                        Todavía no hay empresas registradas
                    </div>

                    <div v-else class="divide-y divide-gray-100 dark:divide-gray-800">
                        <Link v-for="org in props.stats.recent_organizations" :key="org.id"
                            :href="`/admin/companies/${org.id}`"
                            class="flex items-center gap-3 px-6 py-3 hover:bg-gray-50 dark:hover:bg-gray-800/50 transition">
                            <div class="w-9 h-9 rounded-lg bg-indigo-600 flex items-center justify-center text-white text-sm font-bold shrink-0">
                                {{ org.name.charAt(0) }}
                            </div>
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-medium text-gray-900 dark:text-white truncate">{{ org.name }}</p>
                                <p class="text-xs text-gray-400">
                                    {{ org.users_count }} usuarios · {{ org.usage_this_month }} usos IA
                                </p>
                            </div>
                            <span class="inline-flex items-center text-xs font-medium px-2.5 py-1 rounded-full whitespace-nowrap"
                                :class="statusStyles[org.status] || 'bg-gray-100 text-gray-700'">
                                {{ org.status_label }}
                            </span>
                            <span class="text-xs text-gray-400 hidden sm:block">{{ org.plan || '—' }}</span>
                        </Link>
                    </div>
                </div>

                <!-- Actividad reciente -->
                <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-800 overflow-hidden">
                    <div class="flex items-center gap-2 px-6 py-4 border-b border-gray-100 dark:border-gray-800">
                        <Activity class="w-4 h-4 text-indigo-500" />
                        <h2 class="text-base font-semibold text-gray-900 dark:text-white">Actividad reciente</h2>
                    </div>

                    <div v-if="!props.stats.recent_activity.length" class="px-6 py-10 text-center text-sm text-gray-400">
                        <Gauge class="w-10 h-10 mx-auto mb-2 opacity-40" />
                        Sin actividad registrada
                    </div>

                    <ul v-else class="divide-y divide-gray-100 dark:divide-gray-800">
                        <li v-for="log in props.stats.recent_activity" :key="log.id" class="px-6 py-3">
                            <p class="text-sm text-gray-900 dark:text-white">{{ log.description }}</p>
                            <p class="text-xs text-gray-400 mt-0.5">
                                {{ log.causer || 'Sistema' }}
                                <span v-if="log.organization"> · {{ log.organization }}</span>
                                · {{ log.created_at }}
                            </p>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Accesos rápidos -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
                <Link href="/admin/companies"
                    class="flex items-center gap-3 p-4 rounded-2xl bg-white dark:bg-gray-900 border border-gray-100 dark:border-gray-800 hover:border-indigo-300 dark:hover:border-indigo-700 transition">
                    <Building2 class="w-5 h-5 text-indigo-500" />
                    <span class="text-sm font-medium text-gray-900 dark:text-white">Empresas</span>
                </Link>
                <div class="flex items-center gap-3 p-4 rounded-2xl bg-white dark:bg-gray-900 border border-gray-100 dark:border-gray-800 opacity-60">
                    <Users class="w-5 h-5 text-sky-500" />
                    <span class="text-sm font-medium text-gray-900 dark:text-white">Usuarios</span>
                </div>
                <div class="flex items-center gap-3 p-4 rounded-2xl bg-white dark:bg-gray-900 border border-gray-100 dark:border-gray-800 opacity-60">
                    <CheckCircle2 class="w-5 h-5 text-green-500" />
                    <span class="text-sm font-medium text-gray-900 dark:text-white">Suscripciones</span>
                </div>
                <div class="flex items-center gap-3 p-4 rounded-2xl bg-white dark:bg-gray-900 border border-gray-100 dark:border-gray-800 opacity-60">
                    <Sparkles class="w-5 h-5 text-purple-500" />
                    <span class="text-sm font-medium text-gray-900 dark:text-white">Estadísticas</span>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
