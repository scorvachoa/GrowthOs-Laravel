<script setup>
import { computed, ref } from 'vue'
import { router, useForm } from '@inertiajs/vue3'
import TextInput from '@/Components/Forms/TextInput.vue'
import ConfirmDelete from '@/Components/Modals/ConfirmDelete.vue'
import { useTimeAgo } from '@/Composables/useTimeAgo'
import { KeyRound, Play, Power, Trash2, Check, AlertTriangle, Loader2 } from 'lucide-vue-next'

const props = defineProps({
    provider: { type: String, required: true },
    providerLabel: { type: String, default: '' },
    slot: { type: Number, required: true },
    credential: { type: Object, default: null },
    scope: { type: String, default: 'user' },
})

const { timeAgo } = useTimeAgo()

const editing = ref(false)
const confirmOpen = ref(false)
const testing = ref(false)

const form = useForm({
    scope: props.scope,
    provider: props.provider,
    slot: props.slot,
    label: props.credential?.label || '',
    key: '',
})

const statusMeta = {
    untested: { label: 'Sin probar', class: 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300' },
    ok: { label: 'Funciona', class: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' },
    invalid: { label: 'Inválida', class: 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300' },
    rate_limit: { label: 'Límite alcanzado', class: 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300' },
    error: { label: 'Con errores', class: 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300' },
}

const status = computed(() => statusMeta[props.credential?.last_status] || statusMeta.untested)

const slotName = computed(() => {
    if (props.slot === 1) return 'Principal'
    if (props.slot === 2) return 'Respaldo'

    return `Clave ${props.slot}`
})

const placeholder = computed(() => (
    props.provider === 'gemini'
        ? 'AIza... (39 caracteres)'
        : 'Pega aquí la clave de API'
))

const submitLabel = computed(() => (props.credential ? 'Guardar cambios' : 'Guardar clave'))

function save() {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            form.key = ''
            editing.value = false
        },
    }

    if (props.credential) {
        form.put(`/ai/keys/${props.credential.id}`, options)
    } else {
        if (!form.key.trim()) {
            return
        }
        form.post('/ai/keys', options)
    }
}

function cancel() {
    form.clearErrors()
    form.key = ''
    editing.value = false
}

function testKey() {
    if (!props.credential || testing.value) return

    testing.value = true
    router.post(`/ai/keys/${props.credential.id}/test`, {}, {
        preserveScroll: true,
        onFinish: () => {
            testing.value = false
        },
    })
}

function toggleActive() {
    if (!props.credential) return

    router.put(`/ai/keys/${props.credential.id}`, {
        is_active: !props.credential.is_active,
    }, { preserveScroll: true })
}

function destroy() {
    router.delete(`/ai/keys/${props.credential.id}`, {
        preserveScroll: true,
        onFinish: () => {
            confirmOpen.value = false
        },
    })
}
</script>

<template>
    <div class="rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50/60 dark:bg-gray-900/40 p-4">
        <div class="flex flex-wrap items-start gap-3">
            <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-indigo-100 dark:bg-indigo-900/50 text-xs font-bold text-indigo-600 dark:text-indigo-300">
                {{ slot }}
            </div>

            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-indigo-50 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300">
                        {{ slotName }}
                    </span>
                    <p class="font-medium text-gray-900 dark:text-white truncate">
                        {{ credential?.label || 'Sin etiqueta' }}
                    </p>
                    <span v-if="credential" class="inline-flex items-center text-[11px] font-semibold px-2 py-0.5 rounded-full" :class="status.class">
                        {{ status.label }}
                    </span>
                    <span v-if="credential && !credential.is_active"
                        class="inline-flex items-center text-[11px] font-semibold px-2 py-0.5 rounded-full bg-gray-200 text-gray-600 dark:bg-gray-700 dark:text-gray-300">
                        Desactivada
                    </span>
                </div>

                <p v-if="credential" class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                    <span class="font-mono">{{ credential.key_hint }}</span>
                    <span> · </span>
                    <span v-if="credential.last_used_at">Usada {{ timeAgo(credential.last_used_at) }}</span>
                    <span v-else>Sin usar todavía</span>
                    <span v-if="credential.last_checked_at"> · Probada {{ timeAgo(credential.last_checked_at) }}</span>
                </p>
                <p v-else class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                    Hueco libre para {{ providerLabel || provider }} · {{ slotName }}.
                </p>

                <p v-if="credential?.last_error" class="mt-1 flex items-start gap-1 text-xs text-red-600 dark:text-red-400">
                    <AlertTriangle class="w-3.5 h-3.5 mt-0.5 shrink-0" />
                    <span class="break-words">{{ credential.last_error }}</span>
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button v-if="credential" type="button" @click="testKey" :disabled="testing"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-medium border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-white dark:hover:bg-gray-800 disabled:opacity-60 transition"
                    title="Comprobar la clave contra el proveedor">
                    <Loader2 v-if="testing" class="w-3.5 h-3.5 animate-spin" />
                    <Play v-else class="w-3.5 h-3.5" />
                    Probar
                </button>

                <button type="button" @click="editing = !editing"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-medium border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-white dark:hover:bg-gray-800 transition">
                    <KeyRound class="w-3.5 h-3.5" />
                    {{ credential ? 'Reemplazar' : 'Añadir' }}
                </button>

                <button v-if="credential" type="button" @click="toggleActive"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-medium border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-white dark:hover:bg-gray-800 transition">
                    <Power class="w-3.5 h-3.5" />
                    {{ credential.is_active ? 'Desactivar' : 'Activar' }}
                </button>

                <button v-if="credential" type="button" @click="confirmOpen = true"
                    class="inline-flex items-center justify-center p-1.5 rounded-lg text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-900/30 transition"
                    aria-label="Eliminar clave">
                    <Trash2 class="w-4 h-4" />
                </button>
            </div>
        </div>

        <div v-if="editing" class="mt-4 grid gap-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,2fr)_auto] sm:items-end">
            <TextInput v-model="form.label" label="Etiqueta (opcional)" placeholder="Cuenta personal" :error="form.errors.label" />
            <TextInput v-model="form.key" type="password" :label="credential ? 'Nueva clave' : 'Clave de API'"
                :placeholder="placeholder" autocomplete="new-password" :error="form.errors.key" />
            <div class="flex items-center gap-2">
                <button type="button" @click="save" :disabled="form.processing || (!credential && !form.key.trim())"
                    class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 disabled:cursor-not-allowed text-white text-sm font-medium transition">
                    <Check class="w-4 h-4" />
                    {{ submitLabel }}
                </button>
                <button type="button" @click="cancel"
                    class="px-3 py-2.5 rounded-xl text-sm font-medium text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800 transition">
                    Cancelar
                </button>
            </div>
        </div>

        <p v-if="form.errors.slot" class="mt-2 text-xs text-red-600 dark:text-red-400">{{ form.errors.slot }}</p>

        <ConfirmDelete
            :show="confirmOpen"
            title="Eliminar clave"
            :message="credential ? `Se eliminará la clave ${credential.key_hint} del hueco ${slotName.toLowerCase()}.` : null"
            @close="confirmOpen = false"
            @confirm="destroy"
        />
    </div>
</template>
