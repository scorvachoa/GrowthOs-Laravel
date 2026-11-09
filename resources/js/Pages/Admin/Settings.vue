<script setup>
import { useForm } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import PageHeader from '@/Components/UI/PageHeader.vue'
import TextInput from '@/Components/Forms/TextInput.vue'
import PrimaryButton from '@/Components/UI/PrimaryButton.vue'
import { useFormat } from '@/Composables/useFormat'
import { Building2, Gauge, Info, Receipt, Save, Undo2 } from 'lucide-vue-next'

const props = defineProps({
    settings: { type: Object, required: true },
    effective: { type: Object, default: () => ({}) },
    quotaModes: { type: Array, default: () => [] },
    eventLimits: { type: Array, default: () => [] },
    trialLimit: { type: Number, default: 365 },
})

const { formatNumber } = useFormat()

const form = useForm({
    platform_name: props.settings.platform_name || '',
    support_email: props.settings.support_email || '',
    default_trial_days: props.settings.default_trial_days ?? 0,
    quota_mode: props.settings.quota_mode || '',
    safety_ceiling: props.settings.safety_ceiling ?? '',
})

// Los campos de cuota vacíos viajan como null: eso significa "heredar de
// config/quotas.php" (QUOTA_MODE / QUOTA_SAFETY_CEILING).
form.transform(data => ({
    ...data,
    support_email: data.support_email || null,
    quota_mode: data.quota_mode || null,
    safety_ceiling: data.safety_ceiling === '' || data.safety_ceiling === null
        ? null
        : Number(data.safety_ceiling),
}))

const submit = () => {
    form.put('/admin/settings', { preserveScroll: true })
}

const reset = () => {
    form.defaults({
        platform_name: props.settings.platform_name || '',
        support_email: props.settings.support_email || '',
        default_trial_days: props.settings.default_trial_days ?? 0,
        quota_mode: props.settings.quota_mode || '',
        safety_ceiling: props.settings.safety_ceiling ?? '',
    })
    form.reset()
    form.clearErrors()
}

const ceilingPlaceholder = () => (props.effective.safety_ceiling_inherited
    ? `Heredado: ${formatNumber(props.effective.safety_ceiling)}`
    : formatNumber(props.effective.safety_ceiling))

