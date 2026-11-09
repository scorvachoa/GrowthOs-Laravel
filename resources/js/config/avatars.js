/**
 * Catálogo de avatares del perfil.
 *
 * Las claves (`key`) están validadas en el backend por `App\Support\Avatars`.
 * Cada avatar combina emoji + degradado para no depender de assets externos.
 */
export const avatarGroups = [
    {
        id: 'male',
        label: 'Masculinos',
        avatars: [
            { key: 'lion', label: 'León', emoji: '🦁', gradient: 'from-amber-400 to-orange-600' },
            { key: 'fox', label: 'Zorro', emoji: '🦊', gradient: 'from-orange-400 to-red-600' },
            { key: 'wolf', label: 'Lobo', emoji: '🐺', gradient: 'from-slate-400 to-slate-700' },
            { key: 'tiger', label: 'Tigre', emoji: '🐯', gradient: 'from-yellow-400 to-amber-600' },
            { key: 'eagle', label: 'Águila', emoji: '🦅', gradient: 'from-sky-400 to-blue-700' },
        ],
    },
    {
        id: 'female',
        label: 'Femeninos',
        avatars: [
            { key: 'butterfly', label: 'Mariposa', emoji: '🦋', gradient: 'from-fuchsia-400 to-purple-600' },
            { key: 'rabbit', label: 'Coneja', emoji: '🐰', gradient: 'from-pink-300 to-rose-500' },
            { key: 'cat', label: 'Gata', emoji: '🐱', gradient: 'from-rose-400 to-pink-600' },
            { key: 'unicorn', label: 'Unicornio', emoji: '🦄', gradient: 'from-violet-400 to-indigo-600' },
            { key: 'swan', label: 'Cisne', emoji: '🦢', gradient: 'from-cyan-300 to-teal-600' },
        ],
    },
]

const avatarIndex = new Map(
    avatarGroups.flatMap((group) => group.avatars.map((avatar) => [avatar.key, { ...avatar, group: group.id }])),
)

/** Devuelve el avatar (con su grupo) o `null` cuando no hay uno elegido. */
export function findAvatar(key) {
    if (!key) return null
    return avatarIndex.get(key) ?? null
}
