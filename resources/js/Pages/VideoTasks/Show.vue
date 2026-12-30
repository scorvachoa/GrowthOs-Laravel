<script setup>
import { ref, computed, watch } from 'vue'
import AppLayout from '@/Layouts/AppLayout.vue'
import { Link, router, usePage } from '@inertiajs/vue3'
import ConfirmDeleteModal from '@/Components/Modals/ConfirmDelete.vue'
import AlertModal from '@/Components/Modals/AlertModal.vue'
import { Copy, Check, ExternalLink, Users, Share2, Plus, X, ArrowLeft, ChevronLeft, ChevronRight, Download, Languages, Loader2, Lock, Link2, RefreshCw, Video as VideoIcon, Pencil, Trash2, Music2, Youtube, RotateCcw, AlertTriangle } from 'lucide-vue-next'
import ShareModal from '@/Components/Modals/ShareModal.vue'
import CompleteVideoUrlModal from '@/Pages/Planning/Components/CompleteVideoUrlModal.vue'
import RestorePendingModal from '@/Pages/Planning/Components/RestorePendingModal.vue'
import axios from 'axios'
import { statusLabels } from '@/config/statusConstants'
import { usePermissions } from '@/Composables/usePermissions'
import { useCopyFeedback } from '@/Composables/useCopyFeedback'
import { useFormat } from '@/Composables/useFormat'
import { localeLabel } from '@/config/localeLabels'

const page = usePage()
const { formatDateTime } = useFormat()
const currentUserId = page.props.auth?.user?.id
const isAdmin = computed(() => {
    const roles = page.props.auth?.user?.roles ?? []
    return roles.includes('Super Admin') || roles.includes('Admin')
})
const { can } = usePermissions()
const canDeleteTask = computed(() => props.task.created_by === currentUserId || isAdmin.value)

const props = defineProps({
    task: Object,
    statuses: Array,
    channels: Array,
    activities: { type: Array, default: () => [] },
    translation_history: { type: Array, default: () => [] },
    prev_task: { type: Object, default: null },
    next_task: { type: Object, default: null },
    dependencies: { type: Array, default: () => [] },
    dependents: { type: Array, default: () => [] },
    is_blocked: { type: Boolean, default: false },
})

const statusLabel = (value) => {
    const found = props.statuses.find(s => s.value === value)
    return found ? found.label : value
}

const statusColor = (value) => {
    const colors = {
        pending: 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-200',
        script_ready: 'bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-200',
        editing: 'bg-purple-100 text-purple-800 dark:bg-purple-900 dark:text-purple-200',
        review: 'bg-orange-100 text-orange-800 dark:bg-orange-900 dark:text-orange-200',
        scheduled: 'bg-indigo-100 text-indigo-800 dark:bg-indigo-900 dark:text-indigo-200',
        completed: 'bg-teal-100 text-teal-800 dark:bg-teal-900 dark:text-teal-200',
        published: 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200',
        cancelled: 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200',
    }
    return colors[value] || 'bg-gray-100 text-gray-800'
}

const showDeleteModal = ref(false)
const showShareModal = ref(false)

const showVideoUrlModal = ref(false)
const publishing = ref(false)
const publishError = ref('')

function openPublishModal() {
    publishError.value = ''
    showVideoUrlModal.value = true
}

async function confirmPublish(url) {
    if (publishing.value) return
    publishing.value = true
    publishError.value = ''
    try {
        await axios.patch(`/tasks/${props.task.id}/status`, { status: 'published', youtube_url: url })
        showVideoUrlModal.value = false
        router.reload({ only: ['task'] })
    } catch (e) {
        const data = e?.response?.data
        publishError.value = data?.errors?.status?.[0] || data?.errors?.youtube_url?.[0] || data?.error || data?.message || 'No se pudo publicar la tarea.'
    } finally {
        publishing.value = false
    }
}

const userSettings = computed(() => page.props.auth?.user?.settings ?? {})
const useBlocks = computed(() => userSettings.value.use_blocks ?? true)
const MORNING_END = 14
const AFTERNOON_START = 14

function buildWorkBlocks(settings) {
    const h = settings.block_hours ?? 2
    const startHour = parseInt(settings.default_work_start?.split(':')[0] || '9')
    const endHour = parseInt(settings.default_work_end?.split(':')[0] || '18')
    const blocks = []
    for (let m = startHour; m + h <= Math.min(endHour, MORNING_END); m += h) {
        blocks.push(`${String(m).padStart(2, '0')}:00-${String(m + h).padStart(2, '0')}:00`)
    }
    for (let m = Math.max(startHour, AFTERNOON_START); m + h <= endHour; m += h) {
        blocks.push(`${String(m).padStart(2, '0')}:00-${String(m + h).padStart(2, '0')}:00`)
    }
    return blocks
}

const workBlocks = computed(() => {
    if (!useBlocks.value) return []
    return buildWorkBlocks(userSettings.value)
})

// Para restaurar una tarea pendiente el backend siempre trabaja con bloques
// (aunque el usuario tenga los bloques desactivados), igual que Planificación.
const restoreWorkBlocks = computed(() => buildWorkBlocks(userSettings.value))
const workingDays = computed(() => userSettings.value.working_days ?? [1, 2, 3, 4, 5])

const isPending = computed(() => props.task?.is_pending === true)
const showRestoreModal = ref(false)
const restoring = ref(false)
const restoreError = ref('')

function openRestoreModal() {
    restoreError.value = ''
    showRestoreModal.value = true
}

function closeRestoreModal() {
    if (restoring.value) return
    showRestoreModal.value = false
    restoreError.value = ''
}

async function restoreFromPending(form) {
    if (restoring.value) return
    restoring.value = true
    restoreError.value = ''
    try {
        await axios.patch(`/tasks/${props.task.id}/restore`, {
            task_date: form.task_date,
            time_range: form.time_range,
        })
        showRestoreModal.value = false
        router.reload({ only: ['task', 'prev_task', 'next_task'] })
    } catch (e) {
        const data = e?.response?.data
        restoreError.value = data?.error
            || data?.message
            || Object.values(data?.errors || {}).flat().join('. ')
            || 'No se pudo restaurar la tarea.'
    } finally {
        restoring.value = false
    }
}

const showCreateSessionModal = ref(false)
const newSessionDate = ref('')
const newSessionTimeRange = ref(null)
const newSessionCompleted = ref(false)
const newSessionUrl = ref('')
const newSessionUrlError = ref('')
const newSessionOccupied = ref([])
const savingSession = ref(false)

const showEditSessionModal = ref(false)
const editingSession = ref(null)
const editSessionDate = ref('')
const editSessionTimeRange = ref(null)
const editSessionCompleted = ref(false)
const editSessionUrl = ref('')
const editSessionUrlError = ref('')
const editSessionOccupied = ref([])
const savingEditSession = ref(false)

