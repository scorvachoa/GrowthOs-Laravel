/**
 * Catálogo de avatares del perfil.
 *
 * Las claves (`key`) están validadas en el backend por `App\Support\Avatars`.
 *
 * Cada avatar puede tener dos representaciones:
 *  - `image`: SVG propio detectado en `resources/js/assets/avatars/<key>.svg`
 *    (p. ej. `lion.svg`). Vite lo procesa y le añade hash al compilar.
 *  - `emoji`: respaldo cuando aún no existe el SVG.
 *
 * Para cambiar el arte basta con dejar el archivo con el nombre de la clave;
 * no hace falta tocar este archivo. Ver el README de la carpeta de assets.
 */
const svgFiles = import.meta.glob('../assets/avatars/*.svg', {
    eager: true,
    import: 'default',
})

function svgFor(key) {
    const match = Object.entries(svgFiles).find(([path]) => path.endsWith(`/${key}.svg`))
    return match ? match[1] : null
}

const groups = [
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

export const avatarGroups = groups.map((group) => ({
    ...group,
    avatars: group.avatars.map((avatar) => ({
        ...avatar,
        image: svgFor(avatar.key),
    })),
}))

const avatarIndex = new Map(
    avatarGroups.flatMap((group) => group.avatars.map((avatar) => [avatar.key, { ...avatar, group: group.id }])),
)

/** Devuelve el avatar (con su grupo) o `null` cuando no hay uno elegido. */
export function findAvatar(key) {
    if (!key) return null
    return avatarIndex.get(key) ?? null
}
