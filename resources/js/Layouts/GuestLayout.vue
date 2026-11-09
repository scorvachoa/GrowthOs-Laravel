<script setup>
import { computed } from 'vue'
import { Link, usePage } from '@inertiajs/vue3'
import ErrorModal from '@/Components/UI/ErrorModal.vue'

const page = usePage()

const platformName = computed(() =>
    page.props.platform?.name || import.meta.env.VITE_APP_NAME || 'GrowthOS'
)

const initial = computed(() => (platformName.value || 'G').charAt(0).toUpperCase())
</script>

<template>
    <div class="dark min-h-screen relative overflow-hidden bg-gray-950 flex flex-col items-center justify-center px-4 py-12">
        <div class="pointer-events-none absolute inset-0" aria-hidden="true">
            <div class="absolute -top-40 left-1/2 -translate-x-1/2 w-[600px] h-[600px] rounded-full bg-indigo-600/20 blur-3xl"></div>
            <div class="absolute -bottom-32 -right-20 w-[420px] h-[420px] rounded-full bg-purple-600/10 blur-3xl"></div>
        </div>

        <div class="relative w-full max-w-md">
            <div class="text-center mb-8">
                <Link href="/" class="inline-flex items-center gap-3 rounded-xl">
                    <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-indigo-500 to-purple-600 flex items-center justify-center text-white font-bold text-lg shadow-lg shadow-indigo-600/30">
                        {{ initial }}
                    </div>
                    <span class="text-white font-bold text-2xl tracking-tight">{{ platformName }}</span>
                </Link>
            </div>

            <div class="bg-white/[0.06] border border-white/10 rounded-2xl p-6 sm:p-8 backdrop-blur-xl shadow-2xl shadow-black/30">
                <slot />
            </div>

            <p class="text-center text-xs text-gray-500 mt-6">
                © {{ new Date().getFullYear() }} {{ platformName }}
            </p>
        </div>

        <ErrorModal />
    </div>
</template>
