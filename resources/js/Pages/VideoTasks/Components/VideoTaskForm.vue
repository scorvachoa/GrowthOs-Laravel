<script setup>
import { ref, computed, watch, inject, onMounted, nextTick } from 'vue'
import { usePage, Link } from '@inertiajs/vue3'
import axios from 'axios'
import TextInput from '@/Components/Forms/TextInput.vue'
import SearchInput from '@/Components/Forms/SearchInput.vue'
import PrimaryButton from '@/Components/UI/PrimaryButton.vue'
import AlertModal from '@/Components/Modals/AlertModal.vue'
import { usePermissions } from '@/Composables/usePermissions'
import { useCopyFeedback } from '@/Composables/useCopyFeedback'
import { localeLabel } from '@/config/localeLabels'
import { useDebounce } from '@/Composables/useDebounce'
import { Sparkles, Loader2, Plus, X, Users, Languages, Link2, Music2, Youtube, ChevronDown } from 'lucide-vue-next'

const page = usePage()
const userSettings = computed(() => page.props.auth?.user?.settings ?? {})
const { can } = usePermissions()
const canGenerateAi = can('generate ai')

const form = inject('taskForm')

const props = defineProps({
    statuses: Array,
    channels: Array,
    availableTasks: { type: Array, default: () => [] },
    availableWorkGroups: { type: Array, default: () => [] },
    submitLabel: { type: String, default: 'Guardar' },
    exceptTaskId: { type: Number, default: null },
    taskId: { type: Number, default: null },
    taskDate: { type: String, default: null },
    sessions: { type: Array, default: () => [] },
    isCreator: { type: Boolean, default: true },
})

const emit = defineEmits(['submit'])

const orgUsers = ref([])
const selectedUsers = ref([])
const shareRoles = ref({})
const shareSearch = ref('')

const filteredShareUsers = computed(() => {
    if (!shareSearch.value.trim()) return orgUsers.value
    const q = shareSearch.value.toLowerCase()
    return orgUsers.value.filter(u => u.name.toLowerCase().includes(q))
})

onMounted(async () => {
    try {
        const res = await axios.get('/task-shares/users')
        orgUsers.value = res.data
    } catch { /* ignore */ }

    if (form.shared_user_ids && form.shared_user_ids.length) {
        selectedUsers.value = form.shared_user_ids
    }
    if (form.shared_roles) {
        form.shared_user_ids.forEach((uid, idx) => {
            shareRoles.value[uid] = form.shared_roles[idx] || 'editor'
        })
    }
})

watch(selectedUsers, (val) => {
    form.shared_user_ids = val
    form.shared_roles = val.map(uid => shareRoles.value[uid] || 'editor')
}, { immediate: true })

// Dependencias / bloqueantes: la tarea no podrá publicarse hasta que éstas
// estén publicadas (o canceladas).
const dependencySearch = ref('')
const selectedDependencies = ref(Array.isArray(form.depends_on_ids) ? [...form.depends_on_ids] : [])

const filteredAvailableTasks = computed(() => {
    const q = dependencySearch.value.trim().toLowerCase()
    return (props.availableTasks || []).filter(task => {
        if (selectedDependencies.value.includes(task.id)) return false
        // Sólo tareas del mismo canal e idioma que la tarea que se está creando/
        // editando: tiene sentido encadenar producción dentro del mismo idioma.
        if (form.channel_id && task.channel_id !== form.channel_id) return false
        if (form.locale && task.locale !== form.locale) return false
        if (!q) return true
        return (task.title || '').toLowerCase().includes(q)
    })
})

const selectedDependencyTasks = computed(() =>
    selectedDependencies.value.map(id => (props.availableTasks || []).find(task => task.id === id) || { id, title: `Tarea #${id}` })
)

watch(selectedDependencies, (val) => {
    form.depends_on_ids = [...val]
}, { immediate: true })

const taskChannelLocale = computed(() => form.locale || 'es')

// Programar o publicar exige el enlace del video (YouTube/TikTok).
const urlRequired = computed(() => ['scheduled', 'published'].includes(form.status))

watch(() => form.status, (status) => {
    if (!['scheduled', 'published'].includes(status)) form.clearErrors('youtube_url')
})

const availableLocales = computed(() => {
    const channel = (props.channels || []).find(c => c.id === form.channel_id)
    const list = channel
        ? (channel.locales?.length ? channel.locales : [])
        : [...new Set((props.channels || []).flatMap(c => c.locales || []))]
    return list.length ? list : ['es']
})

const selectedChannelName = computed(() =>
    (props.channels || []).find(c => c.id === form.channel_id)?.name || ''
)

watch(() => form.channel_id, (id) => {
    const channel = (props.channels || []).find(c => c.id === id)
    if (!channel) return
    const locales = channel.locales?.length ? channel.locales : ['es']
    if (!locales.includes(form.locale)) {
        form.locale = locales[0]
    }
})

const scriptRef = ref(null)
const copyRef = ref(null)
const notesRef = ref(null)

function autoResize(el) {
    if (!el) return
    el.style.height = 'auto'
    el.style.height = el.scrollHeight + 'px'
}

function resizeTextareas() {
    nextTick(() => {
        autoResize(scriptRef.value)
        autoResize(copyRef.value)
        autoResize(notesRef.value)
    })
}

watch([() => form.script, () => form.copy, () => form.notes], resizeTextareas)

onMounted(() => {
    resizeTextareas()
})

const loadingCopy = ref(false)
const copyAiError = ref('')

const canCompleteCopyWithAi = computed(() => {
    if (!canGenerateAi || loadingCopy.value) return false
    return (form.script || '').trim().length >= 100 && (form.copy || '').trim() === ''
})

async function generateCopyWithAi() {
    if (!canCompleteCopyWithAi.value) return

    copyAiError.value = ''
    loadingCopy.value = true
    try {
        const response = await axios.post('/tasks/generate-copy', {
            script: (form.script || '').trim(),
        })
        const data = response.data.copy || {}
        form.copy = [data.title, data.description, data.cta, data.hashtags, data.tags].filter(Boolean).join('\n\n')
        resizeTextareas()
    } catch (error) {
        copyAiError.value = 'No se pudo generar el copy con IA. Inténtalo de nuevo.'
    } finally {
        loadingCopy.value = false
    }
}

