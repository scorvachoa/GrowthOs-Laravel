<script setup>
defineProps({
    title: String,
    value: [String, Number],
    color: { type: String, default: null },
    icon: { type: [Object, Function], default: null },
    hint: { type: String, default: null },
})
</script>

<template>
    <div class="group relative bg-white dark:bg-gray-900 rounded-2xl p-5 sm:p-6 shadow-sm border border-gray-100 dark:border-gray-800 transition duration-200 hover:shadow-md hover:-translate-y-0.5"
        :class="{ 'border-t-[3px]': color }"
        :style="color ? { borderTopColor: color } : {}">

        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <p class="text-sm text-gray-500 dark:text-gray-400 mb-2 truncate">
                    {{ title }}
                </p>

                <h2 class="text-2xl sm:text-3xl font-bold tabular-nums"
                    :class="color ? '' : 'text-gray-900 dark:text-white'"
                    :style="color ? { color } : {}">
                    {{ value }}
                </h2>

                <p v-if="hint" class="mt-1 text-xs text-gray-400 dark:text-gray-500 truncate">
                    {{ hint }}
                </p>
            </div>

            <div v-if="icon"
                class="shrink-0 w-10 h-10 rounded-xl flex items-center justify-center transition duration-200 group-hover:scale-105"
                :style="{
                    backgroundColor: (color || '#6366f1') + '1a',
                    color: color || '#6366f1',
                }">
                <component :is="icon" class="w-5 h-5" />
            </div>
        </div>
    </div>
</template>
