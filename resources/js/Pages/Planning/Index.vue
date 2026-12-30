<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import ExportPdfModal from '@/Components/ExportPdfModal.vue'
import ConfirmDeleteModal from '@/Components/Modals/ConfirmDelete.vue'
import AlertModal from '@/Components/Modals/AlertModal.vue'
import SkeletonLoader from '@/Components/UI/SkeletonLoader.vue'
import { ChevronLeft, ChevronRight, FileDown, Clock, Search, SearchX, Calendar, CalendarRange, Filter, X } from 'lucide-vue-next'

import CalendarMonth from './Components/CalendarMonth.vue'
import CalendarWeek from './Components/CalendarWeek.vue'
import DaySidebar from './Components/DaySidebar.vue'
import ExtraTaskModal from './Components/ExtraTaskModal.vue'
import RestorePendingModal from './Components/RestorePendingModal.vue'
import { usePlanning } from './composables/usePlanning.js'
import { computed, onMounted, onUnmounted, ref } from 'vue'

const props = defineProps({
    calendar: Object,
    initial_view: String,
    channels: { type: Array, default: () => [] },
    work_groups: { type: Array, default: () => [] },
    scope: { type: String, default: 'global' },
    my_group_id: { type: Number, default: null },
    can_view_all_calendars: { type: Boolean, default: false },
})

const {
    can, statusColors, statusLabels, workingDays,
    viewMode,
    snapshot, selectedDate, dayObservation,
    showSidebar, showDeleteModal, showExtraDeleteModal,
    deleteTarget, extraDeleteTarget, loading, showPdfModal,
    showExtraModal, editingExtra,
    showRestoreModal, restoringTask, errorMessage,
    monthName, calendarDays,
    weekDays, weekName, hours, weekTaskPlacements,
    fetchSnapshot, fetchPendingTasks, fetchDayTasks,
    goToday, prevMonth, nextMonth, prevWeek, nextWeek, setView,
    openDay, closeSidebar,
    createTask, viewTask, editTask,
    confirmDeleteTask, executeDelete,
    updateTaskStatus, updateExtraTaskStatus, saveObservation, moveTask,
    createSession, completeSession, editSession, deleteSession,
    showQuickSessionModal, quickSessionTask, quickSessionDate,
    quickSessionTimeRange, quickSessionOccupied,
    savingQuickSession,
    fetchQuickSessionBlocks, closeQuickSession, confirmQuickSession,
    openExtraModal, closeExtraModal, saveExtraTask,
    confirmDeleteExtra, executeExtraDelete,
    moveToPending, openRestoreModal, closeRestoreModal, restoreFromPending,
    searchQuery, searchResults, searchedDates, showSearchResults, highlightDate, searching,
    goToSearchResult, clearSearch, focusInitialDate,
    filters, hasActiveFilters, setFilter, clearFilters, setScope,
    canViewAllCalendars,
    filteredDayTasks, filteredExtraTasks, filteredPendingTasks,
} = usePlanning(props)

const searchContainer = ref(null)

const scopeKey = computed(() => filters.value.scope === 'group' ? `group:${filters.value.group_id}` : filters.value.scope)

async function refreshDayAfterShare() {
    if (selectedDate.value) await fetchDayTasks(selectedDate.value)
    await fetchSnapshot()
}

// Filtros que limpia el botón "Limpiar" (el alcance es un modo, no un filtro).
const activeFilterCount = computed(() =>
    [filters.value.channel_id, filters.value.status, filters.value.owner].filter(Boolean).length
)

function onScopeChange(event) {
    const value = event.target.value
    if (value.startsWith('group:')) {
        setScope('group', Number(value.split(':')[1]))
    } else {
        setScope(value)
    }
}

function handleClickOutside(e) {
    if (searchContainer.value && !searchContainer.value.contains(e.target)) {
        showSearchResults.value = false
        highlightDate.value = null
    }
}