const loadingIdeas = ref(false)
const ideasAiError = ref('')
const aiTitles = ref([])
const aiThumbnails = ref([])
const { copiedKey: copiedIdea, copy } = useCopyFeedback()

const canSuggestIdeas = computed(() => {
    if (!canGenerateAi || loadingIdeas.value) return false
    return (form.script || '').trim().length >= 50
})

async function generateIdeasWithAi() {
    if (!canSuggestIdeas.value) return

    ideasAiError.value = ''
    aiTitles.value = []
    aiThumbnails.value = []
    loadingIdeas.value = true
    try {
        const response = await axios.post('/tasks/generate-title-thumbnails', {
            script: (form.script || '').trim(),
            title: (form.title || '').trim(),
        })
        aiTitles.value = response.data.titles || []
        aiThumbnails.value = response.data.thumbnails || []
        if (!aiTitles.value.length && !aiThumbnails.value.length) {
            ideasAiError.value = 'La IA no devolvió sugerencias. Inténtalo de nuevo.'
        }
    } catch (error) {
        ideasAiError.value = 'No se pudieron generar sugerencias con IA. Inténtalo de nuevo.'
    } finally {
        loadingIdeas.value = false
    }
}

function applyAiTitle(t) {
    form.title = t
}

function copyAiIdea(t) {
    copy(t, t)
}

function onScriptInput(e) {
    form.script = e.target.value
    autoResize(e.target)
}

function onCopyInput(e) {
    form.copy = e.target.value
    autoResize(e.target)
}

function onNotesInput(e) {
    form.notes = e.target.value
    autoResize(e.target)
}

const sourceSearch = ref('')
const sourceResults = ref([])
const sourceLoading = ref(false)
const selectedSource = ref(null)
const sourceChannelFilter = ref(null)
const translatingSource = ref(false)
const translateFromError = ref('')

const canUseTranslateFrom = computed(() => canGenerateAi && !props.taskId)
const showTranslateFrom = ref(false)

async function fetchSourceCandidates() {
    if (!canUseTranslateFrom.value) return
    sourceLoading.value = true
    try {
        const params = {}
        if (sourceSearch.value.trim()) params.q = sourceSearch.value.trim()
        if (sourceChannelFilter.value) params.channel_id = sourceChannelFilter.value
        const res = await axios.get('/tasks/translate-candidates', { params })
        sourceResults.value = res.data.results || []
    } catch {
        sourceResults.value = []
    } finally {
        sourceLoading.value = false
    }
}

useDebounce(sourceSearch, fetchSourceCandidates)

watch(sourceChannelFilter, fetchSourceCandidates)

// El panel de traducción arranca oculto: sólo se consulta al abrirlo.
watch(showTranslateFrom, (open) => {
    if (open && canUseTranslateFrom.value && !sourceLoading.value && !sourceResults.value.length) {
        fetchSourceCandidates()
    }
})

function selectSource(task) {
    selectedSource.value = task
}

function clearSource() {
    selectedSource.value = null
}

async function translateFromSource() {
    if (!selectedSource.value || translatingSource.value) return

    translateFromError.value = ''
    translatingSource.value = true
    try {
        const res = await axios.post(`/tasks/${selectedSource.value.id}/translate-content`, {
            locale: taskChannelLocale.value,
        })
        form.title = res.data.title || form.title
        form.script = res.data.script ?? form.script
        form.copy = res.data.copy ?? form.copy
        form.translated_from_task_id = selectedSource.value.id
        resizeTextareas()
    } catch (error) {
        translateFromError.value = error.response?.data?.error || 'No se pudo traducir con DeepL. Inténtalo de nuevo.'
    } finally {
        translatingSource.value = false
    }
}

const useBlocks = computed(() => userSettings.value.use_blocks ?? true)

const MORNING_END = 13
const AFTERNOON_START = 14

const workBlocks = computed(() => {
    if (!useBlocks.value) return []
    const h = userSettings.value.block_hours ?? 2
    const startHour = parseInt(userSettings.value.default_work_start?.split(':')[0] || '9')
    const endHour = parseInt(userSettings.value.default_work_end?.split(':')[0] || '18')
    const blocks = []
    for (let m = startHour; m + h <= Math.min(endHour, MORNING_END); m += h) {
        blocks.push(`${String(m).padStart(2, '0')}:00-${String(m + h).padStart(2, '0')}:00`)
    }
    for (let m = Math.max(startHour, AFTERNOON_START); m + h <= endHour; m += h) {
        blocks.push(`${String(m).padStart(2, '0')}:00-${String(m + h).padStart(2, '0')}:00`)
    }
    return blocks
})

const occupiedBlocks = ref([])
const loadingBlocks = ref(false)

watch(() => form.task_date, async (date) => {
    if (!date || !useBlocks.value) {
        occupiedBlocks.value = []
        return
    }
    loadingBlocks.value = true
    try {
        const params = { date }
        if (props.exceptTaskId) {
            params.except_task_id = props.exceptTaskId
        }
        const res = await axios.get('/planning/occupied-blocks', { params })
        occupiedBlocks.value = res.data.occupied || []
        const currentOccupied = form.time_range && occupiedBlocks.value.includes(form.time_range)
        if (!form.time_range || currentOccupied) {
            const free = workBlocks.value?.find(b => !occupiedBlocks.value.includes(b))
            if (free) form.time_range = free
        }
    } catch {
        occupiedBlocks.value = []
    } finally {
        loadingBlocks.value = false
    }
}, { immediate: true })

const embedUrl = computed(() => {
    const url = form.youtube_url
    if (!url) return null
    const ytMatch = url.match(/(?:youtube\.com\/(?:watch\?v=|shorts\/)|youtu\.be\/)([a-zA-Z0-9_-]{11})/)
    if (ytMatch) return { src: `https://www.youtube.com/embed/${ytMatch[1]}`, type: 'youtube', shorts: url.includes('/shorts/') }
    const ttMatch = url.match(/tiktok\.com\/@[\w.-]+\/video\/(\d+)/)
    if (ttMatch) return { src: `https://www.tiktok.com/player/v1/${ttMatch[1]}`, type: 'tiktok' }
    return null
})

