<script setup>
import { ref, computed } from 'vue'
import { useModalA11y } from '@/Composables/useModalA11y'

const props = defineProps({
    show: Boolean,
    title: { type: String, default: null },
    /** Ancho máximo del panel; por defecto el tamaño estándar de los modales. */
    maxWidth: { type: String, default: 'max-w-md' },
})

const emit = defineEmits(['close'])

// Tolera tanto "max-w-lg" como "lg": sin esto, un valor suelto no es una
// clase Tailwind válida y el panel se quedaba con `w-full` (ancho completo).
// Se mantienen las clases literales para que Tailwind las incluya al compilar.
const MODAL_WIDTHS = {
    sm: 'max-w-sm',
    md: 'max-w-md',
    lg: 'max-w-lg',
    xl: 'max-w-xl',
    '2xl': 'max-w-2xl',
    '3xl': 'max-w-3xl',
    '4xl': 'max-w-4xl',
    '5xl': 'max-w-5xl',
    '6xl': 'max-w-6xl',
    '7xl': 'max-w-7xl',
}

const resolvedMaxWidth = computed(() => {
    const value = (props.maxWidth || '').trim()
    if (!value) return 'max-w-md'
    if (value.startsWith('max-w-')) return value
    return MODAL_WIDTHS[value] || 'max-w-md'
})

const dialogRef = ref(null)

useModalA11y(dialogRef, () => props.show, () => emit('close'))
</script>

<template>
    <Teleport to="body">
        <transition name="modal">
            <div
                v-if="show"
                class="fixed inset-0 z-[60] flex items-center justify-center bg-gray-950/60 backdrop-blur-sm p-4"
                @click.self="emit('close')"
            >
                <div
                    ref="dialogRef"
                    role="dialog"
                    aria-modal="true"
                    :aria-label="title"
                    tabindex="-1"
                    class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl ring-1 ring-black/5 dark:ring-white/10 w-full max-h-[90vh] overflow-y-auto p-6 outline-none"
                    :class="resolvedMaxWidth"
                >
                    <slot />
                </div>
            </div>
        </transition>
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