onMounted(() => {
    if (viewMode.value === 'pending') fetchPendingTasks()
    focusInitialDate()
    window.addEventListener('share-accepted', fetchSnapshot)
    document.addEventListener('click', handleClickOutside)
})

onUnmounted(() => {
    window.removeEventListener('share-accepted', fetchSnapshot)
    document.removeEventListener('click', handleClickOutside)
})
</script>

<template>
    <AppLayout>
        <div class="space-y-4 sm:space-y-6">
            <!-- Skeleton loader while data loads -->
            <template v-if="loading && !snapshot.tasks_count">
                <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-4 sm:p-6">
                    <SkeletonLoader type="calendar" />
                </div>
            </template>

            <div v-else class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-4 sm:p-6">
                <!-- Barra superior: vistas · periodo · búsqueda/acción.
                     En pantallas grandes una rejilla de 3 columnas deja el
                     periodo exactamente al centro y la búsqueda a la derecha. -->
                <div class="flex flex-col gap-3 xl:grid xl:grid-cols-[1fr_auto_1fr] xl:items-center xl:gap-4 pb-4 border-b border-gray-100 dark:border-gray-700">
                    <div class="flex flex-wrap items-center gap-2 order-2 xl:order-none">
                        <div class="flex items-center gap-1 rounded-xl bg-gray-100 dark:bg-gray-900 p-1">
                            <button @click="setView('month')"
                                class="h-9 px-3 sm:px-3.5 rounded-lg text-xs sm:text-sm font-medium transition flex items-center gap-1.5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-1 dark:focus-visible:ring-offset-gray-900"
                                :aria-pressed="viewMode === 'month'"
                                :class="viewMode === 'month' ? 'bg-indigo-600 text-white shadow-sm' : 'text-gray-600 dark:text-gray-400 hover:bg-white dark:hover:bg-gray-800 hover:text-gray-900 dark:hover:text-gray-200'">
                                <Calendar class="w-4 h-4" />
                                Mes
                            </button>
                            <button @click="setView('week')"
                                class="h-9 px-3 sm:px-3.5 rounded-lg text-xs sm:text-sm font-medium transition flex items-center gap-1.5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-1 dark:focus-visible:ring-offset-gray-900"
                                :aria-pressed="viewMode === 'week'"
                                :class="viewMode === 'week' ? 'bg-indigo-600 text-white shadow-sm' : 'text-gray-600 dark:text-gray-400 hover:bg-white dark:hover:bg-gray-800 hover:text-gray-900 dark:hover:text-gray-200'">
                                <CalendarRange class="w-4 h-4" />
                                Semana
                            </button>
                            <button @click="setView('pending')"
                                class="h-9 px-3 sm:px-3.5 rounded-lg text-xs sm:text-sm font-medium transition flex items-center gap-1.5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-1 dark:focus-visible:ring-offset-gray-900"
                                :aria-pressed="viewMode === 'pending'"
                                :class="viewMode === 'pending' ? 'bg-indigo-600 text-white shadow-sm' : 'text-gray-600 dark:text-gray-400 hover:bg-white dark:hover:bg-gray-800 hover:text-gray-900 dark:hover:text-gray-200'">
                                <Clock class="w-4 h-4" />
                                Pendientes
                            </button>
                        </div>
                        <button @click="goToday"
                            class="h-9 px-3.5 rounded-xl border border-gray-200 dark:border-gray-700 text-xs sm:text-sm font-medium text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700/60 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-1 dark:focus-visible:ring-offset-gray-900">
                            Hoy
                        </button>
                    </div>

                    <div class="flex items-center justify-center gap-1 order-1 xl:order-none">
                        <button @click="viewMode === 'month' ? prevMonth() : prevWeek()"
                            class="h-9 w-9 grid place-items-center rounded-xl text-gray-500 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-700 hover:text-gray-900 dark:hover:text-gray-200 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                            aria-label="Periodo anterior">
                            <ChevronLeft class="w-5 h-5" />
                        </button>
                        <!-- Sólo la primera letra en mayúscula: "Diciembre de 2026"
                             (capitalize pondría "De" en medio de la frase) -->
                        <h2 class="text-base sm:text-lg font-semibold text-gray-900 dark:text-white first-letter:uppercase text-center px-1 min-w-[9rem] sm:min-w-[13rem] max-w-[70vw] truncate">
                            {{ viewMode === 'month' ? monthName : weekName }}
                        </h2>
                        <button @click="viewMode === 'month' ? nextMonth() : nextWeek()"
                            class="h-9 w-9 grid place-items-center rounded-xl text-gray-500 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-700 hover:text-gray-900 dark:hover:text-gray-200 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                            aria-label="Periodo siguiente">
                            <ChevronRight class="w-5 h-5" />
                        </button>
                    </div>

                    <!-- Búsqueda + exportación -->
                    <div class="flex items-center gap-2 order-3 xl:order-none xl:justify-self-end w-full xl:w-auto">
                        <div v-if="viewMode !== 'pending'" class="relative flex-1 xl:flex-none min-w-0" ref="searchContainer">
                            <div class="relative">
                                <Search class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" />
                                <input v-model="searchQuery" type="text" placeholder="Buscar tarea..."
                                    aria-label="Buscar tarea"
                                    @focus="showSearchResults = searchQuery.length > 0"
                                    @keydown.escape="clearSearch"
                                    class="w-full sm:w-56 lg:w-64 h-9 pl-9 pr-8 text-sm rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-white placeholder:text-gray-400 dark:placeholder:text-gray-500 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition" />
                                <button v-if="searchQuery" @click="clearSearch"
                                    class="absolute right-2.5 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600 dark:hover:text-gray-300"
                                    aria-label="Limpiar búsqueda">
                                    <SearchX class="w-4 h-4" />
                                </button>
                            </div>
                            <transition name="fade">
                                <div v-if="showSearchResults"
                                    class="absolute top-full left-0 right-0 mt-2 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl shadow-lg z-50 max-h-80 overflow-y-auto">
                                    <div v-if="searching" class="px-4 py-3 text-sm text-gray-500 dark:text-gray-400 text-center">
                                        Buscando...
                                    </div>
                                    <div v-else-if="searchQuery.trim().length < 2" class="px-4 py-3 text-sm text-gray-500 dark:text-gray-400 text-center">
                                        Escribe al menos 2 caracteres
                                    </div>
                                    <div v-else-if="searchResults.length === 0" class="px-4 py-3 text-sm text-gray-500 dark:text-gray-400 text-center">
                                        Sin resultados para "{{ searchQuery.trim() }}"
                                    </div>
                                    <template v-else>
                                        <div v-for="result in searchResults" :key="`${result.type}-${result.date}-${result.id}`"
                                            @click="goToSearchResult(result)"
                                            class="flex items-center gap-3 px-4 py-3 hover:bg-gray-50 dark:hover:bg-gray-700/50 cursor-pointer transition border-b border-gray-100 dark:border-gray-700 last:border-0">
                                            <div class="p-1.5 bg-indigo-100 dark:bg-indigo-900/50 rounded-lg shrink-0">
                                                <Calendar class="w-3.5 h-3.5 text-indigo-600 dark:text-indigo-400" />
                                            </div>
                                            <div class="flex-1 min-w-0">
                                                <p class="text-sm font-medium text-gray-900 dark:text-white truncate">{{ result.title }}</p>
                                                <p class="text-xs text-gray-500 dark:text-gray-400">{{ result.date }} · {{ result.time_range }}</p>
                                            </div>
                                            <span class="text-[10px] font-medium px-1.5 py-0.5 rounded-full shrink-0"
                                                :class="statusColors[result.status] || 'bg-gray-100 text-gray-600'">
                                                {{ statusLabels[result.status] || result.status }}
                                            </span>
                                        </div>
                                    </template>
                                </div>
                            </transition>
                        </div>

                        <button v-if="can('export planning')" @click="showPdfModal = true"
                            class="h-9 px-3.5 shrink-0 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium transition flex items-center gap-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-1 dark:focus-visible:ring-offset-gray-800">
                            <FileDown class="w-4 h-4" />
                            <span class="hidden sm:inline">Exportar PDF</span>
                        </button>
                    </div>
                </div>

                <!-- Filtros: barra agrupada, controles de la misma altura y
                     estado activo resaltado (borde + texto indigo) -->
                <div class="mt-4 mb-4 sm:mb-6 flex flex-wrap items-center gap-2">
                    <span class="hidden sm:flex items-center gap-1.5 mr-1 text-xs font-semibold uppercase tracking-wide text-gray-400 dark:text-gray-500">
                        <Filter class="w-3.5 h-3.5" />
                        Filtros
                        <span v-if="activeFilterCount"
                            class="inline-flex items-center justify-center h-[18px] min-w-[18px] px-1 rounded-full bg-indigo-600 text-white text-[10px] font-bold leading-none">
                            {{ activeFilterCount }}
                        </span>
                    </span>

                    <template v-if="props.can_view_all_calendars">
                        <div class="relative">
                            <Calendar class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400 dark:text-gray-500" />
                            <select :value="scopeKey" @change="onScopeChange" aria-label="Alcance del calendario"
                                class="h-9 pl-8 pr-8 text-sm rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-700 dark:text-gray-300 cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition">
                                <option value="mine">Mi calendario</option>
                                <option v-for="group in props.work_groups" :key="group.id" :value="`group:${group.id}`">
                                    Grupo: {{ group.name }}
                                </option>
                                <option value="global">Toda la empresa</option>
                            </select>
                        </div>
                    </template>
                    <span v-else class="inline-flex items-center gap-1.5 h-9 px-3 rounded-xl bg-indigo-50 dark:bg-indigo-900/40 text-xs font-medium text-indigo-700 dark:text-indigo-300">
                        <Calendar class="w-3.5 h-3.5" /> Mi calendario
                    </span>

                    <span class="w-px h-5 bg-gray-200 dark:bg-gray-700 mx-1"></span>

                    <select :value="filters.channel_id || ''"
                        @change="setFilter('channel_id', $event.target.value ? Number($event.target.value) : null)"
                        aria-label="Filtrar por canal"
                        class="h-9 pl-3 pr-8 text-sm rounded-xl border bg-white dark:bg-gray-900 cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition"
                        :class="filters.channel_id
                            ? 'border-indigo-300 dark:border-indigo-700 bg-indigo-50/70 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-300 font-medium'
                            : 'border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-300'">
                        <option value="">Todos los canales</option>
                        <option v-for="ch in props.channels" :key="ch.id" :value="ch.id">{{ ch.name }}</option>
                    </select>

                    <select :value="filters.status || ''" @change="setFilter('status', $event.target.value || null)"
                        aria-label="Filtrar por estado"
                        class="h-9 pl-3 pr-8 text-sm rounded-xl border bg-white dark:bg-gray-900 cursor-pointer focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition"
                        :class="filters.status
                            ? 'border-indigo-300 dark:border-indigo-700 bg-indigo-50/70 dark:bg-indigo-900/30 text-indigo-700 dark:text-indigo-300 font-medium'
                            : 'border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-300'">
                        <option value="">Todos los estados</option>
                        <option v-for="s in snapshot.statuses || []" :key="s.value" :value="s.value">{{ s.label }}</option>
                    </select>

                    <div class="flex items-center gap-1 rounded-xl bg-gray-100 dark:bg-gray-900 p-1" role="group" aria-label="Filtrar por propiedad">
                        <button @click="setFilter('owner', null)"
                            class="h-7 px-2.5 sm:px-3 rounded-lg text-xs font-medium transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-1 dark:focus-visible:ring-offset-gray-900"
                            :aria-pressed="!filters.owner"
                            :class="!filters.owner ? 'bg-indigo-600 text-white shadow-sm' : 'text-gray-600 dark:text-gray-400 hover:bg-white dark:hover:bg-gray-800 hover:text-gray-900 dark:hover:text-gray-200'">
                            Todas
                        </button>
                        <button @click="setFilter('owner', 'mine')"
                            class="h-7 px-2.5 sm:px-3 rounded-lg text-xs font-medium transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-1 dark:focus-visible:ring-offset-gray-900"
                            :aria-pressed="filters.owner === 'mine'"
                            :class="filters.owner === 'mine' ? 'bg-indigo-600 text-white shadow-sm' : 'text-gray-600 dark:text-gray-400 hover:bg-white dark:hover:bg-gray-800 hover:text-gray-900 dark:hover:text-gray-200'">
                            Mías
                        </button>
                        <button @click="setFilter('owner', 'shared')"
                            class="h-7 px-2.5 sm:px-3 rounded-lg text-xs font-medium transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-1 dark:focus-visible:ring-offset-gray-900"
                            :aria-pressed="filters.owner === 'shared'"
                            :class="filters.owner === 'shared' ? 'bg-indigo-600 text-white shadow-sm' : 'text-gray-600 dark:text-gray-400 hover:bg-white dark:hover:bg-gray-800 hover:text-gray-900 dark:hover:text-gray-200'">
                            Compartidas
                        </button>
                    </div>

                    <button v-if="hasActiveFilters" @click="clearFilters"
                        class="inline-flex items-center gap-1 h-9 px-3 text-xs font-medium text-red-600 hover:text-red-700 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-xl transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-500">
                        <X class="w-3.5 h-3.5" />
                        Limpiar
                    </button>
                </div>

                <div v-if="loading" class="text-center py-12 text-gray-500">Cargando...</div>

                <template v-if="!loading">
                    <CalendarMonth v-if="viewMode === 'month'"
                        :days="calendarDays"
                        :work-blocks="snapshot.work_blocks"
                        :can-create="can('create planning')"
                        :searched-dates="searchedDates"
                        :highlight-date="highlightDate"
                        @openDay="openDay"
                        @createTask="createTask" />

                    <CalendarWeek v-if="viewMode === 'week'"
                        :days="weekDays"
                        :hours="hours"
                        :work-blocks="snapshot.work_blocks"
                        :task-placements="weekTaskPlacements"
                        :status-colors="statusColors"
                        :status-labels="statusLabels"
                        :can-create="can('create planning')"
                        :can-edit="can('edit planning')"
                        :highlight-date="highlightDate"
                        @openDay="openDay"
                        @createTask="createTask"
                        @openExtraModal="openExtraModal"
                        @viewTask="viewTask"
                        @moveTask="moveTask" />

                    <div v-if="viewMode === 'pending'" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
                        <div v-if="filteredPendingTasks.length === 0" class="col-span-full text-center py-12 text-gray-500 dark:text-gray-400">
                            No hay tareas pendientes
                        </div>
                        <div v-for="task in filteredPendingTasks" :key="task.id"
                            class="bg-gray-50 dark:bg-gray-700/50 rounded-xl p-4 border border-gray-200 dark:border-gray-600 hover:shadow-md transition">
                            <div class="flex items-start justify-between mb-2">
                                <h4 class="font-medium text-gray-900 dark:text-white text-sm line-clamp-2">{{ task.title }}</h4>
                                <span class="w-3 h-3 rounded-full shrink-0 ml-2" :class="statusColors[task.status]"></span>
                            </div>
                            <div class="space-y-1 text-xs text-gray-500 dark:text-gray-400 mb-3">
                                <p v-if="task.channel">
                                    <span class="inline-block w-2 h-2 rounded-full mr-1" :style="{ backgroundColor: task.channel.color }"></span>
                                    {{ task.channel.name }}
                                </p>
                                <p>Original: {{ task.original_date }}</p>
                                <p>Bloque: {{ task.time_range }}</p>
                                <p>Creado: {{ task.created_at }}</p>
                            </div>
                            <div class="flex items-center gap-2">
                                <button @click="openRestoreModal(task)"
                                    class="flex-1 px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-medium rounded-lg transition">
                                    Restaurar
                                </button>
                                <button @click="viewTask(task.id)"
                                    class="px-3 py-1.5 border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-300 text-xs font-medium rounded-lg hover:bg-gray-100 dark:hover:bg-gray-600 transition">
                                    Ver
                                </button>
                            </div>
                        </div>
                    </div>
                </template>

                <div class="mt-4 pt-3 border-t border-gray-200 dark:border-gray-700">
                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1.5 text-xs text-gray-500 dark:text-gray-400">
                        <span class="font-medium text-gray-600 dark:text-gray-300 mr-1">Tareas:</span>
                        <span class="flex items-center gap-1"><span class="w-2 h-2 rounded-sm bg-yellow-500"></span> Pendiente</span>
                        <span class="flex items-center gap-1"><span class="w-2 h-2 rounded-sm bg-blue-500"></span> Guion</span>
                        <span class="flex items-center gap-1"><span class="w-2 h-2 rounded-sm bg-purple-500"></span> Edición</span>
                        <span class="flex items-center gap-1"><span class="w-2 h-2 rounded-sm bg-orange-500"></span> Revision</span>
                        <span class="flex items-center gap-1"><span class="w-2 h-2 rounded-sm bg-indigo-500"></span> Programado</span>
                        <span class="flex items-center gap-1"><span class="w-2 h-2 rounded-sm bg-green-500"></span> Publicado</span>
                        <span class="flex items-center gap-1"><span class="w-2 h-2 rounded-sm bg-red-500"></span> Cancelado</span>
                    </div>
                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1.5 mt-1.5 text-xs text-gray-500 dark:text-gray-400">
                        <span class="font-medium text-gray-600 dark:text-gray-300 mr-1">Sesiones:</span>
                        <span class="flex items-center gap-1"><span class="w-2 h-2 rounded-sm bg-amber-500"></span> En progreso</span>
                        <span class="flex items-center gap-1"><span class="w-2 h-2 rounded-sm bg-teal-500"></span> Completado</span>
                        <span class="flex items-center gap-2 ml-2"><span class="w-2 h-2 rounded-sm bg-amber-400"></span> Extra</span>
                    </div>
                </div>
            </div>
        </div>

        <Teleport to="body">
            <transition name="fade">
                <div v-if="showSidebar" class="fixed inset-0 z-40 bg-black/30" @click="closeSidebar"></div>
            </transition>

            <transition name="slide">
                <DaySidebar v-if="showSidebar && selectedDate"
                    :selected-date="selectedDate"
                    :day-tasks="filteredDayTasks"
                    :extra-tasks="filteredExtraTasks"
                    :statuses="snapshot.statuses"
                    :status-labels="statusLabels"
                    :holiday="snapshot.holidays_map?.[selectedDate]"
                    :observation="dayObservation"
                    :work-blocks="snapshot.work_blocks || []"
                    :can-create="can('create planning')"
                    :can-edit="can('edit planning')"
                    :can-delete="can('delete planning')"
                    @close="closeSidebar"
                    @createTask="createTask"
                    @viewTask="viewTask"
                    @editTask="editTask"
                    @deleteTask="confirmDeleteTask"
                    @updateStatus="updateTaskStatus"
                    @createSession="createSession"
                    @completeSession="completeSession"
                    @editSession="editSession"
                    @deleteSession="deleteSession"
                    @openExtraModal="openExtraModal"
                    @deleteExtra="confirmDeleteExtra"
                    @updateExtraStatus="updateExtraTaskStatus"
                    @saveObservation="saveObservation"
                    @moveToPending="moveToPending"
                    @shareSaved="refreshDayAfterShare" />
            </transition>
        </Teleport>

        <ExtraTaskModal
            :show="showExtraModal"
            :editing-extra="editingExtra"
            :selected-date="selectedDate"
            :can-delete="can('delete planning')"
            :work-groups="props.work_groups"
            @close="closeExtraModal"
            @save="saveExtraTask"
            @delete="confirmDeleteExtra" />

        <ConfirmDeleteModal
            :show="showDeleteModal" title="Eliminar tarea"
            :message="'Se eliminará la tarea: ' + (deleteTarget?.title || '')"
            @close="showDeleteModal = false"
            @confirm="executeDelete" />

        <ConfirmDeleteModal
            :show="showExtraDeleteModal" title="Eliminar tarea extra"
            :message="'Se eliminará la tarea extra: ' + (extraDeleteTarget?.title || '')"
            @close="showExtraDeleteModal = false"
            @confirm="executeExtraDelete" />

        <ExportPdfModal :show="showPdfModal" @close="showPdfModal = false" />

        <AlertModal
            :show="errorMessage !== null"
            title="Error"
            :message="errorMessage || ''"
            @close="errorMessage = null"
        />

        <Teleport to="body">
            <div v-if="showQuickSessionModal" class="fixed inset-0 z-[70] flex items-center justify-center bg-gray-950/60 backdrop-blur-sm p-4" @click.self="closeQuickSession">
                <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-xl p-6 w-full max-w-md max-h-[90vh] overflow-y-auto">
                    <h3 class="text-lg font-semibold text-gray-900 dark:text-white mb-1">Nueva sesión de trabajo</h3>
                    <p v-if="quickSessionTask" class="text-xs text-gray-500 dark:text-gray-400 mb-4 truncate">
                        {{ quickSessionTask.title }}
                    </p>
                    <div class="space-y-4">
                        <div>
                            <label class="block mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">Fecha</label>
                            <input v-model="quickSessionDate" type="date" @change="fetchQuickSessionBlocks"
                                class="w-full rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500" />
                        </div>
                        <div v-if="snapshot.work_blocks?.length">
                            <label class="block mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">Bloque horario</label>
                            <select v-model="quickSessionTimeRange"
                                class="w-full rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500">
                                <option :value="null">Sin bloque</option>
                                <option v-for="block in snapshot.work_blocks" :key="block" :value="block"
                                    :disabled="quickSessionOccupied.includes(block)">
                                    {{ block }}<template v-if="quickSessionOccupied.includes(block)"> (ocupado)</template>
                                </option>
                            </select>
                        </div>
                    </div>
                    <div class="flex justify-end gap-3 mt-6">
                        <button type="button" @click="closeQuickSession"
                            class="px-4 py-2 text-sm font-medium text-gray-700 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white transition">
                            Cancelar
                        </button>
                        <button type="button" @click="confirmQuickSession"
                            class="px-4 py-2 text-sm font-medium bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl transition"
                            :disabled="savingQuickSession">
                            {{ savingQuickSession ? 'Creando...' : 'Crear sesión' }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <RestorePendingModal
            :show="showRestoreModal"
            :task="restoringTask"
            :work-blocks="snapshot.work_blocks"
            :working-days="workingDays"
            @close="closeRestoreModal"
            @restore="restoreFromPending" />
    </AppLayout>
</template>

<style scoped>
.slide-enter-active, .slide-leave-active {
    transition: transform 0.25s ease;
}
.slide-enter-from, .slide-leave-to {
    transform: translateX(100%);
}
.fade-enter-active, .fade-leave-active {
    transition: opacity 0.2s;
}
.fade-enter-from, .fade-leave-to {
    opacity: 0;
}
</style>
