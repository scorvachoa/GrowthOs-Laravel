<script setup>
import { computed } from 'vue'
import { Link } from '@inertiajs/vue3'
import { useFormat } from '@/Composables/useFormat'
import { findAvatar } from '@/config/avatars'
import { CalendarDays, Info, Pencil, ShieldCheck, Sparkles, UserPlus, Users } from 'lucide-vue-next'

const props = defineProps({
    form: { type: Object, required: true },
    workGroups: { type: Array, default: () => [] },
    // `user` = null en creación: derive el modo a partir de él.
    user: { type: Object, default: null },
})

const { formatShortDate } = useFormat()

const isEdit = computed(() => Boolean(props.user))

const initials = computed(() => {
    const name = (props.form.name || '').trim()
    if (!name) return '?'
    return name
        .split(/\s+/)
        .map((word) => word[0])
        .join('')
        .toUpperCase()
        .slice(0, 2)
})

// En edición, un rol vacío significa "se conserva el actual" (así lo hace
// el backend), así que la vista previa muestra el rol efectivo.
const effectiveRole = computed(() => props.form.role || props.user?.role || '')

// Avatar elegido en el perfil del usuario (misma clave que usan el Topbar y
// /profile/edit). Sin clave → respaldo con las iniciales del nombre.
const avatar = computed(() => findAvatar(props.user?.avatar))
const avatarGradient = computed(() => avatar.value?.gradient || 'from-indigo-500 to-purple-600')

const selectedGroup = computed(() => {
    const id = String(props.form.work_group_id ?? '')
    return props.workGroups.find((group) => String(group.id) === id) || null
})

// Mismo mapa que Users/Index.vue, para que el chip coincida con el listado.
const roleColor = (role) => {
    const colors = {
        'Super Admin': 'bg-purple-100 text-purple-700 dark:bg-purple-900 dark:text-purple-300',
        Employee: 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300',
    }
    return colors[role] || 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900 dark:text-indigo-300'
}
</script>

<template>
    <aside class="space-y-4 lg:sticky lg:top-32">
        <!-- Vista previa de la ficha -->
        <div class="overflow-hidden bg-white dark:bg-gray-900 rounded-2xl border border-gray-100 dark:border-gray-800 shadow-sm animate-rise">
            <div class="relative h-20 bg-gradient-to-br" :class="avatarGradient">
                <div class="absolute inset-0 bg-[radial-gradient(circle_at_20%_20%,rgba(255,255,255,0.35),transparent_55%)]"></div>
                <div class="absolute inset-0 bg-[radial-gradient(circle_at_85%_75%,rgba(255,255,255,0.18),transparent_45%)]"></div>

                <span
                    class="absolute top-3 right-3 inline-flex items-center gap-1.5 rounded-full bg-white/15 px-2.5 py-1 text-[11px] font-semibold text-white backdrop-blur-sm ring-1 ring-white/25"
                >
                    <component :is="isEdit ? Pencil : UserPlus" class="w-3.5 h-3.5" />
                    {{ isEdit ? 'Editando' : 'Nuevo' }}
                </span>
            </div>

            <div class="px-5 pb-5">
                <!-- Z-10 + solape mayor: la foto pinta por encima del
                     rectángulo de la cabecera (no por debajo de "Editando"). -->
                <div class="relative z-10 -mt-14">
                    <span
                        class="flex w-[72px] h-[72px] items-center justify-center overflow-hidden rounded-full bg-gradient-to-br ring-4 ring-white dark:ring-gray-900 shadow-lg shadow-indigo-600/20 select-none"
                        :class="avatarGradient"
                        aria-hidden="true"
                    >
                        <img
                            v-if="avatar?.image"
                            :src="avatar.image"
                            alt=""
                            class="w-full h-full object-cover"
                        />
                        <span v-else-if="avatar" class="text-3xl leading-none">{{ avatar.emoji }}</span>
                        <span v-else class="text-2xl font-bold text-white">{{ initials }}</span>
                    </span>
                </div>

                <div class="mt-3 min-w-0">
                    <h2 class="text-base font-semibold text-gray-900 dark:text-white truncate">
                        {{ form.name || 'Sin nombre' }}
                    </h2>
                    <p class="text-sm text-gray-500 dark:text-gray-400 break-all">
                        {{ form.email || 'Sin correo' }}
                    </p>
                    <p v-if="avatar" class="mt-1 text-xs text-gray-400 dark:text-gray-500">
                        Foto de perfil de la cuenta
                    </p>
                </div>

                <div class="mt-3 flex flex-wrap gap-2">
                    <span
                        class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium"
                        :class="roleColor(effectiveRole)"
                    >
                        <ShieldCheck class="w-3.5 h-3.5" />
                        {{ effectiveRole || 'Sin rol' }}
                    </span>

                    <span
                        class="inline-flex items-center gap-1.5 rounded-full bg-gray-100 dark:bg-gray-800 px-2.5 py-1 text-xs font-medium text-gray-700 dark:text-gray-300"
                    >
                        <span
                            class="w-2 h-2 rounded-full shrink-0"
                            :style="{ backgroundColor: selectedGroup?.color || '#9ca3af' }"
                        ></span>
                        {{ selectedGroup?.name || 'Sin grupo' }}
                    </span>
                </div>

                <p
                    v-if="isEdit && user?.created_at"
                    class="mt-4 flex items-center gap-1.5 border-t border-gray-100 dark:border-gray-800 pt-3 text-xs text-gray-500 dark:text-gray-400"
                >
                    <CalendarDays class="w-3.5 h-3.5 text-gray-400 dark:text-gray-500" />
                    Miembro desde {{ formatShortDate(user.created_at) }}
                </p>
            </div>
        </div>

        <!-- Nota contextual -->
        <div class="rounded-2xl border border-indigo-100 dark:border-indigo-500/20 bg-indigo-50/70 dark:bg-indigo-500/5 p-4 animate-rise">
            <p class="flex items-center gap-2 text-sm font-semibold text-indigo-900 dark:text-indigo-200">
                <component :is="isEdit ? Info : Sparkles" class="w-4 h-4 shrink-0" />
                {{ isEdit ? 'Antes de guardar' : 'Antes de crear' }}
            </p>
            <p class="mt-1 text-sm text-indigo-700/80 dark:text-indigo-300/80">
                {{ isEdit
                    ? 'Si dejas la contraseña vacía se mantiene la actual, y un rol vacío conserva el que ya tiene.'
                    : 'El rol define sus permisos. Si no eliges grupo, las tareas que cree heredarán el grupo de quien las creó.' }}
            </p>
        </div>

        <!-- Atajo al listado -->
        <div class="rounded-2xl border border-gray-100 dark:border-gray-800 bg-white dark:bg-gray-900 p-4 animate-rise">
            <p class="flex items-center gap-2 text-sm font-semibold text-gray-700 dark:text-gray-300">
                <Users class="w-4 h-4 shrink-0 text-gray-400" />
                {{ isEdit ? 'Otros usuarios' : 'Ya en la empresa' }}
            </p>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                Puedes revisar, buscar y eliminar miembros desde el listado de usuarios.
            </p>
            <Link
                href="/users"
                class="mt-2 inline-flex items-center gap-1 text-sm font-medium text-indigo-600 dark:text-indigo-400 hover:text-indigo-700 dark:hover:text-indigo-300"
            >
                Ver usuarios
                <span aria-hidden="true">→</span>
            </Link>
        </div>
    </aside>
</template>
