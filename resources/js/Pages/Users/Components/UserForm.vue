<script setup>
import TextInput from '@/Components/Forms/TextInput.vue'
import PrimaryButton from '@/Components/UI/PrimaryButton.vue'
import { computed } from 'vue'
import { Link } from '@inertiajs/vue3'
import { Check, KeyRound, Loader2, Save, ShieldCheck, User } from 'lucide-vue-next'

const props = defineProps({
    form: { type: Object, required: true },
    roles: { type: Array, default: () => [] },
    workGroups: { type: Array, default: () => [] },
    // `user` = null en creación: derive el modo a partir de él.
    user: { type: Object, default: null },
    submitLabel: { type: String, default: 'Guardar' },
})

const emit = defineEmits(['submit'])

const isEdit = computed(() => Boolean(props.user))
const dirty = computed(() => Boolean(props.form.isDirty))

// En edición, vaciar el select no borra el rol (el backend lo conserva),
// así que la opción se etiqueta "Sin cambios" en vez de "Seleccionar rol".
const rolePlaceholder = computed(() =>
    (isEdit.value && props.user?.role ? 'Sin cambios' : 'Seleccionar rol')
)

const hasGroups = computed(() => props.workGroups.length > 0)
</script>

<template>
    <form class="space-y-6" @submit.prevent="emit('submit')">
        <!-- Datos del usuario -->
        <section
            class="bg-white dark:bg-gray-900 rounded-2xl border border-gray-100 dark:border-gray-800 shadow-sm overflow-hidden animate-rise"
            aria-labelledby="user-data-title"
        >
            <div class="flex items-start gap-3 px-5 sm:px-6 py-5 border-b border-gray-100 dark:border-gray-800">
                <div class="w-10 h-10 rounded-xl bg-indigo-50 dark:bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                    <User class="w-5 h-5" />
                </div>
                <div class="min-w-0">
                    <h2 id="user-data-title" class="text-base font-semibold text-gray-900 dark:text-white">
                        Datos del usuario
                    </h2>
                    <p class="mt-0.5 text-sm text-gray-500 dark:text-gray-400">
                        Nombre y correo con los que entrará a la plataforma.
                    </p>
                </div>
            </div>

            <div class="px-5 sm:px-6 py-6">
                <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                    <TextInput
                        id="user-name"
                        v-model="form.name"
                        label="Nombre"
                        placeholder="Nombre y apellido"
                        autocomplete="name"
                        required
                        :error="form.errors.name"
                        :aria-invalid="Boolean(form.errors.name)"
                    />

                    <TextInput
                        id="user-email"
                        v-model="form.email"
                        label="Correo electrónico"
                        type="email"
                        placeholder="nombre@empresa.com"
                        autocomplete="email"
                        required
                        :error="form.errors.email"
                        :aria-invalid="Boolean(form.errors.email)"
                    />
                </div>
            </div>
        </section>

        <!-- Acceso -->
        <section
            class="bg-white dark:bg-gray-900 rounded-2xl border border-gray-100 dark:border-gray-800 shadow-sm overflow-hidden animate-rise"
            aria-labelledby="user-access-title"
        >
            <div class="flex items-start gap-3 px-5 sm:px-6 py-5 border-b border-gray-100 dark:border-gray-800">
                <div class="w-10 h-10 rounded-xl bg-indigo-50 dark:bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                    <KeyRound class="w-5 h-5" />
                </div>
                <div class="min-w-0">
                    <h2 id="user-access-title" class="text-base font-semibold text-gray-900 dark:text-white">
                        Acceso
                    </h2>
                    <p class="mt-0.5 text-sm text-gray-500 dark:text-gray-400">
                        Credenciales para iniciar sesión.
                    </p>
                </div>
            </div>

            <div class="px-5 sm:px-6 py-6">
                <TextInput
                    id="user-password"
                    v-model="form.password"
                    :label="isEdit ? 'Nueva contraseña' : 'Contraseña'"
                    type="password"
                    placeholder="••••••••"
                    autocomplete="new-password"
                    minlength="8"
                    :required="!isEdit"
                    :error="form.errors.password"
                    :aria-invalid="Boolean(form.errors.password)"
                />
                <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                    {{ isEdit
                        ? 'Déjala en blanco para conservar la contraseña actual.'
                        : 'Mínimo 8 caracteres. La usará para su primer inicio de sesión.' }}
                </p>
            </div>
        </section>

        <!-- Rol y equipo -->
        <section
            class="bg-white dark:bg-gray-900 rounded-2xl border border-gray-100 dark:border-gray-800 shadow-sm overflow-hidden animate-rise"
            aria-labelledby="user-role-title"
        >
            <div class="flex items-start gap-3 px-5 sm:px-6 py-5 border-b border-gray-100 dark:border-gray-800">
                <div class="w-10 h-10 rounded-xl bg-indigo-50 dark:bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                    <ShieldCheck class="w-5 h-5" />
                </div>
                <div class="min-w-0">
                    <h2 id="user-role-title" class="text-base font-semibold text-gray-900 dark:text-white">
                        Rol y equipo
                    </h2>
                    <p class="mt-0.5 text-sm text-gray-500 dark:text-gray-400">
                        Permisos dentro de la empresa y grupo de trabajo.
                    </p>
                </div>
            </div>

            <div class="px-5 sm:px-6 py-6">
                <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                    <div>
                        <label for="user-role" class="block mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">
                            Rol
                        </label>
                        <select
                            id="user-role"
                            v-model="form.role"
                            class="w-full rounded-xl border border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white pl-3 pr-8 focus:ring-indigo-500 focus:border-indigo-500 cursor-pointer"
                            :aria-invalid="Boolean(form.errors.role)"
                        >
                            <option value="">{{ rolePlaceholder }}</option>
                            <option v-for="role in roles" :key="role" :value="role">{{ role }}</option>
                        </select>
                        <p v-if="form.errors.role" class="mt-1 text-sm text-red-500" role="alert">
                            {{ form.errors.role }}
                        </p>
                        <p v-else class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                            Define lo que puede ver y hacer en el panel.
                        </p>
                    </div>

                    <div>
                        <label for="user-work-group" class="block mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">
                            Grupo de trabajo
                        </label>
                        <select
                            id="user-work-group"
                            v-model="form.work_group_id"
                            class="w-full rounded-xl border border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white pl-3 pr-8 focus:ring-indigo-500 focus:border-indigo-500 cursor-pointer"
                            :aria-invalid="Boolean(form.errors.work_group_id)"
                        >
                            <option value="">{{ hasGroups ? 'Sin grupo' : 'Sin grupos disponibles' }}</option>
                            <option v-for="group in workGroups" :key="group.id" :value="group.id">
                                {{ group.name }}
                            </option>
                        </select>
                        <p v-if="form.errors.work_group_id" class="mt-1 text-sm text-red-500" role="alert">
                            {{ form.errors.work_group_id }}
                        </p>
                        <p v-else class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                            {{ hasGroups
                                ? 'Las tareas que cree heredarán este grupo por defecto.'
                                : 'Todavía no hay grupos en la empresa.' }}
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <!-- Pie: estado + acciones -->
        <div
            class="flex flex-wrap items-center justify-between gap-3 bg-white dark:bg-gray-900 rounded-2xl border border-gray-100 dark:border-gray-800 shadow-sm px-5 sm:px-6 py-4 animate-rise"
        >
            <p class="inline-flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400" role="status">
                <template v-if="dirty">
                    <span class="w-1.5 h-1.5 rounded-full bg-amber-400"></span>
                    {{ isEdit ? 'Cambios sin guardar' : 'Datos sin guardar' }}
                </template>
                <template v-else>
                    <Check class="w-3.5 h-3.5 text-emerald-500" />
                    {{ isEdit ? 'Sin cambios' : 'Completa los campos para continuar' }}
                </template>
            </p>

            <div class="flex items-center gap-2">
                <button
                    v-if="dirty"
                    type="button"
                    class="px-4 py-2.5 rounded-xl text-sm font-medium text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800 transition"
                    @click="form.reset(); form.clearErrors()"
                >
                    {{ isEdit ? 'Descartar' : 'Limpiar' }}
                </button>

                <Link
                    href="/users"
                    class="px-4 py-2.5 rounded-xl text-sm font-medium text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800 transition"
                >
                    Cancelar
                </Link>

                <PrimaryButton :disabled="form.processing || (isEdit && !dirty)">
                    <Loader2 v-if="form.processing" class="w-4 h-4 animate-spin" />
                    <Save v-else class="w-4 h-4" />
                    {{ form.processing ? 'Guardando…' : submitLabel }}
                </PrimaryButton>
            </div>
        </div>
    </form>
</template>
