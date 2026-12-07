<script setup>
import { ShieldAlert } from 'lucide-vue-next'
import { useErrorModal } from '@/Composables/useErrorModal'

const { state, close } = useErrorModal()
</script>

<template>
    <Teleport to="body">
        <Transition name="modal">
            <div v-if="state.show"
                class="fixed inset-0 z-[70] flex items-center justify-center bg-gray-950/60 backdrop-blur-sm p-4"
                @click.self="close">
                <div role="dialog" aria-modal="true" aria-labelledby="error-modal-title"
                    class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl ring-1 ring-black/5 dark:ring-white/10 w-full max-w-md max-h-[90vh] overflow-y-auto p-6">
                    <div class="flex items-center gap-3 mb-4">
                        <div class="p-3 rounded-xl bg-red-100 dark:bg-red-500/10">
                            <ShieldAlert class="w-5 h-5 text-red-600 dark:text-red-400" />
                        </div>
                        <h3 id="error-modal-title" class="text-lg font-bold text-gray-900 dark:text-white">
                            {{ state.title }}
                        </h3>
                    </div>
                    <p class="text-sm text-gray-700 dark:text-gray-300 mb-6 whitespace-pre-line">{{ state.message }}</p>
                    <div class="flex justify-end">
                        <button @click="close"
                            class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium transition shadow-sm shadow-indigo-600/25">
                            Entendido
                        </button>
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>

<style scoped>
.modal-enter-active,
.modal-leave-active {
    transition: opacity 0.2s ease;
}

.modal-enter-active > div,
.modal-leave-active > div {
    transition: transform 0.2s cubic-bezier(0.16, 1, 0.3, 1), opacity 0.2s ease;
}

.modal-enter-from,
.modal-leave-to {
    opacity: 0;
}

.modal-enter-from > div,
.modal-leave-to > div {
    opacity: 0;
    transform: scale(0.96) translateY(8px);
}
</style>
