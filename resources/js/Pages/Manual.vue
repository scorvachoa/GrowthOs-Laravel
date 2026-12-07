<script setup>
import { computed, ref, onMounted, onUnmounted } from 'vue'
import AppLayout from '@/Layouts/AppLayout.vue'
import PageHeader from '@/Components/UI/PageHeader.vue'
import {
    ArrowRight, Bell, BookOpen, Building2, CalendarDays, CreditCard,
    FileClock, Gauge, Instagram, LayoutDashboard, Lightbulb,
    Settings, Shield, Sparkles, Facebook, User, Users, UsersRound,
    Video, Youtube,
} from 'lucide-vue-next'

const activeSection = ref('')
const scrollContainer = ref(null)

const sections = [
    // Primeros pasos
    {
        id: 'dashboard',
        group: 'Primeros pasos',
        icon: LayoutDashboard,
        title: 'Panel',
        content: [
            'Resumen del rendimiento del equipo: tareas de video, tareas extra, tareas en progreso, publicadas y sesiones del día, más la actividad reciente.',
            'Cada bloque se muestra según tus permisos: si no tienes acceso a usuarios o reportes, esas tarjetas no aparecen y no dejan espacios vacíos.',
            'Incluye un gráfico de rendimiento del periodo, el desglose por estado y las tareas del día.',
            'Exportar PDF: genera un reporte del periodo desde el botón "Exportar PDF" (requiere permiso de reportes o de exportación de planificación).',
            'Resumen semanal con IA: un botón genera un análisis con Gemini (resumen general, lo que funcionó, atención requerida y próximos pasos). Se guarda en caché hasta el fin de semana.',
            'El resumen considera las sesiones de trabajo: si todas las sesiones de una tarea están completadas, la cuenta como "Completada" aunque su estado siga en Edición, y señala esos estados desactualizados.',
        ],
    },
    {
        id: 'notifications',
        group: 'Primeros pasos',
        icon: Bell,
        title: 'Notificaciones',
        content: [
            'La campana del topbar muestra las notificaciones sin leer y se actualiza cada 30 segundos.',
            'Cuando alguien comparte una tarea contigo recibes un aviso interno y un correo. Desde la notificación puedes aceptar o rechazar la tarea.',
            'La página /notifications tiene dos pestañas: Notificaciones (actividad y avisos) y Tareas compartidas (con su estado y acciones).',
            'Puedes buscar, marcar como leída una notificación, marcar todas como leídas o limpiar el historial.',
        ],
    },
    {
        id: 'profile',
        group: 'Primeros pasos',
        icon: User,
        title: 'Perfil y avatares',
        content: [
            'En /profile actualizas tu nombre, correo electrónico y contraseña. Si cambias el correo, deberás verificarlo de nuevo.',
            'Avatar: elige entre las ilustraciones disponibles en el selector; se usa en tu tarjeta de perfil y en el topbar.',
            'El tema claro u oscuro se cambia desde el topbar y se recuerda en el navegador.',
            'Tu empresa y tu grupo de trabajo los asigna un administrador; si necesitas un cambio, contáctalo.',
        ],
    },

    // Producción
    {
        id: 'planning',
        group: 'Producción',
        icon: CalendarDays,
        title: 'Planificación',
        content: [
            'Calendario mensual, semanal y vista de pendientes para tareas de video y tareas extra.',
            'Vista mensual: cada día muestra barras apiladas (indigo = tareas de video, ámbar = tareas extra) y los feriados en rojo.',
            'Vista semanal: grilla horaria con las tareas ubicadas según su hora de inicio y duración; las tareas superpuestas se muestran lado a lado.',
            'Arrastrar y soltar: mueve tareas entre días y bloques. El sistema valida que el día sea laborable y que el bloque esté libre; los días no laborables no aceptan tareas.',
            'Alcance del calendario: "Mi calendario", "Grupo" o "Toda la empresa". Solo Admin y Super Admin pueden ver los alcances de grupo y empresa.',
            'Búsqueda: escribe al menos dos caracteres para resaltar las fechas con coincidencias y saltar a la tarea.',
            'Sidebar del día: lista las tareas de video, las tareas extra y las sesiones, con acciones para editar, eliminar, cambiar de estado o abrir la tarea.',
            'Observaciones del día: nota privada por usuario y fecha. Ni siquiera un administrador puede leer la nota de otra persona.',
            'Sesión rápida: el botón "+ Sesión" pide fecha y bloque; si el bloque está ocupado se sugiere el primero libre. El idioma se hereda de la tarea.',
            'Chips de idioma: cada tarea y sesión muestra su idioma (ES, EN, PT...) en el calendario.',
            'Pendientes: mueve tareas que aún no están listas con el icono de reloj. En la vista de Pendientes puedes restaurarlas eligiendo fecha y bloque libre. La misma acción está en el detalle de la tarea, donde verás un aviso y un único botón "Restaurar" con un modal acotado de fecha y bloque.',
            'Compartir desde el sidebar: cada tarea tiene un icono para compartirla con otros usuarios como editor o lector.',
        ],
    },
    {
        id: 'tasks',
        group: 'Producción',
        icon: Video,
        title: 'Tareas de video',
        content: [
            'Cada tarea tiene una vista de detalle en /tasks/{id} con guion, copy, video embebido (YouTube o TikTok), sesiones de trabajo, traducciones, dependencias e historial de cambios.',
            'Estados: Pendiente, Guion listo, Edición, Revisión, Programado, Publicado y Cancelado. Programado y Publicado exigen el enlace del video (YouTube o TikTok) al crear o editar la tarea; el formulario marca el campo como obligatorio y el sistema rechaza el guardado sin URL.',
            'Vista previa: el video se muestra en un marco neutro (sin borde de color) y junto al título aparece la plataforma: rojo para YouTube / YouTube Shorts, morado para TikTok.',
            'Una tarea = un idioma: cada canal define sus idiomas en Empresa y al crear o editar eliges uno de ellos. Si cambias el canal, el idioma se ajusta a uno compatible.',
            'Sesiones de trabajo: registra el avance en uno o varios días con fecha, bloque horario, estado (en curso o completada) e idioma heredado.',
            'Dependencias: una tarea puede depender de otras. El selector "Depende de" sólo muestra tareas del mismo canal y del mismo idioma que la tarea (con la leyenda "Mostrando tareas de … · …") y avisa cuando no hay candidatas. Mientras sus dependencias no estén Publicadas o Canceladas, la tarea queda bloqueada y no puede pasar a Publicado. No se permiten ciclos y no se puede borrar una tarea de la que dependen otras.',
            'Traducir con DeepL: el botón "Traducir" abre un modal para elegir idioma, canal destino, fecha (se propone hoy) y bloque horario (solo se listan bloques libres). Crea una tarea nueva vinculada con título, guion y copy traducidos. Requiere permisos de planificación e IA y está limitado a 10 solicitudes por minuto.',
            'Traducir desde una tarea existente: al crear una tarea puedes desplegar el panel con el botón superior, buscar una tarea origen y rellenar el formulario con su contenido ya traducido, quedando enlazadas. El panel está plegado por defecto y no aparece al editar una tarea existente.',
            'Las tareas vinculadas por traducción se agrupan con un identificador común y se muestran en el detalle con badges Original/Actual.',
            'Desde el detalle puedes compartir la tarea, moverla a Pendientes, restaurarla o consultar su historial de cambios.',
        ],
    },
    {
        id: 'ideas',
        group: 'Producción',
        icon: Lightbulb,
        title: 'Ideas',
        content: [
            'Banco de ideas por canal: crea, edita, importa y exporta ideas en TXT.',
            'Cada idea tiene contenido, canal sugerido, etiquetas y prioridad, y se puede marcar como usada.',
            'Filtra por canal y estado, ordena el listado y usa la selección múltiple con edición en masa.',
            'Con los permisos "create ideas" y "generate ai" puedes generar ideas nuevas con inteligencia artificial.',
        ],
    },
    {
        id: 'ai-generator',
        group: 'Producción',
        icon: Sparkles,
        title: 'Generador IA',
        content: [
            'Genera ideas, guiones, copy y frases clave con Google Gemini. El modelo (por ejemplo Gemini 3.8 Flash, Gemini Flash Lite o Gemini 3.1 Pro) se elige en Claves de API: en la pestaña "Personal" para tus propias generaciones (o "Heredar de la empresa") y en "De la empresa" para todo el equipo. El guion está pensado para videos cortos de 45 a 60 segundos; el copy incluye título, descripción, CTA, hashtags y tags SEO.',
            'Si el modelo elegido ya no está disponible para tu clave o está saturado, el sistema reintenta automáticamente con el modelo de respaldo (Gemini Flash Lite por defecto), así que la generación no se corta. El catálogo incluye también los alias "última versión" y conserva los modelos 2.5 solo para claves antiguas.',
            'Las locuciones se generan con ElevenLabs.',
            'Claves de API (/settings/keys): una sola página con las claves de IA y de ElevenLabs y DeepL. Cada usuario puede guardar hasta 2 claves de IA propias (principal y respaldo) y credenciales personales de ElevenLabs y DeepL; la empresa administra las suyas. En la pestaña "Personal" se elige el modelo de IA de tus generaciones (o "Heredar de la empresa") y en "De la empresa" el que usa todo el equipo, cada uno con su botón "Guardar modelo". Las credenciales de YouTube y de la app de Meta se cargan en Empresa → Conexiones sociales. Las credenciales viven solo en la base de datos (cifradas): se usan primero las tuyas y después las de la empresa, y no hay respaldo en el .env; si no hay ninguna guardada, la función queda deshabilitada.',
            'Las claves se guardan cifradas: el panel solo muestra una pista (por ejemplo AIza…F3k2) y de dónde sale cada campo (tu clave, empresa o predeterminado). "Probar" comprueba la credencial contra el proveedor y "Desactivar" saca la clave de IA de la rotación sin borrarla.',
            'Los administradores cargan las credenciales de la empresa desde Configuración → Claves de API y, para YouTube y Meta, desde Empresa → Conexiones sociales. Gemini rota entre la clave principal y la de respaldo para evitar cortes por límite de uso; YouTube acepta el permiso "configure youtube".',
            'Puedes copiar cada resultado, exportar todo a TXT o enviarlo al planificador con "Usar en planificador".',
            'El historial de generaciones (/ai/history) guarda cada resultado y permite descargarlo, cargarlo de nuevo en el generador, usarlo en el planificador o eliminarlo.',
            'Los pasos del asistente se guardan por separado: puedes regenerar el copy sin repetir el guion.',
            'Cada generación se registra en la cuota mensual de tu empresa; si se alcanza el techo de seguridad, el sistema avisa y bloquea la solicitud.',
        ],
    },
    {
        id: 'reports',
        group: 'Producción',
        icon: FileClock,
        title: 'Reportes PDF',
        content: [
            'Exporta reportes diarios, semanales, mensuales o anuales desde el panel o desde Planificación.',
            'El PDF incluye tareas de video, sesiones, tareas extra, observaciones del día (con el autor cuando hay varias), canal de cada tarea y el enlace de YouTube.',
            'El logo y el color de la empresa se aplican automáticamente al documento.',
            'El historial de reportes (/report-history) guarda cada archivo con su tipo, fecha, filtros aplicados y opciones de descarga y eliminación.',
            'Los reportes son privados: cada usuario ve los suyos, y los administradores pueden ver los de toda la empresa según su permiso.',
        ],
    },

    // Redes sociales
    {
        id: 'youtube',
        group: 'Redes sociales',
        icon: Youtube,
        title: 'YouTube',
        content: [
            'Muestra los canales vinculados con sus estadísticas (suscriptores, videos y vistas) obtenidas con la API de YouTube Data v3.',
            'Gráfico de tendencia de publicaciones con soporte para modo oscuro y máximo de videos recientes configurable en Configuración.',
            'Bandeja de comentarios: revisa y responde los comentarios de los últimos 7 días de tus canales, con avatares.',
            'Auto-publicación: las tareas en estado Programado pasan a Publicado en cuanto el video está disponible en YouTube. La comprobación corre automáticamente cada 15 minutos.',
        ],
    },
    {
        id: 'facebook',
        group: 'Redes sociales',
        icon: Facebook,
        title: 'Facebook',
        content: [
            'Conexión: en Empresa → Conexiones sociales guardas la App ID/App Secret de Meta y pegas un token de usuario (se convierte en uno de 60 días) o un token de página (dura cerca de 1 hora). También puedes desconectar la página.',
            'Hub: información de la página, insights de 7, 28 o 90 días con comparación contra el periodo anterior, salud de publicación, top de publicaciones y el feed reciente con sus totales de interacción.',
            'Vista previa: al hacer clic en una publicación se abre una vista estilo Facebook con texto enlazado, imagen o video reproducible y contadores.',
            'Publicar: crea un post con mensaje y, opcionalmente, enlace o foto.',
            'Editar y eliminar: cada publicación del feed permite editar su mensaje o enlace y borrarla con confirmación. Ocultar una publicación propia no está permitido por la API de Meta.',
            'Comentarios: bandeja con filtros (todos / sin responder), respuesta como la página, ocultar o mostrar de nuevo y eliminar definitivamente.',
            'Mensajes: bandeja de Messenger con la lista de conversaciones, el hilo y envío de texto.',
            'Las acciones de escritura requieren permiso "edit empresa" y que el token tenga los permisos correspondientes (pages_manage_posts, pages_manage_engagement, pages_messaging).',
        ],
    },
    {
        id: 'instagram',
        group: 'Redes sociales',
        icon: Instagram,
        title: 'Instagram',
        content: [
            'Instagram usa la misma conexión de Facebook: la cuenta profesional se resuelve desde la página vinculada (instagram_business_account).',
            'Estados posibles: sin página de Facebook conectada, página sin cuenta de Instagram vinculada, o error de permisos de Meta. Cada estado muestra los pasos para resolverlo.',
            'Hub: datos de la cuenta, insights de 7, 28 o 90 días con comparación, grilla de medios recientes y top de publicaciones.',
            'Publicar: imagen, video o reel con caption opcional (video y reel se procesan antes de publicarse). Requiere el permiso instagram_content_publish.',
            'Eliminar: puedes borrar tus propias publicaciones desde la grilla. Editar el caption no está disponible en la API de Instagram.',
            'Comentarios: responder, ocultar, eliminar y dar me gusta a comentarios de tus últimos medios.',
            'Mensajes: bandeja de mensajes directos con la misma interfaz que Messenger. La función está marcada como "En implementación" porque Meta exige revisión de la app para el permiso instagram_manage_messages.',
        ],
    },

    // Equipo y empresa
    {
        id: 'users',
        group: 'Equipo y empresa',
        icon: Users,
        title: 'Usuarios',
        content: [
            'Alta, edición y baja de usuarios de la empresa. Al crear se define nombre, correo, contraseña, rol y grupo de trabajo.',
            'Cada usuario tiene un rol que determina sus permisos y pertenece a una sola empresa: solo ve los datos de esa empresa.',
            'Los Super Admin se listan en una sección aparte y solo otro Super Admin puede editarlos o eliminarlos.',
            'El registro público requiere un código de invitación generado desde Empresa → Invitaciones.',
            'Al completar el registro, el usuario recibe un correo de bienvenida con su rol asignado. Si el envío falla, el registro se completa igual.',
        ],
    },
    {
        id: 'roles',
        group: 'Equipo y empresa',
        icon: Shield,
        title: 'Roles y permisos',
        content: [
            'GrowthOS tiene 41 permisos agrupados en 12 módulos (dashboard, usuarios, roles, planificación, ideas, reportes, YouTube, Facebook, Instagram, IA, empresa y configuración).',
            'Roles por defecto por empresa: Admin (todos los permisos excepto la gestión de roles) y Employee (sin permisos hasta que se le asignen).',
            'El rol Super Admin es global (sin empresa) y tiene todos los permisos y el cambio entre empresas.',
            'Cada empresa administra sus propios roles: puedes crear, editar y eliminar roles y ajustar sus permisos uno por uno.',
            'Los permisos controlan el menú lateral, los botones de acción y las consultas: si no tienes permiso, la sección ni siquiera aparece.',
            'Los permisos de configuración son granulares: horario laboral, YouTube y dashboard/reportes.',
        ],
    },
    {
        id: 'groups',
        group: 'Equipo y empresa',
        icon: UsersRound,
        title: 'Grupos de trabajo',
        content: [
            'Un grupo de trabajo agrupa personas de la misma empresa (por ejemplo, un equipo de contenido o una sede).',
            'Cada usuario pertenece como máximo a un grupo; se asigna al crear o editar el usuario y también desde Empresa → Grupos.',
            'Las tareas heredan el grupo de quien las crea, salvo que un administrador indique otro grupo al crearlas o editarlas.',
            'El calendario puede filtrarse por grupo ("Grupo: nombre") para ver solo el trabajo de ese equipo.',
            'Al eliminar un grupo se limpian las referencias en usuarios y tareas, sin borrar esos registros.',
        ],
    },
    {
        id: 'company',
        group: 'Equipo y empresa',
        icon: Building2,
        title: 'Empresa',
        content: [
            'La ficha se organiza en pestañas: General (datos e invitaciones), Equipos, Conexiones y Canales. La pestaña activa queda en la URL (?tab=...) para poder compartir el enlace.',
            'Datos de la empresa: nombre, color primario y logo (se usan en el panel y en los PDF).',
            'Invitaciones: genera códigos para que nuevos usuarios se registren en tu empresa. Puedes copiarlos o anularlos.',
            'Equipos: crea, edita y elimina grupos de trabajo y asigna miembros.',
            'Conexiones: primero guarda las credenciales (API Key de YouTube y App ID/App Secret de Meta) y después conecta la página de Facebook. Sin las credenciales de Meta, el formulario de conexión queda bloqueado con un acceso directo a configuración. Instagram se resuelve a partir de esa misma página.',
            'Canales: agrega canales con nombre, color, identificador y URL de YouTube, y los idiomas que admite cada uno. La pestaña permanece bloqueada hasta que guardes la API Key de YouTube en Conexiones.',
            'Los Super Admin pueden entrar a cualquier empresa desde el topbar y volver al modo plataforma cuando terminan.',
        ],
    },

    // Administración
    {
        id: 'config',
        group: 'Administración',
        icon: Settings,
        title: 'Configuración',
        content: [
            'Preferencias del sistema por empresa. Cada bloque se muestra según tus permisos de configuración.',
            'Horario laboral: hora de inicio y fin de la jornada, horario de almuerzo (queda excluido de los bloques) y días laborables.',
            'Bloques de tiempo: activa bloques fijos de 1 a 4 horas o trabaja con horario libre. También puedes limitar cuántas tareas caben por bloque.',
            'YouTube: activa o desactiva el gráfico y elige cuántos videos recientes mostrar.',
            'Dashboard y reportes: define la vista por defecto del panel (semana, mes o año) y el alcance de reporte predeterminado.',
        ],
    },
    {
        id: 'platform',
        group: 'Administración',
        icon: Gauge,
        title: 'Plataforma (Super Admin)',
        content: [
            'El modo plataforma es exclusivo del Super Admin y se activa al no tener una empresa activa. Las rutas de empresa quedan bloqueadas en ese modo para no mezclar datos entre organizaciones.',
            'Panel global (/admin): totales de empresas, usuarios y tareas, uso de IA del mes, desglose por estado, empresas recientes y actividad reciente.',
            'Empresas (/admin/companies): listado con estado, plan, trial y uso del mes. La ficha muestra usuarios, actividad y los últimos eventos de suscripción, y permite entrar a la empresa.',
            'Suscripciones (/admin/subscriptions): resumen de empresas activas, en trial y sin acceso, filtros y la línea de tiempo del historial de cada cambio de estado.',
            'Auditoría (/admin/audit): registro global de actividad con filtros por texto, empresa, evento, canal de log y rango de fechas. Cada fila se expande para ver los cambios.',
            'Configuración (/admin/settings): nombre de la plataforma, correo de soporte, días de trial por defecto y modo y techo de las cuotas de IA.',
            'Suspender, reactivar y cambiar de plan se registran en el historial de suscripciones y en la auditoría, con una nota opcional.',
        ],
    },
    {
        id: 'subscription',
        group: 'Administración',
        icon: CreditCard,
        title: 'Suscripción y cuotas',
        content: [
            'Cada empresa tiene un estado: activa, en trial, suspendida o vencida. El plan y la fecha de fin de trial se definen desde la consola de plataforma.',
            'El vencimiento del trial se evalúa al navegar: si la fecha pasó, la empresa queda bloqueada sin esperar a ninguna tarea programada.',
            'Cuando una empresa está suspendida o vencida, sus usuarios ven la página de cuenta bloqueada. Quedan exentos el Super Admin, el cierre de sesión y las pantallas de perfil.',
            'Historial: cada alta, inicio o vencimiento de trial, cambio de plan, suspensión y reactivación queda registrado con su nota y responsable.',
            'Cuotas de IA: el uso se mide por empresa y por tipo de evento en el mes calendario. El techo de seguridad se aplica siempre y, en modo enforce, también los límites de plan.',
            'El modo de cuotas por defecto es "observar": se registra y se muestra el consumo, pero solo bloquea el techo de seguridad.',
        ],
    },
]

