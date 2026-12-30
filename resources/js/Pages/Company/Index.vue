<script setup>
import { ref, computed, watch } from 'vue'
import { router, usePage, Deferred } from '@inertiajs/vue3'
import { usePermissions } from '@/Composables/usePermissions'
import { useCopyFeedback } from '@/Composables/useCopyFeedback'
import AppLayout from '@/Layouts/AppLayout.vue'
import PageHeader from '@/Components/UI/PageHeader.vue'
import PrimaryButton from '@/Components/UI/PrimaryButton.vue'
import TextInput from '@/Components/Forms/TextInput.vue'
import ConfirmDeleteModal from '@/Components/Modals/ConfirmDelete.vue'
import IntegrationCard from '@/Components/Integrations/IntegrationCard.vue'
import { Building2, Youtube, Plus, Trash2, Pencil, X, Check, ExternalLink, Upload, Key, Copy, Users, Eye, EyeOff, ArrowLeft, Facebook, Layers, Sparkles, Plug, Lock, AlertTriangle } from 'lucide-vue-next'

const { can } = usePermissions()

const props = defineProps({
    companies: Array,
    isSuperAdmin: Boolean,
    organization: Object,
    channels: Array,
    work_groups: { type: Array, default: () => [] },
    group_users: { type: Array, default: () => [] },
    facebook: { type: Object, default: null },
    social_integrations: { type: Array, default: () => [] },
    integration_organization_id: { type: Number, default: null },
    integrations_ready: { type: Object, default: () => ({ youtube: false, facebook: false }) },
})

const orgForm = ref({
    name: props.organization?.name || '',
    primary_color: props.organization?.primary_color || '#4f46e5',
    logo: null,
    remove_logo: false,
})

const channelLocaleOptions = [
    { value: 'es', label: 'Español (ES)' },
    { value: 'en', label: 'English (EN)' },
    { value: 'pt', label: 'Português (PT)' },
    { value: 'fr', label: 'Français (FR)' },
    { value: 'de', label: 'Deutsch (DE)' },
    { value: 'it', label: 'Italiano (IT)' },
    { value: 'ja', label: '日本語 (JA)' },
    { value: 'ko', label: '한국어 (KO)' },
    { value: 'zh', label: '中文 (ZH)' },
]

const localeLabel = (locale) => {
    const value = locale || 'es'
    const found = channelLocaleOptions.find((o) => o.value === value)
    return found ? found.label : value.toUpperCase()
}

function toggleLocale(channel, code) {
    const locales = Array.isArray(channel.locales) ? channel.locales : []
    if (locales.includes(code)) {
        if (locales.length <= 1) return
        channel.locales = locales.filter(l => l !== code)
    } else {
        channel.locales = [...locales, code]
    }
}

const newChannel = ref({
    name: '',
    color: '#4f46e5',
    locales: ['es'],
    youtube_channel_id: '',
    channel_url: '',
})

const showChannelForm = ref(false)

const editingId = ref(null)
const editForm = ref({})
const logoPreview = ref(props.organization?.logo_url || null)
const deleteTarget = ref(null)
const showDeleteModal = computed(() => deleteTarget.value !== null)
const { copiedKey, copy } = useCopyFeedback()
const deleteMessage = computed(() => {
    const t = deleteTarget.value
    if (!t) return ''
    const label = t.type === 'channel' ? 'el canal' : t.type === 'group' ? 'el grupo' : 'la empresa'
    return `¿Eliminar ${label} "${t.data?.name}"?`
})

// Pestañas de la ficha de empresa: identidad, equipos, conexiones y canales.
// La pestaña activa vive en `?tab=` para que el enlace se pueda compartir y sobreviva a un refresh.
const tabKeys = ['general', 'teams', 'connections', 'channels']
const initialTab = new URLSearchParams(window.location.search).get('tab')

// Una integración está lista cuando todos sus campos obligatorios están
// resueltos (empresa o valor por defecto). Lo calcula el backend.
const youtubeReady = computed(() => !!props.integrations_ready?.youtube)
const facebookReady = computed(() => !!props.integrations_ready?.facebook)
const canOpenChannels = computed(() => youtubeReady.value)

const fallbackTab = (key) => {
    if (key === 'channels' && !canOpenChannels.value) return 'connections'
    return key
}

const activeTab = ref(fallbackTab(tabKeys.includes(initialTab) ? initialTab : 'general'))

// Un deep link a una pestaña bloqueada se normaliza en la URL para que un
// refresh no vuelva a caer en el mismo enlace inválido.
if (initialTab && initialTab !== activeTab.value) {
    const url = new URL(window.location.href)
    url.searchParams.set('tab', activeTab.value)
    window.history.replaceState(window.history.state, '', url)
}

const tabs = computed(() => [
    { key: 'general', label: 'General', icon: Building2, count: null, disabled: false },
    { key: 'teams', label: 'Equipos', icon: Layers, count: props.work_groups?.length || 0, disabled: false },
    { key: 'connections', label: 'Conexiones', icon: Plug, count: null, disabled: false },
    {
        key: 'channels',
        label: 'Canales',
        icon: Youtube,
        count: props.channels?.length || 0,
        disabled: !canOpenChannels.value,
        hint: 'Configura la API Key de YouTube en Conexiones para habilitar los canales.',
    },
])
const currentTab = computed(() => tabs.value.find((tab) => tab.key === activeTab.value) || tabs.value[0])

// Si se guarda/elimina YouTube mientras la ficha está abierta, se reajusta la pestaña.
watch(canOpenChannels, (ready) => {
    if (!ready && activeTab.value === 'channels') {
        activeTab.value = 'connections'
    }
})

watch(activeTab, (key) => {
    const url = new URL(window.location.href)
    if (key === 'general') {
        url.searchParams.delete('tab')
    } else {
        url.searchParams.set('tab', key)
    }
    // Se conserva el estado de Inertia para no romper el historial.
    window.history.replaceState(window.history.state, '', url)
})

// Lleva al bloque de credenciales del proveedor cuando falta configurarlo.
function goToCredentials(providerId) {
    const target = document.getElementById(`credentials-${providerId}`)
    if (!target) return
    target.scrollIntoView({ behavior: 'smooth', block: 'center' })
    target.classList.add('ring-2', 'ring-indigo-500', 'rounded-2xl')
    setTimeout(() => target.classList.remove('ring-2', 'ring-indigo-500', 'rounded-2xl'), 1600)
}

function handleLogoUpload(e) {
    const file = e.target.files?.[0]
    if (!file) return
    orgForm.value.logo = file
    orgForm.value.remove_logo = false
    const reader = new FileReader()
    reader.onload = (ev) => { logoPreview.value = ev.target?.result }
    reader.readAsDataURL(file)
}

function removeLogo() {
    orgForm.value.remove_logo = true
    orgForm.value.logo = null
    logoPreview.value = null
}

