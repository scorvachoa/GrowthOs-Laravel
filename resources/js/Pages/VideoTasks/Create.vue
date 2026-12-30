<script setup>
import AppLayout from '@/Layouts/AppLayout.vue'
import PageHeader from '@/Components/UI/PageHeader.vue'
import VideoTaskForm from './Components/VideoTaskForm.vue'
import { useForm, Link } from '@inertiajs/vue3'
import { provide } from 'vue'
import { ClipboardList } from 'lucide-vue-next'

const props = defineProps({
    prefilled: Object,
    statuses: Array,
    channels: Array,
    available_tasks: { type: Array, default: () => [] },
    available_work_groups: { type: Array, default: () => [] },
})

const form = useForm({
    task_date: props.prefilled?.task_date || '',
    time_range: props.prefilled?.time_range || '',
    title: '',
    script: '',
    copy: '',
    notes: '',
    translated_from_task_id: null,
    youtube_url: '',
    status: 'pending',
    channel_id: null,
    work_group_id: null,
    locale: 'es',
    shared_user_ids: [],
    shared_roles: [],
    depends_on_ids: [],
})

provide('taskForm', form)

const submit = () => {
    form.post('/tasks')
}
</script>

<template>
    <AppLayout>
        <div class="">
            <PageHeader title="Crear Tarea" :icon="ClipboardList" class="mb-6">
                <Link href="/planning" class="text-indigo-600 hover:text-indigo-700">Volver al calendario</Link>
            </PageHeader>
            <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-6">
                <VideoTaskForm :statuses="statuses" :channels="channels" :available-tasks="available_tasks"
                    :available-work-groups="available_work_groups" submit-label="Crear Tarea" @submit="submit" />
            </div>
        </div>
    </AppLayout>
</template>