const generalTips = [
    'El menú lateral sigue el flujo de trabajo: Panel, Planificación, YouTube, Facebook, Instagram, Ideas, Generador IA, Historial, Usuarios, Roles, Empresa, Plataforma, Configuración y Manual. YouTube, Facebook e Instagram despliegan un submenú, y solo se abre un grupo a la vez.',
    'Búsqueda global con Ctrl+K (o ⌘K): encuentra tareas, ideas, usuarios y canales, y abre el resultado directamente en su sección.',
    'El topbar muestra la empresa activa (o el modo plataforma), el buscador, el tema claro/oscuro, las notificaciones y tu perfil. Los Super Admin cambian de empresa desde el nombre de la empresa.',
    'La marca del menú lateral (logo y nombre) es un acceso directo al Panel: lleva a /dashboard y, en modo plataforma del Super Admin, a /admin.',
    'Los permisos determinan qué secciones y acciones están disponibles. Si necesitas acceso a algo, contacta a un administrador de tu empresa.',
    'Todas las acciones importantes muestran un aviso de éxito o error en la parte superior. Las confirmaciones y alertas aparecen en modales del sistema con el botón "Entendido", siempre con tamaño acotado y scroll interno: ningún modal cubre toda la pantalla.',
    'El panel funciona en móvil: el menú se abre como panel lateral y las tablas se desplazan horizontalmente cuando no caben.',
]

