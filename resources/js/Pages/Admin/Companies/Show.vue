<script setup>
import { ref } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import PageHeader from '@/Components/UI/PageHeader.vue'
import StatCard from '@/Components/UI/StatCard.vue'
import TextInput from '@/Components/Forms/TextInput.vue'
import Modal from '@/Components/Modals/Modal.vue'
import PrimaryButton from '@/Components/UI/PrimaryButton.vue'
import { useFormat } from '@/Composables/useFormat'
import { useCopyFeedback } from '@/Composables/useCopyFeedback'
import {
    ArrowLeft,
    Ban,
    Check,
    Copy,
    Pencil,
    LogIn,
    Play,
    Activity,
    Users,
    ScrollText,
    CreditCard,
} from 'lucide-vue-next'

const props = defineProps({
    organization: { type: Object, required: true },
    metrics: { type: Object, required: true },
    users: { type: Array, default: () => [] },
    activity: { type: Array, default: () => [] },
    subscriptionEvents: { type: Array, default: () => [] },
})

const { formatDate, formatNumber } = useFormat()
const { copiedKey, copy } = useCopyFeedback()

const statusColors = {
    active: 'bg-green-100 text-green-700 dark:bg-green-900 dark:text-green-300',
    trial: 'bg-blue-100 text-blue-700 dark:bg-blue-900 dark:text-blue-300',
    suspended: 'bg-red-100 text-red-700 dark:bg-red-900 dark:text-red-300',
    expired: 'bg-amber-100 text-amber-700 dark:bg-amber-900 dark:text-amber-300',
}