const SESSION_URL_HINT = 'Añade la URL del video (YouTube o TikTok) para marcar la sesión como completada.'

/** Extrae el mensaje de validación de youtube_url de un 422 de Laravel. */
function urlErrorFrom(e) {
    const data = e?.response?.data
    const server = data?.errors?.youtube_url?.[0] || (typeof data?.error === 'string' ? data.error : '')
    return server || SESSION_URL_HINT
}

function sessionBlockDisabled(block, occupied) {
    return occupied.includes(block)
}

watch(newSessionDate, async (date) => {
    if (!date || !useBlocks.value) { newSessionOccupied.value = []; return }
    try {
        const res = await axios.get('/planning/occupied-blocks', { params: { date, except_task_id: props.task.id } })
        newSessionOccupied.value = res.data.occupied || []
    } catch { newSessionOccupied.value = [] }
})

watch(editSessionDate, async (date) => {
    if (!date || !useBlocks.value) { editSessionOccupied.value = []; return }
    try {
        const res = await axios.get('/planning/occupied-blocks', { params: { date, except_task_id: props.task.id } })
        editSessionOccupied.value = res.data.occupied || []
    } catch { editSessionOccupied.value = [] }
})

const confirmDelete = () => {
    router.delete(route('tasks.destroy', props.task.id), {
        onSuccess: () => showDeleteModal.value = false,
    })
}

const { copiedKey, copy: copyText } = useCopyFeedback()

const expandedActivity = ref(null)

function truncate(str, len) {
    if (!str) return ''
    return str.length > len ? str.slice(0, len) + '...' : str
}

function toggleActivity(id) {
    expandedActivity.value = expandedActivity.value === id ? null : id
}

const attrOrder = [
    'title', 'script', 'copy', 'youtube_url', 'channel_id',
    'status', 'task_date', 'time_range', 'shared_user_ids', 'shared_roles',
]

const attrLabels = {
    title: 'Título',
    script: 'Guion',
    copy: 'Copy',
    youtube_url: 'URL',
    channel_id: 'Canal',
    status: 'Estado',
    task_date: 'Fecha',
    time_range: 'Bloque horario',
    shared_user_ids: 'Compartido con',
    shared_roles: 'Roles',
    created_at: 'Creado',
    updated_at: 'Actualizado',
    deleted_at: 'Eliminado',
}

function formatAttrValue(key, val) {
    if (val === null || val === '' || val === undefined) return null
    if (key === 'status') return statusLabels[val] || val
    if (key === 'channel_id') {
        const ch = props.channels.find(c => c.id === Number(val))
        return ch ? ch.name : `Canal #${val}`
    }
    if (key === 'task_date') {
        return formatDateTime(val)
    }
    if (Array.isArray(val)) return val.join(', ')
    return String(val)
}

function formatAttrLabel(key) {
    return attrLabels[key] || key
}

function sortedAttrs(attributes) {
    if (!attributes) return []
    return attrOrder
        .filter(k => {
            const v = attributes[k]
            return v !== null && v !== '' && v !== undefined
        })
        .map(k => ({ key: k, val: attributes[k] }))
}

function openEditSession(session) {
    editingSession.value = session
    editSessionDate.value = session.date
    editSessionTimeRange.value = session.time_range
    editSessionCompleted.value = session.status === 'completed'
    editSessionUrl.value = props.task.youtube_url || ''
    editSessionUrlError.value = ''
    showEditSessionModal.value = true
}

async function saveEditSession() {
    if (!editingSession.value?.id) return
    editSessionUrlError.value = ''
    const url = editSessionUrl.value.trim()
    if (editSessionCompleted.value && !url) {
        editSessionUrlError.value = SESSION_URL_HINT
        return
    }
    savingEditSession.value = true
    try {
        await axios.patch(`/tasks/${props.task.id}/sessions/${editingSession.value.id}`, {
            date: editSessionDate.value,
            time_range: editSessionTimeRange.value,
            status: editSessionCompleted.value ? 'completed' : 'in_progress',
            youtube_url: url,
        })
        showEditSessionModal.value = false
        editingSession.value = null
        router.reload({ only: ['task'] })
    } catch (e) {
        editSessionUrlError.value = urlErrorFrom(e)
    } finally {
        savingEditSession.value = false
    }
}

const showDeleteSessionModal = ref(false)
const deleteSessionTarget = ref(null)

function deleteSession(session) {
    deleteSessionTarget.value = session
    showDeleteSessionModal.value = true
}

function confirmDeleteSession() {
    if (!deleteSessionTarget.value) return
    const sessionId = deleteSessionTarget.value.id
    showDeleteSessionModal.value = false
    deleteSessionTarget.value = null
    axios.delete(`/tasks/${props.task.id}/sessions/${sessionId}`).then(() => {
        router.reload({ only: ['task'] })
    }).catch(e => console.error('Failed to delete session', e))
}

function openCreateSession() {
    const today = new Date().toISOString().split('T')[0]
    newSessionDate.value = today
    newSessionTimeRange.value = null
    newSessionCompleted.value = false
    newSessionUrl.value = props.task.youtube_url || ''
    newSessionUrlError.value = ''
    showCreateSessionModal.value = true
}

async function saveCreateSession() {
    if (!newSessionDate.value) return
    newSessionUrlError.value = ''
    const url = newSessionUrl.value.trim()
    if (newSessionCompleted.value && !url) {
        newSessionUrlError.value = SESSION_URL_HINT
        return
    }
    savingSession.value = true
    try {
        await axios.post(`/tasks/${props.task.id}/sessions`, {
            date: newSessionDate.value,
            time_range: newSessionTimeRange.value,
            status: newSessionCompleted.value ? 'completed' : 'in_progress',
            youtube_url: url,
        })
        showCreateSessionModal.value = false
        router.reload({ only: ['task'] })
    } catch (e) {
        newSessionUrlError.value = urlErrorFrom(e)
    } finally {
        savingSession.value = false
    }
}

const showTranslateModal = ref(false)
const showTranslateAllDoneModal = ref(false)
const translating = ref(false)
const translateError = ref('')
const translateLocale = ref('es')
const translateChannelId = ref(null)
const translateDate = ref('')
const translateTimeRange = ref('')
const translateOccupied = ref([])
const translateLoadingBlocks = ref(false)

const translateToday = computed(() => {
    const d = new Date()
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
})

const translateDayOfWeek = computed(() => {
    if (!translateDate.value) return null
    const [y, m, d] = translateDate.value.split('-').map(Number)
    return new Date(y, m - 1, d).getDay()
})

const translateIsNonWorkingDay = computed(() => {
    if (translateDayOfWeek.value === null) return false
    return !workingDays.value.includes(translateDayOfWeek.value)
})

