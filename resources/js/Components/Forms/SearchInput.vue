<script setup>
import { useAttrs } from 'vue'
import { Search } from 'lucide-vue-next'

defineProps({
    modelValue: { type: String, default: '' },
    placeholder: { type: String, default: 'Buscar...' },
})

defineEmits(['update:modelValue'])

defineOptions({ inheritAttrs: false })
const attrs = useAttrs()
</script>

<template>
    <div class="relative w-full md:w-80">
        <Search class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400 pointer-events-none" />

        <input
            type="text"
            :value="modelValue"
            :placeholder="placeholder"
            v-bind="attrs"
            @input="$emit('update:modelValue', $event.target.value)"
            class="w-full pl-9 pr-3 py-2 text-sm rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition"
        >
    </div>
</template>