function submitCompany() {
    const form = new FormData()
    form.append('name', orgForm.value.name)
    form.append('primary_color', orgForm.value.primary_color)
    if (orgForm.value.logo) {
        form.append('logo', orgForm.value.logo)
    }
    if (orgForm.value.remove_logo) {
        form.append('remove_logo', '1')
    }
    const id = props.organization?.id
    router.put(`/company/${id}`, form, {
        preserveScroll: true,
        onSuccess: () => {
            orgForm.value.remove_logo = false
        },
    })
}

function addChannel() {
    router.post('/company/channels', newChannel.value, {
        preserveScroll: true,
        onSuccess: () => {
            newChannel.value = { name: '', color: '#4f46e5', locales: ['es'], youtube_channel_id: '', channel_url: '' }
            showChannelForm.value = false
        },
    })
}

function startEdit(channel) {
    editingId.value = channel.id
    editForm.value = { ...channel }
}

function cancelEdit() {
    editingId.value = null
    editForm.value = {}
}

function saveEdit() {
    router.post(`/company/channels/${editingId.value}`, editForm.value, {
        preserveScroll: true,
        onSuccess: () => {
            editingId.value = null
            editForm.value = {}
        },
    })
}

function deleteChannel(channel) {
    deleteTarget.value = { type: 'channel', data: channel }
}

// --- Grupos de trabajo (áreas) ---
const newGroup = ref({ name: '', color: '#0ea5e9', description: '' })
const editingGroupId = ref(null)
const groupEditForm = ref({})

function addGroup() {
    router.post('/company/groups', {
        ...newGroup.value,
        organization_id: props.organization?.id,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            newGroup.value = { name: '', color: '#0ea5e9', description: '' }
        },
    })
}

function startGroupEdit(group) {
    editingGroupId.value = group.id
    groupEditForm.value = {
        id: group.id,
        name: group.name,
        color: group.color,
        description: group.description || '',
    }
}

function cancelGroupEdit() {
    editingGroupId.value = null
    groupEditForm.value = {}
}

function saveGroupEdit() {
    router.put(`/company/groups/${editingGroupId.value}`, {
        ...groupEditForm.value,
        organization_id: props.organization?.id,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            editingGroupId.value = null
            groupEditForm.value = {}
        },
    })
}

function deleteGroup(group) {
    deleteTarget.value = { type: 'group', data: group }
}

function assignUser(user, groupId) {
    router.post('/company/groups/assign', {
        user_id: user.id,
        work_group_id: groupId || null,
        organization_id: props.organization?.id,
    }, { preserveScroll: true })
}

function generateInvite() {
    router.post('/company/generate-invite', { organization_id: props.organization?.id }, {
        preserveScroll: true,
    })
}

function copyInvite() {
    if (props.organization?.invite_code) {
        copy(props.organization.invite_code, 'invite')
    }
}

function viewCompany(org) {
    router.get(`/company/${org.id}`)
}

function deleteCompany(org) {
    deleteTarget.value = { type: 'company', data: org }
}

function executeDelete() {
    const t = deleteTarget.value
    if (!t) return
    if (t.type === 'channel') {
        router.post(`/company/channels/${t.data.id}/delete`, {
            preserveScroll: true,
            onSuccess: () => { deleteTarget.value = null },
        })
    } else if (t.type === 'group') {
        router.delete(`/company/groups/${t.data.id}`, {
            data: { organization_id: props.organization?.id },
            preserveScroll: true,
            onSuccess: () => { deleteTarget.value = null },
        })
    } else if (t.type === 'company') {
        router.delete(`/company/${t.data.id}`, {
            preserveScroll: true,
            onSuccess: () => { deleteTarget.value = null },
        })
    }
}

function createCompany() {
    router.get('/company/create')
}

const page = usePage()
const facebookToken = ref('')
const showFacebookToken = ref(false)

const facebookError = computed(() => page.props.errors?.facebook_token || null)
const facebookFollowers = computed(() => {
    const n = props.facebook?.followers
    return typeof n === 'number' ? n.toLocaleString('es-ES') : null
})

function connectFacebook() {
    const token = facebookToken.value.trim()
    if (!token) return
    router.post('/company/facebook/connect', {
        access_token: token,
        organization_id: props.organization?.id,
    }, {
        preserveScroll: true,
        onFinish: () => { facebookToken.value = '' },
    })
}

