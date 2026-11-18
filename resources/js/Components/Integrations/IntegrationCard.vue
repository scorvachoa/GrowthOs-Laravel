<script setup>
import { computed, ref } from 'vue'
import { router, useForm } from '@inertiajs/vue3'
import TextInput from '@/Components/Forms/TextInput.vue'
import ConfirmDelete from '@/Components/Modals/ConfirmDelete.vue'
import { useTimeAgo } from '@/Composables/useTimeAgo'
import { Plug, ExternalLink, Play, Check, Trash2, Loader2, AlertTriangle } from 'lucide-vue-next'

const props = defineProps({
    provider: { type: Object, required: true },
    scope: { type: String, default: null },
    endpoint: { type: String, default: '/settings/keys/integrations' },
    organizationId: { type: Number, default: null },
    embedded: { type: Boolean, default: false },
})

const { timeAgo } = useTimeAgo()

const statusMeta = {
    untested: { label: 'Sin probar', class: 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300' },
    ok: { label: 'Funciona', class: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' },
    invalid: { label: 'No funciona', class: 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300' },
    rate_limit: { label: 'Límite alcanzado', class: 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300' },
    error: { label: 'Con errores', class: 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300' },
}

const sourceMeta = {
    user: { label: 'Tu clave', class: 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300' },
    company: { label: 'Empresa', class: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' },
    env: { label: '.env', class: 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300' },
    default: { label: 'Predeterminado', class: 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300' },
}

function buildForm(scope, block) {
    const payload = { scope, provider: props.provider.id }

    if (props.organizationId) {
        payload.organization_id = props.organizationId
    }

    for (const field of block?.fields ?? []) {
        payload[field.name] = field.secret ? '' : (field.value ?? '')
    }

    return useForm(payload)
}

const companyForm = props.provider.can_manage_company
    ? buildForm('company', props.provider.company)
    : null

const ownForm = props.provider.can_manage_own
    ? buildForm('user', props.provider.own)
    : null

const testing = ref(false)
const confirmFor = ref(null)

const blocks = computed(() => {
    const list = []

    if (props.provider.can_manage_company) {
        list.push({
            key: 'company',
            scope: 'company',
            title: 'De la empresa',
            description: 'La usa todo el equipo cuando no tiene una credencial propia.',
            data: props.provider.company,
            form: companyForm,
        })
    }

    if (props.provider.can_manage_own) {
        list.push({
            key: 'own',
            scope: 'user',
            title: 'Personal',
            description: 'Tus credenciales se usan antes que las de la empresa.',
            data: props.provider.own,
            form: ownForm,
        })
    }

    return props.scope ? list.filter((block) => block.scope === props.scope) : list
})

function statusOf(block) {
    return statusMeta[block.data?.last_status] || statusMeta.untested
}

function sourceOf(field) {
    return sourceMeta[field.source] || null
}

function placeholderFor(field) {
    if (field.secret && field.hint) {
        return `Guardada: ${field.hint} · deja vacío para conservar`
    }

    return field.placeholder || (field.secret ? 'Pega la clave' : '')
}

/**
 * Columnas del formulario según la cantidad de campos: 3 campos (ElevenLabs)
 * quedan en una sola línea en desktop, 2 en dos columnas y 1 a lo ancho.
 */
function fieldsGridClass(block) {
    const count = block.data?.fields?.length ?? 0

    if (count >= 3) return 'sm:grid-cols-2 lg:grid-cols-3'
    if (count === 2) return 'sm:grid-cols-2'

    return ''
}

function save(block) {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            for (const field of block.data?.fields ?? []) {
                if (field.secret) block.form[field.name] = ''
            }
        },
    }

    block.form.post(props.endpoint, options)
}

function testBlock(block) {
    if (!block.data?.id || testing.value) return

    testing.value = true
    router.post(`${props.endpoint}/${block.data.id}/test`, {}, {
        preserveScroll: true,
        onFinish: () => {
            testing.value = false
        },
    })
}

function destroy() {
    if (!confirmFor.value?.data?.id) return

    router.delete(`${props.endpoint}/${confirmFor.value.data.id}`, {
        preserveScroll: true,
        onFinish: () => {
            confirmFor.value = null
        },
    })
}
</script>

<template>
    <section v-if="blocks.length" :class="embedded
        ? 'space-y-5'
        : 'bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-800 p-4 sm:p-5 space-y-5'">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <div class="w-10 h-10 rounded-xl bg-indigo-50 dark:bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                    <Plug class="w-4 h-4" />
                </div>
                <div class="min-w-0">
                    <h3 class="font-semibold text-gray-900 dark:text-white">{{ provider.label }}</h3>
                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ provider.description }}</p>
                </div>
            </div>

            <a v-if="provider.docs_url" :href="provider.docs_url" target="_blank" rel="noopener noreferrer"
                class="inline-flex items-center gap-1 text-xs font-medium text-indigo-600 dark:text-indigo-400 hover:underline">
                Obtener credenciales
                <ExternalLink class="w-3 h-3" />
            </a>
        </div>

        <div v-for="block in blocks" :key="`${provider.id}-${block.key}`"
            class="rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50/60 dark:bg-gray-900/40 p-4 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div v-if="!scope">
                    <p class="text-sm font-semibold text-gray-900 dark:text-white">{{ block.title }}</p>
                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ block.description }}</p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold" :class="statusOf(block).class">
                        {{ statusOf(block).label }}
                    </span>
                    <span v-if="block.data?.last_checked_at" class="text-xs text-gray-500 dark:text-gray-400">
                        Probada {{ timeAgo(block.data.last_checked_at) }}
                    </span>
                </div>
            </div>

            <form @submit.prevent="save(block)" class="space-y-4">
                <div class="grid gap-3" :class="fieldsGridClass(block)">
                    <div v-for="field in block.data?.fields ?? []" :key="`${block.key}-${provider.id}-${field.name}`">
                        <TextInput v-model="block.form[field.name]" :type="field.secret ? 'password' : 'text'"
                            :label="field.label" :placeholder="placeholderFor(field)"
                            :autocomplete="field.secret ? 'new-password' : 'off'" :error="block.form.errors[field.name]" />

                        <div class="mt-1 flex flex-wrap items-center gap-1.5">
                            <span v-if="field.source" class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold" :class="sourceOf(field).class">
                                {{ sourceOf(field).label }}
                            </span>
                            <span v-else class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                                Sin configurar
                            </span>
                            <span v-if="field.help" class="text-[11px] text-gray-500 dark:text-gray-400">{{ field.help }}</span>
                        </div>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <button type="submit" :disabled="block.form.processing"
                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 disabled:cursor-not-allowed text-white text-sm font-medium transition">
                        <Loader2 v-if="block.form.processing" class="w-4 h-4 animate-spin" />
                        <Check v-else class="w-4 h-4" />
                        Guardar
                    </button>

                    <button v-if="block.data?.id" type="button" @click="testBlock(block)" :disabled="testing"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-sm font-medium border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-white dark:hover:bg-gray-800 disabled:opacity-60 transition">
                        <Loader2 v-if="testing" class="w-4 h-4 animate-spin" />
                        <Play v-else class="w-4 h-4" />
                        Probar
                    </button>

                    <button v-if="block.data?.id" type="button" @click="confirmFor = block"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-sm font-medium text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-900/30 transition">
                        <Trash2 class="w-4 h-4" />
                        Eliminar
                    </button>
                </div>
            </form>

            <p v-if="block.data?.last_error" class="flex items-start gap-1.5 text-xs text-red-600 dark:text-red-400">
                <AlertTriangle class="w-3.5 h-3.5 mt-0.5 shrink-0" />
                <span class="break-words">{{ block.data.last_error }}</span>
            </p>
        </div>

        <ConfirmDelete
            :show="confirmFor !== null"
            title="Eliminar credencial"
            :message="confirmFor ? `Se eliminarán las credenciales de ${provider.label} (${confirmFor.title.toLowerCase()}).` : null"
            @close="confirmFor = null"
            @confirm="destroy"
        />
    </section>
</template>
