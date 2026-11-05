import { computed, nextTick, ref, watch } from 'vue'
import { router } from '@inertiajs/vue3'

/**
 * Shared logic for the Facebook / Instagram messages inbox pages.
 *
 * The two pages only differ in colours and the send endpoint, so this
 * composable owns the state, Inertia reloads and send flow. Templates stay
 * per-platform for theming.
 *
 * @param {object} props  The page props (organization_id, conversations, thread, conversation_id).
 * @param {{ sendUrl: string }} options
 */
export function useMessagesInbox(props, { sendUrl }) {
    const search = ref('')
    const messageText = ref('')
    const sending = ref(false)
    const threadLoading = ref(false)
    const refreshing = ref(false)
    const mobileView = ref(props.conversation_id ? 'thread' : 'list')
    const messagesBox = ref(null)

    const convList = computed(() => props.conversations?.conversations ?? [])
    const convError = computed(() => props.conversations?.error ?? false)
    const threadMessages = computed(() => props.thread?.messages ?? [])
    const threadError = computed(() => props.thread?.error ?? false)

    const currentConv = computed(
        () => convList.value.find((c) => c.id === props.conversation_id) || null,
    )

    const filteredConvs = computed(() => {
        const q = search.value.trim().toLowerCase()
        if (!q) return convList.value
        return convList.value.filter(
            (c) =>
                (c.title || '').toLowerCase().includes(q) ||
                (c.snippet || '').toLowerCase().includes(q),
        )
    })

    watch(
        () => props.conversation_id,
        () => {
            mobileView.value = props.conversation_id ? 'thread' : 'list'
        },
    )

    watch(threadMessages, async () => {
        await nextTick()
        if (messagesBox.value) messagesBox.value.scrollTop = messagesBox.value.scrollHeight
    })

    function selectConversation(id) {
        if (threadLoading.value || id === props.conversation_id) return
        router.reload({
            only: ['thread', 'conversation_id'],
            data: { conversation: id },
            preserveState: true,
            preserveScroll: true,
            onStart: () => {
                threadLoading.value = true
            },
            onFinish: () => {
                threadLoading.value = false
            },
        })
    }

    function backToList() {
        mobileView.value = 'list'
    }

    function refresh() {
        router.reload({
            only: ['conversations', 'thread'],
            preserveState: true,
            preserveScroll: true,
            onStart: () => {
                refreshing.value = true
            },
            onFinish: () => {
                refreshing.value = false
            },
        })
    }

    function sendMessage() {
        const text = messageText.value.trim()
        if (!text || sending.value || !props.conversation_id || !props.organization_id) return

        router.post(
            sendUrl,
            {
                conversation_id: props.conversation_id,
                message: text,
                organization_id: props.organization_id,
            },
            {
                preserveState: true,
                preserveScroll: true,
                onStart: () => {
                    sending.value = true
                },
                onSuccess: () => {
                    messageText.value = ''
                    router.reload({ only: ['thread'], preserveState: true, preserveScroll: true })
                },
                onFinish: () => {
                    sending.value = false
                },
            },
        )
    }

    return {
        search,
        messageText,
        sending,
        threadLoading,
        refreshing,
        mobileView,
        messagesBox,
        convList,
        convError,
        threadMessages,
        threadError,
        currentConv,
        filteredConvs,
        selectConversation,
        backToList,
        refresh,
        sendMessage,
    }
}
