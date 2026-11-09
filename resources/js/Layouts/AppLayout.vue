<script setup>
import { ref, computed, provide, onUnmounted } from 'vue'
import { usePage } from '@inertiajs/vue3'
import Sidebar from '@/Components/Navigation/Sidebar.vue'
import FlashMessage from '@/Components/UI/FlashMessage.vue'
import ErrorModal from '@/Components/UI/ErrorModal.vue'
import Topbar from '@/Components/Navigation/Topbar.vue'
import CommandPalette from '@/Components/Navigation/CommandPalette.vue'

const page = usePage()

const sidebarCollapsed = ref(localStorage.getItem('sidebar_collapsed') === 'true')
const mobileSidebarOpen = ref(false)

const user = computed(() => page.props.auth?.user)

function toggleSidebar() {
    sidebarCollapsed.value = !sidebarCollapsed.value
    localStorage.setItem('sidebar_collapsed', sidebarCollapsed.value)
}

function toggleMobileSidebar() {
    mobileSidebarOpen.value = !mobileSidebarOpen.value
    if (mobileSidebarOpen.value) {
        document.body.style.overflow = 'hidden'
    } else {
        document.body.style.overflow = ''
    }
}

function closeMobileSidebar() {
    mobileSidebarOpen.value = false
    document.body.style.overflow = ''
}

onUnmounted(() => {
    document.body.style.overflow = ''
})

provide('sidebarCollapsed', sidebarCollapsed)
provide('toggleSidebar', toggleSidebar)
provide('mobileSidebarOpen', mobileSidebarOpen)
provide('closeMobileSidebar', closeMobileSidebar)
</script>

<template>
    <div class="min-h-screen bg-gray-50 dark:bg-gray-950 overflow-x-hidden">
        <a href="#main-content"
            class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[100] focus:px-4 focus:py-2 focus:rounded-xl focus:bg-indigo-600 focus:text-white focus:text-sm focus:font-medium focus:shadow-lg">
            Saltar al contenido
        </a>

        <Sidebar />

        <div class="flex flex-col min-h-screen transition-all duration-300"
            :class="sidebarCollapsed ? 'lg:ml-16' : 'lg:ml-64'">
            <Topbar @toggle-mobile-sidebar="toggleMobileSidebar"
                :sidebar-collapsed="sidebarCollapsed" />

            <main id="main-content" tabindex="-1"
                class="p-4 sm:p-6 flex-1 flex flex-col min-h-0 pt-[88px] sm:pt-[112px] outline-none">
                <div class="mx-auto w-full max-w-[1600px] flex-1 flex flex-col min-h-0">
                    <FlashMessage />
                    <slot />
                </div>
            </main>
        </div>

        <Teleport to="body">
            <Transition name="fade">
                <div v-if="mobileSidebarOpen"
                    class="fixed inset-0 z-40 bg-gray-950/60 backdrop-blur-sm lg:hidden"
                    @click="closeMobileSidebar"></div>
            </Transition>
        </Teleport>

        <ErrorModal />

        <CommandPalette />
    </div>
</template>

<style scoped>
.fade-enter-active, .fade-leave-active {
    transition: opacity 0.25s ease;
}
.fade-enter-from, .fade-leave-to {
    opacity: 0;
}
</style>