<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import PageHeader from '@/Components/UI/PageHeader.vue'
import UserForm from './Components/UserForm.vue'
import UserPreview from './Components/UserPreview.vue'
import { useForm, Link } from '@inertiajs/vue3'
import { Pencil, ArrowLeft } from 'lucide-vue-next'

const props = defineProps({
    user: Object,
    roles: Array,
    work_groups: { type: Array, default: () => [] },
})

const form = useForm({
    name: props.user.name,
    email: props.user.email,
    password: '',
    role: props.user.role || '',
    work_group_id: props.user.work_group_id || '',
})

const submit = () => form.put(route('users.update', props.user.id))
</script>

<template>
    <AppLayout>
        <div class="space-y-6">
            <PageHeader title="Editar usuario" :subtitle="props.user.email" :icon="Pencil">
                <Link
                    href="/users"
                    class="inline-flex items-center gap-1 text-sm text-indigo-600 dark:text-indigo-400 hover:text-indigo-700 dark:hover:text-indigo-300"
                >
                    <ArrowLeft class="w-4 h-4" /> Volver
                </Link>
            </PageHeader>

            <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
                <UserForm
                    :form="form"
                    :roles="roles"
                    :work-groups="work_groups"
                    :user="props.user"
                    submit-label="Guardar cambios"
                    @submit="submit"
                />
                <UserPreview :form="form" :work-groups="work_groups" :user="props.user" />
            </div>
        </div>
    </AppLayout>
</template>
