<script setup>
import { ref, computed } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import axios from 'axios'
import { usePermissions } from '@/Composables/usePermissions'
import { useCopyFeedback } from '@/Composables/useCopyFeedback'
import { useDebounce } from '@/Composables/useDebounce'
import AppLayout from '@/Layouts/AppLayout.vue'
import PageHeader from '@/Components/UI/PageHeader.vue'
import ConfirmDeleteModal from '@/Components/Modals/ConfirmDelete.vue'
import Pagination from '@/Components/UI/Pagination.vue'
import SkeletonLoader from '@/Components/UI/SkeletonLoader.vue'

const { can } = usePermissions()
import { Lightbulb, Search, Upload, Download, Plus, X, CheckCircle2, Circle, FileText, Pencil, Trash2, Copy, ArrowUpZA, ArrowDownAZ, ArrowUp, ArrowDown, Check, Square, CheckSquare, Sparkles, Loader2 } from 'lucide-vue-next'

const props = defineProps({
    channels: Array,
    selected_channel_id: Number,
    ideas: {
        type: [Object, Array],
        default: () => ({ data: [], links: [] }),
    },
    query: String,
    sort: { type: String, default: 'date_desc' },
    status: { type: String, default: 'all' },
})

const activeTab = ref(props.selected_channel_id)
const searchQuery = ref(props.query || '')
const hasActiveFilters = computed(() => Boolean(searchQuery.value.trim()) || currentStatus.value !== 'all')
const clearIdeaFilters = () => { searchQuery.value = ''; setStatus('all') }
const currentSort = ref(props.sort || 'date_desc')
const currentStatus = ref(props.status || 'all')

const page = usePage()
const serverErrors = computed(() => {
    const errs = page.props.errors || {}
    return Object.keys(errs).length ? errs : null
})
const serverErrorList = computed(() => serverErrors.value ? Object.values(serverErrors.value).flat() : [])
const showModal = ref(false)
const newIdeasText = ref('')
const editingIdea = ref(null)
const deletingIdea = ref(null)
const { copiedKey: copiedId, copy } = useCopyFeedback()
const deleteMessage = computed(() => deletingIdea.value ? `¿Eliminar "${deletingIdea.value.content}"?` : '')

const selectedIds = ref(new Set())
const selectAll = ref(false)

const ideasList = computed(() => {
    return Array.isArray(props.ideas) ? props.ideas : (props.ideas?.data || [])
})

const paginationLinks = computed(() => {
    return Array.isArray(props.ideas) ? [] : (props.ideas?.links || [])
})

function nav(params) {
    router.get('/ideas', { channel_id: activeTab.value, q: searchQuery.value, sort: currentSort.value, status: currentStatus.value, ...params }, { preserveState: true, preserveScroll: true })
}

function switchChannel(channelId) {
    activeTab.value = channelId
    searchQuery.value = ''
    currentSort.value = 'date_desc'
    currentStatus.value = 'all'
    selectedIds.value = new Set()
    selectAll.value = false
    router.get('/ideas', { channel_id: channelId })
}

function setSort(sort) {
    currentSort.value = sort
    selectedIds.value = new Set()
    selectAll.value = false
    nav()
}

function setStatus(status) {
    currentStatus.value = status
    selectedIds.value = new Set()
    selectAll.value = false
    nav()
}

function toggleUsed(idea) {
    router.patch(`/ideas/${idea.id}/used`, { used: !idea.is_used }, {
        preserveState: true, preserveScroll: true,
        onSuccess: () => { idea.is_used = !idea.is_used },
    })
}

function submitIdeas() {
    router.post('/ideas', { channel_id: activeTab.value, content_lines: newIdeasText.value }, {
        preserveState: true, preserveScroll: true,
        onSuccess: () => { showModal.value = false; newIdeasText.value = '' },
    })
}

function startEdit(idea) { editingIdea.value = { ...idea } }

function saveEdit() {
    router.patch(`/ideas/${editingIdea.value.id}`, { content: editingIdea.value.content }, {
        preserveState: true, preserveScroll: true,
        onSuccess: () => { editingIdea.value = null },
    })
}

function confirmDelete(idea) { deletingIdea.value = idea }

