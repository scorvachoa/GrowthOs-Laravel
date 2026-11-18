<script setup>
import { computed, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import PageHeader from '@/Components/UI/PageHeader.vue'
import AiKeySlot from '@/Components/AI/AiKeySlot.vue'
import IntegrationCard from '@/Components/Integrations/IntegrationCard.vue'
import { KeyRound, ArrowLeft, ExternalLink, Info, Lock, Sparkles, User, Building2, Check, Loader2 } from 'lucide-vue-next'

const props = defineProps({
    ai: { type: Object, default: () => ({}) },
    integrations: { type: Array, default: () => [] },
    back_url: { type: String, default: '/settings' },
})

const ai = computed(() => ({
    enabled: false,
    providers: [],
    max_slots: 5,
    my_keys: [],
    company_keys: [],
    can_create_own: false,
    can_manage_company: false,
    env_fallback: {},
    ...(props.ai || {}),
}))

const slots = computed(() => Array.from({ length: ai.value.max_slots }, (_, index) => index + 1))

const enabledProviderLabels = computed(() => {
    const labels = ai.value.providers.filter((provider) => provider.enabled).map((provider) => provider.label)

    return labels.length ? labels.join(', ') : 'ningún proveedor'
})

const aiSections = computed(() => {
    const list = []

    if (ai.value.can_create_own) {
        list.push({
            key: 'user',
            scope: 'user',
            title: 'Mis claves',
            description: 'Se usan primero en las generaciones que tú lanzas. Si no tienes clave, se usa la de la empresa.',
            keys: ai.value.my_keys,
        })
    }

    if (ai.value.can_manage_company) {
        list.push({
            key: 'company',
            scope: 'company',
            title: 'Claves de la empresa',
            description: 'Las usa todo el equipo que no tenga una clave propia. Cualquiera con "editar empresa" puede administrarlas.',
            keys: ai.value.company_keys,
        })
    }

    return list
})

function credentialFor(keys, provider, slot) {
    return keys.find((key) => key.provider === provider && Number(key.slot) === slot) || null
}

function activeCount(keys, provider) {
    return keys.filter((key) => key.provider === provider && key.is_active).length
}

// Pestañas: sólo se muestran las que el usuario puede administrar.
const tabs = computed(() => {
    const list = []

    if (ai.value.can_create_own || props.integrations.some((provider) => provider.can_manage_own)) {
        list.push({ key: 'user', label: 'Personal', icon: User })
    }

    if (ai.value.can_manage_company || props.integrations.some((provider) => provider.can_manage_company)) {
        list.push({ key: 'company', label: 'De la empresa', icon: Building2 })
    }

    return list
})

const activeTab = ref('user')
const currentTab = computed(
    () => tabs.value.find((tab) => tab.key === activeTab.value) || tabs.value[0] || null
)

const activeAiSection = computed(
    () => aiSections.value.find((section) => section.key === currentTab.value?.key) || null
)

const visibleIntegrations = computed(() =>
    props.integrations.filter((provider) =>
        currentTab.value?.key === 'company' ? provider.can_manage_company : provider.can_manage_own
    )
)

const scopeDescription = computed(() =>
    currentTab.value?.key === 'company'
        ? 'Las usa todo el equipo que no tenga credenciales propias.'
        : 'Se usan antes que las de la empresa en las acciones que tú lanzas.'
)

// Modelo de IA: selección local por alcance (personal / empresa) + guardado
// explícito. La personal hereda el de la empresa si no se elige nada.
const modelSelection = ref({})
const savingModel = ref(null)

function modelKey(provider) {
    return `${activeAiSection.value?.scope || 'user'}:${provider.id}`
}

function selectedModel(provider) {
    const key = modelKey(provider)

    if (modelSelection.value[key] === undefined) {
        const inherits = activeAiSection.value?.scope === 'company'
        modelSelection.value[key] = inherits
            ? (provider.company_model || provider.model)
            : (provider.personal_model || '')
    }

    return modelSelection.value[key]
}

function setModel(provider, value) {
    modelSelection.value[modelKey(provider)] = value
}

function canEditModel(provider) {
    return activeAiSection.value?.scope === 'company'
        ? !!provider.can_edit_model
        : !!provider.can_edit_personal_model
}

function modelDirty(provider) {
    const saved = activeAiSection.value?.scope === 'company'
        ? (provider.company_model || provider.model || '')
        : (provider.personal_model || '')

    return selectedModel(provider) !== saved
}

function modelHelp(provider) {
    const value = selectedModel(provider)

    if (!value) {
        return `Tus generaciones usan el modelo de la empresa: ${provider.company_model || provider.model}.`
    }

    const option = (provider.models || []).find((item) => item.value === value)

    return activeAiSection.value?.scope === 'company'
        ? `Modelo usado en las generaciones de la empresa. ${option?.help || ''}`.trim()
        : `Modelo usado en las generaciones que tú lanzas. ${option?.help || ''}`.trim()
}

function saveModel(provider) {
    const scope = activeAiSection.value?.scope === 'company' ? 'company' : 'user'

    if (savingModel.value || !modelDirty(provider)) return

    const model = selectedModel(provider)

    router.put('/settings/keys/ai-model', { provider: provider.id, model, scope }, {
        preserveScroll: true,
        onStart: () => {
            savingModel.value = provider.id
        },
        onSuccess: () => {
            delete modelSelection.value[modelKey(provider)]
        },
        onFinish: () => {
            savingModel.value = null
        },
    })
}

function goBack() {
    router.get(props.back_url || '/settings')
}
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <PageHeader title="Claves de API" subtitle="Administra las claves de IA y de las integraciones sin tocar el .env" :icon="KeyRound">
                <template #leading>
                    <button @click="goBack" aria-label="Volver a configuración"
                        class="shrink-0 p-2.5 rounded-xl bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 text-gray-600 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition shadow-sm">
                        <ArrowLeft class="w-4 h-4" />
                    </button>
                </template>
            </PageHeader>

            <div class="flex items-start gap-2.5 rounded-2xl border border-indigo-100 dark:border-indigo-500/20 bg-indigo-50/60 dark:bg-indigo-500/5 px-4 py-3">
                <Info class="w-4 h-4 mt-0.5 shrink-0 text-indigo-500 dark:text-indigo-400" />
                <p class="text-sm text-indigo-900 dark:text-indigo-200">
                    Orden de uso: <strong>tu credencial</strong> → <strong>la de la empresa</strong> → respaldo del servidor.
                    Cada proveedor de IA tiene dos huecos (principal y respaldo). Los secretos nunca se muestran completos.
                </p>
            </div>

            <div v-if="tabs.length" role="tablist" aria-label="Alcance de las claves"
                class="inline-flex w-full sm:w-auto p-1 rounded-xl bg-gray-100 dark:bg-gray-800 border border-gray-200 dark:border-gray-700">
                <button v-for="tab in tabs" :key="`tab-${tab.key}`" type="button" role="tab"
                    :aria-selected="currentTab?.key === tab.key" aria-controls="keys-panel"
                    @click="activeTab = tab.key"
                    class="flex-1 sm:flex-none inline-flex items-center justify-center gap-2 px-4 py-2 rounded-lg text-sm font-medium transition"
                    :class="currentTab?.key === tab.key
                        ? 'bg-white dark:bg-gray-900 text-gray-900 dark:text-white shadow-sm'
                        : 'text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white'">
                    <component :is="tab.icon" class="w-4 h-4" />
                    {{ tab.label }}
                </button>
            </div>

            <div v-if="currentTab && (activeAiSection || visibleIntegrations.length)" id="keys-panel"
                role="tabpanel" class="space-y-8">
                <section v-if="ai.enabled && activeAiSection" class="space-y-5">
                    <div>
                        <h2 class="text-lg font-semibold text-gray-900 dark:text-white">Claves de IA</h2>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            Gemini, OpenAI y Claude. {{ activeAiSection.description }}
                        </p>
                    </div>

                    <div v-for="provider in ai.providers" :key="`ai-${activeAiSection.key}-${provider.id}`"
                        class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-800 p-4 sm:p-5 space-y-4">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="w-10 h-10 rounded-xl bg-indigo-50 dark:bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                                    <Sparkles class="w-4 h-4" />
                                </div>
                                <div class="min-w-0">
                                    <h4 class="font-semibold text-gray-900 dark:text-white truncate">{{ provider.label }}</h4>
                                    <p class="text-xs text-gray-500 dark:text-gray-400">
                                        <span class="font-mono">{{ provider.model }}</span>
                                        <span v-if="provider.enabled"> · {{ activeCount(activeAiSection.keys, provider.id) }} de {{ ai.max_slots }} activas</span>
                                    </p>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                <span v-if="!provider.enabled"
                                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                                    <Lock class="w-3 h-3" />
                                    Próximamente
                                </span>
                                <span v-if="ai.env_fallback[provider.id]"
                                    class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-semibold bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300">
                                    Respaldo en .env
                                </span>
                                <a v-if="provider.docs_url" :href="provider.docs_url" target="_blank" rel="noopener noreferrer"
                                    class="inline-flex items-center gap-1 text-xs font-medium text-indigo-600 dark:text-indigo-400 hover:underline">
                                    Obtener clave
                                    <ExternalLink class="w-3 h-3" />
                                </a>
                            </div>
                        </div>

                        <div v-if="canEditModel(provider)"
                            class="rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50/60 dark:bg-gray-900/40 p-3">
                            <div class="flex flex-wrap items-end gap-3">
                                <div class="min-w-[180px] flex-1 sm:max-w-xs">
                                    <label :for="`ai-model-${activeAiSection.key}-${provider.id}`"
                                        class="block text-xs font-medium text-gray-700 dark:text-gray-300">Modelo</label>
                                    <select :id="`ai-model-${activeAiSection.key}-${provider.id}`"
                                        :value="selectedModel(provider)"
                                        @change="setModel(provider, $event.target.value)"
                                        class="mt-1 w-full rounded-xl border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-sm text-gray-900 dark:text-gray-100 focus:border-indigo-500 focus:ring-indigo-500">
                                        <option v-if="activeAiSection.scope !== 'company'" value="">
                                            Heredar de la empresa ({{ provider.company_model || provider.model }})
                                        </option>
                                        <option v-for="option in provider.models" :key="option.value" :value="option.value">
                                            {{ option.label }}
                                        </option>
                                    </select>
                                </div>

                                <button type="button" @click="saveModel(provider)"
                                    :disabled="savingModel === provider.id || !modelDirty(provider)"
                                    class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-sm font-medium border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700 disabled:opacity-50 disabled:cursor-not-allowed transition">
                                    <Loader2 v-if="savingModel === provider.id" class="w-4 h-4 animate-spin" />
                                    <Check v-else class="w-4 h-4" />
                                    Guardar modelo
                                </button>
                            </div>

                            <p class="mt-2 text-[11px] text-gray-500 dark:text-gray-400">{{ modelHelp(provider) }}</p>
                        </div>

                        <p v-if="!provider.enabled" class="text-sm text-gray-500 dark:text-gray-400">
                            Estará disponible en una próxima actualización. Mientras tanto se pueden configurar las claves de {{ enabledProviderLabels }}.
                        </p>

                        <div v-else class="space-y-2.5">
                            <AiKeySlot v-for="slot in slots" :key="`ai-${activeAiSection.key}-${provider.id}-${slot}`"
                                :provider="provider.id" :provider-label="provider.label" :slot="slot"
                                :credential="credentialFor(activeAiSection.keys, provider.id, slot)" :scope="activeAiSection.scope" />
                        </div>
                    </div>
                </section>

                <section v-if="visibleIntegrations.length" class="space-y-5">
                    <div>
                        <h2 class="text-lg font-semibold text-gray-900 dark:text-white">Integraciones</h2>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            ElevenLabs y DeepL. {{ scopeDescription }} Si no guardas nada aquí, se usa el respaldo del .env.
                        </p>
                    </div>

                    <IntegrationCard v-for="provider in visibleIntegrations" :key="`integration-${currentTab.key}-${provider.id}`"
                        :provider="provider" :scope="currentTab.key" />
                </section>
            </div>
        </div>
    </AppLayout>
</template>
