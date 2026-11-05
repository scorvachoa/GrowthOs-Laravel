import { computed, ref } from 'vue'
import { router, usePage } from '@inertiajs/vue3'

/**
 * Shared logic for the Facebook / Instagram comment inbox pages.
 *
 * The pages differ in theming, the hidden flag name (`is_hidden` vs `hidden`)
 * and whether likes are supported (Instagram only), all driven by options.
 *
 * @param {object} props  The page props (organization_id, comments, ...).
 * @param {{
 *   replyUrl: string,
 *   hideUrl: string,
 *   deleteUrl: string,
 *   hiddenField?: 'is_hidden' | 'hidden',
 *   likeUrl?: string|null,
 * }} options
 */
export function useCommentThreads(
    props,
    { replyUrl, hideUrl, deleteUrl, hiddenField = 'is_hidden', likeUrl = null },
) {
    const page = usePage()

    const filter = ref('all')
    const search = ref('')
    const hasActiveFilters = computed(
        () => Boolean(search.value.trim()) || filter.value !== 'all',
    )
    const clearFilters = () => {
        search.value = ''
        filter.value = 'all'
    }
    const replyingTo = ref(null)
    const replyText = ref('')
    const sending = ref(false)
    const refreshing = ref(false)

    const threads = computed(() => props.comments?.threads ?? [])
    const commentsError = computed(() => props.comments?.error ?? false)

    const visibleThreads = computed(() => {
        let list = threads.value

        if (filter.value === 'pending') list = list.filter((t) => !t.responded)
        if (filter.value === 'responded') list = list.filter((t) => t.responded)

        const q = search.value.trim().toLowerCase()
        if (q) {
            list = list.filter(
                (t) =>
                    (t.message || '').toLowerCase().includes(q) ||
                    (t.author || '').toLowerCase().includes(q),
            )
        }

        return list
    })

    const replyError = computed(() => page.props.errors?.message || null)

    const deleteTarget = ref(null)
    const moderatingId = ref(null)

    function toggleHide(thread) {
        if (!props.organization_id || moderatingId.value) return

        moderatingId.value = thread.id
        router.post(
            hideUrl,
            {
                comment_id: thread.id,
                hidden: !thread[hiddenField],
                organization_id: props.organization_id,
            },
            {
                preserveScroll: true,
                preserveState: true,
                onFinish: () => {
                    moderatingId.value = null
                },
            },
        )
    }

    function askDelete(thread) {
        deleteTarget.value = thread
    }

    function confirmDelete() {
        if (!deleteTarget.value || moderatingId.value) return

        const thread = deleteTarget.value
        moderatingId.value = thread.id
        router.post(
            deleteUrl,
            {
                comment_id: thread.id,
                organization_id: props.organization_id,
            },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    deleteTarget.value = null
                },
                onFinish: () => {
                    moderatingId.value = null
                },
            },
        )
    }

    function toggleReply(threadId) {
        replyingTo.value = replyingTo.value === threadId ? null : threadId
        replyText.value = ''
    }

    function submitReply(threadId) {
        const message = replyText.value.trim()
        if (!message || sending.value || !props.organization_id) return

        router.post(
            replyUrl,
            {
                comment_id: threadId,
                message,
                organization_id: props.organization_id,
            },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => {
                    sending.value = true
                },
                onSuccess: () => {
                    replyText.value = ''
                    replyingTo.value = null
                },
                onFinish: () => {
                    sending.value = false
                },
            },
        )
    }

    function refreshComments() {
        if (refreshing.value) return
        router.reload({
            only: ['comments'],
            preserveState: true,
            onStart: () => {
                refreshing.value = true
            },
            onFinish: () => {
                refreshing.value = false
            },
        })
    }

    // Likes — Instagram only (no-op when likeUrl is not provided).
    const likedMap = ref({})

    function isLiked(thread) {
        return !!likedMap.value[thread.id]
    }

    function toggleLike(thread) {
        if (!likeUrl || !props.organization_id || moderatingId.value) return

        const next = !isLiked(thread)
        moderatingId.value = thread.id
        router.post(
            likeUrl,
            {
                comment_id: thread.id,
                liked: next,
                organization_id: props.organization_id,
            },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    likedMap.value = { ...likedMap.value, [thread.id]: next }
                },
                onFinish: () => {
                    moderatingId.value = null
                },
            },
        )
    }

    return {
        filter,
        search,
        hasActiveFilters,
        clearFilters,
        replyingTo,
        replyText,
        sending,
        refreshing,
        threads,
        commentsError,
        visibleThreads,
        replyError,
        deleteTarget,
        moderatingId,
        toggleHide,
        askDelete,
        confirmDelete,
        toggleReply,
        submitReply,
        refreshComments,
        likedMap,
        isLiked,
        toggleLike,
    }
}