function executeDelete() {
    router.delete(`/ideas/${deletingIdea.value.id}`, {
        preserveState: true, preserveScroll: true,
        onSuccess: () => { deletingIdea.value = null },
    })
}

function copyContent(idea) {
    copy(idea.content, idea.id)
}

function importTxt(e) {
    const file = e.target.files[0]
    if (!file) return
    const form = new FormData()
    form.append('channel_id', activeTab.value)
    form.append('txt_file', file)
    router.post('/ideas/import', form, {
        preserveState: true, preserveScroll: true,
        onSuccess: () => { e.target.value = '' },
    })
}

function exportTxt() {
    window.open(`/ideas/export?channel_id=${activeTab.value}`, '_blank')
}

const generatingIdeas = ref(false)
const generateError = ref('')

async function generateAiIdeas() {
    if (!activeTab.value || generatingIdeas.value) return

    generateError.value = ''
    generatingIdeas.value = true
    try {
        await axios.post('/ideas/generate', { channel_id: activeTab.value, count: 10 })
        nav()
    } catch (error) {
        generateError.value = error.response?.data?.error || 'No se pudieron generar ideas con IA. Inténtalo de nuevo.'
    } finally {
        generatingIdeas.value = false
    }
}

useDebounce(searchQuery, () => {
    selectedIds.value = new Set()
    selectAll.value = false
    nav()
})

function toggleSelect(ideaId) {
    const newSet = new Set(selectedIds.value)
    if (newSet.has(ideaId)) {
        newSet.delete(ideaId)
    } else {
        newSet.add(ideaId)
    }
    selectedIds.value = newSet
    selectAll.value = ideasList.value.length > 0 && newSet.size === ideasList.value.length
}

function toggleSelectAll() {
    if (selectAll.value) {
        selectedIds.value = new Set()
        selectAll.value = false
    } else {
        selectedIds.value = new Set(ideasList.value.map(i => i.id))
        selectAll.value = true
    }
}

const hasSelection = computed(() => selectedIds.value.size > 0)

function bulkAction(action, extraData = {}) {
    if (selectedIds.value.size === 0) return
    router.post('/ideas/bulk-update', { ids: Array.from(selectedIds.value), action, ...extraData }, {
        preserveState: true, preserveScroll: true,
        onSuccess: () => {
            selectedIds.value = new Set()
            selectAll.value = false
        },
    })
}

const confirmBulkDelete = ref(false)

function executeBulkDelete() {
    confirmBulkDelete.value = false
    bulkAction('delete')
}

const showBulkEdit = ref(false)
const bulkEditContents = ref({})

function openBulkEdit() {
    const contents = {}
    ideasList.value
        .filter(i => selectedIds.value.has(i.id))
        .forEach(i => { contents[i.id] = i.content })
    bulkEditContents.value = contents
    showBulkEdit.value = true
}

function submitBulkEdit() {
    bulkAction('edit', { contents: bulkEditContents.value })
    showBulkEdit.value = false
}

const sortOptions = [
    { value: 'date_desc', label: 'Nuevos', icon: ArrowDown },
    { value: 'date_asc', label: 'Antiguos', icon: ArrowUp },
    { value: 'alpha_asc', label: 'A-Z', icon: ArrowDownAZ },
    { value: 'alpha_desc', label: 'Z-A', icon: ArrowUpZA },
]

const statusOptions = [
    { value: 'all', label: 'Todas' },
    { value: 'pending', label: 'Pendientes' },
    { value: 'used', label: 'Usadas' },
]
</script>

