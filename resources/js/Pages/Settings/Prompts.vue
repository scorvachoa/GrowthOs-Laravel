<script setup>
import { ref, reactive, computed, watch, onMounted, onBeforeUnmount, nextTick } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import axios from 'axios'
import AppLayout from '@/Layouts/AppLayout.vue'
import PageHeader from '@/Components/UI/PageHeader.vue'
import PrimaryButton from '@/Components/UI/PrimaryButton.vue'
import { useCopyFeedback } from '@/Composables/useCopyFeedback'
import {
    Sparkles,
    ArrowLeft,
    Building2,
    User,
    Lock,
    Save,
    RotateCcw,
    Loader2,
    Eye,
    Copy,
    Check,
    SlidersHorizontal,
    Info,
    FileText,
    CopyCheck,
    Type,
    Quote,
} from 'lucide-vue-next'

const props = defineProps({
    actions: { type: Object, default: () => ({}) },
    can_manage_company: { type: Boolean, default: false },
    can_manage_own: { type: Boolean, default: false },
    max_extra_instructions: { type: Number, default: 2000 },
    back_url: { type: String, default: '/settings' },
})

const page = usePage()
const { copiedKey, copy } = useCopyFeedback()

const actionIcons = {
    profile: User,
    script: FileText,
    copy: CopyCheck,
    titles: Type,
    phrases: Quote,
}

const actionList = computed(() => Object.values(props.actions || {}))

const tabs = computed(() => {
    const list = [{ key: 'company', label: 'Empresa', icon: Building2, editable: props.can_manage_company }]

    if (props.can_manage_own) {
        list.push({ key: 'user', label: 'Personal', icon: User, editable: true })
    }

    return list
})

const activeScope = ref(props.can_manage_company ? 'company' : 'user')
const activeAction = ref(actionList.value[0]?.key || 'profile')

const activeActionDef = computed(
    () => actionList.value.find((item) => item.key === activeAction.value) || actionList.value[0] || null
)

const definitions = computed(() => activeActionDef.value?.definitions || [])
const scopeData = computed(() => activeActionDef.value?.[activeScope.value] || {})

const activeTab = computed(() => tabs.value.find((tab) => tab.key === activeScope.value) || tabs.value[0])
const canEditScope = computed(() => !!activeTab.value?.editable)

const hasStored = computed(() => !!scopeData.value?.has_stored)

const form = reactive({
    options: {},
    extra_instructions: '',
})

const saving = ref(false)
const resetting = ref(false)
const saveError = ref('')
const preview = ref('')
const previewing = ref(false)
const previewError = ref('')

const errorList = computed(() => {
    const errors = page.props.errors || {}
    const server = Object.values(errors).flat().filter(Boolean)
    return saveError.value ? [saveError.value, ...server] : server
})

const extraLength = computed(() => (form.extra_instructions || '').length)

const inheritedExtra = computed(() => {
    const effective = (scopeData.value?.effective_extra || '').trim()
    if (!effective || (form.extra_instructions || '').trim() !== '') return ''
    return effective
})

function syncForm() {
    const data = scopeData.value || {}
    const next = {}

    for (const def of definitions.value) {
        const value = data.effective ? data.effective[def.key] : undefined

        if (value === undefined || value === null) {
            next[def.key] = def.type === 'toggle'
                ? !!def.default
                : def.type === 'number'
                    ? Number(def.default ?? 0)
                    : (def.default ?? '')
        } else {
            next[def.key] = value
        }
    }

    form.options = next
    form.extra_instructions = data.extra_instructions || ''
}

function payloadOptions() {
    const result = {}

    for (const def of definitions.value) {
        result[def.key] = form.options[def.key]
    }

    return result
}

function isOverridden(key) {
    return Object.prototype.hasOwnProperty.call(scopeData.value?.stored || {}, key)
}

let previewSequence = 0
let previewTimer = null

