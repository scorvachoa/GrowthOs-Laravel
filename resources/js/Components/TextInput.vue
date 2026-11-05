<script setup>
import { computed, onMounted, ref, useAttrs } from 'vue';
import { Eye, EyeOff } from 'lucide-vue-next';

const model = defineModel({
    type: String,
    required: true,
});

// El wrapper (para el botón del ojo) es el root: todo atributo del padre
// (id, class, autocomplete, required...) debe viajar al <input>.
defineOptions({ inheritAttrs: false });

const attrs = useAttrs();

const input = ref(null);
const reveal = ref(false);

const isPassword = computed(() => attrs.type === 'password');
const inputType = computed(() => (isPassword.value && reveal.value ? 'text' : (attrs.type || 'text')));

const inputAttrs = computed(() => {
    const { type, ...rest } = attrs;

    return rest;
});

onMounted(() => {
    if (input.value.hasAttribute('autofocus')) {
        input.value.focus();
    }
});

defineExpose({ focus: () => input.value.focus() });
</script>

<template>
    <div class="relative">
        <input
            class="rounded-xl border border-gray-300 dark:border-white/10 bg-white dark:bg-white/5 text-gray-900 dark:text-white placeholder-gray-400 dark:placeholder-gray-500 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 focus:bg-white dark:focus:bg-white/10 w-full px-4 py-2.5"
            :class="{ 'pr-11': isPassword }"
            :type="inputType"
            v-bind="inputAttrs"
            v-model="model"
            ref="input"
        />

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
</template>
