<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import PageHeader from '@/Components/UI/PageHeader.vue'
import TextInput from '@/Components/Forms/TextInput.vue'
import PrimaryButton from '@/Components/UI/PrimaryButton.vue'
import AvatarPicker from '@/Components/Profile/AvatarPicker.vue'

import { computed, ref } from 'vue'
import { Link, useForm, usePage } from '@inertiajs/vue3'
import { useFormat } from '@/Composables/useFormat'
import { usePermissions } from '@/Composables/usePermissions'
import { findAvatar } from '@/config/avatars'
import {
    Building2,
    CalendarDays,
    Camera,
    Check,
    IdCard,
    KeyRound,
    Save,
    Settings,
    ShieldAlert,
    ShieldCheck,
    Sparkles,
    User,
    Users,
    X,
} from 'lucide-vue-next'

const props = defineProps({
    user: Object,
    roles: { type: Array, default: () => [] },
    avatar: { type: String, default: null },
})

const page = usePage()
const { formatShortDate } = useFormat()
const { can } = usePermissions()

const activeCompany = computed(() => page.props.auth?.user?.active_company ?? null)
const workGroup = computed(() => props.user?.work_group ?? null)
const selectedAvatar = computed(() => findAvatar(props.avatar))

const initials = computed(() => {
    const source = (props.user?.name || '').trim()
    if (!source) return '?'
    return source.split(/\s+/).map((word) => word[0]).join('').toUpperCase().slice(0, 2)
})

const isVerified = computed(() => Boolean(props.user?.email_verified_at))

/* ------------------------------------------------------------------ */
/* Avatar                                                              */
/* ------------------------------------------------------------------ */
const avatarPickerOpen = ref(false)

const avatarForm = useForm({
    name: '',
    email: '',
    avatar: null,
})

const chooseAvatar = (key) => {
    // El endpoint valida nombre y correo, así que se envían sin modificarlos.
    avatarForm.name = props.user.name
    avatarForm.email = props.user.email
    avatarForm.avatar = key

    avatarForm.patch('/profile', {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            avatarPickerOpen.value = false
        },
    })
}


/* ------------------------------------------------------------------ */
/* Datos personales                                                    */
/* ------------------------------------------------------------------ */
const profileForm = useForm({
    name: props.user.name,
    email: props.user.email,
})

const profileDirty = computed(
    () => profileForm.name !== props.user.name || profileForm.email !== props.user.email,
)

const emailChanged = computed(
    () => (profileForm.email || '').trim().toLowerCase() !== (props.user.email || '').toLowerCase(),
)

const saveProfile = () => {
    profileForm.clearErrors()
    profileForm.patch('/profile', { preserveScroll: true })
}

const discardProfile = () => {
    profileForm.name = props.user.name
    profileForm.email = props.user.email
    profileForm.clearErrors()
}

/* ------------------------------------------------------------------ */
/* Seguridad                                                           */
/* ------------------------------------------------------------------ */
const passwordForm = useForm({
    name: props.user.name,
    email: props.user.email,
    current_password: '',
    password: '',
    password_confirmation: '',
})

const passwordAttempted = ref(false)

const passwordTouched = computed(
    () => Boolean(
        passwordForm.current_password
        || passwordForm.password
        || passwordForm.password_confirmation,
    ),
)

const passwordLongEnough = computed(() => (passwordForm.password || '').length >= 8)
const passwordMatches = computed(
    () => Boolean(passwordForm.password)
        && passwordForm.password === passwordForm.password_confirmation,
)
const passwordComplete = computed(
    () => Boolean(passwordForm.current_password) && passwordLongEnough.value && passwordMatches.value,
)

const passwordHint = computed(() => {
    if (!passwordAttempted.value) return null
    if (!passwordForm.current_password) return 'Ingresa tu contraseña actual.'
    if (!passwordLongEnough.value) return 'La nueva contraseña debe tener al menos 8 caracteres.'
    if (!passwordMatches.value) return 'La confirmación no coincide con la nueva contraseña.'
    return null
})