async function loadPreview() {
    if (!activeActionDef.value) return

    const sequence = ++previewSequence
    previewing.value = true
    previewError.value = ''

    try {
        const response = await axios.post('/settings/prompts/preview', {
            action: activeAction.value,
            scope: activeScope.value,
            options: payloadOptions(),
            extra_instructions: form.extra_instructions,
        })

        if (sequence === previewSequence) {
            preview.value = response.data.prompt || ''
        }
    } catch (error) {
        if (sequence === previewSequence) {
            previewError.value = error?.response?.data?.message || 'No se pudo actualizar la vista previa.'
        }
    } finally {
        if (sequence === previewSequence) previewing.value = false
    }
}

function schedulePreview(delay = 350) {
    clearTimeout(previewTimer)

    if (delay <= 0) {
        loadPreview()
        return
    }

    previewTimer = setTimeout(loadPreview, delay)
}

let syncLock = false

watch([activeScope, activeAction], () => {
    syncLock = true
    saveError.value = ''
    syncForm()
    schedulePreview(0)
    nextTick(() => {
        syncLock = false
    })
})

watch(
    [() => JSON.stringify(form.options), () => form.extra_instructions],
    () => {
        if (syncLock) return
        schedulePreview(350)
    }
)

onMounted(() => {
    syncForm()
    loadPreview()
})

onBeforeUnmount(() => {
    clearTimeout(previewTimer)
})

function save() {
    if (!canEditScope.value || saving.value) return

    saveError.value = ''
    saving.value = true
    syncLock = true

    router.put('/settings/prompts', {
        action: activeAction.value,
        scope: activeScope.value,
        options: payloadOptions(),
        extra_instructions: form.extra_instructions,
    }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            syncForm()
            schedulePreview(0)
        },
        onError: (errors) => {
            saveError.value = Object.values(errors).flat()[0] || 'No se pudo guardar la configuración.'
        },
        onFinish: () => {
            saving.value = false
            nextTick(() => {
                syncLock = false
            })
        },
    })
}