const navGroups = computed(() => {
    const groups = []
    for (const section of sections) {
        let group = groups.find(g => g.title === section.group)
        if (!group) {
            group = { title: section.group, items: [] }
            groups.push(group)
        }
        group.items.push(section)
    }
    return groups
})

function scrollTo(id) {
    const el = document.getElementById(id)
    if (el && scrollContainer.value) {
        const containerTop = scrollContainer.value.getBoundingClientRect().top
        const elTop = el.getBoundingClientRect().top
        const offset = elTop - containerTop + scrollContainer.value.scrollTop - 16
        scrollContainer.value.scrollTo({ top: offset, behavior: 'smooth' })
    }
}

function handleScroll() {
    if (!scrollContainer.value) return
    const containerTop = scrollContainer.value.getBoundingClientRect().top
    const offsets = sections.map(s => {
        const el = document.getElementById(s.id)
        if (!el) return null
        const rect = el.getBoundingClientRect()
        const relativeTop = rect.top - containerTop
        return { id: s.id, top: relativeTop }
    }).filter(Boolean)

    const current = offsets.find(o => o.top > -50 && o.top < 250)
    if (current) {
        activeSection.value = current.id
    }
}

onMounted(() => {
    scrollContainer.value?.addEventListener('scroll', handleScroll, { passive: true })
    handleScroll()
})