/** Sólo los bloques del día elegido que todavía están libres. */
const translateAvailableBlocks = computed(() => {
    if (!useBlocks.value) return []
    return workBlocks.value.filter(block => !translateOccupied.value.includes(block))
})

let translateBlocksToken = 0

async function loadTranslateBlocks() {
    if (!useBlocks.value || !translateDate.value) {
        translateOccupied.value = []
        return
    }

    const token = ++translateBlocksToken
    translateLoadingBlocks.value = true

    try {
        const res = await axios.get('/planning/occupied-blocks', { params: { date: translateDate.value } })
        if (token !== translateBlocksToken) return
        translateOccupied.value = res.data.occupied || []
    } catch {
        if (token === translateBlocksToken) translateOccupied.value = []
    } finally {
        if (token === translateBlocksToken) translateLoadingBlocks.value = false
    }
}

watch([showTranslateModal, translateDate], async ([open, date], [wasOpen, previousDate]) => {
    if (!open) return
    if (wasOpen && date === previousDate) return

    translateTimeRange.value = ''
    translateError.value = ''
    await loadTranslateBlocks()

    if (!translateTimeRange.value && translateAvailableBlocks.value.length && !translateIsNonWorkingDay.value) {
        translateTimeRange.value = translateAvailableBlocks.value[0]
    }
})

const translateLocales = computed(() => {
    const locales = [...new Set((props.channels || []).flatMap(c => c.locales || []))]
    return locales.length ? locales : ['es']
})

/** Idiomas que ya tienen tarea en este grupo de traducción (incluida la actual). */
const translateTakenLocales = computed(() => {
    const taken = new Set((props.translation_history || []).map(item => item.locale || 'es'))
    taken.add(props.task.locale || 'es')
    return taken
})

const translateAvailableLocales = computed(() =>
    translateLocales.value.filter(lang => !translateTakenLocales.value.has(lang))
)

const translateChannels = computed(() => {
    const list = (props.channels || []).filter(c => (c.locales || []).includes(translateLocale.value))
    if (list.length && !list.some(c => c.id === translateChannelId.value)) {
        translateChannelId.value = list[0].id
    }
    return list
})

const canTranslateTask = computed(() => can('create planning') && can('generate ai'))

function openTranslateModal() {
    if (!translateAvailableLocales.value.length) {
        showTranslateAllDoneModal.value = true
        return
    }
    translateLocale.value = translateAvailableLocales.value[0]
    translateChannelId.value = null
    translateError.value = ''
    translateDate.value = translateToday.value
    showTranslateModal.value = true
}

async function submitTranslate() {
    if (translating.value) return
    if (!translateLocale.value || translateTakenLocales.value.has(translateLocale.value)) {
        translateError.value = 'Ese idioma ya tiene una traducción para esta tarea. Elige otro.'
        return
    }
    translateError.value = ''
    translating.value = true
    try {
        const res = await axios.post(`/tasks/${props.task.id}/translate`, {
            locale: translateLocale.value,
            channel_id: translateChannelId.value,
            task_date: translateDate.value,
            time_range: translateTimeRange.value,
        })
        showTranslateModal.value = false
        if (res.data?.redirect) {
            router.visit(res.data.redirect)
        }
    } catch (error) {
        const data = error.response?.data
        if (data?.errors) {
            translateError.value = Object.values(data.errors).flat().join(' ')
        } else {
            translateError.value = data?.error || 'No se pudo traducir la tarea. Inténtalo de nuevo.'
        }
    } finally {
        translating.value = false
    }
}

const embedUrl = computed(() => {
    const url = props.task.youtube_url
    if (!url) return null
    const ytMatch = url.match(/(?:youtube\.com\/(?:watch\?v=|shorts\/)|youtu\.be\/)([a-zA-Z0-9_-]{11})/)
    if (ytMatch) return { src: `https://www.youtube.com/embed/${ytMatch[1]}`, type: 'youtube', shorts: url.includes('/shorts/') }
    const ttMatch = url.match(/tiktok\.com\/@[\w.-]+\/video\/(\d+)/)
    if (ttMatch) return { src: `https://www.tiktok.com/player/v1/${ttMatch[1]}`, type: 'tiktok' }
    return null
})

const previewNonce = ref(0)

function refreshPreview() {
    previewNonce.value++
}

const previewKey = computed(() => `${embedUrl.value?.src || 'none'}-${previewNonce.value}`)

// Marco común para todas las plataformas: anillo en degradado cian→rosa de
// 360px de ancho, con la proporción natural del vídeo dentro (16:9 para
// YouTube normal, 9:16 para Shorts y TikTok).
const previewFrame = computed(() => {
    const embed = embedUrl.value
    if (!embed) return null
    const portrait = embed.type === 'tiktok' || !!embed.shorts
    return {
        outer: 'mx-auto w-full max-w-[360px] overflow-hidden rounded-2xl bg-black shadow-sm',
        inner: portrait
            ? 'aspect-[9/16] overflow-hidden bg-black'
            : 'aspect-video overflow-hidden bg-black',
    }
})

// Badge de plataforma junto al título de la tarjeta.
const previewBadge = computed(() => {
    const embed = embedUrl.value
    if (!embed) return null
    if (embed.type === 'tiktok') return { icon: Music2, label: 'TikTok', color: 'bg-purple-600' }
    return { icon: Youtube, label: embed.shorts ? 'YouTube Shorts' : 'YouTube', color: 'bg-red-600' }
})

watch(() => props.task.youtube_url, () => {
    previewNonce.value++
})