// Vertical (9:16) para TikTok y Shorts; apaisado (16:9) para YouTube normal.
const previewPortrait = computed(() => {
    const embed = embedUrl.value
    if (!embed) return false
    return embed.type === 'tiktok' || !!embed.shorts
})

// Badge de plataforma, igual que en el detalle de la tarea.
const previewBadge = computed(() => {
    const embed = embedUrl.value
    if (!embed) return null
    if (embed.type === 'tiktok') return { icon: Music2, label: 'TikTok', color: 'bg-purple-600' }
    return { icon: Youtube, label: embed.shorts ? 'YouTube Shorts' : 'YouTube', color: 'bg-red-600' }
})

function parseTimeRange(range) {
    if (!range) return { start: '08:00', end: '09:00' }
    const parts = range.split('-')
    if (parts.length !== 2) return { start: '08:00', end: '09:00' }
    return { start: parts[0], end: parts[1] }
}

const parsed = parseTimeRange(form.time_range)
const timeStart = ref(parsed.start)
const timeEnd = ref(parsed.end)
const timeError = ref('')

function toMinutes(t) {
    const [h, m] = t.split(':').map(Number)
    return h * 60 + m
}

function validateTimes() {
    if (!useBlocks.value && timeStart.value && timeEnd.value && toMinutes(timeEnd.value) <= toMinutes(timeStart.value)) {
        timeError.value = 'La hora fin debe ser mayor a la hora de inicio'
        return false
    }
    timeError.value = ''
    return true
}

watch([timeStart, timeEnd], ([s, e]) => {
    if (s && e) {
        validateTimes()
        form.time_range = `${s}-${e}`
    }
}, { immediate: true })

function blockDisabled(block) {
    return occupiedBlocks.value.includes(block) && form.time_range !== block
}

const localSessions = ref([])
const showAddSession = ref(false)
const newSessionDate = ref('')
const newSessionTimeRange = ref(null)
const newSessionCompleted = ref(false)
const newSessionUrl = ref('')
const newSessionUrlError = ref('')
const savingSession = ref(false)
const newSessionOccupied = ref([])

const editingSession = ref(null)
const editSessionDate = ref('')
const editSessionTimeRange = ref(null)
const editSessionCompleted = ref(false)
const editSessionUrl = ref('')
const editSessionUrlError = ref('')
const savingEditSession = ref(false)
const editSessionOccupied = ref([])

const confirmDeleteSession = ref(null)
const deletingSession = ref(false)
const sessionError = ref(null)

const SESSION_URL_HINT = 'Añade la URL del video (YouTube o TikTok) para marcar la sesión como completada.'

/** Extrae el mensaje de validación de youtube_url de un 422 de Laravel. */
function urlErrorFrom(e) {
    const data = e?.response?.data
    const server = data?.errors?.youtube_url?.[0] || (typeof data?.error === 'string' ? data.error : '')
    return server || SESSION_URL_HINT
}

watch(newSessionDate, async (date) => {
    if (!date || !useBlocks.value) { newSessionOccupied.value = []; return }
    try {
        const res = await axios.get('/planning/occupied-blocks', { params: { date, except_task_id: props.taskId } })
        newSessionOccupied.value = res.data.occupied || []
    } catch { newSessionOccupied.value = [] }
})

watch(editSessionDate, async (date) => {
    if (!date || !useBlocks.value) { editSessionOccupied.value = []; return }
    try {
        const res = await axios.get('/planning/occupied-blocks', { params: { date, except_task_id: props.taskId } })
        editSessionOccupied.value = res.data.occupied || []
    } catch { editSessionOccupied.value = [] }
})

function sessionBlockDisabled(block, occupied) {
    return occupied.includes(block)
}

// Al abrir el modal de nueva sesión se precarga la URL que la tarea ya tenga.
watch(showAddSession, (open) => {
    if (!open) return
    newSessionUrl.value = form.youtube_url || ''
    newSessionUrlError.value = ''
})

watch(() => props.sessions, (sessions) => {
    localSessions.value = buildSessionList(sessions)
}, { immediate: true })

function buildSessionList(sessions) {
    const list = []
    if (props.taskDate) {
        list.push({
            id: null,
            date: props.taskDate,
            time_range: form.time_range,
            status: 'in_progress',
            locale: taskChannelLocale.value,
            _is_initial: true,
        })
    }
    const existing = (sessions || []).map(s => ({
        id: s.id,
        date: s.date,
        time_range: s.time_range,
        status: s.status,
        locale: s.locale || 'es',
        _is_initial: false,
    }))
    return [...list, ...existing]
}

async function saveSession() {
    if (!newSessionDate.value || !props.taskId) return
    newSessionUrlError.value = ''
    const url = newSessionUrl.value.trim()
    if (newSessionCompleted.value && !url) {
        newSessionUrlError.value = SESSION_URL_HINT
        return
    }
    savingSession.value = true
    try {
        const res = await axios.post(`/tasks/${props.taskId}/sessions`, {
            date: newSessionDate.value,
            time_range: newSessionTimeRange.value,
            status: newSessionCompleted.value ? 'completed' : 'in_progress',
            youtube_url: url,
        })
        localSessions.value = buildSessionList([...(props.sessions || []), res.data.session])
        showAddSession.value = false
        newSessionDate.value = ''
        newSessionTimeRange.value = null
        newSessionCompleted.value = false
        newSessionUrl.value = form.youtube_url || ''
    } catch (e) {
        newSessionUrlError.value = urlErrorFrom(e)
    } finally {
        savingSession.value = false
    }
}

async function deleteSession(session) {
    if (!session?.id) return
    deletingSession.value = true
    try {
        await axios.delete(`/tasks/${props.taskId}/sessions/${session.id}`)
        const remaining = (props.sessions || []).filter(s => s.id !== session.id)
        localSessions.value = buildSessionList(remaining)
        confirmDeleteSession.value = null
    } catch {
        sessionError.value = 'Error al eliminar la sesión'
    } finally {
        deletingSession.value = false
    }
}

function startEditSession(session) {
    editingSession.value = session
    editSessionDate.value = session.date
    editSessionTimeRange.value = session.time_range
    editSessionCompleted.value = session.status === 'completed'
    editSessionUrl.value = form.youtube_url || ''
    editSessionUrlError.value = ''
}