<template>
    <AppLayout>
        <div class="ideas-scroll-wrapper flex flex-col min-h-0 overflow-hidden">
            <PageHeader title="Ideas" :icon="Lightbulb" class="mb-6 flex-shrink-0">
                <template #title>
                    <div class="flex items-center gap-3">
                        <div class="p-3 rounded-xl bg-amber-100 dark:bg-amber-900">
                            <Lightbulb class="w-5 h-5 text-amber-600 dark:text-amber-400" />
                        </div>
                        <div>
                            <h1 class="text-2xl font-bold text-gray-900 dark:text-white">Ideas</h1>
                            <p class="text-sm text-gray-500 dark:text-gray-400">Gestion masiva de ideas por canal</p>
                        </div>
                    </div>
                </template>
                <p v-if="generateError" class="text-sm text-red-500 max-w-xs text-right">{{ generateError }}</p>
                <button v-if="can('create ideas') && can('generate ai')" @click="generateAiIdeas"
                    :disabled="generatingIdeas || !activeTab"
                    class="px-4 py-2.5 rounded-xl bg-purple-600 hover:bg-purple-700 text-white font-medium transition flex items-center gap-2 text-sm disabled:opacity-50 disabled:cursor-not-allowed">
                    <Loader2 v-if="generatingIdeas" class="w-4 h-4 animate-spin" />
                    <Sparkles v-else class="w-4 h-4" />
                    {{ generatingIdeas ? 'Generando...' : 'Generar con IA' }}
                </button>
            </PageHeader>

            <div v-if="serverErrorList.length"
                class="mb-4 flex-shrink-0 rounded-xl border border-red-200 dark:border-red-800 bg-red-50 dark:bg-red-900/20 px-4 py-3">
                <p class="text-sm font-medium text-red-700 dark:text-red-300 mb-1">No se pudo guardar:</p>
                <ul class="list-disc list-inside text-sm text-red-600 dark:text-red-400 space-y-0.5">
                    <li v-for="(msg, i) in serverErrorList" :key="i">{{ msg }}</li>
                </ul>
            </div>

            <div v-if="channels.length === 0"
                class="text-center py-16 text-gray-400 dark:text-gray-500 bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-800">
                <Lightbulb class="w-16 h-16 mx-auto mb-4 opacity-40" />
                <p class="text-base font-medium">No hay canales configurados</p>
                <p class="text-sm mt-1">Agrega canales en Empresa &gt; Canales administrados</p>
            </div>

            <template v-else>
                <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-800 flex flex-col min-h-0 flex-1 overflow-hidden">
                    <div class="lg:hidden overflow-x-auto flex-shrink-0 border-b border-gray-200 dark:border-gray-700">
                        <div class="flex">
                            <button v-for="channel in channels" :key="channel.id"
                                @click="switchChannel(channel.id)"
                                class="flex items-center gap-2 px-5 py-4 text-sm font-medium whitespace-nowrap transition border-b-2 flex-shrink-0"
                                :class="activeTab === channel.id
                                    ? 'border-amber-500 text-amber-600 dark:text-amber-400 bg-amber-50 dark:bg-amber-900/10'
                                    : 'border-transparent text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-800'">
                                <span class="w-3 h-3 rounded-full flex-shrink-0" :style="{ backgroundColor: channel.color }"></span>
                                {{ channel.name }}
                            </button>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 lg:grid-cols-[220px_1fr_280px] gap-0 min-h-0 flex-1 overflow-hidden">
                        <div class="hidden lg:flex flex-col min-h-0 border-r border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800/30">
                            <div class="p-4 border-b border-gray-100 dark:border-gray-800 flex-shrink-0">
                                <h3 class="text-xs font-semibold text-gray-400 uppercase tracking-wider">Canales</h3>
                            </div>
                            <div class="p-2 space-y-0.5 overflow-y-auto min-h-0 hide-scrollbar">
                                <button v-for="channel in channels" :key="channel.id"
                                    @click="switchChannel(channel.id)"
                                    class="flex items-center gap-2.5 w-full px-3 py-2.5 text-sm font-medium rounded-lg transition text-left"
                                    :class="activeTab === channel.id
                                        ? 'bg-amber-100 dark:bg-amber-900/30 text-amber-700 dark:text-amber-300'
                                        : 'text-gray-600 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-700'">
                                    <span class="w-3 h-3 rounded-full flex-shrink-0" :style="{ backgroundColor: channel.color }"></span>
                                    <span class="truncate">{{ channel.name }}</span>
                                </button>
                            </div>
                        </div>

                        <div class="flex flex-col min-h-0 lg:h-full overflow-hidden">
                            <div class="p-4 sm:p-6 pb-3 sm:pb-4 border-b border-gray-100 dark:border-gray-800 flex-shrink-0 space-y-3">
                                <div class="flex gap-2 items-center flex-wrap">
                                    <div class="relative min-w-0 flex-[2_1_200px]">
                                        <Search class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" />
                                        <input v-model="searchQuery" type="text" placeholder="Buscar idea..."
                                            class="w-full pl-9 pr-4 py-2.5 rounded-xl border border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white text-sm focus:ring-amber-500 focus:border-amber-500" />
                                    </div>
                                    <div class="flex gap-1">
                                        <button v-for="opt in statusOptions" :key="opt.value"
                                            @click="setStatus(opt.value)"
                                            class="px-2.5 sm:px-3 py-1.5 text-xs font-medium rounded-lg transition whitespace-nowrap"
                                            :class="currentStatus === opt.value
                                                ? 'bg-amber-100 dark:bg-amber-900/30 text-amber-700 dark:text-amber-300'
                                                : 'text-gray-500 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-800'">
                                            {{ opt.label }}
                                        </button>
                                    </div>
                                    <div class="flex rounded-xl border border-gray-300 dark:border-gray-700 overflow-hidden flex-shrink-0">
                                        <button v-for="opt in sortOptions" :key="opt.value"
                                            @click="setSort(opt.value)"
                                            class="p-2.5 text-xs font-medium transition"
                                            :class="currentSort === opt.value
                                                ? 'bg-amber-600 text-white'
                                                : 'bg-white dark:bg-gray-900 text-gray-500 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-800'"
                                            :title="opt.label">
                                            <component :is="opt.icon" class="w-3.5 h-3.5" />
                                        </button>
                                    </div>
                                </div>

                                <div v-if="hasSelection" class="flex items-center justify-between px-2 sm:px-3 py-2 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800 rounded-lg">
                                    <div class="flex items-center gap-2">
                                        <button @click="toggleSelectAll"
                                            class="p-0.5 rounded hover:bg-amber-200/50 dark:hover:bg-amber-800/50 transition text-amber-500"
                                            :title="selectAll ? 'Deseleccionar todo' : 'Seleccionar todo'">
                                            <CheckSquare v-if="selectAll" class="w-4 h-4" />
                                            <Square v-else class="w-4 h-4" />
                                        </button>
                                        <span class="text-xs sm:text-sm font-medium text-amber-700 dark:text-amber-300">
                                            {{ selectedIds.size }} sel.
                                        </span>
                                    </div>
                                    <div class="flex items-center gap-1 sm:gap-2">
                                        <button v-if="can('edit ideas')" @click="openBulkEdit()"
                                            class="p-1.5 sm:px-3 sm:py-1.5 text-xs font-medium rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white transition flex items-center gap-1.5">
                                            <Pencil class="w-3.5 h-3.5" /> <span class="hidden sm:inline">Editar</span>
                                        </button>
                                        <button @click="bulkAction('mark_used')"
                                            class="p-1.5 sm:px-3 sm:py-1.5 text-xs font-medium rounded-lg bg-green-600 hover:bg-green-700 text-white transition flex items-center gap-1.5">
                                            <CheckCircle2 class="w-3.5 h-3.5" /> <span class="hidden sm:inline">Usadas</span>
                                        </button>
                                        <button @click="bulkAction('mark_pending')"
                                            class="p-1.5 sm:px-3 sm:py-1.5 text-xs font-medium rounded-lg bg-amber-600 hover:bg-amber-700 text-white transition flex items-center gap-1.5">
                                            <Circle class="w-3.5 h-3.5" /> <span class="hidden sm:inline">Pendientes</span>
                                        </button>
                                        <button @click="confirmBulkDelete = true"
                                            class="p-1.5 sm:px-3 sm:py-1.5 text-xs font-medium rounded-lg bg-red-600 hover:bg-red-700 text-white transition flex items-center gap-1.5">
                                            <Trash2 class="w-3.5 h-3.5" /> <span class="hidden sm:inline">Eliminar</span>
                                        </button>
                                        <button @click="selectedIds = new Set(); selectAll = false"
                                            class="p-1 rounded-lg hover:bg-amber-200/50 dark:hover:bg-amber-800/50 text-amber-500 transition">
                                            <X class="w-4 h-4" />
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <template v-if="ideasList.length === 0">
                                <div class="flex-1 flex items-center justify-center px-6 py-4">
                                    <div class="text-center py-12 text-gray-400 dark:text-gray-500 text-sm">
                                        <FileText class="w-10 h-10 mx-auto mb-2 opacity-40" />
                                        <p>{{ hasActiveFilters ? 'No hay ideas que coincidan con tu búsqueda' : 'No hay ideas en este canal' }}</p>
                                        <button v-if="hasActiveFilters" @click="clearIdeaFilters"
                                            class="mt-3 px-4 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-white text-sm font-medium transition">
                                            Limpiar filtros
                                        </button>
                                    </div>
                                </div>
                            </template>
                            <div v-else class="flex-1 overflow-y-auto px-4 sm:px-6 py-3 sm:py-4 space-y-1">
                                <div v-for="idea in ideasList" :key="idea.id"
                                    class="group flex items-start gap-2 p-3 rounded-xl transition relative"
                                    :class="[
                                        idea.is_used
                                            ? 'bg-gray-50 dark:bg-gray-800/50 opacity-60'
                                            : 'hover:bg-gray-50 dark:hover:bg-gray-800',
                                        selectedIds.has(idea.id) ? 'ring-2 ring-amber-400 dark:ring-amber-600 bg-amber-50/50 dark:bg-amber-900/10' : ''
                                    ]">
                                    <div class="cursor-pointer flex-shrink-0" @click="toggleUsed(idea)">
                                        <CheckCircle2 v-if="idea.is_used" class="w-5 h-5 text-green-500" />
                                        <Circle v-else class="w-5 h-5 text-gray-300 dark:text-gray-600" />
                                    </div>
                                    <div class="flex items-center gap-1 opacity-0 group-hover:opacity-100 transition flex-shrink-0">
                                        <button @click="copyContent(idea)"
                                            class="p-1.5 rounded-lg hover:bg-gray-200 dark:hover:bg-gray-700 transition relative"
                                            :class="copiedId === idea.id ? 'text-green-500' : 'text-gray-400 hover:text-indigo-600'"
                                            title="Copiar">
                                            <transition name="pop" mode="out-in">
                                                <Check v-if="copiedId === idea.id" key="check" class="w-3.5 h-3.5" />
                                                <Copy v-else key="copy" class="w-3.5 h-3.5" />
                                            </transition>
                                        </button>
                                        <button v-if="can('edit ideas')" @click="startEdit(idea)"
                                            class="p-1.5 rounded-lg hover:bg-gray-200 dark:hover:bg-gray-700 text-gray-400 hover:text-amber-600 transition"
                                            title="Editar">
                                            <Pencil class="w-3.5 h-3.5" />
                                        </button>
                                        <button v-if="can('delete ideas')" @click="confirmDelete(idea)"
                                            class="p-1.5 rounded-lg hover:bg-gray-200 dark:hover:bg-gray-700 text-gray-400 hover:text-red-600 transition"
                                            title="Eliminar">
                                            <Trash2 class="w-3.5 h-3.5" />
                                        </button>
                                    </div>
                                    <div class="flex-1 min-w-0">
                                        <p class="text-sm text-gray-900 dark:text-white" :class="{ 'line-through': idea.is_used }">{{ idea.content }}</p>
                                        <p class="text-xs text-gray-400 mt-0.5">
                                            {{ idea.created_at }}
                                            <span v-if="idea.tags" class="ml-2">· {{ idea.tags }}</span>
                                            <span class="ml-2" :class="idea.is_used ? 'text-green-500' : 'text-amber-500'">
                                                · {{ idea.is_used ? 'usada' : 'pendiente' }}
                                            </span>
                                        </p>
                                    </div>
                                    <button @click="toggleSelect(idea.id)"
                                        class="p-0.5 rounded hover:bg-amber-100 dark:hover:bg-amber-900/30 transition text-amber-400 hover:text-amber-600 flex-shrink-0"
                                        :class="{ 'text-amber-600 dark:text-amber-300': selectedIds.has(idea.id) }">
                                        <CheckSquare v-if="selectedIds.has(idea.id)" class="w-4 h-4" />
                                        <Square v-else class="w-4 h-4" />
                                    </button>
                                </div>
                                <div v-if="paginationLinks.length > 0" class="flex-shrink-0 px-6 py-4 pb-8 border-t border-gray-100 dark:border-gray-800">
                                    <Pagination :links="paginationLinks" />
                                </div>
                            </div>
                        </div>

                        <div class="p-4 lg:p-6 space-y-4 lg:space-y-4 lg:border-l border-t lg:border-t-0 border-gray-200 dark:border-gray-700">
                            <div class="flex lg:flex-col gap-3">
                                <button v-if="can('create ideas')" @click="showModal = true"
                                    class="flex-1 lg:w-full px-4 py-3 rounded-xl bg-amber-600 hover:bg-amber-700 text-white font-medium transition flex items-center justify-center gap-2">
                                    <Plus class="w-4 h-4" /> <span class="hidden sm:inline">Crear ideas</span><span class="sm:hidden">Crear</span>
                                </button>

                                <div v-if="can('import ideas')" class="flex-1 lg:w-full p-3 lg:p-4 rounded-xl bg-gray-50 dark:bg-gray-800 border border-dashed border-gray-200 dark:border-gray-700">
                                    <label class="flex items-center lg:flex-col lg:items-center gap-2 cursor-pointer">
                                        <Upload class="w-5 h-5 text-gray-400" />
                                        <span class="text-sm font-medium text-gray-600 dark:text-gray-400">Importar TXT</span>
                                        <input type="file" accept=".txt,text/plain" @change="importTxt" class="hidden" />
                                    </label>
                                </div>

                                <button v-if="can('export ideas')" @click="exportTxt"
                                    class="flex-1 lg:w-full px-4 py-3 rounded-xl border border-gray-300 dark:border-gray-700 text-gray-700 dark:text-gray-300 font-medium transition hover:bg-gray-50 dark:hover:bg-gray-800 flex items-center justify-center gap-2">
                                    <Download class="w-4 h-4" /> <span class="hidden sm:inline">Exportar TXT</span><span class="sm:hidden">Exportar</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </template>
        </div>

        <Teleport to="body">
        <transition name="fade">
            <div v-if="showModal" class="fixed inset-0 z-[60] flex items-center justify-center bg-gray-950/60 backdrop-blur-sm" @click.self="showModal = false">
                <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-xl w-full max-w-lg p-6 mx-4 max-h-[90vh] overflow-y-auto">
                    <div class="flex items-center justify-between mb-6">
                        <h3 class="text-lg font-bold text-gray-900 dark:text-white">Crear ideas</h3>
                        <button @click="showModal = false" class="text-gray-500 hover:text-gray-700 dark:hover:text-gray-300">
                            <X class="w-5 h-5" />
                        </button>
                    </div>
                    <form @submit.prevent="submitIdeas" class="space-y-4">
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Una idea por línea</label>
                        <textarea v-model="newIdeasText" rows="16" placeholder="Idea 1&#10;Idea 2&#10;Idea 3"
                            class="w-full rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-amber-500 focus:border-amber-500"
                            required></textarea>
                        <div v-if="serverErrorList.length"
                            class="rounded-xl bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 px-3 py-2 space-y-0.5">
                            <p v-for="(msg, i) in serverErrorList" :key="i" class="text-sm text-red-600 dark:text-red-400">{{ msg }}</p>
                        </div>
                        <button type="submit"
                            class="w-full px-4 py-3 rounded-xl bg-amber-600 hover:bg-amber-700 text-white font-medium transition flex items-center justify-center gap-2">
                            <Plus class="w-4 h-4" /> Guardar ideas
                        </button>
                    </form>
                </div>
            </div>
        </transition>

        <transition name="fade">
            <div v-if="editingIdea" class="fixed inset-0 z-[60] flex items-center justify-center bg-gray-950/60 backdrop-blur-sm" @click.self="editingIdea = null">
                <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-xl w-full max-w-lg p-6 mx-4">
                    <div class="flex items-center justify-between mb-4">
                        <h3 class="text-lg font-bold text-gray-900 dark:text-white">Editar idea</h3>
                        <button @click="editingIdea = null" class="text-gray-500 hover:text-gray-700 dark:hover:text-gray-300">
                            <X class="w-5 h-5" />
                        </button>
                    </div>
                    <form @submit.prevent="saveEdit" class="space-y-4">
                        <textarea v-model="editingIdea.content" rows="4"
                            class="w-full rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-amber-500 focus:border-amber-500"
                            required></textarea>
                        <div v-if="serverErrorList.length"
                            class="rounded-xl bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 px-3 py-2 space-y-0.5">
                            <p v-for="(msg, i) in serverErrorList" :key="i" class="text-sm text-red-600 dark:text-red-400">{{ msg }}</p>
                        </div>
                        <div class="flex justify-end gap-3">
                            <button type="button" @click="editingIdea = null"
                                class="px-4 py-2 rounded-xl border border-gray-300 dark:border-gray-700 text-gray-700 dark:text-gray-300">
                                Cancelar
                            </button>
                            <button type="submit"
                                class="px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white flex items-center gap-2">
                                <Pencil class="w-4 h-4" /> Guardar
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </transition>

        <ConfirmDeleteModal
            :show="deletingIdea !== null"
            title="Eliminar idea"
            :message="deleteMessage"
            @close="deletingIdea = null"
            @confirm="executeDelete"
        />

        <ConfirmDeleteModal
            :show="confirmBulkDelete"
            title="Eliminar ideas seleccionadas"
            :message="`Se eliminarán ${selectedIds.size} ideas. Esta acción no se puede deshacer.`"
            @close="confirmBulkDelete = false"
            @confirm="executeBulkDelete"
        />

        <transition name="fade">
            <div v-if="showBulkEdit" class="fixed inset-0 z-[60] flex items-center justify-center bg-gray-950/60 backdrop-blur-sm" @click.self="showBulkEdit = false">
                <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-xl w-full max-w-2xl p-6 mx-4 max-h-[90vh] overflow-y-auto">
                    <div class="flex items-center justify-between mb-6">
                        <h3 class="text-lg font-bold text-gray-900 dark:text-white">Editar ideas seleccionadas</h3>
                        <button @click="showBulkEdit = false" class="text-gray-500 hover:text-gray-700 dark:hover:text-gray-300">
                            <X class="w-5 h-5" />
                        </button>
                    </div>
                    <div class="space-y-4">
                        <div v-for="(content, id) in bulkEditContents" :key="id" class="space-y-1">
                            <label class="text-xs font-medium text-gray-500 dark:text-gray-400">Idea #{{ id }}</label>
                            <textarea v-model="bulkEditContents[id]" rows="2"
                                class="w-full rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-amber-500 focus:border-amber-500 text-sm resize-none"></textarea>
                        </div>
                    </div>
                    <div class="flex justify-end gap-3 mt-6 pt-4 border-t border-gray-200 dark:border-gray-700">
                        <button @click="showBulkEdit = false"
                            class="px-4 py-2 rounded-xl border border-gray-300 dark:border-gray-700 text-gray-700 dark:text-gray-300 text-sm font-medium hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                            Cancelar
                        </button>
                        <button @click="submitBulkEdit"
                            class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium flex items-center gap-2 transition">
                            <Pencil class="w-4 h-4" /> Guardar cambios
                        </button>
                    </div>
                </div>
            </div>
        </transition>
        </Teleport>
    </AppLayout>
</template>

<style scoped>
.fade-enter-active, .fade-leave-active { transition: opacity .2s; }
.fade-enter-from, .fade-leave-to { opacity: 0; }

.pop-enter-active { animation: pop-in .25s ease-out; }
.pop-leave-active { animation: pop-in .15s ease-in reverse; }
@keyframes pop-in {
    0% { transform: scale(0); opacity: 0; }
    70% { transform: scale(1.15); }
    100% { transform: scale(1); opacity: 1; }
}

.ideas-scroll-wrapper {
    overflow-y: auto;
}
@media (min-width: 1024px) {
    .ideas-scroll-wrapper {
        height: calc(100vh - 112px - 24px);
        overflow: hidden;
    }
}

.hide-scrollbar {
    -ms-overflow-style: none;
    scrollbar-width: none;
}
.hide-scrollbar::-webkit-scrollbar {
    display: none;
}
</style>
