/**
 * Catálogo de avatares del perfil.
 *
 * El catálogo se arma solo a partir de los SVG que existan en
 * `resources/js/assets/avatars/`. El nombre del archivo se usa como clave:
 *
 *   actor-chaplin-comedy-svgrepo-com.svg → clave `actor-chaplin-comedy`
 *                                          etiqueta «Actor Chaplin Comedy»
 *
 * El sufijo `-svgrepo-com` se elimina y el resto se normaliza a slug. No hay
 * agrupaciones ni listas fijas: si agregas un archivo, aparece al compilar.
 * Sólo si la carpeta está vacía se usan los emojis de respaldo.
 */
const svgFiles = import.meta.glob('../assets/avatars/*.svg', {
    eager: true,
    import: 'default',
})

const SVGREPO_SUFFIX = /-svgrepo-com$/i

const gradients = [
    'from-amber-400 to-orange-600',
    'from-orange-400 to-red-600',
    'from-slate-400 to-slate-700',
    'from-yellow-400 to-amber-600',
    'from-sky-400 to-blue-700',
    'from-fuchsia-400 to-purple-600',
    'from-pink-300 to-rose-500',
    'from-rose-400 to-pink-600',
    'from-violet-400 to-indigo-600',
    'from-cyan-300 to-teal-600',
]

function slugify(value) {
    return value
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '')
}

function humanize(key) {
    return key
        .split('-')
        .filter(Boolean)
        .map((word) => word.charAt(0).toUpperCase() + word.slice(1))
        .join(' ')
}

/** Degradado estable por clave (misma clave → mismo color). */
function gradientFor(key) {
    let hash = 0
    for (let index = 0; index < key.length; index += 1) {
        hash = (hash * 31 + key.charCodeAt(index)) >>> 0
    }
    return gradients[hash % gradients.length]
}

function fromSvgFiles() {
    const found = new Map()

    for (const [path, image] of Object.entries(svgFiles)) {
        const file = path.split('/').pop().replace(/\.svg$/i, '')
        const key = slugify(file.replace(SVGREPO_SUFFIX, ''))
        if (!key) continue

        found.set(key, {
            key,
            label: humanize(key),
            image,
            gradient: gradientFor(key),
        })
    }

    return [...found.values()].sort((a, b) => a.label.localeCompare(b.label, 'es'))
}

/** Respaldo mientras la carpeta de SVG está vacía. */
const emojiAvatars = [
    { key: 'lion', label: 'León', emoji: '🦁', gradient: 'from-amber-400 to-orange-600' },
    { key: 'fox', label: 'Zorro', emoji: '🦊', gradient: 'from-orange-400 to-red-600' },
    { key: 'wolf', label: 'Lobo', emoji: '🐺', gradient: 'from-slate-400 to-slate-700' },
    { key: 'tiger', label: 'Tigre', emoji: '🐯', gradient: 'from-yellow-400 to-amber-600' },
    { key: 'eagle', label: 'Águila', emoji: '🦅', gradient: 'from-sky-400 to-blue-700' },
    { key: 'butterfly', label: 'Mariposa', emoji: '🦋', gradient: 'from-fuchsia-400 to-purple-600' },
    { key: 'rabbit', label: 'Coneja', emoji: '🐰', gradient: 'from-pink-300 to-rose-500' },
    { key: 'cat', label: 'Gata', emoji: '🐱', gradient: 'from-rose-400 to-pink-600' },
    { key: 'unicorn', label: 'Unicornio', emoji: '🦄', gradient: 'from-violet-400 to-indigo-600' },
    { key: 'swan', label: 'Cisne', emoji: '🦢', gradient: 'from-cyan-300 to-teal-600' },
].map((avatar) => ({ ...avatar, image: null }))

const withSvg = fromSvgFiles()

/** Opciones activas: los SVG encontrados o, si no hay, los emojis de respaldo. */
export const avatarOptions = withSvg.length ? withSvg : emojiAvatars

const avatarIndex = new Map(avatarOptions.map((avatar) => [avatar.key, avatar]))

/** Devuelve el avatar elegido o `null` cuando no hay uno (o ya no existe). */
export function findAvatar(key) {
    if (!key) return null
    return avatarIndex.get(key) ?? null
}
