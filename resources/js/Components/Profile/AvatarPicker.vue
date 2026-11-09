<script setup>
import Modal from '@/Components/Modals/Modal.vue'
import { avatarGroups } from '@/config/avatars'
import { Check, X } from 'lucide-vue-next'

defineProps({
    show: Boolean,
    name: { type: String, default: '' },
    current: { type: String, default: null },
    processing: Boolean,
})

const emit = defineEmits(['close', 'select'])

const initials = (name) => {
    const source = (name || '').trim()
    if (!source) return '?'
    return source.split(/\s+/).map((word) => word[0]).join('').toUpperCase().slice(0, 2)
}
</script>

<template>
    <Modal :show="show" title="Elige tu avatar" @close="emit('close')">
        <div class="space-y-5">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h3 class="text-base font-semibold text-gray-900 dark:text-white">
                        Elige tu avatar
                    </h3>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        Se guarda al instante y aparece también en tu menú de usuario.
                    </p>
                </div>

                <button
                    type="button"
                    class="-mr-1 -mt-1 p-1.5 rounded-lg text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-700 hover:text-gray-600 dark:hover:text-gray-200 transition"
                    aria-label="Cerrar"
                    @click="emit('close')"
                >
                    <X class="w-4 h-4" />
                </button>
            </div>

            <button
                type="button"
                class="w-full flex items-center gap-3 rounded-xl border p-2.5 text-left transition disabled:opacity-60"
                :class="!current
                    ? 'border-indigo-500 bg-indigo-50 dark:border-indigo-400 dark:bg-indigo-500/10'
                    : 'border-gray-200 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-700/40'"
                :disabled="processing"
                @click="emit('select', null)"
            >
                <span class="w-10 h-10 rounded-xl bg-gradient-to-br from-indigo-500 to-purple-600 text-white text-sm font-bold flex items-center justify-center shrink-0 select-none">
                    {{ initials(name) }}
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block text-sm font-medium text-gray-900 dark:text-white">Usar mis iniciales</span>
                    <span class="block text-xs text-gray-500 dark:text-gray-400">Sin avatar, sólo tu nombre.</span>
                </span>
                <Check v-if="!current" class="w-4 h-4 text-indigo-600 dark:text-indigo-400 shrink-0" />
            </button>

            <div v-for="group in avatarGroups" :key="group.id" class="space-y-2">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-400 dark:text-gray-500">
                    {{ group.label }}
                </p>

                <div class="grid grid-cols-5 gap-2">
                    <button
                        v-for="avatar in group.avatars"
                        :key="avatar.key"
                        type="button"
                        class="group flex flex-col items-center gap-1.5 rounded-xl p-1 transition disabled:opacity-60"
                        :disabled="processing"
                        :aria-label="`Elegir avatar ${avatar.label}`"
                        :aria-pressed="current === avatar.key"
                        @click="emit('select', avatar.key)"
                    >
                        <span
                            class="relative block p-1 rounded-2xl bg-gradient-to-br shadow-sm transition duration-150 group-hover:scale-105"
                            :class="[avatar.gradient, current === avatar.key ? 'ring-2 ring-indigo-500 ring-offset-2 ring-offset-white dark:ring-offset-gray-800' : '']"
                        >
                            <span class="w-11 h-11 rounded-xl bg-white dark:bg-gray-900 flex items-center justify-center text-2xl leading-none overflow-hidden select-none">
                                <img
                                    v-if="avatar.image"
                                    :src="avatar.image"
                                    alt=""
                                    class="w-full h-full object-cover"
                                />
                                <template v-else>{{ avatar.emoji }}</template>
                            </span>

                            <span
                                v-if="current === avatar.key"
                                class="absolute -top-1.5 -right-1.5 w-5 h-5 rounded-full bg-indigo-600 text-white flex items-center justify-center ring-2 ring-white dark:ring-gray-800"
                            >
                                <Check class="w-3 h-3" />
                            </span>
                        </span>

                        <span
                            class="w-full truncate text-center text-[11px] font-medium"
                            :class="current === avatar.key ? 'text-indigo-600 dark:text-indigo-400' : 'text-gray-500 dark:text-gray-400'"
                        >
                            {{ avatar.label }}
                        </span>
                    </button>
                </div>
            </div>

            <p class="text-center text-xs text-gray-400 dark:text-gray-500" aria-live="polite">
                {{ processing ? 'Guardando avatar...' : 'Puedes cambiarlo las veces que quieras.' }}
            </p>
        </div>
    </Modal>
</template>