function disconnectFacebook() {
    if (!window.confirm('¿Desconectar la página de Facebook?')) return
    router.post('/company/facebook/disconnect', {
        organization_id: props.organization?.id,
    }, { preserveScroll: true })
}
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <!-- Super Admin: listado de empresas -->
            <template v-if="isSuperAdmin && companies">
                <PageHeader title="Empresas" subtitle="Administra las empresas de la plataforma" :icon="Building2">
                    <PrimaryButton v-if="can('create empresa')" @click="createCompany">
                        <Plus class="w-4 h-4" /> Nueva empresa
                    </PrimaryButton>
                </PageHeader>

                <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm table-fixed">
                            <thead>
                                <tr class="border-b border-gray-200 dark:border-gray-700">
                                    <th class="text-left px-4 py-4 font-semibold text-gray-500 dark:text-gray-400">Empresa</th>
                                    <th class="text-left px-4 py-4 font-semibold text-gray-500 dark:text-gray-400 w-[80px] sm:w-[100px]">Usuarios</th>
                                    <th class="text-left px-4 py-4 font-semibold text-gray-500 dark:text-gray-400 hidden lg:table-cell w-[170px] whitespace-nowrap">Código admin</th>
                                    <th class="text-left px-4 py-4 font-semibold text-gray-500 dark:text-gray-400 hidden lg:table-cell w-[170px] whitespace-nowrap">Código empleados</th>
                                    <th class="text-left px-4 py-4 font-semibold text-gray-500 dark:text-gray-400 hidden sm:table-cell w-[120px]">Creada</th>
                                    <th class="text-right px-4 py-4 font-semibold text-gray-500 dark:text-gray-400 w-[90px] sm:w-[180px]">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="org in companies" :key="org.id"
                                    class="border-b border-gray-100 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-700/50 transition">
                                    <td class="px-4 py-4">
                                        <div class="flex items-center gap-3">
                                            <div class="w-8 h-8 rounded-lg flex items-center justify-center text-white text-xs font-bold flex-shrink-0"
                                                :style="{ backgroundColor: org.primary_color || '#4f46e5' }">
                                                {{ org.name.charAt(0).toUpperCase() }}
                                            </div>
                                            <div>
                                                <span class="font-medium text-gray-900 dark:text-white text-sm truncate max-w-[120px] sm:max-w-none">{{ org.name }}</span>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-4 py-4">
                                        <span class="inline-flex items-center gap-1 text-xs text-gray-500">
                                            <Users class="w-3 h-3 sm:w-3.5 sm:h-3.5" /> {{ org.users_count }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-4 hidden lg:table-cell">
                                        <code v-if="org.admin_invite_code" class="text-xs font-mono px-2 py-1 rounded bg-gray-100 dark:bg-gray-900 text-amber-600 dark:text-amber-400">{{ org.admin_invite_code }}</code>
                                        <span v-else class="text-xs text-gray-400">Consumido</span>
                                    </td>
                                    <td class="px-4 py-4 hidden lg:table-cell">
                                        <code v-if="org.invite_code" class="text-xs font-mono px-2 py-1 rounded bg-gray-100 dark:bg-gray-900 text-green-600 dark:text-green-400">{{ org.invite_code }}</code>
                                        <span v-else class="text-xs text-gray-400">—</span>
                                    </td>
                                    <td class="px-4 py-4 text-gray-500 text-xs hidden sm:table-cell">{{ org.created_at?.substring(0, 10) }}</td>
                                    <td class="px-4 py-4 text-right">
                                        <div class="flex items-center justify-end gap-0 sm:gap-1">
                                            <button @click="viewCompany(org)"
                                                class="p-1.5 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-500 hover:text-indigo-600 dark:hover:text-indigo-400 transition"
                                                title="Ver empresa">
                                                <Eye class="w-3.5 h-3.5 sm:w-4 sm:h-4" />
                                            </button>
                                            <button v-if="can('edit empresa')" @click="router.get(`/company/${org.id}/edit`)"
                                                class="p-1.5 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-500 hover:text-amber-600 dark:hover:text-amber-400 transition"
                                                title="Editar">
                                                <Pencil class="w-3.5 h-3.5 sm:w-4 sm:h-4" />
                                            </button>
                                            <button v-if="can('delete empresa')" @click="deleteCompany(org)"
                                                class="p-1.5 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-500 hover:text-red-600 dark:hover:text-red-400 transition"
                                                title="Eliminar">
                                                <Trash2 class="w-3.5 h-3.5 sm:w-4 sm:h-4" />
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <tr v-if="companies.length === 0">
                                    <td colspan="6" class="px-4 py-16 text-center text-gray-400 dark:text-gray-500 italic">
                                        No hay empresas registradas
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </template>

            <!-- Ficha de la empresa -->
            <template v-else-if="organization">
                <div v-if="isSuperAdmin" class="flex items-center gap-2 text-sm text-gray-500">
                    <button @click="router.get('/company')" class="hover:text-gray-700 dark:hover:text-gray-300 flex items-center gap-1">
                        <ArrowLeft class="w-4 h-4" /> Volver a empresas
                    </button>
                </div>

                <PageHeader :title="organization.name" subtitle="Configuración de la empresa">
                    <template #leading>
                        <img v-if="organization.logo_url" :src="organization.logo_url" :alt="organization.name"
                            class="w-11 h-11 rounded-xl object-contain bg-white border border-gray-200 dark:border-gray-700 shrink-0" />
                        <div v-else class="w-11 h-11 rounded-xl flex items-center justify-center text-white text-lg font-bold shrink-0"
                            :style="{ backgroundColor: organization.primary_color || '#4f46e5' }">
                            {{ organization.name.charAt(0).toUpperCase() }}
                        </div>
                    </template>
                </PageHeader>

                <!-- Pestañas -->
                <div class="space-y-2">
                    <div role="tablist" aria-label="Secciones de la empresa" aria-orientation="horizontal"
                        class="inline-flex max-w-full overflow-x-auto p-1 rounded-xl bg-gray-100 dark:bg-gray-800 border border-gray-200 dark:border-gray-700">
                        <button v-for="tab in tabs" :key="`tab-${tab.key}`" type="button" role="tab"
                            :aria-selected="currentTab.key === tab.key" aria-controls="company-panel"
                            :disabled="tab.disabled"
                            :title="tab.disabled ? tab.hint : null"
                            @click="activeTab = tab.key"
                            class="inline-flex shrink-0 items-center justify-center gap-2 px-4 py-2 rounded-lg text-sm font-medium transition disabled:cursor-not-allowed"
                            :class="[
                                currentTab.key === tab.key
                                    ? 'bg-white dark:bg-gray-900 text-gray-900 dark:text-white shadow-sm'
                                    : 'text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white',
                                tab.disabled ? 'opacity-45 hover:text-gray-600 dark:hover:text-gray-300' : '',
                            ]">
                            <component :is="tab.disabled ? Lock : tab.icon" class="w-4 h-4" />
                            {{ tab.label }}
                            <span v-if="tab.count" class="inline-flex items-center justify-center min-w-[20px] h-5 px-1.5 rounded-full text-[11px] font-semibold"
                                :class="currentTab.key === tab.key
                                    ? 'bg-indigo-100 text-indigo-700 dark:bg-indigo-500/20 dark:text-indigo-300'
                                    : 'bg-gray-200 text-gray-600 dark:bg-gray-700 dark:text-gray-300'">
                                {{ tab.count }}
                            </span>
                        </button>
                    </div>

                    <p v-if="!youtubeReady" class="flex items-start gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                        <Lock class="w-3.5 h-3.5 mt-0.5 shrink-0" />
                        <span>
                            <strong class="font-semibold text-gray-700 dark:text-gray-300">Canales está bloqueado</strong> hasta guardar la API Key de YouTube en
                            <button type="button" @click="activeTab = 'connections'" class="font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">Conexiones</button>.
                        </span>
                    </p>
                </div>

                <div id="company-panel" role="tabpanel" :aria-label="currentTab.label">
                    <!-- General: identidad + invitaciones -->
                    <div v-if="currentTab.key === 'general'" class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
                        <div class="lg:col-span-2 bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 p-6">
                            <div class="flex items-center gap-3 mb-6">
                                <div class="p-2.5 rounded-xl bg-indigo-100 dark:bg-indigo-900/50">
                                    <Building2 class="w-5 h-5 text-indigo-600 dark:text-indigo-400" />
                                </div>
                                <div>
                                    <h2 class="text-lg font-semibold text-gray-900 dark:text-white">Información de la empresa</h2>
                                    <p class="text-sm text-gray-500 dark:text-gray-400">Nombre, logo y color con los que se identifica tu equipo.</p>
                                </div>
                            </div>

                            <form @submit.prevent="submitCompany" class="space-y-5">
                                <TextInput v-model="orgForm.name" label="Nombre de la empresa" required />

                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                                    <div>
                                        <label class="block mb-1 text-sm font-medium text-gray-700 dark:text-gray-300">Logo de empresa</label>
                                        <div v-if="logoPreview" class="flex items-center gap-3 mb-3 p-3 rounded-xl bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700">
                                            <img :src="logoPreview" alt="Logo" class="w-10 h-10 object-contain rounded-lg bg-white" />
                                            <span class="text-xs text-gray-500 flex-1">Logo actual</span>
                                            <button type="button" @click="removeLogo" class="text-xs px-2 py-1 rounded-lg bg-red-600 text-white">Eliminar</button>
                                        </div>
                                        <label class="flex items-center gap-2 px-4 py-3 rounded-xl border border-dashed border-gray-300 dark:border-gray-700 cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                                            <Upload class="w-4 h-4 text-gray-500 shrink-0" />
                                            <span class="text-xs text-gray-500">PNG, JPG o WEBP (máx. 2MB)</span>
                                            <input type="file" accept="image/png,image/jpeg,image/webp" class="hidden" @change="handleLogoUpload" />
                                        </label>
                                    </div>

                                    <div>
                                        <label class="block mb-1 text-sm font-medium text-gray-700 dark:text-gray-300">Color principal</label>
                                        <div class="flex items-center gap-3">
                                            <div class="relative w-10 h-10 shrink-0">
                                                <div class="w-10 h-10 rounded-full bg-white border-2 border-gray-300 dark:border-gray-700 flex items-center justify-center">
                                                    <div class="w-7 h-7 rounded-full" :style="{ backgroundColor: orgForm.primary_color }"></div>
                                                </div>
                                                <input type="color" v-model="orgForm.primary_color"
                                                    class="absolute inset-0 w-full h-full opacity-0 cursor-pointer" />
                                            </div>
                                            <span class="text-sm text-gray-500 font-mono">{{ orgForm.primary_color }}</span>
                                        </div>
                                    </div>
                                </div>

                                <div class="flex justify-end">
                                    <PrimaryButton v-if="can('edit empresa')" type="submit">Guardar empresa</PrimaryButton>
                                </div>
                            </form>
                        </div>

                        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 p-6">
                            <div class="flex items-center gap-3 mb-5">
                                <div class="p-2.5 rounded-xl bg-amber-100 dark:bg-amber-900/50">
                                    <Key class="w-5 h-5 text-amber-600 dark:text-amber-400" />
                                </div>
                                <div>
                                    <h2 class="text-lg font-semibold text-gray-900 dark:text-white">Invitaciones</h2>
                                    <p class="text-sm text-gray-500 dark:text-gray-400">Para que se registren en tu empresa.</p>
                                </div>
                            </div>

                            <div v-if="organization.invite_code" class="mb-4">
                                <label class="block mb-1 text-xs font-medium text-gray-500 uppercase tracking-wider">Código activo</label>
                                <div class="flex items-center gap-2">
                                    <code class="flex-1 px-3 py-2 rounded-xl bg-gray-100 dark:bg-gray-900 text-base font-bold text-amber-600 dark:text-amber-400 tracking-wider text-center select-all truncate">{{ organization.invite_code }}</code>
                                    <button @click="copyInvite" title="Copiar código"
                                        class="p-2 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-500 transition relative">
                                        <transition name="pop" mode="out-in">
                                            <Check v-if="copiedKey === 'invite'" key="check" class="w-4 h-4 text-green-500" />
                                            <Copy v-else key="copy" class="w-4 h-4" />
                                        </transition>
                                    </button>
                                </div>
                            </div>

                            <div v-else class="mb-4 p-3 rounded-xl bg-gray-50 dark:bg-gray-900 text-sm text-gray-400 text-center">
                                No hay código activo. Genera uno nuevo.
                            </div>

                            <p class="text-xs text-gray-500 dark:text-gray-400 mb-4">
                                Comparte este código con tus empleados. Al regenerarlo, el anterior deja de funcionar.
                            </p>

                            <button v-if="can('edit empresa')" @click="generateInvite"
                                class="w-full px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-sm font-medium transition flex items-center justify-center gap-1.5">
                                <Key class="w-4 h-4" /> Generar nuevo código
                            </button>
                        </div>
                    </div>

                    <!-- Canales -->
                    <div v-else-if="currentTab.key === 'channels'" class="space-y-5">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <h2 class="text-lg font-semibold text-gray-900 dark:text-white">Canales de YouTube</h2>
                                <p class="text-sm text-gray-500 dark:text-gray-400">Cada canal define color e idiomas para las tareas de planificación.</p>
                            </div>
                            <button v-if="can('create empresa')" type="button" @click="showChannelForm = !showChannelForm"
                                class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-sm font-medium transition"
                                :class="showChannelForm
                                    ? 'bg-gray-200 dark:bg-gray-700 hover:bg-gray-300 dark:hover:bg-gray-600 text-gray-700 dark:text-gray-300'
                                    : 'bg-indigo-600 hover:bg-indigo-700 text-white'">
                                <X v-if="showChannelForm" class="w-4 h-4" />
                                <Plus v-else class="w-4 h-4" />
                                {{ showChannelForm ? 'Cancelar' : 'Nuevo canal' }}
                            </button>
                        </div>

                        <div v-if="showChannelForm && can('create empresa')"
                            class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-indigo-200 dark:border-indigo-500/30 p-5 space-y-4">
                            <p class="text-[11px] font-semibold uppercase tracking-wider text-gray-500">Nuevo canal</p>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="block mb-1 text-xs font-medium text-gray-500">Nombre del canal</label>
                                    <input v-model="newChannel.name" type="text" placeholder="Canal" required
                                        class="w-full rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500 text-sm">
                                </div>
                                <div>
                                    <label class="block mb-1 text-xs font-medium text-gray-500">Color</label>
                                    <div class="flex items-center gap-2">
                                        <div class="relative w-10 h-10 flex-shrink-0">
                                            <div class="w-10 h-10 rounded-full bg-white border-2 border-gray-300 dark:border-gray-700 flex items-center justify-center">
                                                <div class="w-7 h-7 rounded-full" :style="{ backgroundColor: newChannel.color }"></div>
                                            </div>
                                            <input type="color" v-model="newChannel.color"
                                                class="absolute inset-0 w-full h-full opacity-0 cursor-pointer" />
                                        </div>
                                        <input v-model="newChannel.color" type="text" placeholder="#4f46e5"
                                            class="flex-1 rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500 text-sm">
                                    </div>
                                </div>
                                <div class="sm:col-span-2">
                                    <label class="block mb-1 text-xs font-medium text-gray-500">Idiomas del canal</label>
                                    <div class="flex flex-wrap gap-2">
                                        <button v-for="opt in channelLocaleOptions" :key="opt.value" type="button"
                                            @click="toggleLocale(newChannel, opt.value)"
                                            class="px-3 py-1.5 rounded-lg text-xs font-semibold border transition"
                                            :class="newChannel.locales.includes(opt.value)
                                                ? 'bg-teal-100 border-teal-300 text-teal-700 dark:bg-teal-900/40 dark:border-teal-700 dark:text-teal-300'
                                                : 'bg-gray-50 border-gray-200 text-gray-500 hover:bg-gray-100 dark:bg-gray-900 dark:border-gray-700 dark:text-gray-400 dark:hover:bg-gray-800'">
                                            {{ opt.label }}
                                        </button>
                                    </div>
                                    <p class="mt-1 text-[11px] text-gray-400">Uno o varios idiomas; cada tarea elegirá el suyo.</p>
                                </div>
                                <div>
                                    <label class="block mb-1 text-xs font-medium text-gray-500">ID del canal de YouTube</label>
                                    <input v-model="newChannel.youtube_channel_id" type="text" placeholder="UC..."
                                        class="w-full rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500 text-sm">
                                </div>
                                <div>
                                    <label class="block mb-1 text-xs font-medium text-gray-500">URL del canal</label>
                                    <input v-model="newChannel.channel_url" type="url" placeholder="https://youtube.com/@canal"
                                        class="w-full rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500 text-sm">
                                </div>
                            </div>
                            <div class="flex justify-end">
                                <button type="button" @click="addChannel"
                                    class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium transition flex items-center gap-1.5">
                                    <Plus class="w-4 h-4" /> Añadir canal
                                </button>
                            </div>
                        </div>

                        <div v-if="channels.length > 0"
                            class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 overflow-hidden">
                            <div class="overflow-x-auto">
                                <table class="w-full text-sm table-fixed">
                                    <thead>
                                        <tr class="border-b border-gray-200 dark:border-gray-700">
                                            <th class="text-left px-4 py-4 font-semibold text-gray-500 dark:text-gray-400 w-10"></th>
                                            <th class="text-left px-4 py-4 font-semibold text-gray-500 dark:text-gray-400 w-[160px] sm:w-[200px]">Nombre</th>
                                            <th class="text-left px-4 py-4 font-semibold text-gray-500 dark:text-gray-400 hidden md:table-cell">ID YouTube</th>
                                            <th class="text-left px-4 py-4 font-semibold text-gray-500 dark:text-gray-400 w-[110px]">Idioma</th>
                                            <th class="text-left px-4 py-4 font-semibold text-gray-500 dark:text-gray-400 hidden sm:table-cell w-[100px]">URL</th>
                                            <th class="text-right px-4 py-4 font-semibold text-gray-500 dark:text-gray-400 w-[80px] sm:w-[100px]">Acciones</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <template v-for="channel in channels" :key="channel.id">
                                            <tr v-if="editingId !== channel.id"
                                                class="border-b border-gray-100 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-700/50 transition">
                                                <td class="px-4 py-4">
                                                    <span class="block w-4 h-4 rounded-full flex-shrink-0 border border-black/10 dark:border-white/20"
                                                        :style="{ backgroundColor: channel.color }"></span>
                                                </td>
                                                <td class="px-4 py-4 font-medium text-gray-900 dark:text-white truncate">{{ channel.name }}</td>
                                                <td class="px-4 py-4 text-gray-500 font-mono text-xs truncate hidden md:table-cell">{{ channel.youtube_channel_id || '—' }}</td>
                                                <td class="px-4 py-4 whitespace-nowrap text-xs font-semibold text-teal-700 dark:text-teal-300"
                                                    :title="(channel.locales || ['es']).map(localeLabel).join(', ')">
                                                    {{ (channel.locales?.length ? channel.locales : ['es']).map(l => l.toUpperCase()).join(' | ') }}
                                                </td>
                                                <td class="px-4 py-4 hidden sm:table-cell">
                                                    <a v-if="channel.channel_url" :href="channel.channel_url" target="_blank"
                                                        class="inline-flex items-center gap-1 text-xs text-red-600 dark:text-red-400 hover:underline">
                                                        <ExternalLink class="w-3 h-3" /> Abrir
                                                    </a>
                                                    <span v-else class="text-gray-400 text-xs">—</span>
                                                </td>
                                                <td class="px-4 py-4 text-right">
                                                    <div class="flex items-center justify-end gap-0 sm:gap-1">
                                                        <button v-if="can('edit empresa')" @click="startEdit(channel)"
                                                            class="p-1.5 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-500 hover:text-amber-600 dark:hover:text-amber-400 transition"
                                                            title="Editar canal">
                                                            <Pencil class="w-3.5 h-3.5 sm:w-4 sm:h-4" />
                                                        </button>
                                                        <button v-if="can('delete empresa')" @click="deleteChannel(channel)"
                                                            class="p-1.5 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-500 hover:text-red-600 dark:hover:text-red-400 transition"
                                                            title="Eliminar canal">
                                                            <Trash2 class="w-3.5 h-3.5 sm:w-4 sm:h-4" />
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                            <tr v-else class="bg-gray-50 dark:bg-gray-900">
                                                <td colspan="6" class="px-4 py-4">
                                                    <div class="flex items-center gap-4 mb-3">
                                                        <span class="w-5 h-5 rounded-full flex-shrink-0" :style="{ backgroundColor: editForm.color }"></span>
                                                        <span class="text-sm font-semibold text-gray-900 dark:text-white">Editando: {{ editForm.name }}</span>
                                                    </div>
                                                    <div class="flex flex-wrap items-end gap-3 mb-4">
                                                        <div class="flex-1 min-w-[150px]">
                                                            <label class="block mb-1 text-[10px] font-medium text-gray-500 uppercase tracking-wider">Nombre</label>
                                                            <input v-model="editForm.name" type="text" required
                                                                class="w-full text-sm rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-white focus:ring-indigo-500 focus:border-indigo-500">
                                                        </div>
                                                        <div class="w-[160px]">
                                                            <label class="block mb-1 text-[10px] font-medium text-gray-500 uppercase tracking-wider">Color</label>
                                                            <div class="flex items-center gap-1.5">
                                                                <div class="relative w-8 h-8 flex-shrink-0">
                                                                    <div class="w-8 h-8 rounded-full bg-white border-2 border-gray-300 dark:border-gray-700 flex items-center justify-center">
                                                                        <div class="w-5 h-5 rounded-full"
                                                                            :style="{ backgroundColor: editForm.color }"></div>
                                                                    </div>
                                                                    <input type="color" v-model="editForm.color"
                                                                        class="absolute inset-0 w-full h-full opacity-0 cursor-pointer" />
                                                                </div>
                                                                <input v-model="editForm.color" type="text"
                                                                    class="w-full min-w-0 text-sm rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-white focus:ring-indigo-500 focus:border-indigo-500">
                                                            </div>
                                                        </div>
                                                        <div class="w-[210px]">
                                                            <label class="block mb-1 text-[10px] font-medium text-gray-500 uppercase tracking-wider">Idiomas</label>
                                                            <div class="flex flex-wrap gap-1.5">
                                                                <button v-for="opt in channelLocaleOptions" :key="opt.value" type="button"
                                                                    @click="toggleLocale(editForm, opt.value)"
                                                                    class="px-2 py-1 rounded-lg text-[11px] font-semibold border transition"
                                                                    :class="(editForm.locales || []).includes(opt.value)
                                                                        ? 'bg-teal-100 border-teal-300 text-teal-700 dark:bg-teal-900/40 dark:border-teal-700 dark:text-teal-300'
                                                                        : 'bg-gray-50 border-gray-200 text-gray-500 hover:bg-gray-100 dark:bg-gray-800 dark:border-gray-700 dark:text-gray-400 dark:hover:bg-gray-700'">
                                                                    {{ opt.value.toUpperCase() }}
                                                                </button>
                                                            </div>
                                                        </div>
                                                        <div class="w-[180px]">
                                                            <label class="block mb-1 text-[10px] font-medium text-gray-500 uppercase tracking-wider">ID YouTube</label>
                                                            <input v-model="editForm.youtube_channel_id" type="text" placeholder="UC..."
                                                                class="w-full text-sm rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-white focus:ring-indigo-500 focus:border-indigo-500">
                                                        </div>
                                                        <div class="flex-1 min-w-[180px]">
                                                            <label class="block mb-1 text-[10px] font-medium text-gray-500 uppercase tracking-wider">URL</label>
                                                            <input v-model="editForm.channel_url" type="url" placeholder="https://..."
                                                                class="w-full text-sm rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-white focus:ring-indigo-500 focus:border-indigo-500">
                                                        </div>
                                                    </div>
                                                    <div class="flex justify-end gap-2">
                                                        <button @click="cancelEdit"
                                                            class="px-3 py-1.5 rounded-lg bg-gray-200 dark:bg-gray-700 hover:bg-gray-300 dark:hover:bg-gray-600 text-gray-700 dark:text-gray-300 text-xs font-medium transition flex items-center gap-1">
                                                            <X class="w-3 h-3" /> Cancelar
                                                        </button>
                                                        <button @click="saveEdit"
                                                            class="px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-medium transition flex items-center gap-1">
                                                            <Check class="w-3 h-3" /> Guardar
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        </template>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <div v-else class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 p-12 text-center">
                            <Youtube class="w-10 h-10 mx-auto text-gray-300 dark:text-gray-600 mb-3" />
                            <p class="text-sm text-gray-500 dark:text-gray-400">Todavía no hay canales en esta empresa.</p>
                            <button v-if="can('create empresa')" type="button" @click="showChannelForm = true"
                                class="mt-4 inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium transition">
                                <Plus class="w-4 h-4" /> Añadir el primero
                            </button>
                        </div>
                    </div>

                    <!-- Equipos: grupos + miembros -->
                    <div v-else-if="currentTab.key === 'teams'" class="space-y-5">
                        <div>
                            <h2 class="text-lg font-semibold text-gray-900 dark:text-white">Grupos de trabajo</h2>
                            <p class="text-sm text-gray-500 dark:text-gray-400">Áreas de la empresa. Cada usuario pertenece a una y el calendario se puede ver por grupo.</p>
                        </div>

                        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 p-6">
                            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                                <!-- Grupos -->
                                <div class="space-y-4">
                                    <h3 class="text-sm font-semibold text-gray-900 dark:text-white">Grupos</h3>

                                    <div v-if="work_groups.length === 0" class="p-4 rounded-xl bg-gray-50 dark:bg-gray-900 text-sm text-gray-400 text-center">
                                        Todavía no hay grupos. Crea el primero.
                                    </div>

                                    <div v-for="group in work_groups" :key="group.id"
                                        class="rounded-xl border border-gray-200 dark:border-gray-700 p-4">
                                        <div v-if="editingGroupId !== group.id" class="flex items-start gap-3">
                                            <span class="w-3 h-3 rounded-full mt-1.5 flex-shrink-0 border border-black/10 dark:border-white/20"
                                                :style="{ backgroundColor: group.color }"></span>
                                            <div class="flex-1 min-w-0">
                                                <div class="flex items-center gap-2 flex-wrap">
                                                    <span class="font-semibold text-gray-900 dark:text-white truncate">{{ group.name }}</span>
                                                    <span class="text-[11px] text-gray-500">{{ group.members.length }} miembro(s) · {{ group.tasks_count }} tarea(s)</span>
                                                </div>
                                                <p v-if="group.description" class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">{{ group.description }}</p>
                                                <div v-if="group.members.length" class="flex flex-wrap gap-1 mt-2">
                                                    <span v-for="member in group.members" :key="member.id"
                                                        class="px-2 py-0.5 rounded-full bg-gray-100 dark:bg-gray-900 text-[11px] text-gray-600 dark:text-gray-300">
                                                        {{ member.name }}
                                                    </span>
                                                </div>
                                            </div>
                                            <div class="flex items-center gap-1">
                                                <button v-if="can('edit empresa')" @click="startGroupEdit(group)"
                                                    class="p-1.5 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-500 hover:text-amber-600 dark:hover:text-amber-400 transition"
                                                    title="Editar grupo">
                                                    <Pencil class="w-3.5 h-3.5" />
                                                </button>
                                                <button v-if="can('delete empresa')" @click="deleteGroup(group)"
                                                    class="p-1.5 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-500 hover:text-red-600 dark:hover:text-red-400 transition"
                                                    title="Eliminar grupo">
                                                    <Trash2 class="w-3.5 h-3.5" />
                                                </button>
                                            </div>
                                        </div>

                                        <div v-else class="space-y-3">
                                            <div class="flex items-center gap-3">
                                                <span class="w-4 h-4 rounded-full flex-shrink-0" :style="{ backgroundColor: groupEditForm.color }"></span>
                                                <span class="text-sm font-semibold text-gray-900 dark:text-white">Editando: {{ groupEditForm.name }}</span>
                                            </div>
                                            <div class="flex flex-col sm:flex-row gap-3">
                                                <input v-model="groupEditForm.name" type="text" required placeholder="Nombre del área"
                                                    class="flex-1 text-sm rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500">
                                                <div class="flex items-center gap-2">
                                                    <div class="relative w-9 h-9 flex-shrink-0">
                                                        <div class="w-9 h-9 rounded-full bg-white border-2 border-gray-300 dark:border-gray-700 flex items-center justify-center">
                                                            <div class="w-6 h-6 rounded-full" :style="{ backgroundColor: groupEditForm.color }"></div>
                                                        </div>
                                                        <input type="color" v-model="groupEditForm.color"
                                                            class="absolute inset-0 w-full h-full opacity-0 cursor-pointer" />
                                                    </div>
                                                    <input v-model="groupEditForm.color" type="text"
                                                        class="w-24 text-sm rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500">
                                                </div>
                                            </div>
                                            <input v-model="groupEditForm.description" type="text" placeholder="Descripción (opcional)"
                                                class="w-full text-sm rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500">
                                            <div class="flex justify-end gap-2">
                                                <button @click="cancelGroupEdit"
                                                    class="px-3 py-1.5 rounded-lg bg-gray-200 dark:bg-gray-700 hover:bg-gray-300 dark:hover:bg-gray-600 text-gray-700 dark:text-gray-300 text-xs font-medium transition flex items-center gap-1">
                                                    <X class="w-3 h-3" /> Cancelar
                                                </button>
                                                <button @click="saveGroupEdit"
                                                    class="px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-medium transition flex items-center gap-1">
                                                    <Check class="w-3 h-3" /> Guardar
                                                </button>
                                            </div>
                                        </div>
                                    </div>

                                    <form v-if="can('create empresa')" @submit.prevent="addGroup"
                                        class="rounded-xl border border-dashed border-gray-300 dark:border-gray-700 p-4 space-y-3">
                                        <p class="text-[11px] font-semibold uppercase tracking-wider text-gray-500">Nuevo grupo</p>
                                        <div class="flex flex-col sm:flex-row gap-3">
                                            <input v-model="newGroup.name" type="text" required placeholder="Nombre del área (ej. Diseño)"
                                                class="flex-1 text-sm rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500">
                                            <div class="flex items-center gap-2">
                                                <div class="relative w-9 h-9 flex-shrink-0">
                                                    <div class="w-9 h-9 rounded-full bg-white border-2 border-gray-300 dark:border-gray-700 flex items-center justify-center">
                                                        <div class="w-6 h-6 rounded-full" :style="{ backgroundColor: newGroup.color }"></div>
                                                    </div>
                                                    <input type="color" v-model="newGroup.color"
                                                        class="absolute inset-0 w-full h-full opacity-0 cursor-pointer" />
                                                </div>
                                                <input v-model="newGroup.color" type="text"
                                                    class="w-24 text-sm rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500">
                                            </div>
                                        </div>
                                        <input v-model="newGroup.description" type="text" placeholder="Descripción (opcional)"
                                            class="w-full text-sm rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-indigo-500 focus:border-indigo-500">
                                        <div class="flex justify-end">
                                            <button type="submit"
                                                class="px-4 py-2 rounded-xl bg-cyan-600 hover:bg-cyan-700 text-white text-sm font-medium transition flex items-center gap-1.5">
                                                <Plus class="w-4 h-4" /> Crear grupo
                                            </button>
                                        </div>
                                    </form>
                                </div>

                                <!-- Miembros -->
                                <div>
                                    <h3 class="text-sm font-semibold text-gray-900 dark:text-white mb-3">Miembros</h3>
                                    <div v-if="group_users.length === 0" class="p-4 rounded-xl bg-gray-50 dark:bg-gray-900 text-sm text-gray-400 text-center">
                                        No hay usuarios en esta empresa.
                                    </div>
                                    <div v-else class="space-y-2">
                                        <div v-for="user in group_users" :key="user.id"
                                            class="flex items-center gap-3 p-2 rounded-lg bg-gray-50 dark:bg-gray-900">
                                            <div class="flex-1 min-w-0">
                                                <p class="text-sm font-medium text-gray-900 dark:text-white truncate">{{ user.name }}</p>
                                                <p class="text-[11px] text-gray-500 truncate">{{ user.email }}</p>
                                            </div>
                                            <select :value="user.work_group_id || ''" :disabled="!can('edit empresa')"
                                                @change="assignUser(user, $event.target.value)"
                                                class="text-xs rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:text-white focus:ring-indigo-500 focus:border-indigo-500">
                                                <option value="">Sin grupo</option>
                                                <option v-for="group in work_groups" :key="group.id" :value="group.id">{{ group.name }}</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Conexiones: credenciales primero, luego Facebook y claves de IA -->
                    <div v-else-if="currentTab.key === 'connections'" class="space-y-6">
                        <div>
                            <h2 class="text-lg font-semibold text-gray-900 dark:text-white">Conexiones</h2>
                            <p class="text-sm text-gray-500 dark:text-gray-400">Configura primero las credenciales de las APIs y después conecta la Página de Facebook.</p>
                        </div>

                        <!-- Credenciales de API -->
                        <div v-if="social_integrations.length" class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 p-6">
                            <div class="flex items-center gap-3 mb-5">
                                <div class="p-2.5 rounded-xl bg-emerald-100 dark:bg-emerald-900/50">
                                    <Plug class="w-5 h-5 text-emerald-600 dark:text-emerald-400" />
                                </div>
                                <div>
                                    <h3 class="font-semibold text-gray-900 dark:text-white">Credenciales de API</h3>
                                    <p class="text-sm text-gray-500 dark:text-gray-400">
                                        YouTube y la app de Meta (Facebook / Instagram). Se guardan cifradas y son la única fuente: sin ellas estas integraciones quedan deshabilitadas.
                                    </p>
                                </div>
                            </div>

                            <div class="space-y-5">
                                <div v-for="provider in social_integrations" :key="`social-${provider.id}`"
                                    :id="`credentials-${provider.id}`" class="transition-shadow">
                                    <IntegrationCard :provider="provider" scope="company"
                                        :organization-id="integration_organization_id"
                                        endpoint="/company/social/credentials" embedded />
                                </div>
                            </div>
                        </div>

                        <!-- Facebook -->
                        <Deferred :data="['facebook']">
                            <template #fallback>
                                <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 p-6 animate-pulse"
                                    aria-busy="true" aria-label="Cargando conexión de Facebook">
                                    <div class="flex items-center gap-3 mb-4">
                                        <div class="w-10 h-10 rounded-xl bg-gray-200 dark:bg-gray-700" />
                                        <div class="space-y-2">
                                            <div class="h-4 w-36 rounded bg-gray-200 dark:bg-gray-700" />
                                            <div class="h-3 w-64 rounded bg-gray-100 dark:bg-gray-700/70" />
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-4 p-4 rounded-xl bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700">
                                        <div class="w-12 h-12 rounded-full bg-gray-200 dark:bg-gray-700" />
                                        <div class="flex-1 space-y-2">
                                            <div class="h-4 w-40 rounded bg-gray-200 dark:bg-gray-700" />
                                            <div class="h-3 w-24 rounded bg-gray-100 dark:bg-gray-700/70" />
                                        </div>
                                        <div class="h-9 w-24 rounded-xl bg-gray-200 dark:bg-gray-700" />
                                    </div>
                                </div>
                            </template>

                        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 p-6">
                            <div class="flex items-center gap-3 mb-4">
                                <div class="p-2.5 rounded-xl bg-blue-100 dark:bg-blue-900/50">
                                    <Facebook class="w-5 h-5 text-blue-600 dark:text-blue-400" />
                                </div>
                                <div>
                                    <h3 class="font-semibold text-gray-900 dark:text-white">Página de Facebook</h3>
                                    <p class="text-sm text-gray-500 dark:text-gray-400">Se usa para publicar, comentarios y mensajes.</p>
                                </div>
                            </div>

                            <div v-if="facebook?.connected" class="flex flex-col sm:flex-row sm:items-center gap-4 p-4 rounded-xl bg-gray-50 dark:bg-gray-900 border border-gray-200 dark:border-gray-700">
                                <img v-if="facebook.page_picture" :src="facebook.page_picture" :alt="facebook.page_name"
                                    class="w-12 h-12 rounded-full bg-white border border-gray-200 dark:border-gray-700 object-cover"
                                    @error="$event.target.style.display='none'" />
                                <div v-else class="w-12 h-12 rounded-full bg-blue-600 text-white flex items-center justify-center font-bold text-lg flex-shrink-0">F</div>
                                <div class="flex-1 min-w-0">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <span class="font-semibold text-gray-900 dark:text-white truncate">{{ facebook.page_name }}</span>
                                        <span class="inline-flex items-center text-[11px] font-semibold px-2 py-0.5 rounded-full bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-400">Conectado</span>
                                        <span v-if="facebook.stale" class="inline-flex items-center text-[11px] font-semibold px-2 py-0.5 rounded-full bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-400">Info desactualizada</span>
                                    </div>
                                    <p v-if="facebookFollowers" class="text-sm text-gray-500 dark:text-gray-400 mt-0.5">{{ facebookFollowers }} seguidores</p>
                                </div>
                                <button v-if="can('edit empresa')" @click="disconnectFacebook"
                                    class="shrink-0 px-4 py-2 rounded-xl border border-red-300 text-red-600 hover:bg-red-50 dark:border-red-800 dark:text-red-400 dark:hover:bg-red-900/30 text-sm font-medium transition">
                                    Desconectar
                                </button>
                            </div>

                            <!-- Sin App ID / App Secret: no se puede conectar todavía -->
                            <div v-else-if="!facebookReady" class="flex flex-col sm:flex-row sm:items-start gap-4 p-4 rounded-xl bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800/60">
                                <AlertTriangle class="w-5 h-5 text-amber-600 dark:text-amber-400 shrink-0 mt-0.5" />
                                <div class="flex-1 min-w-0">
                                    <p class="text-sm font-semibold text-amber-800 dark:text-amber-300">Primero configura tu app de Meta</p>
                                    <p class="text-sm text-amber-700 dark:text-amber-400 mt-0.5">
                                        Necesitamos el <strong>App ID</strong> y el <strong>App Secret</strong> de tu app de Meta para canjear el token
                                        por uno de 60 días antes de conectar la Página.
                                    </p>
                                </div>
                                <button type="button" @click="goToCredentials('facebook')"
                                    class="shrink-0 px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-sm font-medium transition flex items-center justify-center gap-2">
                                    <Key class="w-4 h-4" /> Configurar credenciales
                                </button>
                            </div>

                            <div v-else class="space-y-3">
                                <p class="text-sm text-gray-500 dark:text-gray-400">
                                    Pega un <strong>User Access Token</strong> de Meta Graph Explorer (recomendado: dura 60 días y se renueva solo)
                                    o un Page Access Token (dura ~1h) para conectar tu Página.
                                </p>
                                <div v-if="can('edit empresa')" class="flex flex-col sm:flex-row gap-3">
                                    <div class="flex-1">
                                        <div class="relative">
                                            <input v-model="facebookToken" :type="showFacebookToken ? 'text' : 'password'" placeholder="User o Page Access Token" autocomplete="off"
                                                class="w-full rounded-xl border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-white focus:ring-blue-500 focus:border-blue-500 text-sm pr-10"
                                                :class="{ 'border-red-400 focus:border-red-500 focus:ring-red-500': facebookError }"
                                                @keyup.enter="connectFacebook" />
                                            <button type="button" @click="showFacebookToken = !showFacebookToken"
                                                class="absolute inset-y-0 right-0 flex items-center px-3 text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 transition"
                                                :aria-label="showFacebookToken ? 'Ocultar token' : 'Mostrar token'"
                                                :aria-pressed="showFacebookToken"
                                                :title="showFacebookToken ? 'Ocultar token' : 'Mostrar token'">
                                                <component :is="showFacebookToken ? EyeOff : Eye" class="w-4 h-4" />
                                            </button>
                                        </div>
                                        <p v-if="facebookError" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ facebookError }}</p>
                                    </div>
                                    <button @click="connectFacebook" :disabled="!facebookToken.trim()"
                                        class="shrink-0 px-5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed text-white text-sm font-medium transition flex items-center justify-center gap-1.5">
                                        <Facebook class="w-4 h-4" /> Conectar
                                    </button>
                                </div>
                            </div>
                        </div>
                        </Deferred>

                        <!-- Claves de IA (viven en /settings/keys) -->
                        <div v-if="can('edit empresa')" class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 p-6">
                            <div class="flex flex-col sm:flex-row sm:items-center gap-4">
                                <div class="p-2.5 rounded-xl bg-indigo-100 dark:bg-indigo-900/50 shrink-0">
                                    <Sparkles class="w-5 h-5 text-indigo-600 dark:text-indigo-400" />
                                </div>
                                <div class="flex-1 min-w-0">
                                    <h3 class="font-semibold text-gray-900 dark:text-white">Claves de IA</h3>
                                    <p class="text-sm text-gray-500 dark:text-gray-400">
                                        Las claves de Gemini y el modelo de la empresa se administran en Configuración → Claves de API.
                                    </p>
                                </div>
                                <button @click="router.get('/settings/keys')"
                                    class="shrink-0 px-4 py-2 rounded-xl border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700 text-sm font-medium transition flex items-center justify-center gap-2">
                                    <Key class="w-4 h-4" />
                                    Administrar claves
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </template>

            <!-- Sin empresa asignada -->
            <div v-else class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-12 text-center">
                <Building2 class="w-12 h-12 mx-auto text-gray-300 dark:text-gray-600 mb-4" />
                <p class="text-gray-500 dark:text-gray-400">No tienes una empresa asignada</p>
            </div>
        </div>

        <ConfirmDeleteModal
            :show="showDeleteModal"
            :title="deleteTarget?.type === 'channel' ? 'Eliminar canal' : deleteTarget?.type === 'group' ? 'Eliminar grupo de trabajo' : 'Eliminar empresa'"
            :message="deleteMessage"
            @close="deleteTarget = null"
            @confirm="executeDelete"
        />
    </AppLayout>
</template>

<style scoped>
.pop-enter-active { animation: pop-in .25s ease-out; }
.pop-leave-active { animation: pop-in .15s ease-in reverse; }
@keyframes pop-in {
    0% { transform: scale(0); opacity: 0; }
    70% { transform: scale(1.15); }
    100% { transform: scale(1); opacity: 1; }
}
</style>
