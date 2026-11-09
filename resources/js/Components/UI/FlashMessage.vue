<script setup>
import { ref, watch, onUnmounted } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { CheckCircle, ShieldAlert, Info, TriangleAlert, X } from 'lucide-vue-next'

const page = usePage()
const visible = ref(false)
const message = ref('')
const type = ref('success')
const toastKey = ref(0)
let timer = null

const DURATION = 4500

const config = {
    success: {
        icon: CheckCircle,
        accent: 'border-l-emerald-500',
        iconBg: 'bg-emerald-50 dark:bg-emerald-500/10',
        iconColor: 'text-emerald-600 dark:text-emerald-400',
        bar: 'bg-emerald-500',
    },
    error: {
        icon: ShieldAlert,
        accent: 'border-l-red-500',
        iconBg: 'bg-red-50 dark:bg-red-500/10',
        iconColor: 'text-red-600 dark:text-red-400',
        bar: 'bg-red-500',
    },
    warning: {
        icon: TriangleAlert,
        accent: 'border-l-amber-500',
        iconBg: 'bg-amber-50 dark:bg-amber-500/10',
        iconColor: 'text-amber-600 dark:text-amber-400',
        bar: 'bg-amber-500',
    },
    info: {
        icon: Info,
        accent: 'border-l-blue-500',
        iconBg: 'bg-blue-50 dark:bg-blue-500/10',
        iconColor: 'text-blue-600 dark:text-blue-400',
        bar: 'bg-blue-500',
    },
}

function open(msg, t) {
    clearTimeout(timer)
    message.value = msg
    type.value = t
    toastKey.value += 1
    visible.value = true
    timer = setTimeout(() => { visible.value = false }, DURATION)
}

function dismiss() {
    clearTimeout(timer)
    visible.value = false
}

watch(() => page.props.flash, (flash) => {
    if (flash?.success) open(flash.success, 'success')
    else if (flash?.warning) open(flash.warning, 'warning')
    else if (flash?.error) open(flash.error, 'error')
    else if (flash?.info) open(flash.info, 'info')
}, { immediate: true })

onUnmounted(() => clearTimeout(timer))
</script>

<template>
    <Teleport to="body">
        <Transition name="toast">
            <div v-if="visible"
                :key="toastKey"
                class="fixed top-4 right-4 left-4 sm:left-auto z-[9999] sm:max-w-sm overflow-hidden rounded-xl border border-gray-200 dark:border-gray-700 border-l-4 bg-white dark:bg-gray-800 shadow-xl shadow-black/10"
                :class="config[type].accent"
                :role="type === 'error' || type === 'warning' ? 'alert' : 'status'"
                aria-live="polite">
                <div class="flex items-start gap-3 px-4 py-3.5">
                    <div class="p-1.5 rounded-lg shrink-0" :class="config[type].iconBg">
                        <component :is="config[type].icon" class="w-4 h-4" :class="config[type].iconColor" />
                    </div>

                    <p class="text-sm text-gray-800 dark:text-gray-200 leading-relaxed flex-1">
                        {{ message }}
                    </p>

                    <button @click="dismiss"
                        class="p-1 -mr-1 -mt-1 rounded-lg text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700 transition shrink-0"
                        aria-label="Cerrar aviso">
                        <X class="w-4 h-4" />
                    </button>
                </div>

                <div class="h-0.5 w-full bg-gray-100 dark:bg-gray-700/60">
                    <div class="h-full toast-progress" :class="config[type].bar"></div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>

<style scoped>
.toast-progress {
    animation: toast-progress 4.5s linear forwards;
    transform-origin: left;
}

@keyframes toast-progress {
    from { transform: scaleX(1); }
    to { transform: scaleX(0); }
}

.toast-enter-active {
    transition: all 0.3s cubic-bezier(0.16, 1, 0.3, 1);
}
.toast-leave-active {
    transition: all 0.2s ease-in;
}
.toast-enter-from {
    opacity: 0;
    transform: translateX(40px) scale(0.95);
}
.toast-leave-to {
    opacity: 0;
    transform: translateX(40px) scale(0.95);
}
</style>
