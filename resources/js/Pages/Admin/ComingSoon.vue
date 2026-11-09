<script setup>
import { Link } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import PageHeader from '@/Components/UI/PageHeader.vue'
import { ArrowLeft, Clock, Construction } from 'lucide-vue-next'

defineProps({
    section: { type: Object, required: true },
})
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <PageHeader :title="section.title" :subtitle="section.description" :icon="Construction" />

            <div class="bg-white dark:bg-gray-900 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-800 p-10 text-center">
                <div class="w-16 h-16 rounded-2xl bg-indigo-50 dark:bg-indigo-900/30 flex items-center justify-center mx-auto mb-4">
                    <Construction class="w-8 h-8 text-indigo-500" />
                </div>

                <h2 class="text-lg font-semibold text-gray-900 dark:text-white">
                    En construcción
                </h2>
                <p class="mt-2 text-sm text-gray-500 dark:text-gray-400 max-w-md mx-auto">
                    Esta sección de la plataforma todavía no está disponible. La verás aquí
                    en cuanto la terminemos.
                </p>

                <div class="mt-6 flex flex-wrap items-center justify-center gap-2 text-xs text-gray-400">
                    <Clock class="w-4 h-4" />
                    Próximamente
                </div>

                <Link href="/admin"
                    class="mt-6 inline-flex items-center gap-2 px-4 py-2 rounded-xl border border-gray-300 dark:border-gray-600 text-sm font-medium text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-800 transition">
                    <ArrowLeft class="w-4 h-4" /> Volver al dashboard
                </Link>
            </div>
        </div>
    </AppLayout>
</template>