function exportTxt() {
    const lines = []
    lines.push(`TAREA: ${props.task.title}`)
    lines.push(`ESTADO: ${statusLabel(props.task.status)}`)
    lines.push(`FECHA: ${props.task.task_date}`)
    lines.push(`BLOQUE: ${props.task.time_range || 'Sin asignar'}`)
    if (props.task.channel) lines.push(`CANAL: ${props.task.channel.name}`)
    lines.push('')
    lines.push('--- GUION ---')
    lines.push(props.task.script || 'Sin guion')
    lines.push('')
    lines.push('--- COPY / DESCRIPCIÓN ---')
    lines.push(props.task.copy || 'Sin copy')
    lines.push('')
    lines.push('--- NOTAS ---')
    lines.push(props.task.notes || 'Sin notas')
    if (props.task.youtube_url) {
        lines.push('')
        lines.push(`--- VIDEO ---`)
        lines.push(props.task.youtube_url)
    }
    const blob = new Blob([lines.join('\n')], { type: 'text/plain;charset=utf-8' })
    const url = URL.createObjectURL(blob)
    const a = document.createElement('a')
    a.href = url
    a.download = `tarea_${props.task.id}_${props.task.title?.replace(/[^a-zA-Z0-9]/g, '_') || 'sin_titulo'}.txt`
    a.click()
    URL.revokeObjectURL(url)
}
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <!-- Header -->
            <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <div class="flex min-w-0 flex-1 items-center gap-2 sm:gap-3">
                    <Link href="/planning"
                        class="shrink-0 p-2 rounded-xl hover:bg-gray-100 dark:hover:bg-gray-700 transition text-gray-500 dark:text-gray-400">
                        <ArrowLeft class="w-5 h-5" />
                    </Link>
                    <div class="flex min-w-0 flex-1 items-center gap-2">
                        <button v-if="prev_task" @click="router.visit(`/tasks/${prev_task.id}`)"
                            class="shrink-0 p-2 rounded-xl hover:bg-gray-100 dark:hover:bg-gray-700 transition text-gray-500 dark:text-gray-400"
                            :title="prev_task.title">
                            <ChevronLeft class="w-5 h-5" />
                        </button>
                        <h1 class="min-w-0 flex-1 truncate text-xl sm:text-2xl font-bold text-gray-900 dark:text-white"
                            :title="task.title">
                            {{ task.title }}
                        </h1>
                        <button v-if="next_task" @click="router.visit(`/tasks/${next_task.id}`)"
                            class="shrink-0 p-2 rounded-xl hover:bg-gray-100 dark:hover:bg-gray-700 transition text-gray-500 dark:text-gray-400"
                            :title="next_task.title">
                            <ChevronRight class="w-5 h-5" />
                        </button>
                    </div>
                    <span v-if="isPending" class="shrink-0 px-3 py-1 rounded-full text-xs font-semibold bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300">
                        En pendientes
                    </span>
                    <span class="shrink-0 px-3 py-1 rounded-full text-xs font-semibold" :class="statusColor(task.display_status || task.status)">
                        {{ task.display_status_label || statusLabel(task.status) }}
                    </span>
                </div>
                <div class="flex flex-shrink-0 flex-wrap items-center gap-2 sm:gap-3 lg:justify-end">
                    <button @click="exportTxt"
                        class="px-4 py-2 rounded-xl border border-gray-200 dark:border-gray-700 text-gray-600 dark:text-gray-400 text-sm font-medium hover:bg-gray-50 dark:hover:bg-gray-700 transition flex items-center gap-2">
                        <Download class="w-4 h-4" />
                        TXT
                    </button>
                    <button v-if="isPending && can('edit planning')" @click="openRestoreModal"
                        class="px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-sm font-medium transition flex items-center gap-2">
                        <RotateCcw class="w-4 h-4" />
                        Restaurar
                    </button>
                    <button v-else-if="can('edit planning')" @click="openPublishModal" :disabled="is_blocked"
                        :title="is_blocked ? 'Tarea bloqueada por sus dependencias' : 'Marcar como publicada'"
                        class="px-4 py-2 rounded-xl border border-green-200 dark:border-green-800 bg-green-50 dark:bg-green-900/20 text-green-700 dark:text-green-300 text-sm font-medium hover:bg-green-100 dark:hover:bg-green-900/40 transition flex items-center gap-2 disabled:opacity-40 disabled:cursor-not-allowed">
                        <Check class="w-4 h-4" />
                        Publicar
                    </button>
                    <Link v-if="can('edit planning') && !isPending" :href="`/tasks/${task.id}/edit`"
                        class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium transition flex items-center gap-2">
                        <Pencil class="w-4 h-4" />
                        Editar
                    </Link>
                    <button v-if="canDeleteTask" @click="showDeleteModal = true"
                        class="px-4 py-2 rounded-xl bg-red-50 hover:bg-red-100 dark:bg-red-900/20 dark:hover:bg-red-900/40 text-red-600 dark:text-red-400 text-sm font-medium transition flex items-center gap-2">
                        <Trash2 class="w-4 h-4" />
                        Eliminar
                    </button>
                </div>
            </div>

            <!-- Aviso de tarea en pendientes -->
            <div v-if="isPending" class="flex items-start gap-3 px-4 py-3 rounded-xl bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800">
                <AlertTriangle class="w-5 h-5 shrink-0 text-amber-500 dark:text-amber-400" />
                <div>
                    <p class="text-sm font-medium text-amber-800 dark:text-amber-200">Esta tarea está en la bandeja de pendientes</p>
                    <p class="text-xs text-amber-700/80 dark:text-amber-300/80 mt-0.5">
                        No aparece en el calendario. Usa <strong>Restaurar</strong> para asignarle una nueva fecha y bloque de tiempo.
                    </p>
                </div>
            </div>

            <!-- Meta info -->
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-gray-500 dark:text-gray-400">
                <span class="flex items-center gap-1.5">
                    <span class="w-2 h-2 rounded-full bg-indigo-400"></span>
                    {{ task.task_date }}
                </span>
                <span>{{ task.time_range }}</span>
                <span v-if="task.completed_session_date"
                    class="flex items-center gap-1.5 font-medium text-teal-600 dark:text-teal-400">
                    <Check class="w-3.5 h-3.5" />
                    Completado con la sesión del {{ task.completed_session_date }}
                </span>
                <span v-if="task.channel" class="flex items-center gap-1.5">
                    <span class="w-2.5 h-2.5 rounded-full" :style="{ backgroundColor: task.channel.color }"></span>
                    {{ task.channel.name }}
                </span>
                <span class="ml-auto flex flex-wrap items-center gap-2">
                    <button v-if="canTranslateTask" @click="openTranslateModal"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-teal-200 dark:border-teal-800 text-teal-700 dark:text-teal-300 text-xs font-medium hover:bg-teal-50 dark:hover:bg-teal-900/30 transition">
                        <Languages class="w-3.5 h-3.5" />
                        Traducir
                    </button>
                    <button v-if="task.created_by === currentUserId && can('edit planning')" @click="showShareModal = true"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-gray-200 dark:border-gray-700 text-gray-600 dark:text-gray-400 text-xs font-medium hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                        <Share2 class="w-3.5 h-3.5" />
                        Compartir
                    </button>
                </span>
            </div>

            <!-- Shared by -->
            <div v-if="task.shared_by_user_name" class="flex items-center gap-2 px-4 py-3 rounded-xl bg-indigo-50 dark:bg-indigo-900/20 border border-indigo-200 dark:border-indigo-800">
                <Users class="w-4 h-4 text-indigo-500 dark:text-indigo-400" />
                <span class="text-sm text-indigo-700 dark:text-indigo-300">Compartido por <strong>{{ task.shared_by_user_name }}</strong></span>
            </div>

            <!-- Shared with -->
            <div v-else-if="task.shared_with_users?.length" class="flex items-center justify-between px-4 py-3 rounded-xl bg-indigo-50 dark:bg-indigo-900/20 border border-indigo-200 dark:border-indigo-800">
                <div class="flex items-center gap-2">
                    <Users class="w-4 h-4 text-indigo-500 dark:text-indigo-400" />
                    <span class="text-sm font-medium text-indigo-700 dark:text-indigo-300">Compartido con</span>
                </div>
                <div class="flex flex-wrap gap-2">
                    <span v-for="u in task.shared_with_users" :key="u.id"
                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-medium"
                        :class="u.accepted
                            ? 'bg-green-100 dark:bg-green-900/30 text-green-700 dark:text-green-300'
                            : 'bg-yellow-100 dark:bg-yellow-900/30 text-yellow-700 dark:text-yellow-300'">
                        {{ u.name }}
                        <span class="text-[10px] opacity-70">({{ u.accepted ? (u.role === 'editor' ? 'editor' : 'lector') : 'pendiente' }})</span>
                    </span>
                </div>
            </div>

            <!-- Title card -->
            <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 p-5">
                <div class="flex items-center justify-between mb-2">
                    <div class="flex items-center gap-2">
                        <h2 class="text-xs font-semibold text-gray-400 dark:text-gray-500 uppercase tracking-wider">Título del video</h2>
                        <span v-if="task.locale" class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-teal-100 text-teal-700 dark:bg-teal-900/30 dark:text-teal-300">
                            {{ localeLabel(task.locale) }}
                        </span>
                    </div>
                    <button @click="copyText(task.title, 'title')"
                        class="p-1.5 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-400 hover:text-indigo-600 dark:hover:text-indigo-400 transition">
                        <Check v-if="copiedKey === 'title'" class="w-4 h-4 text-green-500" />
                        <Copy v-else class="w-4 h-4" />
                    </button>
                </div>
                <p class="text-gray-900 dark:text-white font-medium">{{ task.title }}</p>
            </div>

            <!-- Dependencies -->
            <div v-if="is_blocked" class="flex items-start gap-2 px-4 py-3 rounded-xl bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800">
                <Lock class="w-4 h-4 text-amber-500 dark:text-amber-400 mt-0.5 shrink-0" />
                <div class="text-sm text-amber-700 dark:text-amber-300">
                    <p class="font-medium">Tarea bloqueada</p>
                    <p class="text-xs">No se puede publicar hasta que sus dependencias estén publicadas o canceladas.</p>
                </div>
            </div>

            <div v-if="dependencies.length || dependents.length"
                class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 p-5">
                <div class="flex items-center gap-2 mb-3">
                    <Link2 class="w-4 h-4 text-gray-400" />
                    <h2 class="text-xs font-semibold text-gray-400 dark:text-gray-500 uppercase tracking-wider">Dependencias</h2>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <p class="text-xs font-medium text-gray-500 dark:text-gray-400 mb-2">Depende de</p>
                        <ul v-if="dependencies.length" class="space-y-1.5">
                            <li v-for="dep in dependencies" :key="dep.id" class="flex items-center gap-2">
                                <Link :href="`/tasks/${dep.id}`"
                                    class="text-sm text-indigo-600 dark:text-indigo-400 hover:underline truncate flex-1">
                                    {{ dep.title }}
                                </Link>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold shrink-0" :class="statusColor(dep.status)">
                                    {{ dep.status_label }}
                                </span>
                                <span class="text-[11px] text-gray-400 shrink-0">{{ dep.task_date || '—' }}</span>
                            </li>
                        </ul>
                        <p v-else class="text-xs text-gray-400 dark:text-gray-500">Sin dependencias</p>
                    </div>
                    <div>
                        <p class="text-xs font-medium text-gray-500 dark:text-gray-400 mb-2">Bloquea a</p>
                        <ul v-if="dependents.length" class="space-y-1.5">
                            <li v-for="dependent in dependents" :key="dependent.id" class="flex items-center gap-2">
                                <Link :href="`/tasks/${dependent.id}`"
                                    class="text-sm text-indigo-600 dark:text-indigo-400 hover:underline truncate flex-1">
                                    {{ dependent.title }}
                                </Link>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold shrink-0" :class="statusColor(dependent.status)">
                                    {{ dependent.status_label }}
                                </span>
                                <span class="text-[11px] text-gray-400 shrink-0">{{ dependent.task_date || '—' }}</span>
                            </li>
                        </ul>
                        <p v-else class="text-xs text-gray-400 dark:text-gray-500">Ninguna tarea depende de esta</p>
                    </div>
                </div>
            </div>

            <!-- Content grid -->
            <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
                <!-- Script -->
                <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 p-5">
                    <div class="flex items-center justify-between mb-2">
                        <h2 class="text-xs font-semibold text-gray-400 dark:text-gray-500 uppercase tracking-wider">Guion</h2>
                        <button v-if="task.script" @click="copyText(task.script, 'script')"
                            class="p-1.5 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-400 hover:text-indigo-600 dark:hover:text-indigo-400 transition">
                            <Check v-if="copiedKey === 'script'" class="w-4 h-4 text-green-500" />
                            <Copy v-else class="w-4 h-4" />
                        </button>
                    </div>
                    <p v-if="task.script" class="text-gray-900 dark:text-white whitespace-pre-wrap text-sm leading-relaxed">{{ task.script }}</p>
                    <p v-else class="text-gray-400 dark:text-gray-500 text-sm italic">Sin guion</p>
                </div>

                <!-- Copy -->
                <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 p-5">
                    <div class="flex items-center justify-between mb-2">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h2 class="text-xs font-semibold text-gray-400 dark:text-gray-500 uppercase tracking-wider">Copy / Descripción</h2>
                        </div>
                        <button v-if="task.copy" @click="copyText(task.copy, 'copy')"
                            class="p-1.5 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-400 hover:text-indigo-600 dark:hover:text-indigo-400 transition">
                            <Check v-if="copiedKey === 'copy'" class="w-4 h-4 text-green-500" />
                            <Copy v-else class="w-4 h-4" />
                        </button>
                    </div>
                    <p v-if="task.copy" class="text-gray-900 dark:text-white whitespace-pre-wrap text-sm leading-relaxed">{{ task.copy }}</p>
                    <p v-else class="text-gray-400 dark:text-gray-500 text-sm italic">Sin copy</p>
                </div>

                <!-- Video -->
                <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 p-5 flex flex-col">
                    <div class="flex items-center justify-between mb-3 gap-2">
                        <div class="flex items-center gap-2 min-w-0">
                            <h2 class="text-xs font-semibold text-gray-400 dark:text-gray-500 uppercase tracking-wider">Video</h2>
                            <span v-if="previewBadge"
                                class="inline-flex shrink-0 items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-semibold text-white whitespace-nowrap"
                                :class="previewBadge.color">
                                <component :is="previewBadge.icon" class="w-3 h-3" />
                                {{ previewBadge.label }}
                            </span>
                        </div>
                        <div class="flex items-center gap-1">
                            <button v-if="embedUrl" @click="refreshPreview"
                                class="p-1.5 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-400 hover:text-indigo-600 dark:hover:text-indigo-400 transition"
                                title="Actualizar vista previa">
                                <RefreshCw class="w-4 h-4" />
                            </button>
                            <button v-if="task.youtube_url" @click="copyText(task.youtube_url, 'url')"
                                class="p-1.5 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-400 hover:text-indigo-600 dark:hover:text-indigo-400 transition"
                                title="Copiar enlace">
                                <Check v-if="copiedKey === 'url'" class="w-4 h-4 text-green-500" />
                                <Copy v-else class="w-4 h-4" />
                            </button>
                        </div>
                    </div>

                    <!-- URL como enlace destacado (arriba del preview) -->
                    <a v-if="task.youtube_url" :href="task.youtube_url" target="_blank" rel="noopener noreferrer"
                        class="mb-3 flex items-center gap-2 px-3 py-2 rounded-xl bg-gray-50 dark:bg-gray-900 border border-gray-100 dark:border-gray-700 text-xs text-gray-600 dark:text-gray-400 hover:border-indigo-300 dark:hover:border-indigo-700 hover:text-indigo-600 dark:hover:text-indigo-400 transition group/link">
                        <ExternalLink class="w-3.5 h-3.5 shrink-0" />
                        <span class="truncate flex-1 min-w-0">{{ task.youtube_url }}</span>
                        <span
                            class="text-[10px] font-semibold uppercase tracking-wide text-indigo-500 dark:text-indigo-400 opacity-0 group-hover/link:opacity-100 transition shrink-0">
                            Abrir
                        </span>
                    </a>

                    <!-- Preview interactivo: a sangre (más ancho que el contenido) y sin recortes -->
                    <div v-if="embedUrl && previewFrame" :class="previewFrame.outer">
                        <div :class="previewFrame.inner">
                            <iframe :key="previewKey" :src="embedUrl.src"
                                class="w-full h-full border-0"
                                frameborder="0"
                                :allow="embedUrl.type === 'youtube'
                                    ? 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share'
                                    : 'autoplay; fullscreen; encrypted-media'"
                                referrerpolicy="strict-origin-when-cross-origin"
                                allowfullscreen>
                            </iframe>
                        </div>
                    </div>

                    <!-- Sin URL: CTA para añadir enlace -->
                    <div v-if="!task.youtube_url" class="flex flex-col items-center justify-center gap-3 py-10 mt-auto">
                        <div class="p-3 rounded-2xl bg-gray-100 dark:bg-gray-700/50">
                            <VideoIcon class="w-6 h-6 text-gray-400 dark:text-gray-500" />
                        </div>
                        <p class="text-sm text-gray-400 dark:text-gray-500 italic">Sin enlace de video</p>
                        <button v-if="can('edit planning')" type="button" @click="openPublishModal"
                            class="text-xs px-3 py-1.5 rounded-lg border border-green-200 dark:border-green-800 bg-green-50 dark:bg-green-900/20 text-green-700 dark:text-green-300 font-medium hover:bg-green-100 dark:hover:bg-green-900/40 transition">
                            Añadir enlace
                        </button>
                    </div>

                    <!-- URL sin embed soportado -->
                    <p v-else-if="task.youtube_url && !embedUrl"
                        class="text-xs text-gray-400 dark:text-gray-500 text-center py-4">
                        La vista previa no está disponible para este enlace. Ábrelo desde la URL superior.
                    </p>
                </div>
            </div>

            <!-- Notas -->
            <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 p-5">
                <div class="flex items-center justify-between mb-2">
                    <div class="flex items-center gap-2 flex-wrap">
                        <h2 class="text-xs font-semibold text-gray-400 dark:text-gray-500 uppercase tracking-wider">Notas</h2>
                    </div>
                    <button v-if="task.notes" @click="copyText(task.notes, 'notes')"
                        class="p-1.5 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-400 hover:text-indigo-600 dark:hover:text-indigo-400 transition">
                        <Check v-if="copiedKey === 'notes'" class="w-4 h-4 text-green-500" />
                        <Copy v-else class="w-4 h-4" />
                    </button>
                </div>
                <p v-if="task.notes" class="text-gray-900 dark:text-white whitespace-pre-wrap text-sm leading-relaxed">{{ task.notes }}</p>
                <p v-else class="text-gray-400 dark:text-gray-500 text-sm italic">Sin notas</p>
            </div>

            <!-- Sessions -->
            <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 p-5">
                <h3 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">Sesiones de trabajo</h3>
                <p class="text-xs text-gray-400 dark:text-gray-500 mb-4">
                    La sesión inicial se crea al generar la tarea en la fecha: <strong>{{ task.task_date }}</strong>.
                    Agrega sesiones adicionales si el trabajo continúa en otros días.
                </p>
                <div class="space-y-2 mb-4">
                    <div class="flex items-center gap-3 bg-gray-50 dark:bg-gray-900 rounded-xl px-4 py-3 text-sm">
                        <div class="flex-1 flex items-center gap-4">
                            <span class="text-gray-700 dark:text-gray-300 font-medium">{{ task.task_date }}</span>
                            <span class="text-gray-500 dark:text-gray-400">{{ task.time_range || '—' }}</span>
                            <span class="text-[10px] px-2 py-0.5 rounded-full bg-teal-100 text-teal-700 dark:bg-teal-900/30 dark:text-teal-300 font-medium">
                                {{ localeLabel(task.locale) }}
                            </span>
                            <span class="text-xs px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-300 font-medium">
                                Inicial
                            </span>
                        </div>
                    </div>
                    <div v-for="session in task.sessions" :key="session.id"
                        class="flex items-center gap-3 bg-gray-50 dark:bg-gray-900 rounded-xl px-4 py-3 text-sm">
                        <div class="flex-1 flex items-center gap-4">
                            <span class="text-gray-700 dark:text-gray-300 font-medium">{{ session.date }}</span>
                            <span class="text-gray-500 dark:text-gray-400">{{ session.time_range || '—' }}</span>
                            <span class="text-[10px] px-2 py-0.5 rounded-full bg-teal-100 text-teal-700 dark:bg-teal-900/30 dark:text-teal-300 font-medium">
                                {{ localeLabel(session.locale) }}
                            </span>
                            <span class="text-xs px-2 py-0.5 rounded-full font-medium"
                                :class="session.status === 'completed'
                                    ? 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-300'
                                    : 'bg-yellow-100 text-yellow-700 dark:bg-yellow-900/30 dark:text-yellow-300'">
                                {{ session.status === 'completed' ? 'Completado' : 'En progreso' }}
                            </span>
                        </div>
                        <button type="button" @click="openEditSession(session)"
                            class="p-1.5 rounded-lg hover:bg-indigo-100 dark:hover:bg-indigo-900/30 text-gray-400 hover:text-indigo-600 dark:hover:text-indigo-400 transition">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                        </button>
                        <button type="button" @click="deleteSession(session)"
                            class="p-1.5 rounded-lg hover:bg-red-100 dark:hover:bg-red-900/30 text-gray-400 hover:text-red-500 transition">
                            <X class="w-4 h-4" />
                        </button>
                    </div>
                </div>
                <button type="button" @click="openCreateSession"
                    class="px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-medium transition flex items-center gap-1.5">
                    <Plus class="w-3.5 h-3.5" /> Agregar sesión
                </button>
            </div>

            <!-- Translation history -->
            <div v-if="translation_history.length > 1" class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 p-5">
                <div class="flex items-center gap-2 mb-4">
                    <Languages class="w-4 h-4 text-teal-600 dark:text-teal-400" />
                    <h3 class="text-lg font-semibold text-gray-900 dark:text-white">Tareas vinculadas por traducción</h3>
                </div>
                <div class="space-y-2">
                    <div v-for="item in translation_history" :key="item.id"
                        class="flex items-center gap-3 px-4 py-3 rounded-xl text-sm border transition"
                        :class="item.is_self
                            ? 'border-teal-300 dark:border-teal-700 bg-teal-50 dark:bg-teal-900/20'
                            : 'border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 hover:border-indigo-300 dark:hover:border-indigo-700 cursor-pointer'"
                        @click="!item.is_self && router.visit(`/tasks/${item.id}`)">
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-teal-100 text-teal-700 dark:bg-teal-900/30 dark:text-teal-300">
                            {{ localeLabel(item.locale) }}
                        </span>
                        <span v-if="item.is_original"
                            class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-indigo-100 text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-300">
                            Original
                        </span>
                        <span v-if="item.is_self"
                            class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-gray-200 text-gray-600 dark:bg-gray-700 dark:text-gray-300">
                            Actual
                        </span>
                        <span class="w-2.5 h-2.5 rounded-full shrink-0" :style="{ backgroundColor: item.channel_color || '#94a3b8' }"></span>
                        <span class="flex-1 min-w-0 truncate text-gray-800 dark:text-gray-200 font-medium">{{ item.title }}</span>
                        <span class="text-xs text-gray-400 shrink-0">{{ item.channel_name || 'Sin canal' }}</span>
                        <span class="text-xs text-gray-400 shrink-0">{{ item.task_date }} · {{ item.time_range || '—' }}</span>
                        <span class="text-xs px-2 py-0.5 rounded-full font-medium shrink-0" :class="statusColor(item.status)">
                            {{ item.status_label }}
                        </span>
                        <a v-if="item.youtube_url" :href="item.youtube_url" target="_blank" @click.stop
                            class="text-gray-400 hover:text-red-600 dark:hover:text-red-400 shrink-0">
                            <ExternalLink class="w-4 h-4" />
                        </a>
                    </div>
                </div>
            </div>

            <!-- Activity log -->
            <div v-if="activities.length" class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 p-5">
                <h3 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">Historial de cambios</h3>
                <div class="relative">
                    <div class="absolute left-4 top-3 bottom-3 w-px bg-gray-200 dark:bg-gray-700"></div>
                    <div class="space-y-4">
                        <div v-for="activity in activities" :key="activity.id"
                            class="relative flex items-start gap-4 pl-1 cursor-pointer"
                            @click="toggleActivity(activity.id)">
                            <div class="w-7 h-7 rounded-full bg-gradient-to-br from-indigo-500 to-purple-500 flex items-center justify-center flex-shrink-0 z-10 ring-2 ring-white dark:ring-gray-800">
                                <span class="text-[10px] font-bold text-white">
                                    {{ activity.causer_name.charAt(0).toUpperCase() }}
                                </span>
                            </div>
                            <div class="flex-1 min-w-0 pb-1">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="text-sm font-semibold text-gray-900 dark:text-white">{{ activity.causer_name }}</span>
                                    <span class="text-sm text-gray-500 dark:text-gray-400">{{ activity.description }}</span>
                                    <svg v-if="activity.properties?.attributes" class="w-3.5 h-3.5 text-gray-400 transition-transform" :class="{ 'rotate-180': expandedActivity === activity.id }" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                                </div>
                                <div v-if="activity.properties?.attributes" class="mt-1.5">
                                    <div v-if="expandedActivity !== activity.id" class="flex flex-wrap gap-1.5">
                                        <span v-for="attr in sortedAttrs(activity.properties.attributes)" :key="attr.key"
                                            class="inline-flex items-center px-2 py-0.5 rounded-md bg-gray-100 dark:bg-gray-700 text-xs font-medium text-gray-600 dark:text-gray-400">
                                            {{ formatAttrLabel(attr.key) }}
                                        </span>
                                    </div>
                                    <div v-else class="bg-gray-50 dark:bg-gray-900 rounded-xl p-3 mt-1 space-y-1.5">
                                        <div v-for="attr in sortedAttrs(activity.properties.attributes)" :key="attr.key"
                                            class="flex items-start gap-2 text-xs">
                                            <span class="font-semibold text-gray-500 dark:text-gray-400 min-w-[120px] shrink-0">{{ formatAttrLabel(attr.key) }}</span>
                                            <span class="text-gray-700 dark:text-gray-300 break-all">{{ formatAttrValue(attr.key, attr.val) }}</span>
                                        </div>
                                    </div>
                                </div>
                                <p class="text-[11px] text-gray-400 dark:text-gray-500 mt-1.5 flex items-center gap-1">
                                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                    {{ activity.created_at }}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Modals -->
            <ConfirmDeleteModal
                :show="showDeleteModal"
                title="Eliminar tarea"
                message="¿Eliminar esta tarea de planificación?"
                @close="showDeleteModal = false"
                @confirm="confirmDelete"
            />

            <ConfirmDeleteModal
                :show="showDeleteSessionModal"
                title="Eliminar sesión"
                message="¿Eliminar esta sesión de trabajo?"
                @close="showDeleteSessionModal = false"
                @confirm="confirmDeleteSession"
            />

            <ShareModal
                :show="showShareModal"
                :shareable-type="'video_tasks'"
                :shareable-id="task.id"
                :current-shares="task.shared_with_users || []"
                @close="showShareModal = false"
                @saved="router.reload({ only: ['task'] })"
            />

            <CompleteVideoUrlModal
                :show="showVideoUrlModal"
                :task="task"
                :confirm-label="publishing ? 'Guardando...' : 'Publicar'"
                :server-error="publishError"
                @close="showVideoUrlModal = false"
                @confirm="confirmPublish"
            />

            <RestorePendingModal
                :show="showRestoreModal"
                :task="task"
                :work-blocks="restoreWorkBlocks"
                :working-days="workingDays"
                :server-error="restoreError"
                @close="closeRestoreModal"
                @restore="restoreFromPending"
            />

            <Teleport to="body">
                <div v-if="showEditSessionModal" class="fixed inset-0 z-[60] flex items-center justify-center bg-gray-950/60 backdrop-blur-sm p-4" @click.self="showEditSessionModal = false">
                    <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-xl w-full max-w-md p-6 max-h-[90vh] overflow-y-auto">
                        <h3 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">Editar sesión</h3>
                        <div class="space-y-4">
                            <div>
                                <label class="block mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">Fecha</label>
                                <input v-model="editSessionDate" type="date" :min="task.task_date"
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
                            <button type="button" @click="showEditSessionModal = false"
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
            </Teleport>

            <Teleport to="body">
                <div v-if="showCreateSessionModal" class="fixed inset-0 z-[60] flex items-center justify-center bg-black/40 p-4" @click.self="showCreateSessionModal = false">
                    <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-xl p-6 w-full max-w-md max-h-[90vh] overflow-y-auto">
                        <h3 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">Nueva sesión de trabajo</h3>
                        <div class="space-y-4">
                            <div>
                                <label class="block mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">Fecha</label>
                                <input v-model="newSessionDate" type="date" :min="task.task_date"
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
                            <button type="button" @click="showCreateSessionModal = false"
                                class="px-4 py-2 text-sm font-medium text-gray-700 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white transition">
                                Cancelar
                            </button>
                            <button type="button" @click="saveCreateSession"
                                class="px-4 py-2 text-sm font-medium bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl transition"
                                :disabled="savingSession">
                                {{ savingSession ? 'Guardando...' : 'Guardar sesión' }}
                            </button>
                        </div>
                    </div>
                </div>
            </Teleport>
            <AlertModal
                :show="showTranslateAllDoneModal"
                type="info"
                title="Tarea ya traducida"
                message="Esta tarea ya fue traducida a todos los idiomas disponibles actualmente."
                @close="showTranslateAllDoneModal = false" />
            <Teleport to="body">
                <div v-if="showTranslateModal" class="fixed inset-0 z-[60] flex items-center justify-center bg-gray-950/60 backdrop-blur-sm p-4" @click.self="showTranslateModal = false">
                    <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-xl w-full max-w-md p-6 max-h-[90vh] overflow-y-auto">
                        <div class="flex items-center gap-2 mb-4">
                            <Languages class="w-5 h-5 text-teal-600 dark:text-teal-400" />
                            <h3 class="text-lg font-semibold text-gray-900 dark:text-white">Traducir tarea</h3>
                        </div>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mb-4">
                            Se creará una nueva tarea en el idioma y canal elegidos, vinculada a esta. Título, guion y copy se traducirán con DeepL.
                        </p>
                        <div class="space-y-4">
                            <div>
                                <label class="block mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">Idioma destino</label>
                                <select v-model="translateLocale"
                                    class="w-full rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500">
                                    <option value="" disabled>Selecciona un idioma...</option>
                                    <option v-for="lang in translateLocales" :key="lang" :value="lang"
                                        :disabled="translateTakenLocales.has(lang)">
                                        {{ localeLabel(lang) }}{{ translateTakenLocales.has(lang) ? ' · ya traducido' : '' }}
                                    </option>
                                </select>
                            </div>
                            <div>
                                <label class="block mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">Canal destino</label>
                                <select v-model="translateChannelId"
                                    class="w-full rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500">
                                    <option v-for="ch in translateChannels" :key="ch.id" :value="ch.id">{{ ch.name }}</option>
                                </select>
                                <p v-if="!translateChannels.length" class="mt-1 text-xs text-amber-600 dark:text-amber-400">
                                    No hay canales con el idioma {{ localeLabel(translateLocale) }}.
                                </p>
                            </div>
                            <div>
                                <label class="block mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">Fecha</label>
                                <input v-model="translateDate" type="date"
                                    class="w-full rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500" />
                            </div>
                            <div v-if="useBlocks">
                                <label class="block mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">Bloque horario</label>
                                <select v-model="translateTimeRange"
                                    :disabled="translateLoadingBlocks || translateIsNonWorkingDay || !translateAvailableBlocks.length"
                                    class="w-full rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500 disabled:opacity-60 disabled:cursor-not-allowed">
                                    <option :value="''">
                                        <template v-if="translateLoadingBlocks">Cargando bloques...</template>
                                        <template v-else-if="!translateAvailableBlocks.length">Sin bloques libres</template>
                                        <template v-else>Seleccionar bloque...</template>
                                    </option>
                                    <option v-for="block in translateAvailableBlocks" :key="block" :value="block">{{ block }}</option>
                                </select>
                            </div>
                            <div v-else>
                                <label class="block mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">Horario (ej. 10:00-12:00)</label>
                                <input v-model="translateTimeRange" type="text" placeholder="10:00-12:00"
                                    class="w-full rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500" />
                            </div>
                            <p v-if="translateIsNonWorkingDay" class="text-xs text-amber-600 dark:text-amber-400">
                                Esa fecha no es un día laborable. Elige otra.
                            </p>
                            <p v-else-if="useBlocks && !translateLoadingBlocks && !translateAvailableBlocks.length" class="text-xs text-amber-600 dark:text-amber-400">
                                Todos los bloques de ese día están ocupados. Elige otra fecha.
                            </p>
                        </div>
                        <p v-if="translateError" class="mt-3 text-sm text-red-500">{{ translateError }}</p>
                        <div class="flex justify-end gap-3 mt-6">
                            <button type="button" @click="showTranslateModal = false"
                                class="px-4 py-2 text-sm font-medium text-gray-700 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white transition">
                                Cancelar
                            </button>
                            <button type="button" @click="submitTranslate"
                                :disabled="translating || !translateLocale || translateTakenLocales.has(translateLocale) || !translateChannelId || !translateTimeRange || translateLoadingBlocks || translateIsNonWorkingDay"
                                class="px-4 py-2 text-sm font-medium bg-teal-600 hover:bg-teal-700 text-white rounded-xl transition inline-flex items-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed">
                                <Loader2 v-if="translating" class="w-4 h-4 animate-spin" />
                                <Languages v-else class="w-4 h-4" />
                                {{ translating ? 'Traduciendo...' : 'Traducir' }}
                            </button>
                        </div>
                    </div>
                </div>
            </Teleport>
        </div>
    </AppLayout>
</template>