const savePassword = () => {
    passwordAttempted.value = true
    if (!passwordComplete.value) return

    // El endpoint valida nombre y correo, así que se envían sin tocarlos.
    passwordForm.name = props.user.name
    passwordForm.email = props.user.email

    passwordForm.patch('/profile', {
        preserveScroll: true,
        onSuccess: () => {
            passwordForm.reset('current_password', 'password', 'password_confirmation')
            passwordAttempted.value = false
        },
    })
}

const discardPassword = () => {
    passwordForm.reset('current_password', 'password', 'password_confirmation')
    passwordForm.clearErrors()
    passwordAttempted.value = false
}
</script>

<template>
    <AppLayout>

        <PageHeader
            title="Mi perfil"
            subtitle="Administra tu identidad, tus datos de contacto y tu contraseña"
            :icon="User"
        >
            <Link
                v-if="can('view configuracion')"
                href="/settings"
                class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-medium text-gray-700 dark:text-gray-200 bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-800 hover:bg-gray-50 dark:hover:bg-gray-800 transition shadow-sm"
            >
                <Settings class="w-4 h-4" />
                Configuración
            </Link>
        </PageHeader>

        <div class="mt-8 grid grid-cols-1 items-start gap-6 lg:grid-cols-[320px_minmax(0,1fr)]">

            <!-- Identidad -->
            <aside class="space-y-4 lg:sticky lg:top-32 animate-rise">
                <div class="overflow-hidden bg-white dark:bg-gray-900 rounded-2xl border border-gray-100 dark:border-gray-800 shadow-sm">
                    <div class="relative h-24 bg-gradient-to-br from-indigo-500 via-indigo-600 to-purple-600">
                        <div class="absolute inset-0 bg-[radial-gradient(circle_at_20%_20%,rgba(255,255,255,0.35),transparent_55%)]"></div>
                        <div class="absolute inset-0 bg-[radial-gradient(circle_at_85%_75%,rgba(255,255,255,0.18),transparent_45%)]"></div>

                        <span
                            class="absolute top-3 right-3 inline-flex items-center gap-1.5 rounded-full bg-white/15 px-2.5 py-1 text-[11px] font-semibold text-white backdrop-blur-sm ring-1 ring-white/25"
                        >
                            <component :is="isVerified ? ShieldCheck : ShieldAlert" class="w-3.5 h-3.5" />
                            {{ isVerified ? 'Verificado' : 'Sin verificar' }}
                        </span>
                    </div>

                    <div class="px-5 pb-5">
                        <div class="-mt-12">
                            <button
                                type="button"
                                class="group relative rounded-[26px] focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 focus-visible:ring-offset-white dark:focus-visible:ring-offset-gray-900"
                                aria-label="Cambiar avatar"
                                @click="avatarPickerOpen = true"
                            >
                                <span
                                    class="block p-1.5 rounded-[26px] bg-gradient-to-br shadow-lg shadow-indigo-600/20 transition duration-200 group-hover:scale-[1.03]"
                                    :class="selectedAvatar ? selectedAvatar.gradient : 'from-indigo-500 to-purple-600'"
                                >
                                    <span
                                        class="w-20 h-20 rounded-[18px] flex items-center justify-center overflow-hidden select-none"
                                        :class="selectedAvatar
                                            ? 'bg-white dark:bg-gray-900 text-4xl leading-none'
                                            : 'bg-gradient-to-br from-indigo-500 to-purple-600 text-white text-2xl font-bold'"
                                    >
                                        <img
                                            v-if="selectedAvatar?.image"
                                            :src="selectedAvatar.image"
                                            alt=""
                                            class="w-full h-full object-cover"
                                        />
                                        <template v-else>
                                            {{ selectedAvatar ? selectedAvatar.emoji : initials }}
                                        </template>
                                    </span>
                                </span>

                                <span
                                    class="absolute -bottom-1 -right-1 w-7 h-7 rounded-full bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 text-gray-500 dark:text-gray-300 flex items-center justify-center shadow-sm transition group-hover:text-indigo-600 dark:group-hover:text-indigo-400"
                                    aria-hidden="true"
                                >
                                    <Camera class="w-3.5 h-3.5" />
                                </span>
                            </button>
                        </div>

                        <div class="mt-3 min-w-0">
                            <h2 class="text-lg font-semibold text-gray-900 dark:text-white truncate">
                                {{ user.name }}
                            </h2>
                            <p class="text-sm text-gray-500 dark:text-gray-400 break-all">
                                {{ user.email }}
                            </p>
                        </div>

                        <button
                            type="button"
                            class="mt-4 w-full inline-flex items-center justify-center gap-2 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 px-3 py-2 text-sm font-medium text-gray-700 dark:text-gray-200 hover:border-indigo-200 hover:text-indigo-600 dark:hover:border-indigo-500/40 dark:hover:text-indigo-400 transition"
                            @click="avatarPickerOpen = true"
                        >
                            <Camera class="w-4 h-4 shrink-0" />
                            <span class="truncate">
                                {{ selectedAvatar ? `Avatar: ${selectedAvatar.label}` : 'Elegir avatar' }}
                            </span>
                        </button>

                        <dl class="mt-5 space-y-3.5 border-t border-gray-100 dark:border-gray-800 pt-4">
                            <div class="flex items-start gap-3">
                                <div class="w-8 h-8 rounded-lg bg-indigo-50 dark:bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                                    <ShieldCheck class="w-4 h-4" />
                                </div>
                                <div class="min-w-0">
                                    <dt class="text-[11px] font-medium uppercase tracking-wide text-gray-400 dark:text-gray-500">
                                        Rol
                                    </dt>
                                    <dd class="text-sm font-medium text-gray-900 dark:text-white truncate">
                                        {{ roles.length ? roles.join(' · ') : 'Sin rol asignado' }}
                                    </dd>
                                </div>
                            </div>

                            <div class="flex items-start gap-3">
                                <div class="w-8 h-8 rounded-lg bg-indigo-50 dark:bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                                    <Building2 class="w-4 h-4" />
                                </div>
                                <div class="min-w-0">
                                    <dt class="text-[11px] font-medium uppercase tracking-wide text-gray-400 dark:text-gray-500">
                                        Empresa
                                    </dt>
                                    <dd class="text-sm font-medium text-gray-900 dark:text-white truncate">
                                        {{ activeCompany?.name || 'Modo plataforma' }}
                                    </dd>
                                </div>
                            </div>

                            <div class="flex items-start gap-3">
                                <div class="w-8 h-8 rounded-lg bg-indigo-50 dark:bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                                    <Users class="w-4 h-4" />
                                </div>
                                <div class="min-w-0">
                                    <dt class="text-[11px] font-medium uppercase tracking-wide text-gray-400 dark:text-gray-500">
                                        Grupo de trabajo
                                    </dt>
                                    <dd class="flex items-center gap-2 text-sm font-medium text-gray-900 dark:text-white truncate">
                                        <span
                                            v-if="workGroup"
                                            class="w-2 h-2 rounded-full shrink-0"
                                            :style="{ backgroundColor: workGroup.color || '#6366f1' }"
                                        ></span>
                                        {{ workGroup?.name || 'Sin grupo' }}
                                    </dd>
                                </div>
                            </div>

                            <div class="flex items-start gap-3">
                                <div class="w-8 h-8 rounded-lg bg-indigo-50 dark:bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                                    <CalendarDays class="w-4 h-4" />
                                </div>
                                <div class="min-w-0">
                                    <dt class="text-[11px] font-medium uppercase tracking-wide text-gray-400 dark:text-gray-500">
                                        Miembro desde
                                    </dt>
                                    <dd class="text-sm font-medium text-gray-900 dark:text-white">
                                        {{ formatShortDate(user.created_at) }}
                                    </dd>
                                </div>
                            </div>
                        </dl>
                    </div>
                </div>

                <div class="rounded-2xl border border-indigo-100 dark:border-indigo-500/20 bg-indigo-50/70 dark:bg-indigo-500/5 p-4">
                    <p class="flex items-center gap-2 text-sm font-semibold text-indigo-900 dark:text-indigo-200">
                        <Sparkles class="w-4 h-4" />
                        Mantén tus datos al día
                    </p>
                    <p class="mt-1 text-sm text-indigo-700/80 dark:text-indigo-300/80">
                        Tu correo recibe las notificaciones de tareas compartidas y avisos de la
                        plataforma, así que conviene que esté siempre vigente.
                    </p>
                </div>
            </aside>

            <!-- Formularios -->
            <div class="space-y-6">

                <!-- Datos personales -->
                <section
                    class="bg-white dark:bg-gray-900 rounded-2xl border border-gray-100 dark:border-gray-800 shadow-sm overflow-hidden animate-rise"
                    aria-labelledby="profile-personal-title"
                >
                    <div class="flex items-start gap-3 px-5 sm:px-6 py-5 border-b border-gray-100 dark:border-gray-800">
                        <div class="w-10 h-10 rounded-xl bg-indigo-50 dark:bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                            <IdCard class="w-5 h-5" />
                        </div>
                        <div class="min-w-0">
                            <h2 id="profile-personal-title" class="text-base font-semibold text-gray-900 dark:text-white">
                                Datos personales
                            </h2>
                            <p class="mt-0.5 text-sm text-gray-500 dark:text-gray-400">
                                Cómo te identificamos dentro de la plataforma.
                            </p>
                        </div>
                    </div>

                    <form @submit.prevent="saveProfile">
                        <div class="px-5 sm:px-6 py-6 space-y-5">
                            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                                <TextInput
                                    id="profile-name"
                                    v-model="profileForm.name"
                                    label="Nombre completo"
                                    autocomplete="name"
                                    required
                                    :error="profileForm.errors.name"
                                    :aria-invalid="Boolean(profileForm.errors.name)"
                                />

                                <TextInput
                                    id="profile-email"
                                    v-model="profileForm.email"
                                    label="Correo electrónico"
                                    type="email"
                                    autocomplete="email"
                                    required
                                    :error="profileForm.errors.email"
                                    :aria-invalid="Boolean(profileForm.errors.email)"
                                />
                            </div>

                            <p
                                v-if="emailChanged"
                                class="flex items-start gap-2 rounded-xl bg-amber-50 dark:bg-amber-500/10 px-3 py-2.5 text-xs text-amber-700 dark:text-amber-300"
                                role="status"
                            >
                                <ShieldAlert class="w-4 h-4 shrink-0 mt-px" />
                                Al guardar un correo distinto, la verificación de la cuenta se reinicia.
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-3 px-5 sm:px-6 py-4 bg-gray-50/80 dark:bg-gray-800/40 border-t border-gray-100 dark:border-gray-800">
                            <p class="inline-flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                                <template v-if="profileDirty">
                                    <span class="w-1.5 h-1.5 rounded-full bg-amber-400"></span>
                                    Cambios sin guardar
                                </template>
                                <template v-else>
                                    <Check class="w-3.5 h-3.5 text-emerald-500" />
                                    Tus datos están actualizados
                                </template>
                            </p>

                            <div class="flex items-center gap-2">
                                <button
                                    v-if="profileDirty"
                                    type="button"
                                    class="px-4 py-2.5 rounded-xl text-sm font-medium text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800 transition"
                                    @click="discardProfile"
                                >
                                    Descartar
                                </button>

                                <PrimaryButton :disabled="profileForm.processing || !profileDirty">
                                    <Save class="w-4 h-4" />
                                    {{ profileForm.processing ? 'Guardando...' : 'Guardar cambios' }}
                                </PrimaryButton>
                            </div>
                        </div>
                    </form>
                </section>

                <!-- Seguridad -->
                <section
                    class="bg-white dark:bg-gray-900 rounded-2xl border border-gray-100 dark:border-gray-800 shadow-sm overflow-hidden animate-rise"
                    aria-labelledby="profile-security-title"
                >
                    <div class="flex items-start gap-3 px-5 sm:px-6 py-5 border-b border-gray-100 dark:border-gray-800">
                        <div class="w-10 h-10 rounded-xl bg-indigo-50 dark:bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                            <KeyRound class="w-5 h-5" />
                        </div>
                        <div class="min-w-0">
                            <h2 id="profile-security-title" class="text-base font-semibold text-gray-900 dark:text-white">
                                Seguridad
                            </h2>
                            <p class="mt-0.5 text-sm text-gray-500 dark:text-gray-400">
                                Cambia tu contraseña confirmando primero la actual.
                            </p>
                        </div>
                    </div>

                    <form @submit.prevent="savePassword">
                        <div class="px-5 sm:px-6 py-6 space-y-5">
                            <TextInput
                                id="profile-current-password"
                                v-model="passwordForm.current_password"
                                label="Contraseña actual"
                                type="password"
                                autocomplete="current-password"
                                :error="passwordForm.errors.current_password"
                                :aria-invalid="Boolean(passwordForm.errors.current_password)"
                            />

                            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                                <TextInput
                                    id="profile-password"
                                    v-model="passwordForm.password"
                                    label="Nueva contraseña"
                                    type="password"
                                    autocomplete="new-password"
                                    :error="passwordForm.errors.password"
                                    :aria-invalid="Boolean(passwordForm.errors.password)"
                                />

                                <TextInput
                                    id="profile-password-confirmation"
                                    v-model="passwordForm.password_confirmation"
                                    label="Confirmar nueva contraseña"
                                    type="password"
                                    autocomplete="new-password"
                                    :aria-invalid="Boolean(passwordForm.errors.password)"
                                />
                            </div>

                            <ul
                                v-if="passwordTouched"
                                class="grid grid-cols-1 gap-1.5 sm:grid-cols-2 text-xs"
                                aria-live="polite"
                            >
                                <li
                                    class="inline-flex items-center gap-1.5"
                                    :class="passwordLongEnough ? 'text-emerald-600 dark:text-emerald-400' : 'text-gray-400 dark:text-gray-500'"
                                >
                                    <component :is="passwordLongEnough ? Check : X" class="w-3.5 h-3.5" />
                                    Mínimo 8 caracteres
                                </li>
                                <li
                                    class="inline-flex items-center gap-1.5"
                                    :class="passwordMatches ? 'text-emerald-600 dark:text-emerald-400' : 'text-gray-400 dark:text-gray-500'"
                                >
                                    <component :is="passwordMatches ? Check : X" class="w-3.5 h-3.5" />
                                    Las contraseñas coinciden
                                </li>
                            </ul>

                            <p
                                v-if="passwordHint"
                                class="text-sm text-amber-600 dark:text-amber-400"
                                role="status"
                            >
                                {{ passwordHint }}
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-3 px-5 sm:px-6 py-4 bg-gray-50/80 dark:bg-gray-800/40 border-t border-gray-100 dark:border-gray-800">
                            <p class="text-xs text-gray-500 dark:text-gray-400">
                                Usa una contraseña que no reutilices en otros servicios.
                            </p>

                            <div class="flex items-center gap-2">
                                <button
                                    v-if="passwordTouched"
                                    type="button"
                                    class="px-4 py-2.5 rounded-xl text-sm font-medium text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800 transition"
                                    @click="discardPassword"
                                >
                                    Descartar
                                </button>

                                <PrimaryButton :disabled="passwordForm.processing">
                                    <KeyRound class="w-4 h-4" />
                                    {{ passwordForm.processing ? 'Actualizando...' : 'Actualizar contraseña' }}
                                </PrimaryButton>
                            </div>
                        </div>
                    </form>
                </section>

            </div>
        </div>

        <AvatarPicker
            :show="avatarPickerOpen"
            :name="user.name"
            :current="avatar"
            :processing="avatarForm.processing"
            @close="avatarPickerOpen = false"
            @select="chooseAvatar"
        />

    </AppLayout>
</template>