onUnmounted(() => {
    scrollContainer.value?.removeEventListener('scroll', handleScroll)
})
</script>

<template>
    <AppLayout>
        <div class="flex flex-col h-[calc(100vh-8rem)] sm:h-[calc(100vh-9.5rem)] w-full">
            <PageHeader title="Manual de Usuario" subtitle="Guía completa de uso del sistema GrowthOS" :icon="BookOpen" class="mb-6 shrink-0" />

            <div class="flex flex-col lg:flex-row gap-4 lg:gap-8 flex-1 min-h-0 w-full">
                <!-- Índice de escritorio -->
                <nav class="hidden lg:block w-60 shrink-0" aria-label="Índice del manual">
                    <div class="sticky top-2 space-y-4 max-h-[calc(100vh-12rem)] overflow-y-auto hide-scrollbar pr-1">
                        <div v-for="group in navGroups" :key="group.title">
                            <p class="px-3 mb-1 text-[10px] font-semibold uppercase tracking-wider text-gray-400 dark:text-gray-500">
                                {{ group.title }}
                            </p>
                            <div class="space-y-0.5">
                                <button v-for="section in group.items" :key="section.id"
                                    @click="scrollTo(section.id)"
                                    class="w-full flex items-center gap-2 px-3 py-2 text-sm rounded-lg transition text-left"
                                    :class="activeSection === section.id
                                        ? 'bg-indigo-50 dark:bg-indigo-900/30 text-indigo-600 dark:text-indigo-400 font-medium'
                                        : 'text-gray-500 dark:text-gray-400 hover:bg-gray-100 dark:hover:bg-gray-700'">
                                    <component :is="section.icon" class="w-4 h-4 shrink-0" />
                                    <span class="truncate">{{ section.title }}</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </nav>

                <!-- Índice de móvil -->
                <div class="lg:hidden shrink-0">
                    <label for="manual-section" class="sr-only">Ir a una sección del manual</label>
                    <select id="manual-section" :value="activeSection || sections[0].id" @change="scrollTo($event.target.value)"
                        class="w-full rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white text-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <optgroup v-for="group in navGroups" :key="group.title" :label="group.title">
                            <option v-for="section in group.items" :key="section.id" :value="section.id">
                                {{ section.title }}
                            </option>
                        </optgroup>
                    </select>
                </div>

                <div ref="scrollContainer" class="flex-1 space-y-6 min-w-0 overflow-y-auto hide-scrollbar pr-1">
                    <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 p-5 sm:p-6">
                        <h2 class="text-lg font-bold text-gray-900 dark:text-white mb-3">Introducción</h2>
                        <p class="text-sm text-gray-600 dark:text-gray-400 leading-relaxed">
                            GrowthOS es un sistema de gestión de contenido para creadores de video y equipos de marketing.
                            Permite planificar, producir y dar seguimiento a los videos de principio a fin, con
                            inteligencia artificial para guiones y copy, bandejas de comentarios y mensajes de YouTube,
                            Facebook e Instagram, reportes en PDF y administración multi-empresa con planes, cuotas y
                            permisos por rol.
                        </p>
                    </div>

                    <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 p-5 sm:p-6">
                        <h2 class="text-lg font-bold text-gray-900 dark:text-white mb-3">Consejos generales</h2>
                        <ul class="space-y-2">
                            <li v-for="(tip, i) in generalTips" :key="i" class="flex items-start gap-2 text-sm text-gray-600 dark:text-gray-400">
                                <ArrowRight class="w-4 h-4 mt-0.5 text-indigo-500 shrink-0" />
                                <span>{{ tip }}</span>
                            </li>
                        </ul>
                    </div>

                    <div class="space-y-4">
                        <div v-for="section in sections" :key="section.id" :id="section.id"
                            class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 overflow-hidden scroll-mt-4">
                            <div class="flex items-center gap-3 px-5 sm:px-6 py-4 bg-gray-50 dark:bg-gray-800/80 border-b border-gray-200 dark:border-gray-700">
                                <component :is="section.icon" class="w-5 h-5 text-indigo-500 shrink-0" />
                                <h2 class="text-lg font-bold text-gray-900 dark:text-white">{{ section.title }}</h2>
                            </div>
                            <div class="px-5 sm:px-6 py-4 space-y-3">
                                <p v-for="(paragraph, pi) in section.content" :key="pi"
                                    class="text-sm text-gray-600 dark:text-gray-400 leading-relaxed"
                                    :class="{ 'ml-4 border-l-2 border-indigo-200 dark:border-indigo-800 pl-4': pi > 0 }">
                                    {{ paragraph }}
                                </p>
                            </div>
                        </div>
                    </div>

                    <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 p-6 text-center">
                        <p class="text-sm text-gray-500 dark:text-gray-400">
                            ¿Necesitas ayuda adicional? Contacta al administrador del sistema.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<style scoped>
.hide-scrollbar {
    -ms-overflow-style: none;
    scrollbar-width: none;
}
.hide-scrollbar::-webkit-scrollbar {
    display: none;
}
</style>
