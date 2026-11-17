<script setup>
import { computed } from 'vue'
import { router } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import PageHeader from '@/Components/UI/PageHeader.vue'
import AiKeySlot from '@/Components/AI/AiKeySlot.vue'
import { KeyRound, ArrowLeft, ExternalLink, Info, Lock, Sparkles } from 'lucide-vue-next'

const props = defineProps({
    providers: { type: Array, default: () => [] },
    max_slots: { type: Number, default: 5 },
    my_keys: { type: Array, default: () => [] },
    company_keys: { type: Array, default: () => [] },
    can_create_own: { type: Boolean, default: true },
    can_manage_company: Boolean,
    env_fallback: { type: Object, default: () => ({}) },
})

const slots = computed(() => Array.from({ length: props.max_slots }, (_, index) => index + 1))

const enabledProviderLabels = computed(() => {
    const labels = props.providers.filter((provider) => provider.enabled).map((provider) => provider.label)

    return labels.length ? labels.join(', ') : 'ningún proveedor'
})

const sections = computed(() => {
    const list = []

    if (props.can_create_own) {
        list.push({
            key: 'user',
            scope: 'user',
            title: 'Mis claves',
            description: 'Se usan primero en las generaciones que tú lanzas. Si no tienes clave, se usa la de la empresa.',
            keys: props.my_keys,
        })
    }

    if (props.can_manage_company) {
        list.push({
            key: 'company',
            scope: 'company',
            title: 'Claves de la empresa',
            description: 'Las usa todo el equipo que no tenga una clave propia. Cualquiera con "editar empresa" puede administrarlas.',
            keys: props.company_keys,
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

function goBack() {
    router.get('/ai')
}
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <PageHeader title="Claves de IA" subtitle="Configura tus claves de API y las de la empresa sin tocar el .env" :icon="KeyRound">
                <template #leading>
                    <button @click="goBack" aria-label="Volver al generador"
                        class="shrink-0 p-2.5 rounded-xl bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 text-gray-600 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition shadow-sm">
                        <ArrowLeft class="w-4 h-4" />
                    </button>
                </template>
            </PageHeader>

            <div class="flex items-start gap-2.5 rounded-2xl border border-indigo-100 dark:border-indigo-500/20 bg-indigo-50/60 dark:bg-indigo-500/5 px-4 py-3">
                <Info class="w-4 h-4 mt-0.5 shrink-0 text-indigo-500 dark:text-indigo-400" />
                <p class="text-sm text-indigo-900 dark:text-indigo-200">
                    Orden de uso: <strong>tu clave</strong> → <strong>clave de la empresa</strong> → claves de respaldo del servidor.
                    Las claves se guardan cifradas y nunca se muestran completas.
                </p>
            </div>

            <section v-for="section in sections" :key="section.key" class="space-y-4">
                <div>
                    <h2 class="text-lg font-semibold text-gray-900 dark:text-white">{{ section.title }}</h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ section.description }}</p>
                </div>

                <div v-for="provider in providers" :key="`${section.key}-${provider.id}`"
                    class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-800 p-4 sm:p-5 space-y-4">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-10 h-10 rounded-xl bg-indigo-50 dark:bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                                <Sparkles class="w-4 h-4" />
                            </div>
                            <div class="min-w-0">
                                <h3 class="font-semibold text-gray-900 dark:text-white truncate">{{ provider.label }}</h3>
                                <p class="text-xs text-gray-500 dark:text-gray-400">
                                    <span class="font-mono">{{ provider.model }}</span>
                                    <span v-if="provider.enabled"> · {{ activeCount(section.keys, provider.id) }} de {{ max_slots }} activas</span>
                                </p>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <span v-if="!provider.enabled"
                                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                                <Lock class="w-3 h-3" />
                                Próximamente
                            </span>
                            <span v-if="env_fallback[provider.id]"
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

                    <p v-if="!provider.enabled" class="text-sm text-gray-500 dark:text-gray-400">
                        Estará disponible en una próxima actualización. Mientras tanto se pueden configurar las claves de {{ enabledProviderLabels }}.
                    </p>

                    <div v-else class="space-y-2.5">
                        <AiKeySlot v-for="slot in slots" :key="`${section.key}-${provider.id}-${slot}`"
                            :provider="provider.id" :provider-label="provider.label" :slot="slot"
                            :credential="credentialFor(section.keys, provider.id, slot)" :scope="section.scope" />
                    </div>
                </div>
            </section>
        </div>
    </AppLayout>
</template>
