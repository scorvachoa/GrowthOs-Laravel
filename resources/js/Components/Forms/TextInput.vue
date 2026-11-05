<script setup>
import { computed, ref, useAttrs } from 'vue'
import { Eye, EyeOff } from 'lucide-vue-next'

const props = defineProps({
    modelValue: { type: [String, Number], default: '' },
    label: { type: String, default: null },
    type: {
        type: String,
        default: 'text',
    },
    placeholder: { type: String, default: null },
    error: String,
    id: String,
})

defineEmits(['update:modelValue'])

// placeholder/required/min/@blur/@change... viajan al <input>, no al wrapper.
defineOptions({ inheritAttrs: false })

const attrs = useAttrs()

const inputId = computed(() => props.id || `input-${Math.random().toString(36).slice(2, 9)}`)

// Los campos de contraseña muestran el botón del ojo para revelar el valor.
const reveal = ref(false)
const isPassword = computed(() => props.type === 'password')
const inputType = computed(() => (isPassword.value && reveal.value ? 'text' : props.type))
</script>

<template>
    <div>
        <label
            v-if="label"
            :for="inputId"
            class="block mb-2 text-sm font-medium text-gray-700 dark:text-gray-300"
        >
            {{ label }}
        </label>

        <div class="relative">
            <input
                :id="inputId"
                :type="inputType"
                :value="modelValue"
                :placeholder="placeholder"
                v-bind="attrs"
                @input="$emit('update:modelValue', $event.target.value)"
                class="w-full rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500"
                :class="{ 'pr-11': isPassword }"
            >

            <button
                v-if="isPassword"
                type="button"
                class="absolute inset-y-0 right-0 flex items-center px-3 text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 transition"
                :aria-label="reveal ? 'Ocultar contraseña' : 'Mostrar contraseña'"
                :aria-pressed="reveal"
                :title="reveal ? 'Ocultar contraseña' : 'Mostrar contraseña'"
                @click="reveal = !reveal"
            >
                <component :is="reveal ? EyeOff : Eye" class="w-4 h-4" />
            </button>
        </div>

        <div
            v-if="error"
            class="mt-1 text-sm text-red-500"
        >
            {{ error }}
        </div>
    </div>
</template>
