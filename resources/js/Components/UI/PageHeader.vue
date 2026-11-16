<script setup>
defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: null },
    icon: { type: [Object, Function], default: null },
})
</script>

<template>
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3 min-w-0">
            <slot name="leading" />
            <div v-if="icon"
                class="w-11 h-11 rounded-xl bg-indigo-50 dark:bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                <component :is="icon" class="w-5 h-5" />
            </div>

            <div class="min-w-0">
                <h1 class="text-2xl sm:text-3xl font-bold text-gray-900 dark:text-white">
                    <slot name="title" :title="title">{{ title }}</slot>
                </h1>
                <p v-if="subtitle || $slots.subtitle" class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    <slot name="subtitle">{{ subtitle }}</slot>
                </p>
            </div>
        </div>

        <div v-if="$slots.default" class="flex w-full flex-wrap items-center gap-2 sm:w-auto sm:justify-end sm:gap-3">
            <slot />
        </div>
    </div>
</template>