const eventColors = {
    created: 'bg-indigo-500',
    trial_started: 'bg-blue-500',
    trial_expired: 'bg-amber-500',
    plan_changed: 'bg-violet-500',
    suspended: 'bg-red-500',
    reactivated: 'bg-green-500',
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

const showPlanModal = ref(false)
const showSuspendModal = ref(false)

const planForm = ref({
    plan: props.organization.plan || '',
    trial_ends_at: props.organization.trial_ends_at || '',
    note: '',
})

const suspendForm = ref({ note: '' })

const totalUsage = () =>
    Object.values(props.metrics.usage_this_month || {}).reduce((a, b) => a + b, 0)

const openPlanModal = () => {
    planForm.value = {
        plan: props.organization.plan || '',
        trial_ends_at: props.organization.trial_ends_at || '',
        note: '',
    }
    showPlanModal.value = true
}

const submitPlan = () => {
    router.patch(`/admin/companies/${props.organization.id}/plan`, {
        plan: planForm.value.plan || null,
        trial_ends_at: planForm.value.trial_ends_at || null,
        note: planForm.value.note || null,
    }, {
        preserveState: true,
        onSuccess: () => { showPlanModal.value = false },
    })
}

const openSuspendModal = () => {
    suspendForm.value = { note: '' }
    showSuspendModal.value = true
}

const confirmSuspend = () => {
    router.patch(`/admin/companies/${props.organization.id}/suspend`, {
        note: suspendForm.value.note || null,
    }, {
        preserveState: true,
        onSuccess: () => { showSuspendModal.value = false },
    })
}

const activate = () => {
    router.patch(`/admin/companies/${props.organization.id}/activate`, {}, { preserveState: true })
}

const enterCompany = () => {
    router.post('/company/switch', {
        company_id: props.organization.id,
        go_to_dashboard: true,
    })
}
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <PageHeader :title="organization.name" :subtitle="`Empresa creada el ${organization.created_at}`">
                <button @click="enterCompany"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium shadow-sm transition">
                    <LogIn class="w-4 h-4" /> Entrar a la empresa
                </button>
                <Link :href="`/company/${organization.id}/edit`"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-xl border border-gray-300 dark:border-gray-600 text-sm font-medium text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-800 transition">
                    <Pencil class="w-4 h-4" /> Editar
                </Link>
                <Link :href="`/admin/audit?organization_id=${organization.id}`"
                    class="inline-flex items-center gap-2 px-4 py-2 rounded-xl border border-gray-300 dark:border-gray-600 text-sm font-medium text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-800 transition">
                    <ScrollText class="w-4 h-4" /> Auditoría
                </Link>
            </PageHeader>

            <div>
                <Link href="/admin/companies"
                    class="inline-flex items-center gap-1.5 text-sm text-gray-500 dark:text-gray-400 hover:text-indigo-600 dark:hover:text-indigo-400 transition">
                    <ArrowLeft class="w-4 h-4" /> Volver a empresas
                </Link>
            </div>

            <!-- Ficha de la empresa -->
            <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-800 p-6">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div class="flex items-center gap-4 min-w-0">
                        <div v-if="organization.logo_url"
                            class="w-14 h-14 rounded-xl overflow-hidden shrink-0 border border-gray-100 dark:border-gray-800">
                            <img :src="organization.logo_url" :alt="organization.name" class="w-full h-full object-cover" />
                        </div>
                        <div v-else
                            class="w-14 h-14 rounded-xl flex items-center justify-center text-white text-lg font-bold shrink-0"
                            :style="{ backgroundColor: organization.primary_color || '#4f46e5' }">
                            {{ organization.name.charAt(0) }}
                        </div>

                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="text-lg font-semibold text-gray-900 dark:text-white truncate">
                                    {{ organization.name }}
                                </h2>
                                <span class="inline-flex items-center text-xs font-medium px-2.5 py-1 rounded-full"
                                    :class="statusColors[organization.status] || 'bg-gray-100 text-gray-700'">
                                    {{ organization.status_label }}
                                </span>
                            </div>
                            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                                Plan: <span class="font-medium text-gray-700 dark:text-gray-300">{{ organization.plan || 'Sin plan' }}</span>
                                <span v-if="organization.trial_ends_at"> · Trial hasta {{ formatDate(organization.trial_ends_at) }}</span>
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center gap-2">
                        <button @click="openPlanModal"
                            class="inline-flex items-center gap-2 px-3 py-2 rounded-xl border border-gray-300 dark:border-gray-600 text-sm font-medium text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-800 transition">
                            <Pencil class="w-4 h-4" /> Plan
                        </button>
                        <button v-if="organization.status !== 'suspended'" @click="openSuspendModal"
                            class="inline-flex items-center gap-2 px-3 py-2 rounded-xl border border-red-200 dark:border-red-800 text-sm font-medium text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-900/20 transition">
                            <Ban class="w-4 h-4" /> Suspender
                        </button>
                        <button v-else @click="activate"
                            class="inline-flex items-center gap-2 px-3 py-2 rounded-xl border border-green-200 dark:border-green-800 text-sm font-medium text-green-600 dark:text-green-400 hover:bg-green-50 dark:hover:bg-green-900/20 transition">
                            <Play class="w-4 h-4" /> Reactivar
                        </button>
                    </div>
                </div>

                <div class="mt-6 grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                    <div>
                        <p class="text-xs font-medium text-gray-400 uppercase tracking-wider">Código de invitación (Admin)</p>
                        <button v-if="organization.admin_invite_code" @click="copy(organization.admin_invite_code, 'admin')"
                            class="mt-1 inline-flex items-center gap-2 font-mono text-gray-900 dark:text-white hover:text-indigo-600 dark:hover:text-indigo-400 transition">
                            {{ organization.admin_invite_code }}
                            <Check v-if="copiedKey === 'admin'" class="w-4 h-4 text-green-500" />
                            <Copy v-else class="w-4 h-4 text-gray-400" />
                        </button>
                        <p v-else class="mt-1 text-gray-400">Sin código</p>
                    </div>
                    <div>
                        <p class="text-xs font-medium text-gray-400 uppercase tracking-wider">Código de invitación (Empleado)</p>
                        <button v-if="organization.invite_code" @click="copy(organization.invite_code, 'employee')"
                            class="mt-1 inline-flex items-center gap-2 font-mono text-gray-900 dark:text-white hover:text-indigo-600 dark:hover:text-indigo-400 transition">
                            {{ organization.invite_code }}
                            <Check v-if="copiedKey === 'employee'" class="w-4 h-4 text-green-500" />
                            <Copy v-else class="w-4 h-4 text-gray-400" />
                        </button>
                        <p v-else class="mt-1 text-gray-400">Sin código</p>
                    </div>
                </div>
            </div>

            <!-- Métricas -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
                <StatCard title="Usuarios" :value="formatNumber(metrics.users)" color="#6366f1" />
                <StatCard title="Canales" :value="formatNumber(metrics.channels)" color="#0ea5e9" />
                <StatCard title="Tareas publicadas" :value="formatNumber(metrics.published)" color="#22c55e" />
                <StatCard title="Uso IA este mes" :value="formatNumber(totalUsage())" color="#a855f7" />
            </div>

            <!-- Historial de suscripción -->
            <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-800 overflow-hidden">
                <div class="flex items-center gap-2 px-6 py-4 border-b border-gray-100 dark:border-gray-800">
                    <CreditCard class="w-4 h-4 text-indigo-500" />
                    <h2 class="text-base font-semibold text-gray-900 dark:text-white">Historial de suscripción</h2>
                    <Link href="/admin/subscriptions"
                        class="ml-auto text-xs font-medium text-indigo-600 dark:text-indigo-400 hover:underline">
                        Ver todas
                    </Link>
                </div>

                <div v-if="!subscriptionEvents.length" class="px-6 py-10 text-center text-sm text-gray-400">
                    <CreditCard class="w-10 h-10 mx-auto mb-2 opacity-40" />
                    Sin cambios de suscripción registrados todavía
                </div>

                <ul v-else class="divide-y divide-gray-100 dark:divide-gray-800">
                    <li v-for="event in subscriptionEvents" :key="event.id" class="px-6 py-3 flex gap-3">
                        <span class="mt-1.5 w-2 h-2 rounded-full shrink-0"
                            :class="eventColors[event.type] || 'bg-gray-400'"></span>

                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                <p class="text-sm font-medium text-gray-900 dark:text-white">{{ event.type_label }}</p>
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
            </div>

            <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
                <!-- Usuarios -->
                <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-800 overflow-hidden">
                    <div class="flex items-center gap-2 px-6 py-4 border-b border-gray-100 dark:border-gray-800">
                        <Users class="w-4 h-4 text-indigo-500" />
                        <h2 class="text-base font-semibold text-gray-900 dark:text-white">Usuarios</h2>
                        <span class="ml-auto text-xs text-gray-400">{{ metrics.users }} en total</span>
                    </div>

                    <div v-if="!users.length" class="px-6 py-10 text-center text-sm text-gray-400">
                        <Users class="w-10 h-10 mx-auto mb-2 opacity-40" />
                        Esta empresa todavía no tiene usuarios
                    </div>

                    <ul v-else class="divide-y divide-gray-100 dark:divide-gray-800">
                        <li v-for="member in users" :key="member.id" class="px-6 py-3 flex items-center gap-3">
                            <div class="w-9 h-9 rounded-full bg-gray-100 dark:bg-gray-800 flex items-center justify-center text-sm font-semibold text-gray-600 dark:text-gray-300 shrink-0">
                                {{ member.name.charAt(0) }}
                            </div>
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-medium text-gray-900 dark:text-white truncate">{{ member.name }}</p>
                                <p class="text-xs text-gray-400 truncate">{{ member.email }}</p>
                            </div>
                            <span v-if="member.role"
                                class="shrink-0 text-xs font-medium px-2.5 py-1 rounded-full bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                                {{ member.role }}
                            </span>
                        </li>
                    </ul>
                </div>

                <!-- Actividad -->
                <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-800 overflow-hidden">
                    <div class="flex items-center gap-2 px-6 py-4 border-b border-gray-100 dark:border-gray-800">
                        <Activity class="w-4 h-4 text-indigo-500" />
                        <h2 class="text-base font-semibold text-gray-900 dark:text-white">Actividad reciente</h2>
                    </div>

                    <div v-if="!activity.length" class="px-6 py-10 text-center text-sm text-gray-400">
                        <Activity class="w-10 h-10 mx-auto mb-2 opacity-40" />
                        Sin actividad registrada
                    </div>

                    <ul v-else class="divide-y divide-gray-100 dark:divide-gray-800">
                        <li v-for="log in activity" :key="log.id" class="px-6 py-3">
                            <p class="text-sm text-gray-900 dark:text-white">{{ log.description }}</p>
                            <p class="text-xs text-gray-400 mt-0.5">
                                {{ log.causer || 'Sistema' }} · {{ log.created_at }}
                            </p>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Plan -->
            <Modal :show="showPlanModal" title="Editar plan" @close="showPlanModal = false">
                <form @submit.prevent="submitPlan" class="space-y-4">
                    <h3 class="text-lg font-bold text-gray-900 dark:text-white">
                        Plan de {{ organization.name }}
                    </h3>

                    <TextInput
                        v-model="planForm.plan"
                        label="Plan (vacío = sin plan)"
                        placeholder="trial, basic, pro..."
                    />

                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5">
                            Fin de trial
                        </label>
                        <input
                            v-model="planForm.trial_ends_at"
                            type="date"
                            class="w-full rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:border-indigo-500 focus:ring-indigo-500"
                        />
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5">
                            Nota (opcional)
                        </label>
                        <textarea
                            v-model="planForm.note"
                            rows="2"
                            maxlength="500"
                            placeholder="Motivo del cambio, referencia de pago..."
                            class="w-full rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:border-indigo-500 focus:ring-indigo-500"
                        ></textarea>
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="showPlanModal = false"
                            class="px-4 py-2 rounded-xl border border-gray-300 dark:border-gray-600 text-sm font-medium text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                            Cancelar
                        </button>
                        <PrimaryButton class="inline-flex items-center gap-2">
                            <Check class="w-4 h-4" /> Guardar
                        </PrimaryButton>
                    </div>
                </form>
            </Modal>

            <!-- Suspender -->
            <Modal :show="showSuspendModal" title="Suspender empresa" @close="showSuspendModal = false">
                <div class="space-y-4">
                    <h3 class="text-lg font-bold text-gray-900 dark:text-white">
                        ¿Suspender {{ organization.name }}?
                    </h3>
                    <p class="text-sm text-gray-600 dark:text-gray-400">
                        Los usuarios de esta empresa perderán el acceso hasta que se reactive.
                    </p>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5">
                            Nota (opcional)
                        </label>
                        <textarea
                            v-model="suspendForm.note"
                            rows="2"
                            maxlength="500"
                            placeholder="Motivo de la suspensión..."
                            class="w-full rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:border-indigo-500 focus:ring-indigo-500"
                        ></textarea>
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="showSuspendModal = false"
                            class="px-4 py-2 rounded-xl border border-gray-300 dark:border-gray-600 text-sm font-medium text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                            Cancelar
                        </button>
                        <button type="button" @click="confirmSuspend"
                            class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-red-600 hover:bg-red-700 text-white text-sm font-semibold transition">
                            <Ban class="w-4 h-4" /> Suspender
                        </button>
                    </div>
                </div>
            </Modal>
        </div>
    </AppLayout>
</template>