async function saveEditSession() {
    if (!editingSession.value?.id || !props.taskId) return
    editSessionUrlError.value = ''
    const url = editSessionUrl.value.trim()
    if (editSessionCompleted.value && !url) {
        editSessionUrlError.value = SESSION_URL_HINT
        return
    }
    savingEditSession.value = true
    try {
        const res = await axios.patch(`/tasks/${props.taskId}/sessions/${editingSession.value.id}`, {
            date: editSessionDate.value,
            time_range: editSessionTimeRange.value,
            status: editSessionCompleted.value ? 'completed' : 'in_progress',
            youtube_url: url,
        })
        const updated = (props.sessions || []).map(s =>
            s.id === editingSession.value.id ? res.data.session : s
        )
        localSessions.value = buildSessionList(updated)
        editingSession.value = null
    } catch (e) {
        editSessionUrlError.value = urlErrorFrom(e)
    } finally {
        savingEditSession.value = false
    }
}

function askDeleteSession(session) {
    confirmDeleteSession.value = session
}

function onSubmit() {
    if (!useBlocks.value && !validateTimes()) return
    shareSearch.value = ''
    emit('submit')
}
</script>

<template>
    <form @submit.prevent="onSubmit" class="space-y-6">
        <div v-if="canUseTranslateFrom" class="space-y-3">
            <button type="button" @click="showTranslateFrom = !showTranslateFrom"
                :aria-expanded="showTranslateFrom"
                class="w-full flex items-center justify-between gap-2 px-4 py-3 rounded-xl border border-teal-200 dark:border-teal-800 bg-teal-50/60 dark:bg-teal-900/20 text-left hover:bg-teal-50 dark:hover:bg-teal-900/30 transition">
                <span class="flex items-center gap-2 min-w-0">
                    <Languages class="w-4 h-4 shrink-0 text-teal-600 dark:text-teal-400" />
                    <span class="text-sm font-medium text-teal-800 dark:text-teal-200 truncate">Traducir desde una tarea existente</span>
                </span>
                <ChevronDown class="w-4 h-4 shrink-0 text-teal-600 dark:text-teal-400 transition-transform"
                    :class="{ 'rotate-180': showTranslateFrom }" />
            </button>

            <div v-if="showTranslateFrom" class="border border-teal-200 dark:border-teal-800 bg-teal-50/50 dark:bg-teal-900/10 rounded-xl p-4 space-y-3">
                <p class="text-xs text-gray-500 dark:text-gray-400">
                    Busca la tarea origen, selecciónala y pulsa Traducir. El título, guion y copy se traducirán con DeepL al idioma seleccionado y la nueva tarea quedará vinculada.
                </p>

                <div class="text-xs text-gray-500 dark:text-gray-400">
                    Idioma destino: <span class="font-semibold text-teal-700 dark:text-teal-300">{{ localeLabel(taskChannelLocale) }}</span>
                </div>

                <div class="flex flex-col sm:flex-row gap-2">
                    <SearchInput v-model="sourceSearch" placeholder="Buscar por título o guion..." class="flex-1 !w-full" />
                    <select v-model="sourceChannelFilter"
                        class="rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500 text-sm">
                        <option :value="null">Todos los canales</option>
                        <option v-for="ch in channels" :key="ch.id" :value="ch.id">{{ ch.name }}</option>
                    </select>
                </div>

                <div v-if="!selectedSource" class="max-h-52 overflow-y-auto space-y-1">
                    <div v-if="sourceLoading" class="text-xs text-gray-400 py-2">Buscando...</div>
                    <button v-for="task in sourceResults" :key="task.id" type="button" @click="selectSource(task)"
                        class="w-full text-left px-3 py-2 rounded-lg text-sm bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-700 hover:border-teal-400 dark:hover:border-teal-600 transition text-gray-700 dark:text-gray-300 flex items-center justify-between gap-2">
                        <span class="truncate">{{ task.title }}</span>
                        <span class="text-xs text-gray-400 shrink-0 flex items-center gap-1.5">
                            <span v-if="task.channel" class="px-1.5 py-0.5 rounded bg-gray-100 dark:bg-gray-800">{{ task.channel.name }}</span>
                            <span class="px-1.5 py-0.5 rounded bg-teal-100 text-teal-700 dark:bg-teal-900/30 dark:text-teal-300 font-medium">{{ localeLabel(task.locale) }}</span>
                            {{ task.task_date }}
                        </span>
                    </button>
                    <p v-if="!sourceLoading && sourceResults.length === 0" class="text-xs text-gray-400 py-2">Sin resultados.</p>
                </div>

                <div v-else class="flex items-center justify-between gap-2 px-3 py-2 rounded-lg bg-teal-100 dark:bg-teal-900/30 text-sm">
                    <span class="text-teal-800 dark:text-teal-200 truncate">
                        Origen: <strong>{{ selectedSource.title }}</strong>
                        <span class="text-teal-600 dark:text-teal-400">({{ localeLabel(selectedSource.locale) }} · {{ selectedSource.task_date }})</span>
                    </span>
                    <button type="button" @click="clearSource" class="text-teal-700 dark:text-teal-300 hover:text-teal-900 dark:hover:text-teal-100 text-xs font-medium shrink-0">
                        Cambiar
                    </button>
                </div>

                <div class="flex items-center gap-3">
                    <button type="button" @click="translateFromSource"
                        :disabled="!selectedSource || !form.channel_id || translatingSource"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold bg-teal-600 text-white rounded-lg hover:bg-teal-700 disabled:opacity-50 disabled:cursor-not-allowed transition">
                        <Loader2 v-if="translatingSource" class="w-3 h-3 animate-spin" />
                        <Languages v-else class="w-3 h-3" />
                        {{ translatingSource ? 'Traduciendo...' : 'Traducir' }}
                    </button>
                    <span v-if="form.translated_from_task_id" class="text-xs text-teal-700 dark:text-teal-300 font-medium">
                        Vinculada a la tarea #{{ form.translated_from_task_id }}
                    </span>
                </div>
                <p v-if="translateFromError" class="text-sm text-red-500">{{ translateFromError }}</p>
            </div>
        </div>

        <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
            <div class="space-y-5">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <TextInput v-model="form.task_date" label="Fecha" type="date" :error="form.errors.task_date" />
                    <div>
                        <label class="block mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">
                            {{ useBlocks ? 'Bloque horario' : 'Horario inicio / fin' }}
                            <span v-if="loadingBlocks" class="text-xs text-gray-400 ml-1">Verificando...</span>
                        </label>
                        <select v-if="useBlocks" v-model="form.time_range"
                            class="w-full rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500">
                            <option v-for="block in workBlocks" :key="block" :value="block"
                                :disabled="blockDisabled(block)"
                                :class="{ 'text-gray-400 dark:text-gray-600 line-through': blockDisabled(block) }">
                                {{ block }}
                                <span v-if="blockDisabled(block)">(ocupado)</span>
                            </option>
                        </select>
                        <div v-else class="flex items-center gap-2">
                            <input v-model="timeStart" type="time" @blur="validateTimes"
                                class="w-full rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500 dark:[color-scheme:dark]" />
                            <span class="text-gray-400 font-medium">a</span>
                            <input v-model="timeEnd" type="time" @blur="validateTimes"
                                class="w-full rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500 dark:[color-scheme:dark]" />
                        </div>
                        <p v-if="timeError && !useBlocks" class="mt-1 text-sm text-red-500">{{ timeError }}</p>
                        <div v-if="form.errors.time_range" class="mt-1 text-sm text-red-500">{{ form.errors.time_range }}</div>
                    </div>
                </div>

                <div>
                    <TextInput v-model="form.title" label="Título del video" :error="form.errors.title" />

                    <div v-if="canGenerateAi" class="mt-2">
                        <button type="button" @click="generateIdeasWithAi" :disabled="!canSuggestIdeas"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold bg-purple-600 text-white rounded-lg hover:bg-purple-700 disabled:opacity-50 disabled:cursor-not-allowed transition">
                            <Loader2 v-if="loadingIdeas" class="w-3 h-3 animate-spin" />
                            <Sparkles v-else class="w-3 h-3" />
                            {{ loadingIdeas ? 'Generando...' : 'Sugerir títulos y thumbnails' }}
                        </button>
                    </div>
                    <div v-if="ideasAiError" class="mt-1 text-sm text-red-500">{{ ideasAiError }}</div>

                    <div v-if="aiTitles.length || aiThumbnails.length"
                        class="mt-3 p-4 rounded-xl border border-purple-200 dark:border-purple-800 bg-purple-50/50 dark:bg-purple-900/10 space-y-4">
                        <div v-if="aiTitles.length">
                            <p class="text-xs font-semibold text-purple-700 dark:text-purple-300 uppercase mb-2">Títulos sugeridos</p>
                            <div class="space-y-1.5">
                                <button type="button" v-for="t in aiTitles" :key="t" @click="applyAiTitle(t)"
                                    class="w-full text-left px-3 py-2 rounded-lg text-sm bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-700 hover:border-purple-400 dark:hover:border-purple-600 transition text-gray-700 dark:text-gray-300">
                                    {{ t }}
                                </button>
                            </div>
                        </div>
                        <div v-if="aiThumbnails.length">
                            <p class="text-xs font-semibold text-purple-700 dark:text-purple-300 uppercase mb-2">Ideas de thumbnail</p>
                            <div class="space-y-1.5">
                                <button type="button" v-for="t in aiThumbnails" :key="t" @click="copyAiIdea(t)"
                                    class="w-full text-left px-3 py-2 rounded-lg text-sm bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-700 hover:border-purple-400 dark:hover:border-purple-600 transition text-gray-700 dark:text-gray-300 flex items-start justify-between gap-2">
                                    <span>{{ t }}</span>
                                    <span class="text-xs text-purple-600 dark:text-purple-400 shrink-0">{{ copiedIdea === t ? 'Copiado' : 'Copiar' }}</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">Estado</label>
                        <select v-model="form.status"
                            class="w-full rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500">
                            <option v-for="s in statuses" :key="s.value" :value="s.value">{{ s.label }}</option>
                        </select>
                        <div v-if="form.errors.status" class="mt-1 text-sm text-red-500">{{ form.errors.status }}</div>
                    </div>
                    <div>
                        <label class="block mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">Idioma</label>
                        <select v-model="form.locale"
                            class="w-full rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500">
                            <option v-for="loc in availableLocales" :key="loc" :value="loc">
                                {{ localeLabel(loc) }}
                            </option>
                        </select>
                        <div v-if="form.errors.locale" class="mt-1 text-sm text-red-500">{{ form.errors.locale }}</div>
                        <p v-else class="mt-1 text-xs text-gray-400 dark:text-gray-500">Idioma de la tarea</p>
                    </div>
                    <div>
                        <label class="block mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">Canal</label>
                        <select v-model="form.channel_id"
                            class="w-full rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500">
                            <option :value="null">Sin canal</option>
                            <option v-for="ch in channels" :key="ch.id" :value="ch.id">{{ ch.name }}</option>
                        </select>
                        <div v-if="form.errors.channel_id" class="mt-1 text-sm text-red-500">{{ form.errors.channel_id }}</div>
                    </div>
                </div>

                <div v-if="availableWorkGroups.length">
                    <label class="block mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">Grupo de trabajo</label>
                    <select v-model="form.work_group_id"
                        class="w-full rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500">
                        <option :value="null">Sin grupo (usa el del creador)</option>
                        <option v-for="group in availableWorkGroups" :key="group.id" :value="group.id">{{ group.name }}</option>
                    </select>
                    <div v-if="form.errors.work_group_id" class="mt-1 text-sm text-red-500">{{ form.errors.work_group_id }}</div>
                    <p v-else class="mt-1 text-xs text-gray-400 dark:text-gray-500">Define en qué calendario de grupo aparece la tarea</p>
                </div>

                <div>
                    <TextInput v-model="form.youtube_url"
                        :label="urlRequired ? 'URL de YouTube / TikTok *' : 'URL de YouTube / TikTok'"
                        type="url" :error="form.errors.youtube_url" :required="urlRequired" />
                    <p v-if="urlRequired" class="mt-1 text-xs text-amber-600 dark:text-amber-400">
                        Obligatoria para Programado o Publicado.
                    </p>
                    <div v-if="embedUrl" class="mt-2 flex flex-col items-center gap-1.5">
                        <span v-if="previewBadge"
                            class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-semibold text-white whitespace-nowrap"
                            :class="previewBadge.color">
                            <component :is="previewBadge.icon" class="w-3 h-3" />
                            {{ previewBadge.label }}
                        </span>
                        <!-- Marco común (mismo ancho que en el detalle, sin borde de color) -->
                        <div class="w-full max-w-[360px] overflow-hidden rounded-2xl bg-black shadow-sm">
                            <div
                                :class="previewPortrait
                                    ? 'aspect-[9/16] overflow-hidden bg-black'
                                    : 'aspect-video overflow-hidden bg-black'">
                                <iframe :src="embedUrl.src"
                                    class="w-full h-full border-0"
                                    frameborder="0"
                                    :allow="embedUrl.type === 'youtube'
                                        ? 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture'
                                        : 'autoplay; fullscreen; encrypted-media'"
                                    referrerpolicy="strict-origin-when-cross-origin"
                                    allowfullscreen>
                                </iframe>
                            </div>
                        </div>
                    </div>
                </div>

                <div v-if="isCreator && orgUsers.length" class="p-4 rounded-xl bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700">
                    <div class="flex items-center gap-2 mb-3">
                        <Users class="w-4 h-4 text-gray-400" />
                        <span class="text-sm font-medium text-gray-700 dark:text-gray-300">Compartir con</span>
                    </div>
                    <p class="text-xs text-gray-400 dark:text-gray-500 mb-3">Solo los usuarios seleccionados podran ver esta tarea</p>
                    <div class="mb-3">
                        <SearchInput v-model="shareSearch" placeholder="Buscar usuario..." class="!w-full" />
                    </div>
                    <div v-if="selectedUsers.length" class="space-y-2 mb-3">
                        <div v-for="uid in selectedUsers" :key="uid"
                            class="flex items-center gap-2 px-3 py-2 rounded-lg bg-indigo-50 dark:bg-indigo-900/30">
                            <span class="flex-1 text-sm font-medium text-indigo-700 dark:text-indigo-300">
                                {{ orgUsers.find(u => u.id === uid)?.name || uid }}
                            </span>
                            <select :value="shareRoles[uid] || 'editor'"
                                @change="shareRoles[uid] = $event.target.value; form.shared_roles = selectedUsers.map(id => shareRoles[id] || 'editor')"
                                class="text-xs rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-white py-1 px-2">
                                <option value="editor">Editor</option>
                                <option value="reader">Lector</option>
                            </select>
                            <button type="button" @click="selectedUsers = selectedUsers.filter(id => id !== uid)"
                                class="p-1 rounded hover:bg-indigo-200 dark:hover:bg-indigo-800 transition text-indigo-500">
                                <X class="w-3 h-3" />
                            </button>
                        </div>
                    </div>
                    <div class="max-h-40 overflow-y-auto space-y-1">
                        <label v-for="user in filteredShareUsers" :key="user.id"
                            class="flex items-center gap-2 px-3 py-2 rounded-lg text-sm cursor-pointer transition"
                            :class="selectedUsers.includes(user.id)
                                ? 'bg-indigo-50 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-300'
                                : 'text-gray-600 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-800'">
                            <input type="checkbox" :value="user.id" v-model="selectedUsers"
                                class="rounded border-gray-300 dark:border-gray-700 text-indigo-600 focus:ring-indigo-500" />
                            {{ user.name }}
                        </label>
                        <p v-if="shareSearch && filteredShareUsers.length === 0" class="text-xs text-gray-400 dark:text-gray-500 text-center py-2">
                            Sin resultados
                        </p>
                    </div>
                </div>

                <div v-if="availableTasks.length" class="p-4 rounded-xl bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700">
                    <div class="flex items-center gap-2 mb-1">
                        <Link2 class="w-4 h-4 text-gray-400" />
                        <span class="text-sm font-medium text-gray-700 dark:text-gray-300">Depende de</span>
                    </div>
                    <p class="text-xs text-gray-400 dark:text-gray-500 mb-3">
                        La tarea queda bloqueada hasta que estas tareas estén publicadas o canceladas.
                        <span v-if="form.channel_id" class="block mt-1">
                            Mostrando tareas de <strong>{{ selectedChannelName }}</strong> · <strong>{{ localeLabel(form.locale) }}</strong>
                        </span>
                    </p>

                    <div v-if="selectedDependencies.length" class="space-y-2 mb-3">
                        <div v-for="dep in selectedDependencyTasks" :key="dep.id"
                            class="flex items-center gap-2 px-3 py-2 rounded-lg bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800">
                            <div class="min-w-0 flex-1">
                                <p class="text-xs font-medium text-amber-800 dark:text-amber-200 truncate">{{ dep.title }}</p>
                                <p class="text-[11px] text-amber-600 dark:text-amber-300">
                                    {{ dep.task_date || 'Sin fecha' }} · {{ dep.status_label || dep.status }}
                                </p>
                            </div>
                            <button type="button" @click="selectedDependencies = selectedDependencies.filter(id => id !== dep.id)"
                                class="p-1 rounded hover:bg-amber-200 dark:hover:bg-amber-800 transition text-amber-600 dark:text-amber-300">
                                <X class="w-3 h-3" />
                            </button>
                        </div>
                    </div>

                    <div class="mb-3">
                        <SearchInput v-model="dependencySearch" placeholder="Buscar tarea..." class="!w-full" />
                    </div>
                    <div class="max-h-40 overflow-y-auto space-y-1">
                        <label v-for="task in filteredAvailableTasks" :key="task.id"
                            class="flex items-center gap-2 px-3 py-2 rounded-lg text-sm cursor-pointer text-gray-600 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-800 transition">
                            <input type="checkbox" :value="task.id" v-model="selectedDependencies"
                                class="rounded border-gray-300 dark:border-gray-700 text-indigo-600 focus:ring-indigo-500" />
                            <span class="min-w-0 flex-1 truncate">{{ task.title }}</span>
                            <span class="text-[11px] text-gray-400 shrink-0">{{ task.task_date || '—' }}</span>
                        </label>
                        <p v-if="filteredAvailableTasks.length === 0" class="text-xs text-gray-400 dark:text-gray-500 text-center py-2">
                            {{ dependencySearch ? 'Sin resultados' : 'No hay tareas de este canal e idioma' }}
                        </p>
                    </div>
                    <div v-if="form.errors.depends_on_ids" class="mt-2 text-sm text-red-500">{{ form.errors.depends_on_ids }}</div>
                </div>
            </div>

            <div class="space-y-5">
                <div>
                    <label class="block mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">Guion</label>
                    <textarea ref="scriptRef" :value="form.script" @input="onScriptInput" rows="10"
                        class="w-full resize-none overflow-hidden rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500 font-mono text-sm"></textarea>
                    <div v-if="form.errors.script" class="mt-1 text-sm text-red-500">{{ form.errors.script }}</div>
                </div>

                <div>
                    <div class="flex items-center justify-between mb-2">
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Copy / Descripción</label>
                    </div>
                    <textarea ref="copyRef" :value="form.copy" @input="onCopyInput" rows="6"
                        class="w-full resize-none overflow-hidden rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500 font-mono text-sm"></textarea>
                    <div v-if="form.errors.copy" class="mt-1 text-sm text-red-500">{{ form.errors.copy }}</div>
                    <div v-if="canGenerateAi" class="mt-2 flex items-center gap-3">
                        <button type="button" @click="generateCopyWithAi" :disabled="!canCompleteCopyWithAi"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold bg-purple-600 text-white rounded-lg hover:bg-purple-700 disabled:opacity-50 disabled:cursor-not-allowed transition">
                            <Loader2 v-if="loadingCopy" class="w-3 h-3 animate-spin" />
                            <Sparkles v-else class="w-3 h-3" />
                            {{ loadingCopy ? 'Generando...' : 'Completar con IA' }}
                        </button>
                    </div>
                    <div v-if="copyAiError" class="mt-1 text-sm text-red-500">{{ copyAiError }}</div>
                </div>

                <div>
                    <label class="block mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">Notas</label>
                    <textarea ref="notesRef" :value="form.notes" @input="onNotesInput" rows="4"
                        class="w-full resize-none overflow-hidden rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500 font-mono text-sm"></textarea>
                    <div v-if="form.errors.notes" class="mt-1 text-sm text-red-500">{{ form.errors.notes }}</div>
                </div>

            </div>
        </div>

        <div v-if="taskId" class="border-t border-gray-200 dark:border-gray-700 pt-6">
            <h3 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">Sesiones de trabajo</h3>
            <p class="text-xs text-gray-400 dark:text-gray-500 mb-4">
                La sesión inicial se crea al generar la tarea en la fecha: <strong>{{ taskDate }}</strong>.
                Agrega sesiones adicionales si el trabajo continúa en otros días.
            </p>
            <div v-if="localSessions.length > 0" class="space-y-2 mb-4">
                <div v-for="(session, idx) in localSessions" :key="session.id || idx"
                    class="flex items-center gap-3 bg-gray-50 dark:bg-gray-900 rounded-xl px-4 py-3 text-sm">
                    <div class="flex-1 flex items-center gap-4">
                        <span class="text-gray-700 dark:text-gray-300 font-medium">{{ session.date }}</span>
                        <span class="text-gray-500 dark:text-gray-400">{{ session.time_range || '—' }}</span>
                        <span class="text-[10px] px-2 py-0.5 rounded-full bg-teal-100 text-teal-700 dark:bg-teal-900/30 dark:text-teal-300 font-medium">
                            {{ localeLabel(session.locale) }}
                        </span>
                        <span v-if="session._is_initial"
                            class="text-xs px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-300 font-medium">
                            Inicial
                        </span>
                        <span v-else
                            class="text-xs px-2 py-0.5 rounded-full font-medium"
                            :class="session.status === 'completed'
                                ? 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-300'
                                : 'bg-yellow-100 text-yellow-700 dark:bg-yellow-900/30 dark:text-yellow-300'">
                            {{ session.status === 'completed' ? 'Completado' : 'En progreso' }}
                        </span>
                    </div>
                    <button v-if="!session._is_initial && taskId" type="button" @click="startEditSession(session)"
                        class="p-1.5 rounded-lg hover:bg-indigo-100 dark:hover:bg-indigo-900/30 text-gray-400 hover:text-indigo-600 dark:hover:text-indigo-400 transition">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                    </button>
                    <button v-if="!session._is_initial && taskId" type="button" @click="askDeleteSession(session)"
                        class="p-1.5 rounded-lg hover:bg-red-100 dark:hover:bg-red-900/30 text-gray-400 hover:text-red-500 transition">
                        <X class="w-4 h-4" />
                    </button>
                </div>
            </div>
            <div v-else class="text-sm text-gray-400 dark:text-gray-500 mb-4 italic">
                Sin sesiones adicionales.
            </div>
            <button type="button" @click="showAddSession = true"
                class="px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-medium transition flex items-center gap-1.5">
                <Plus class="w-3.5 h-3.5" /> Agregar sesión
            </button>
        </div>

        <Teleport to="body">
        <div v-if="showAddSession" class="fixed inset-0 z-[60] flex items-center justify-center bg-black/40 p-4" @click.self="showAddSession = false">
            <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-xl p-6 w-full max-w-md max-h-[90vh] overflow-y-auto">
                <h3 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">Nueva sesión de trabajo</h3>
                <div class="space-y-4">
                    <div>
                        <label class="block mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">Fecha</label>
                        <input v-model="newSessionDate" type="date" :min="taskDate"
                            class="w-full rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500" />
                    </div>
                    <div>
                        <label class="block mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">Bloque horario</label>
                        <select v-model="newSessionTimeRange"
                            class="w-full rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500">
                            <option :value="null">Sin bloque</option>
                            <option v-for="block in workBlocks" :key="block" :value="block" :disabled="sessionBlockDisabled(block, newSessionOccupied)">
                                {{ block }}<template v-if="sessionBlockDisabled(block, newSessionOccupied)"> (ocupado)</template>
                            </option>
                        </select>
                    </div>
                    <div class="flex items-center gap-2">
                        <input v-model="newSessionCompleted" type="checkbox" id="session-completed"
                            class="rounded border-gray-300 dark:border-gray-700 text-indigo-600 focus:ring-indigo-500" />
                        <label for="session-completed" class="text-sm text-gray-700 dark:text-gray-300">Marcar como completado</label>
                    </div>
                    <div v-if="newSessionCompleted">
                        <label for="new-session-url" class="block mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">
                            URL del video <span class="text-red-500">*</span>
                        </label>
                        <input v-model="newSessionUrl" id="new-session-url" type="url"
                            placeholder="https://youtube.com/... o https://tiktok.com/..."
                            class="w-full rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500"
                            :class="{ 'border-red-400 dark:border-red-500': newSessionUrlError }"
                            @input="newSessionUrlError = ''" />
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            Obligatoria para completar la sesión. Se guarda en la tarea.
                        </p>
                        <p v-if="newSessionUrlError" class="mt-1 text-xs text-red-500">{{ newSessionUrlError }}</p>
                    </div>
                </div>
                <div class="flex justify-end gap-3 mt-6">
                    <button type="button" @click="showAddSession = false"
                        class="px-4 py-2 text-sm font-medium text-gray-700 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white transition">
                        Cancelar
                    </button>
                    <button type="button" @click="saveSession"
                        class="px-4 py-2 text-sm font-medium bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl transition"
                        :disabled="savingSession">
                        {{ savingSession ? 'Guardando...' : 'Guardar sesión' }}
                    </button>
                </div>
            </div>
        </div>

        <div v-if="editingSession" class="fixed inset-0 z-[60] flex items-center justify-center bg-gray-950/60 backdrop-blur-sm p-4" @click.self="editingSession = null">
            <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-xl w-full max-w-md p-6 max-h-[90vh] overflow-y-auto">
                <h3 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">Editar sesión</h3>
                <div class="space-y-4">
                    <div>
                        <label class="block mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">Fecha</label>
                        <input v-model="editSessionDate" type="date" :min="taskDate"
                            class="w-full rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500" />
                    </div>
                    <div>
                        <label class="block mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">Bloque horario</label>
                        <select v-model="editSessionTimeRange"
                            class="w-full rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500">
                            <option :value="null">Sin bloque</option>
                            <option v-for="block in workBlocks" :key="block" :value="block" :disabled="sessionBlockDisabled(block, editSessionOccupied)">
                                {{ block }}<template v-if="sessionBlockDisabled(block, editSessionOccupied)"> (ocupado)</template>
                            </option>
                        </select>
                    </div>
                    <div class="flex items-center gap-2">
                        <input v-model="editSessionCompleted" type="checkbox" id="edit-session-completed"
                            class="rounded border-gray-300 dark:border-gray-700 text-indigo-600 focus:ring-indigo-500" />
                        <label for="edit-session-completed" class="text-sm text-gray-700 dark:text-gray-300">Marcar como completado</label>
                    </div>
                    <div v-if="editSessionCompleted">
                        <label for="edit-session-url" class="block mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">
                            URL del video <span class="text-red-500">*</span>
                        </label>
                        <input v-model="editSessionUrl" id="edit-session-url" type="url"
                            placeholder="https://youtube.com/... o https://tiktok.com/..."
                            class="w-full rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500"
                            :class="{ 'border-red-400 dark:border-red-500': editSessionUrlError }"
                            @input="editSessionUrlError = ''" />
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            Obligatoria para completar la sesión. Se guarda en la tarea.
                        </p>
                        <p v-if="editSessionUrlError" class="mt-1 text-xs text-red-500">{{ editSessionUrlError }}</p>
                    </div>
                </div>
                <div class="flex justify-end gap-3 mt-6">
                    <button type="button" @click="editingSession = null"
                        class="px-4 py-2 text-sm font-medium text-gray-700 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white transition">
                        Cancelar
                    </button>
                    <button type="button" @click="saveEditSession"
                        class="px-4 py-2 text-sm font-medium bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl transition"
                        :disabled="savingEditSession">
                        {{ savingEditSession ? 'Guardando...' : 'Guardar' }}
                    </button>
                </div>
            </div>
        </div>

        <div v-if="confirmDeleteSession" class="fixed inset-0 z-[60] flex items-center justify-center bg-gray-950/60 backdrop-blur-sm p-4" @click.self="confirmDeleteSession = null">
            <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-xl w-full max-w-md p-6 max-h-[90vh] overflow-y-auto">
                <div class="flex items-center gap-3 mb-4">
                    <div class="p-3 rounded-xl bg-red-100 dark:bg-red-900">
                        <X class="w-5 h-5 text-red-600 dark:text-red-400" />
                    </div>
                    <div>
                        <h3 class="text-lg font-bold text-gray-900 dark:text-white">Eliminar sesión</h3>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Esta acción no se puede deshacer</p>
                    </div>
                </div>
                <p class="text-sm text-gray-700 dark:text-gray-300 mb-6 px-2">
                    ¿Eliminar la sesión del <strong>{{ confirmDeleteSession.date }}</strong>?
                </p>
                <div class="flex justify-end gap-3">
                    <button @click="confirmDeleteSession = null"
                        class="px-4 py-2 rounded-xl border border-gray-300 dark:border-gray-700 text-gray-700 dark:text-gray-300 text-sm font-medium hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                        Cancelar
                    </button>
                    <button @click="deleteSession(confirmDeleteSession)"
                        class="px-4 py-2 rounded-xl bg-red-600 hover:bg-red-700 text-white text-sm font-medium flex items-center gap-2 transition"
                        :disabled="deletingSession">
                        <X class="w-4 h-4" /> {{ deletingSession ? 'Eliminando...' : 'Eliminar' }}
                    </button>
                </div>
            </div>
        </div>

        </Teleport>

        <AlertModal
            :show="sessionError !== null"
            title="Error"
            :message="sessionError || ''"
            @close="sessionError = null"
        />

        <div class="flex justify-end gap-3">
            <Link :href="props.taskId ? `/tasks/${props.taskId}` : '/planning'"
                class="px-5 py-3 rounded-xl bg-red-50 hover:bg-red-100 dark:bg-red-900/20 dark:hover:bg-red-900/40 text-red-600 dark:text-red-400 font-medium transition text-sm">
                Cancelar
            </Link>
            <PrimaryButton :disabled="form.processing">{{ submitLabel }}</PrimaryButton>
        </div>
    </form>
</template>