function resetAction() {
    if (!canEditScope.value || !hasStored.value || resetting.value) return

    saveError.value = ''
    resetting.value = true
    syncLock = true

    router.delete('/settings/prompts', {
        data: {
            action: activeAction.value,
            scope: activeScope.value,
        },
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            syncForm()
            schedulePreview(0)
        },
        onError: (errors) => {
            saveError.value = Object.values(errors).flat()[0] || 'No se pudo restablecer la configuración.'
        },
        onFinish: () => {
            resetting.value = false
            nextTick(() => {
                syncLock = false
            })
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
            <PageHeader title="Prompts de IA" subtitle="Configura las opciones de cada prompt maestro y revisa el resultado final en vivo" :icon="Sparkles">
                <template #leading>
                    <button @click="goBack" aria-label="Volver a configuración"
                        class="shrink-0 p-2.5 rounded-xl bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 text-gray-600 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition shadow-sm">
                        <ArrowLeft class="w-4 h-4" />
                    </button>
                </template>
            </PageHeader>

            <!-- Alcance + acción -->
            <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                <div role="tablist" aria-label="Alcance de los prompts"
                    class="inline-flex w-full sm:w-auto p-1 rounded-xl bg-gray-100 dark:bg-gray-800 border border-gray-200 dark:border-gray-700">
                    <button v-for="tab in tabs" :key="tab.key" type="button" role="tab"
                        :aria-selected="activeScope === tab.key"
                        @click="activeScope = tab.key"
                        class="flex-1 sm:flex-none inline-flex items-center justify-center gap-2 px-4 py-2 rounded-lg text-sm font-medium transition"
                        :class="activeScope === tab.key
                            ? 'bg-white dark:bg-gray-900 text-gray-900 dark:text-white shadow-sm'
                            : 'text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white'">
                        <component :is="tab.icon" class="w-4 h-4" />
                        {{ tab.label }}
                        <Lock v-if="!tab.editable" class="w-3 h-3 text-gray-400" />
                    </button>
                </div>

                <div class="flex flex-wrap gap-2" role="tablist" aria-label="Acción de IA">
                    <button v-for="item in actionList" :key="item.key" type="button" role="tab"
                        :aria-selected="activeAction === item.key"
                        @click="activeAction = item.key"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-sm font-medium border transition"
                        :class="activeAction === item.key
                            ? 'bg-indigo-600 border-indigo-600 text-white shadow-sm'
                            : 'bg-white dark:bg-gray-900 border-gray-200 dark:border-gray-700 text-gray-600 dark:text-gray-300 hover:border-indigo-300 dark:hover:border-indigo-700'">
                        <component :is="actionIcons[item.key] || Sparkles" class="w-3.5 h-3.5" />
                        {{ item.label }}
                    </button>
                </div>
            </div>

            <div v-if="activeActionDef" class="grid grid-cols-1 xl:grid-cols-2 gap-6 items-start">
                <!-- Columna izquierda: configuración -->
                <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-800 p-5 sm:p-6 space-y-5">
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-10 h-10 rounded-xl bg-indigo-50 dark:bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                                <SlidersHorizontal class="w-4 h-4" />
                            </div>
                            <div class="min-w-0">
                                <h2 class="text-base font-semibold text-gray-900 dark:text-white truncate">{{ activeActionDef.label }}</h2>
                                <p class="text-xs text-gray-500 dark:text-gray-400">{{ activeActionDef.description }}</p>
                            </div>
                        </div>
                        <span v-if="hasStored" class="shrink-0 inline-flex items-center px-2 py-1 rounded-full text-[11px] font-semibold bg-emerald-50 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-300">
                            Personalizado
                        </span>
                    </div>

                    <div v-if="!canEditScope"
                        class="flex items-start gap-2 rounded-xl border border-amber-200 dark:border-amber-800 bg-amber-50 dark:bg-amber-900/20 px-3 py-2.5 text-xs text-amber-800 dark:text-amber-300">
                        <Lock class="w-3.5 h-3.5 shrink-0 mt-0.5" />
                        <span>Solo lectura: necesitas el permiso «Editar empresa» para modificar los prompts de la empresa.</span>
                    </div>

                    <div v-if="errorList.length"
                        class="rounded-xl border border-red-200 dark:border-red-800 bg-red-50 dark:bg-red-900/20 px-3 py-2.5 text-sm text-red-700 dark:text-red-300">
                        <p v-for="(msg, i) in errorList" :key="i">{{ msg }}</p>
                    </div>

                    <div class="space-y-4">
                        <div v-for="def in definitions" :key="def.key">
                            <div class="flex items-center justify-between gap-2 mb-1.5">
                                <label :for="`prompt-option-${def.key}`"
                                    class="block text-xs font-medium text-gray-600 dark:text-gray-300">
                                    {{ def.label }}
                                </label>
                                <span v-if="isOverridden(def.key)"
                                    class="text-[10px] font-semibold uppercase tracking-wide text-indigo-600 dark:text-indigo-400">
                                    Personalizado
                                </span>
                                <span v-else
                                    class="text-[10px] font-medium uppercase tracking-wide text-gray-400 dark:text-gray-500">
                                    {{ activeScope === 'user' ? 'Heredado' : 'Predeterminado' }}
                                </span>
                            </div>

                            <textarea v-if="def.type === 'textarea'"
                                :id="`prompt-option-${def.key}`"
                                v-model="form.options[def.key]"
                                rows="3"
                                :maxlength="def.max_length || undefined"
                                :disabled="!canEditScope"
                                class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800 p-3 text-sm text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-indigo-500 focus:border-transparent disabled:opacity-60 disabled:cursor-not-allowed transition"></textarea>

                            <select v-else-if="def.type === 'select'"
                                :id="`prompt-option-${def.key}`"
                                v-model="form.options[def.key]"
                                :disabled="!canEditScope"
                                class="w-full rounded-xl border-gray-300 dark:border-gray-700 bg-white dark:bg-gray-800 text-sm text-gray-900 dark:text-gray-100 focus:ring-indigo-500 focus:border-indigo-500 disabled:opacity-60 disabled:cursor-not-allowed">
                                <option v-for="choice in def.choices" :key="choice.value" :value="choice.value">
                                    {{ choice.label }}
                                </option>
                            </select>

                            <div v-else-if="def.type === 'toggle'"
                                class="flex items-center justify-between gap-3 p-3 rounded-xl bg-gray-50 dark:bg-gray-800/60 border border-gray-200 dark:border-gray-700">
                                <span class="text-sm text-gray-700 dark:text-gray-300">
                                    {{ form.options[def.key] ? 'Activado' : 'Desactivado' }}
                                </span>
                                <label class="relative inline-flex items-center cursor-pointer" :class="{ 'opacity-60 cursor-not-allowed': !canEditScope }">
                                    <input :id="`prompt-option-${def.key}`" type="checkbox" v-model="form.options[def.key]"
                                        :disabled="!canEditScope" class="sr-only peer" />
                                    <div class="w-11 h-6 bg-gray-200 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-indigo-300 dark:peer-focus:ring-indigo-800 rounded-full peer dark:bg-gray-700 peer-checked:after:translate-x-full rtl:peer-checked:after:-translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:start-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all dark:border-gray-600 peer-checked:bg-indigo-600"></div>
                                </label>
                            </div>

                            <input v-else-if="def.type === 'number'"
                                :id="`prompt-option-${def.key}`"
                                type="number"
                                v-model.number="form.options[def.key]"
                                :min="def.min ?? undefined"
                                :max="def.max ?? undefined"
                                :disabled="!canEditScope"
                                class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800 px-3 py-2 text-sm text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-indigo-500 focus:border-transparent disabled:opacity-60 disabled:cursor-not-allowed transition" />

                            <input v-else
                                :id="`prompt-option-${def.key}`"
                                type="text"
                                v-model="form.options[def.key]"
                                :maxlength="def.max_length || undefined"
                                :disabled="!canEditScope"
                                class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800 px-3 py-2 text-sm text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-indigo-500 focus:border-transparent disabled:opacity-60 disabled:cursor-not-allowed transition" />

                            <p v-if="def.help" class="mt-1 text-[11px] text-gray-400 dark:text-gray-500">{{ def.help }}</p>
                        </div>
                    </div>

                    <div class="pt-4 border-t border-gray-100 dark:border-gray-800">
                        <div class="flex items-center justify-between gap-2 mb-1.5">
                            <label for="prompt-extra-instructions" class="block text-xs font-medium text-gray-600 dark:text-gray-300">
                                Instrucciones adicionales
                            </label>
                            <span class="text-[10px] text-gray-400 dark:text-gray-500">{{ extraLength }} / {{ max_extra_instructions }}</span>
                        </div>
                        <textarea id="prompt-extra-instructions"
                            v-model="form.extra_instructions"
                            rows="4"
                            :maxlength="max_extra_instructions"
                            :disabled="!canEditScope"
                            placeholder="Ej.: Menciona siempre el nombre de la agencia al final de la descripción..."
                            class="w-full rounded-xl border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800 p-3 text-sm text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-indigo-500 focus:border-transparent disabled:opacity-60 disabled:cursor-not-allowed transition"></textarea>
                        <p class="mt-1 text-[11px] text-gray-400 dark:text-gray-500">
                            Se inyectan al final del prompt, antes del formato de salida obligatorio. Las personales se suman a las de la empresa.
                        </p>

                        <div v-if="inheritedExtra"
                            class="mt-2 flex items-start gap-2 rounded-xl bg-gray-50 dark:bg-gray-800/60 border border-gray-200 dark:border-gray-700 px-3 py-2 text-[11px] text-gray-500 dark:text-gray-400 whitespace-pre-wrap">
                            <Info class="w-3.5 h-3.5 shrink-0 mt-0.5" />
                            <span>Instrucciones heredadas de la empresa: {{ inheritedExtra }}</span>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-end gap-2 pt-2 border-t border-gray-100 dark:border-gray-800">
                        <button v-if="hasStored" type="button" @click="resetAction"
                            :disabled="!canEditScope || resetting || saving"
                            class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-sm font-medium border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700 disabled:opacity-50 disabled:cursor-not-allowed transition">
                            <Loader2 v-if="resetting" class="w-4 h-4 animate-spin" />
                            <RotateCcw v-else class="w-4 h-4" />
                            Restablecer
                        </button>
                        <PrimaryButton type="button" @click="save" :disabled="!canEditScope || saving || resetting">
                            <Loader2 v-if="saving" class="w-4 h-4 animate-spin" />
                            <Save v-else class="w-4 h-4" />
                            {{ saving ? 'Guardando...' : 'Guardar prompt' }}
                        </PrimaryButton>
                    </div>
                </section>

                <!-- Columna derecha: vista previa -->
                <section class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-800 overflow-hidden">
                    <div class="px-5 py-4 border-b border-gray-100 dark:border-gray-800 flex items-center justify-between gap-3">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-10 h-10 rounded-xl bg-purple-50 dark:bg-purple-500/10 text-purple-600 dark:text-purple-400 flex items-center justify-center shrink-0">
                                <Eye class="w-4 h-4" />
                            </div>
                            <div class="min-w-0">
                                <h2 class="text-base font-semibold text-gray-900 dark:text-white">Vista previa del prompt</h2>
                                <p class="text-xs text-gray-500 dark:text-gray-400">
                                    Prompt maestro final con tus opciones (sin guardar cambios)
                                </p>
                            </div>
                        </div>

                        <div class="flex items-center gap-2 shrink-0">
                            <span v-if="previewing" class="hidden sm:inline-flex items-center gap-1 text-[11px] text-gray-400 dark:text-gray-500">
                                <Loader2 class="w-3 h-3 animate-spin" />
                                Actualizando
                            </span>
                            <button type="button" @click="copy(preview, 'preview')" :disabled="!preview"
                                class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg text-xs font-medium bg-gray-100 dark:bg-gray-800 text-gray-600 dark:text-gray-300 hover:bg-gray-200 dark:hover:bg-gray-700 disabled:opacity-50 disabled:cursor-not-allowed transition">
                                <Check v-if="copiedKey === 'preview'" class="w-3.5 h-3.5 text-emerald-500" />
                                <Copy v-else class="w-3.5 h-3.5" />
                                {{ copiedKey === 'preview' ? 'Copiado' : 'Copiar' }}
                            </button>
                        </div>
                    </div>

                    <div class="p-5">
                        <div v-if="previewError"
                            class="rounded-xl border border-red-200 dark:border-red-800 bg-red-50 dark:bg-red-900/20 px-3 py-2 text-sm text-red-700 dark:text-red-300">
                            {{ previewError }}
                        </div>

                        <div v-else-if="!preview && previewing"
                            class="space-y-2.5 animate-pulse">
                            <div v-for="i in 8" :key="i" class="h-3 rounded bg-gray-200 dark:bg-gray-800" :style="{ width: (60 + (i * 7) % 35) + '%' }"></div>
                        </div>

                        <pre v-else
                            class="whitespace-pre-wrap break-words font-mono text-xs leading-relaxed text-gray-700 dark:text-gray-300 bg-gray-50 dark:bg-gray-800/60 border border-gray-100 dark:border-gray-700/60 rounded-xl p-4 max-h-[70vh] overflow-y-auto"
                            aria-live="polite">{{ preview || 'La vista previa aparecerá aquí.' }}</pre>

                        <p class="mt-3 text-[11px] text-gray-400 dark:text-gray-500">
                            El prompt maestro y el formato de salida obligatorio los fija el sistema para mantener compatibles los parsers.
                        </p>
                    </div>
                </section>
            </div>
        </div>
    </AppLayout>
</template>
