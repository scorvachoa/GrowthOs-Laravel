import { computed, ref, watch } from 'vue'
import { router } from '@inertiajs/vue3'
import { useFormat } from '@/Composables/useFormat'

/**
 * Shared analytics for the Facebook / Instagram hub pages.
 *
 * Both hubs render the same dashboard around a content feed: an insights line
 * chart with a previous-period comparison, a publication-health card, a
 * weekday activity ranking and feed engagement totals. Only the metric names
 * (`views/engagements` vs `reach/impressions`), the date field of a feed item
 * and the chart palette differ, so everything is driven by options here while
 * the templates stay per-platform.
 *
 * @param {object} props  Page props (insights, days, …).
 * @param {{
 *   items: () => Array<object>,
 *   dateField: string,
 *   weekdayMetric: string,
 *   metrics: Array<{ key: string, label: string, color: string, rgb: string, alpha?: string|null }>,
 *   deltaKeys?: string[],
 * }} options
 */
export function useSocialHub(props, { items, dateField, weekdayMetric, metrics, deltaKeys = metrics.map((m) => m.key) }) {
    const { formatChartDate } = useFormat()

    const rangeDays = ref([7, 28, 90].includes(props.days) ? props.days : 28)
    const comparePrev = ref(true)

    watch(rangeDays, (value) => {
        router.reload({
            only: ['insights'],
            data: { days: value },
            preserveState: true,
            preserveScroll: true,
        })
    })

    const feedItems = computed(() => items() ?? [])
    const insightsReady = computed(
        () => props.insights?.available && (props.insights?.days?.length ?? 0) > 0,
    )

    const deltaInfo = (current, previous) => {
        if (previous === null || previous === undefined || previous === 0) return null
        const pct = Math.round(((current - previous) / previous) * 100)
        return { pct, up: pct >= 0 }
    }

    const deltas = computed(() => {
        const t = props.insights?.totals
        const p = props.insights?.previous_totals
        if (!t || !p) return {}

        return Object.fromEntries(deltaKeys.map((key) => [key, deltaInfo(t[key], p[key])]))
    })

    const engagementOf = (item) => (item.likes || 0) + (item.comments || 0)

    const topItems = computed(() =>
        [...feedItems.value]
            .sort((a, b) => engagementOf(b) - engagementOf(a))
            .slice(0, 3),
    )

    const rankOf = (id) => topItems.value.findIndex((i) => i.id === id)

    const lastItem = computed(() => feedItems.value[0] || null)

    const daysSinceLastPost = computed(() => {
        const iso = lastItem.value?.[dateField]
        if (!iso) return null
        const diff = Date.now() - new Date(iso).getTime()
        if (isNaN(diff)) return null
        return Math.max(0, Math.floor(diff / 86400000))
    })

    const postStreak = computed(() => {
        if (!lastItem.value?.[dateField]) return 0
        const dates = new Set()
        feedItems.value.forEach((item) => {
            if (!item[dateField]) return
            const d = new Date(item[dateField])
            if (!isNaN(d.getTime())) dates.add(`${d.getFullYear()}-${d.getMonth() + 1}-${d.getDate()}`)
        })
        const cur = new Date(lastItem.value[dateField])
        cur.setHours(12, 0, 0, 0)
        let streak = 0
        while (dates.has(`${cur.getFullYear()}-${cur.getMonth() + 1}-${cur.getDate()}`)) {
            streak++
            cur.setDate(cur.getDate() - 1)
        }
        return streak
    })

    const weekdayStats = computed(() => {
        const days = props.insights?.days
        if (!days || days.length < 14) return null
        const names = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado']
        const short = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb']
        const sums = Array(7).fill(0)
        const counts = Array(7).fill(0)
        days.forEach((d) => {
            const wd = new Date(d.date + 'T12:00:00').getDay()
            sums[wd] += d[weekdayMetric] || 0
            counts[wd]++
        })
        const avgs = sums.map((s, i) => (counts[i] ? s / counts[i] : 0))
        const max = Math.max(...avgs)
        if (max <= 0) return null
        const best = avgs.indexOf(max)
        return { short, avgs, max, best, bestName: names[best] }
    })

    const health = computed(() => {
        const d = daysSinceLastPost.value
        if (d === null) return { label: 'Sin publicaciones', tone: 'gray' }
        if (d <= 1) return { label: 'Al día', tone: 'green' }
        if (d <= 3) return { label: `${d} días sin publicar`, tone: 'amber' }
        return { label: `${d} días sin publicar`, tone: 'red' }
    })

    const thisMonthCount = computed(() => {
        const now = new Date()
        return feedItems.value.filter((item) => {
            const d = item[dateField] ? new Date(item[dateField]) : null
            return (
                d &&
                !isNaN(d.getTime()) &&
                d.getMonth() === now.getMonth() &&
                d.getFullYear() === now.getFullYear()
            )
        }).length
    })

    const feedTotals = computed(() => {
        const t = { likes: 0, comments: 0 }
        feedItems.value.forEach((item) => {
            t.likes += item.likes || 0
            t.comments += item.comments || 0
        })
        return t
    })

    const avgEngagement = computed(() => {
        if (!feedItems.value.length) return 0
        return Math.round(
            (feedTotals.value.likes + feedTotals.value.comments) / feedItems.value.length,
        )
    })

    const chartData = computed(() => {
        const days = props.insights?.days
        if (!days || days.length < 2) return null
        const isDark = document.documentElement.classList.contains('dark')

        const datasets = metrics.map((m) => ({
            label: m.label,
            data: days.map((d) => d[m.key]),
            fill: Boolean(m.alpha),
            borderColor: m.color,
            backgroundColor: m.alpha ? `rgba(${m.rgb},${m.alpha})` : 'transparent',
            tension: 0.35,
            pointRadius: 3,
            pointHoverRadius: 6,
            pointBackgroundColor: m.color,
            pointBorderColor: isDark ? '#1f2937' : '#ffffff',
            pointBorderWidth: 2,
            borderWidth: 2.5,
        }))

        const prev = props.insights?.previous_days

        if (comparePrev.value && prev && prev.length) {
            const offset = days.length - prev.length
            const align = (key) =>
                days.map((_, i) => {
                    const j = i - offset
                    return j >= 0 && j < prev.length ? prev[j][key] : null
                })

            // Dashed reference lines only for the filled series, matching the
            // original per-platform charts.
            metrics
                .filter((m) => m.alpha)
                .forEach((m) => {
                    datasets.push({
                        label: `${m.label} (periodo anterior)`,
                        data: align(m.key),
                        fill: false,
                        borderColor: `rgba(${m.rgb},0.4)`,
                        backgroundColor: 'transparent',
                        borderDash: [5, 4],
                        tension: 0.35,
                        pointRadius: 0,
                        pointHoverRadius: 4,
                        borderWidth: 1.5,
                    })
                })
        }

        return {
            labels: days.map((d) => formatChartDate(d.date)),
            datasets,
        }
    })

    const chartOptions = computed(() => {
        const isDark = document.documentElement.classList.contains('dark')
        const gridColor = isDark ? 'rgba(75,85,99,0.3)' : 'rgba(226,232,240,0.8)'
        const tickColor = isDark ? '#6b7280' : '#9ca3af'

        return {
            responsive: true,
            maintainAspectRatio: false,
            animation: { duration: 600 },
            interaction: { intersect: false, mode: 'index' },
            plugins: {
                tooltip: {
                    enabled: true,
                    backgroundColor: isDark ? '#111827' : '#1f2937',
                    titleFont: { size: 12, weight: '600' },
                    bodyFont: { size: 11 },
                    padding: 12,
                    cornerRadius: 8,
                    borderColor: isDark ? 'rgba(75,85,99,0.5)' : 'rgba(255,255,255,0.1)',
                    borderWidth: 1,
                    displayColors: false,
                },
                legend: {
                    display: true,
                    position: 'top',
                    align: 'end',
                    labels: {
                        color: tickColor,
                        usePointStyle: true,
                        pointStyle: 'circle',
                        boxWidth: 8,
                        font: { size: 11 },
                    },
                },
            },
            scales: {
                x: {
                    grid: { display: false },
                    ticks: { color: tickColor, font: { size: 10 }, maxTicksLimit: 10 },
                },
                y: {
                    grid: { color: gridColor },
                    border: { display: false },
                    ticks: {
                        color: tickColor,
                        font: { size: 10 },
                        padding: 4,
                        callback: (v) => {
                            if (v >= 1000000) return (v / 1000000).toFixed(1) + 'M'
                            if (v >= 1000) return (v / 1000).toFixed(1) + 'K'
                            return v
                        },
                    },
                },
            },
        }
    })

    return {
        rangeDays,
        comparePrev,
        insightsReady,
        deltas,
        items: feedItems,
        topItems,
        rankOf,
        lastItem,
        daysSinceLastPost,
        postStreak,
        weekdayStats,
        health,
        thisMonthCount,
        feedTotals,
        avgEngagement,
        chartData,
        chartOptions,
    }
}