const modeLabel = value => props.quotaModes.find(mode => mode.value === value)?.label || value
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <PageHeader title="Configuración" :icon="Gauge"
                subtitle="Ajustes globales del SaaS: identidad, altas de empresas y cuotas de IA" />

            <form @submit.prevent="submit" class="space-y-6">
                <!-- Identidad -->
                <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-800 p-6 space-y-5">
                    <div class="flex items-center gap-2">
                        <Building2 class="w-4 h-4 text-indigo-500" />
                        <h2 class="text-base font-semibold text-gray-900 dark:text-white">Identidad de la plataforma</h2>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <TextInput v-model="form.platform_name" label="Nombre de la plataforma"
                            placeholder="GrowthOS" :error="form.errors.platform_name" />

                        <TextInput v-model="form.support_email" type="email" label="Email de soporte"
                            placeholder="soporte@tu-dominio.com" :error="form.errors.support_email" />
                    </div>

                    <p class="text-xs text-gray-400 dark:text-gray-500 flex items-start gap-1.5">
                        <Info class="w-3.5 h-3.5 mt-0.5 shrink-0" />
                        <span>
                            El nombre se muestra en la barra lateral. El email aparece en la página de cuenta
                            bloqueada para que el usuario sepa a quién escribir.
                        </span>
                    </p>
                </div>

                <!-- Comercial -->
                <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-800 p-6 space-y-5">
                    <div class="flex items-center gap-2">
                        <Receipt class="w-4 h-4 text-indigo-500" />
                        <h2 class="text-base font-semibold text-gray-900 dark:text-white">Alta de empresas</h2>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label for="default-trial-days" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5">
                                Días de trial por defecto
                            </label>
                            <input
                                id="default-trial-days"
                                v-model.number="form.default_trial_days"
                                type="number"
                                min="0"
                                :max="trialLimit"
                                class="w-full rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:border-indigo-500 focus:ring-indigo-500"
                            />
                            <p v-if="form.errors.default_trial_days" class="mt-1 text-xs text-red-500">
                                {{ form.errors.default_trial_days }}
                            </p>
                            <p class="mt-1.5 text-xs text-gray-400 dark:text-gray-500">
                                Se aplica a las empresas nuevas. <span class="font-medium">0 = alta directa como activa</span>,
                                sin trial. Máximo {{ trialLimit }} días.
                            </p>
                        </div>

                        <div class="rounded-xl bg-gray-50 dark:bg-gray-800/60 border border-gray-100 dark:border-gray-800 p-4">
                            <p class="text-xs font-semibold uppercase tracking-wide text-gray-400 dark:text-gray-500 mb-1">
                                Efecto actual
                            </p>
                            <p class="text-sm text-gray-700 dark:text-gray-300">
                                <template v-if="form.default_trial_days > 0">
                                    Las empresas nuevas se crean en <span class="font-medium">trial</span>
                                    durante {{ form.default_trial_days }} día(s) y luego se bloquean si no
                                    se les asigna un plan.
                                </template>
                                <template v-else>
                                    Las empresas nuevas se crean <span class="font-medium">activas</span>,
                                    sin período de prueba.
                                </template>
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Cuotas -->
                <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-800 p-6 space-y-5">
                    <div class="flex items-center gap-2">
                        <Gauge class="w-4 h-4 text-indigo-500" />
                        <h2 class="text-base font-semibold text-gray-900 dark:text-white">Cuotas de IA</h2>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label for="quota-mode" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5">
                                Modo de cuotas
                            </label>
                            <select
                                id="quota-mode"
                                v-model="form.quota_mode"
                                class="w-full rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:border-indigo-500 focus:ring-indigo-500"
                            >
                                <option value="">Heredar del entorno ({{ modeLabel(effective.quota_mode) }})</option>
                                <option v-for="mode in quotaModes" :key="mode.value" :value="mode.value">
                                    {{ mode.label }}
                                </option>
                            </select>
                            <p v-if="form.errors.quota_mode" class="mt-1 text-xs text-red-500">{{ form.errors.quota_mode }}</p>
                            <p class="mt-1.5 text-xs text-gray-400 dark:text-gray-500">
                                <span v-if="effective.quota_mode_inherited" class="inline-flex items-center gap-1">
                                    Heredando <code>QUOTA_MODE</code> del
                                    <code>.env</code>: <span class="font-medium">{{ modeLabel(effective.quota_mode) }}</span>
                                </span>
                                <span v-else>
                                    Override activo: <span class="font-medium">{{ modeLabel(effective.quota_mode) }}</span>
                                    (ignora <code>QUOTA_MODE</code>).
                                </span>
                            </p>
                        </div>

                        <div>
                            <label for="safety-ceiling" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5">
                                Techo de seguridad (eventos/mes)
                            </label>
                            <input
                                id="safety-ceiling"
                                v-model="form.safety_ceiling"
                                type="number"
                                min="1"
                                max="1000000"
                                :placeholder="ceilingPlaceholder()"
                                class="w-full rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:border-indigo-500 focus:ring-indigo-500"
                            />
                            <p v-if="form.errors.safety_ceiling" class="mt-1 text-xs text-red-500">{{ form.errors.safety_ceiling }}</p>
                            <p class="mt-1.5 text-xs text-gray-400 dark:text-gray-500">
                                <span v-if="effective.safety_ceiling_inherited" class="inline-flex items-center gap-1">
                                    Heredando <code>QUOTA_SAFETY_CEILING</code>: <span class="font-medium">{{ formatNumber(effective.safety_ceiling) }}</span>
                                </span>
                                <span v-else>
                                    Override activo: <span class="font-medium">{{ formatNumber(effective.safety_ceiling) }}</span>
                                    (ignora <code>QUOTA_SAFETY_CEILING</code>).
                                </span>
                                Vacío = heredar. Se aplica siempre, en cualquier modo.
                            </p>
                        </div>
                    </div>

                    <!-- Límites por evento (solo lectura) -->
                    <div class="pt-2">
                        <p class="text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                            Límites mensuales por evento
                        </p>
                        <p class="text-xs text-gray-400 dark:text-gray-500 mb-3">
                            Se configuran en <code>config/quotas.php</code> (<code>QUOTA_*</code>). «Sin límite» = null.
                            Sólo bloquean con el modo <span class="font-medium">Aplicar límites del plan</span>.
                        </p>

                        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-2">
                            <div v-for="limit in eventLimits" :key="limit.event"
                                class="flex items-center justify-between gap-3 rounded-xl border border-gray-100 dark:border-gray-800 bg-gray-50 dark:bg-gray-800/60 px-3 py-2">
                                <code class="text-xs text-gray-600 dark:text-gray-300 truncate">{{ limit.event }}</code>
                                <span class="text-xs font-medium shrink-0"
                                    :class="limit.limit === null ? 'text-gray-400' : 'text-indigo-600 dark:text-indigo-400'">
                                    {{ limit.limit === null ? 'Sin límite' : formatNumber(limit.limit) }}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Acciones -->
                <div class="flex flex-wrap items-center justify-end gap-3">
                    <button type="button" @click="reset" :disabled="form.processing"
                        class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border border-gray-300 dark:border-gray-600 text-sm font-medium text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-800 transition disabled:opacity-50">
                        <Undo2 class="w-4 h-4" /> Descartar cambios
                    </button>

                    <PrimaryButton type="submit" :disabled="form.processing">
                        <Save class="w-4 h-4" />
                        {{ form.processing ? 'Guardando...' : 'Guardar cambios' }}
                    </PrimaryButton>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
