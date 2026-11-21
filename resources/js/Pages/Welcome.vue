<script setup>
import { Head, Link } from '@inertiajs/vue3'
import {
    Activity,
    BarChart3,
    Brain,
    Building2,
    CalendarDays,
    CheckCircle2,
    ChevronRight,
    Clock,
    CreditCard,
    Facebook,
    Gauge,
    Github,
    Instagram,
    Languages,
    Lightbulb,
    MessageSquare,
    Settings,
    Share2,
    Shield,
    Sparkles,
    TicketCheck,
    Users,
    Youtube,
    Zap,
} from 'lucide-vue-next'

const colorMap = {
    indigo: { bg: 'bg-indigo-500/20', hover: 'group-hover:bg-indigo-500/30', text: 'text-indigo-400' },
    purple: { bg: 'bg-purple-500/20', hover: 'group-hover:bg-purple-500/30', text: 'text-purple-400' },
    emerald: { bg: 'bg-emerald-500/20', hover: 'group-hover:bg-emerald-500/30', text: 'text-emerald-400' },
    amber: { bg: 'bg-amber-500/20', hover: 'group-hover:bg-amber-500/30', text: 'text-amber-400' },
    rose: { bg: 'bg-rose-500/20', hover: 'group-hover:bg-rose-500/30', text: 'text-rose-400' },
    cyan: { bg: 'bg-cyan-500/20', hover: 'group-hover:bg-cyan-500/30', text: 'text-cyan-400' },
    orange: { bg: 'bg-orange-500/20', hover: 'group-hover:bg-orange-500/30', text: 'text-orange-400' },
    teal: { bg: 'bg-teal-500/20', hover: 'group-hover:bg-teal-500/30', text: 'text-teal-400' },
    violet: { bg: 'bg-violet-500/20', hover: 'group-hover:bg-violet-500/30', text: 'text-violet-400' },
    blue: { bg: 'bg-blue-500/20', hover: 'group-hover:bg-blue-500/30', text: 'text-blue-400' },
}

const stats = [
    { value: '14', label: 'Módulos' },
    { value: '41', label: 'Permisos' },
    { value: '3', label: 'Redes sociales' },
    { value: 'IA', label: 'Integrada' },
]

const features = [
    {
        icon: CalendarDays,
        title: 'Planificación visual',
        description: 'Calendario mensual y semanal con arrastrar y soltar, bloques de tiempo configurables y búsqueda. Alterna entre tu calendario, el de tu grupo o toda la empresa.',
        color: 'indigo',
    },
    {
        icon: Sparkles,
        title: 'IA de contenido',
        description: 'Ideas, guiones, copy y frases clave con Gemini 3.8 Flash, más locuciones con ElevenLabs. Historial de generaciones y medición de uso por empresa.',
        color: 'emerald',
    },
    {
        icon: Youtube,
        title: 'Producción de video',
        description: 'Cada video avanza por guion, edición, revisión, programación y publicación. Dependencias entre tareas y auto-publicación cuando el video ya está en YouTube.',
        color: 'rose',
    },
    {
        icon: Lightbulb,
        title: 'Banco de ideas',
        description: 'Organiza ideas por canal, edita en masa, importa y exporta TXT y marca las que ya usaste. Filtros y orden para encontrar la siguiente idea rápido.',
        color: 'amber',
    },
    {
        icon: BarChart3,
        title: 'Panel y reportes',
        description: 'KPIs y gráficos de producción, exportación PDF con el logo de tu empresa y resumen semanal generado con IA, además del historial de reportes.',
        color: 'purple',
    },
    {
        icon: Share2,
        title: 'Trabajo en equipo',
        description: 'Comparte tareas con permisos de editor o lector, acepta o rechaza desde la campana de notificaciones y organiza a las personas en grupos de trabajo.',
        color: 'cyan',
    },
    {
        icon: Facebook,
        title: 'Facebook e Instagram',
        description: 'Publica, edita y borra posts en ambas redes, y revisa insights de 7, 28 o 90 días con comparación contra el periodo anterior.',
        color: 'blue',
    },
    {
        icon: MessageSquare,
        title: 'Bandejas unificadas',
        description: 'Responde comentarios de YouTube, Facebook e Instagram y mensajes de Messenger desde bandejas con filtros, ocultar y eliminar hilos.',
        color: 'teal',
    },
    {
        icon: Languages,
        title: 'Contenido multi-idioma',
        description: 'Canales con varios idiomas y una tarea por idioma. Traduce título, guion y copy con DeepL y crea tareas vinculadas por traducción.',
        color: 'orange',
    },
    {
        icon: Shield,
        title: 'Roles y permisos',
        description: '41 permisos en 12 módulos, roles Admin y Employee por empresa y datos aislados. Cada persona ve exactamente lo que su rol permite.',
        color: 'violet',
    },
    {
        icon: Clock,
        title: 'Tareas extra y sesiones',
        description: 'Registra reuniones y capacitaciones fuera del flujo, y divide un video en sesiones multi-día con su propio horario e idioma.',
        color: 'teal',
    },
    {
        icon: Gauge,
        title: 'Consola de plataforma',
        description: 'Super Admin con vista global: empresas, planes y trials, suspensión y reactivación, auditoría de actividad y configuración de la plataforma.',
        color: 'indigo',
    },
]

const steps = [
    {
        number: '01',
        title: 'Solicita tu acceso',
        description: 'El registro requiere un código de invitación. Al crear tu cuenta defines tu empresa, sus canales y sus idiomas.',
    },
    {
        number: '02',
        title: 'Planifica la producción',
        description: 'Arrastra tareas en el calendario, define bloques, dependencias y comparte el trabajo con tu equipo.',
    },
    {
        number: '03',
        title: 'Genera, traduce y publica',
        description: 'Usa la IA para guiones y copy, traduce con DeepL y gestiona la publicación y las conversaciones desde un solo lugar.',
    },
]

const workflow = [
    'Calendario con arrastrar y soltar, búsqueda y alcance por grupo o empresa',
    'Dependencias entre tareas: una tarea bloqueada no se publica hasta resolver sus bloqueantes',
    'Ideas, guiones, copy y frases clave con Gemini; locuciones con ElevenLabs',
    'Traducciones con DeepL que crean tareas vinculadas por idioma',
    'Compartir tareas con rol de editor o lector, con aviso interno y por correo',
    'Comentarios y mensajes de YouTube, Facebook e Instagram en bandejas dedicadas',
    'Reportes PDF con logo corporativo e historial descargable',
    'Cuotas de IA medidas por empresa, con techo de seguridad configurable',
]

const workflowCards = [
    { icon: CalendarDays, color: 'indigo', title: 'Lunes 15', subtitle: '3 tareas programadas' },
    { icon: Sparkles, color: 'emerald', title: 'Guion generado', subtitle: 'Gemini 3.8 Flash' },
    { icon: Languages, color: 'orange', title: 'Traducción lista', subtitle: 'DeepL · ES → EN' },
    { icon: Youtube, color: 'rose', title: 'Video publicado', subtitle: 'YouTube · Canal Principal' },
    { icon: Instagram, color: 'blue', title: 'Comentario respondido', subtitle: 'Instagram · bandeja unificada' },
]

const platformCards = [
    {
        icon: Building2,
        title: 'Empresas',
        description: 'Alta y ficha de cada empresa con usuarios, plan y uso del mes. Entra al contexto de una empresa o vuelve a la plataforma.',
    },
    {
        icon: CreditCard,
        title: 'Suscripciones',
        description: 'Planes y trials con vencimiento automático, suspensión y reactivación, e historial completo de cada cambio de estado.',
    },
    {
        icon: Activity,
        title: 'Auditoría',
        description: 'Registro global de actividad con filtros por empresa, evento, canal de log y rango de fechas.',
    },
    {
        icon: Settings,
        title: 'Configuración',
        description: 'Identidad de la plataforma, días de trial por defecto y modo y techo de las cuotas de IA.',
    },
]

const stack = [
    {
        icon: Zap,
        color: 'indigo',
        title: 'Laravel 12 + Vue 3',
        description: 'Backend Laravel con Inertia.js y Tailwind CSS: una SPA sin API REST duplicada.',
    },
    {
        icon: Brain,
        color: 'emerald',
        title: 'IA con rotación de claves',
        description: 'Gemini 3.8 Flash con varias API keys guardadas y cifradas en la base de datos, respaldo automático de modelo y ElevenLabs para locuciones y DeepL para traducciones.',
    },
    {
        icon: Shield,
        color: 'purple',
        title: 'Multi-empresa de verdad',
        description: '41 permisos, 3 roles por defecto y datos aislados por organización, con suscripciones y cuotas.',
    },
]
</script>

<template>
    <Head title="Gestión de contenido audiovisual">
        <meta name="description"
            content="GrowthOS centraliza la producción de contenido audiovisual: planificación visual, IA, YouTube, Facebook e Instagram, reportes y equipos." />
    </Head>

    <div class="min-h-screen bg-gradient-to-br from-gray-900 via-indigo-950 to-gray-900 overflow-x-hidden">
        <header class="fixed top-0 left-0 right-0 z-50 bg-gray-900/80 backdrop-blur-md border-b border-white/10">
            <div class="flex items-center justify-between gap-2 sm:gap-3 px-3 py-3 sm:px-6 sm:py-4 max-w-7xl mx-auto">
                <Link href="/" class="flex items-center gap-2 shrink-0" aria-label="GrowthOS, inicio">
                    <div class="w-8 h-8 rounded-lg bg-gradient-to-br from-indigo-500 to-purple-600 flex items-center justify-center text-white font-bold text-sm">
                        G
                    </div>
                    <span class="text-white font-bold text-sm sm:text-lg">GrowthOS</span>
                </Link>

                <nav class="flex items-center gap-1.5 sm:gap-2">
                    <a href="#features"
                        class="hidden md:inline-flex px-3 py-2 text-sm text-white/70 hover:text-white transition">
                        Módulos
                    </a>
                    <a href="#workflow"
                        class="hidden md:inline-flex px-3 py-2 text-sm text-white/70 hover:text-white transition">
                        Flujo
                    </a>
                    <a href="#platform"
                        class="hidden md:inline-flex px-3 py-2 text-sm text-white/70 hover:text-white transition">
                        Plataforma
                    </a>

                    <template v-if="$page.props.auth?.user">
                        <Link :href="route('dashboard')"
                            class="px-3 sm:px-4 py-2 rounded-lg bg-white/10 text-white text-xs sm:text-sm hover:bg-white/20 transition">
                            Ir al panel
                        </Link>
                    </template>
                    <template v-else>
                        <Link :href="route('login')"
                            class="px-2 sm:px-4 py-2 text-white/80 text-xs sm:text-sm hover:text-white transition">
                            Iniciar sesión
                        </Link>
                        <Link :href="route('register')"
                            class="px-2.5 sm:px-4 py-2 rounded-lg bg-indigo-600 text-white text-xs sm:text-sm font-medium hover:bg-indigo-500 transition">
                            Registrarse
                        </Link>
                    </template>
                </nav>
            </div>
        </header>

        <main class="max-w-7xl mx-auto px-4 sm:px-6">
            <!-- Hero -->
            <section class="pt-24 pb-16 sm:pt-32 sm:pb-20 text-center">
                <div class="inline-flex items-center gap-2 px-4 py-2 rounded-full bg-indigo-500/10 border border-indigo-500/20 text-indigo-300 text-xs sm:text-sm mb-6 sm:mb-8">
                    <Zap class="w-4 h-4 shrink-0" />
                    Plataforma de gestión de contenido audiovisual
                </div>

                <h1 class="text-4xl sm:text-5xl lg:text-7xl font-bold text-white leading-tight">
                    Gestiona tu
                    <span class="block bg-gradient-to-r from-indigo-400 via-purple-400 to-pink-400 bg-clip-text text-transparent">
                        producción de contenido
                    </span>
                </h1>

                <p class="mt-5 sm:mt-6 text-base sm:text-lg lg:text-xl text-gray-400 max-w-3xl mx-auto leading-relaxed">
                    Planifica, organiza y da seguimiento a tus videos, tareas e ideas.
                    Genera guiones con inteligencia artificial, publica y monitorea YouTube, Facebook e Instagram,
                    comparte tareas con tu equipo y exporta reportes detallados — todo en una sola plataforma.
                </p>

                <div class="mt-8 sm:mt-10 flex flex-col sm:flex-row items-stretch sm:items-center justify-center gap-3 sm:gap-4 max-w-md sm:max-w-none mx-auto">
                    <Link :href="route('register')"
                        class="px-6 sm:px-8 py-3.5 sm:py-4 rounded-xl bg-indigo-600 text-white font-semibold hover:bg-indigo-500 transition inline-flex items-center justify-center gap-2 shadow-lg shadow-indigo-600/25 text-base sm:text-lg">
                        Crear cuenta <ChevronRight class="w-5 h-5" />
                    </Link>
                    <a href="#features"
                        class="px-6 sm:px-8 py-3.5 sm:py-4 rounded-xl border border-white/20 text-white/80 font-medium hover:bg-white/5 transition text-base sm:text-lg text-center">
                        Conocer más
                    </a>
                </div>

                <p class="mt-4 text-xs sm:text-sm text-gray-500 flex items-center justify-center gap-1.5">
                    <TicketCheck class="w-4 h-4 shrink-0" />
                    El registro requiere código de invitación
                </p>

                <!-- Stats -->
                <div class="mt-12 sm:mt-16 grid grid-cols-2 sm:grid-cols-4 gap-6 max-w-3xl mx-auto">
                    <div v-for="stat in stats" :key="stat.label" class="text-center">
                        <div class="text-2xl sm:text-3xl font-bold text-white">{{ stat.value }}</div>
                        <div class="text-xs sm:text-sm text-gray-500 mt-1">{{ stat.label }}</div>
                    </div>
                </div>
            </section>

            <!-- Features -->
            <section id="features" class="py-14 sm:py-20 scroll-mt-24">
                <div class="text-center mb-10 sm:mb-16">
                    <h2 class="text-2xl sm:text-3xl lg:text-4xl font-bold text-white mb-4">Todo lo que necesitas</h2>
                    <p class="text-sm sm:text-base text-gray-400 max-w-2xl mx-auto">
                        Herramientas diseñadas para equipos de contenido que buscan eficiencia, organización y automatización.
                    </p>
                </div>

                <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4 sm:gap-6">
                    <div v-for="feature in features" :key="feature.title"
                        class="group p-5 sm:p-6 rounded-2xl bg-white/5 border border-white/10 hover:bg-white/10 transition-all duration-300 hover:border-white/20">
                        <div class="w-11 h-11 sm:w-12 sm:h-12 rounded-xl flex items-center justify-center mb-4 transition-colors"
                            :class="[colorMap[feature.color].bg, colorMap[feature.color].hover]">
                            <component :is="feature.icon" class="w-5 h-5 sm:w-6 sm:h-6" :class="colorMap[feature.color].text" />
                        </div>
                        <h3 class="text-white font-semibold text-base sm:text-lg mb-2">{{ feature.title }}</h3>
                        <p class="text-sm text-gray-400 leading-relaxed">{{ feature.description }}</p>
                    </div>
                </div>
            </section>

            <!-- How it works -->
            <section class="py-14 sm:py-20 border-t border-white/10">
                <div class="text-center mb-10 sm:mb-16">
                    <h2 class="text-2xl sm:text-3xl lg:text-4xl font-bold text-white mb-4">¿Cómo funciona?</h2>
                    <p class="text-sm sm:text-base text-gray-400 max-w-2xl mx-auto">
                        Tres pasos simples para empezar a gestionar tu contenido.
                    </p>
                </div>

                <div class="grid sm:grid-cols-3 gap-8 sm:gap-6">
                    <div v-for="step in steps" :key="step.number" class="text-center">
                        <div class="w-14 h-14 sm:w-16 sm:h-16 rounded-2xl bg-gradient-to-br from-indigo-500/20 to-purple-500/20 border border-white/10 flex items-center justify-center mx-auto mb-5 sm:mb-6">
                            <span class="text-xl sm:text-2xl font-bold bg-gradient-to-r from-indigo-400 to-purple-400 bg-clip-text text-transparent">
                                {{ step.number }}
                            </span>
                        </div>
                        <h3 class="text-white font-semibold text-base sm:text-lg mb-2">{{ step.title }}</h3>
                        <p class="text-sm text-gray-400 max-w-sm mx-auto">{{ step.description }}</p>
                    </div>
                </div>
            </section>

            <!-- Workflow -->
            <section id="workflow" class="py-14 sm:py-20 border-t border-white/10 scroll-mt-24">
                <div class="grid lg:grid-cols-2 gap-10 lg:gap-12 items-center">
                    <div>
                        <h2 class="text-2xl sm:text-3xl lg:text-4xl font-bold text-white mb-5 sm:mb-6">
                            Flujo de trabajo completo
                        </h2>
                        <p class="text-sm sm:text-base text-gray-400 mb-6 sm:mb-8 leading-relaxed">
                            Desde la captura de una idea hasta la publicación del video, GrowthOS te acompaña en cada paso:
                            genera scripts con IA, registra tareas extra, gestiona sesiones multi-día y exporta reportes.
                        </p>
                        <ul class="space-y-3 sm:space-y-4">
                            <li v-for="item in workflow" :key="item" class="flex items-start gap-3">
                                <CheckCircle2 class="w-5 h-5 text-emerald-400 mt-0.5 shrink-0" />
                                <span class="text-sm sm:text-base text-gray-300">{{ item }}</span>
                            </li>
                        </ul>
                    </div>

                    <div class="relative">
                        <div class="absolute inset-0 bg-gradient-to-r from-indigo-500/10 to-purple-500/10 rounded-3xl blur-3xl"></div>
                        <div class="relative bg-white/5 border border-white/10 rounded-3xl p-5 sm:p-8 backdrop-blur-sm">
                            <div class="space-y-3 sm:space-y-4">
                                <div v-for="card in workflowCards" :key="card.title"
                                    class="flex items-center gap-3 p-3 rounded-xl bg-white/5">
                                    <div class="w-10 h-10 rounded-lg flex items-center justify-center shrink-0"
                                        :class="colorMap[card.color].bg">
                                        <component :is="card.icon" class="w-5 h-5" :class="colorMap[card.color].text" />
                                    </div>
                                    <div class="min-w-0">
                                        <div class="text-white font-medium text-sm truncate">{{ card.title }}</div>
                                        <div class="text-gray-500 text-xs truncate">{{ card.subtitle }}</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Platform console -->
            <section id="platform" class="py-14 sm:py-20 border-t border-white/10 scroll-mt-24">
                <div class="text-center mb-10 sm:mb-14">
                    <div class="inline-flex items-center gap-2 px-4 py-2 rounded-full bg-white/5 border border-white/10 text-gray-400 text-xs sm:text-sm mb-5 sm:mb-6">
                        <Gauge class="w-4 h-4" />
                        Modo plataforma
                    </div>
                    <h2 class="text-2xl sm:text-3xl lg:text-4xl font-bold text-white mb-4">
                        Una consola para todas las empresas
                    </h2>
                    <p class="text-sm sm:text-base text-gray-400 max-w-2xl mx-auto">
                        El Super Admin administra el SaaS completo sin salir de GrowthOS: altas, planes, cobros pendientes
                        de estado, auditoría y ajustes globales.
                    </p>
                </div>

                <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-6">
                    <div v-for="card in platformCards" :key="card.title"
                        class="p-5 sm:p-6 rounded-2xl bg-white/5 border border-white/10 hover:bg-white/10 transition-colors">
                        <div class="w-10 h-10 rounded-xl bg-indigo-500/20 flex items-center justify-center mb-4">
                            <component :is="card.icon" class="w-5 h-5 text-indigo-400" />
                        </div>
                        <h3 class="text-white font-semibold mb-2">{{ card.title }}</h3>
                        <p class="text-sm text-gray-400 leading-relaxed">{{ card.description }}</p>
                    </div>
                </div>
            </section>

            <!-- CTA -->
            <section class="py-14 sm:py-20 text-center border-t border-white/10">
                <div class="max-w-2xl mx-auto">
                    <h2 class="text-2xl sm:text-3xl lg:text-4xl font-bold text-white mb-4">
                        ¿Listo para optimizar tu producción?
                    </h2>
                    <p class="text-sm sm:text-base text-gray-400 mb-7 sm:mb-8">
                        Únete a los equipos que ya gestionan su contenido de forma más eficiente con IA integrada.
                    </p>
                    <Link :href="route('register')"
                        class="px-6 sm:px-8 py-3.5 sm:py-4 rounded-xl bg-indigo-600 text-white font-semibold hover:bg-indigo-500 transition inline-flex items-center gap-2 shadow-lg shadow-indigo-600/25 text-base sm:text-lg">
                        Crear cuenta <ChevronRight class="w-5 h-5" />
                    </Link>
                </div>
            </section>

            <!-- About -->
            <section class="py-14 sm:py-20 border-t border-white/10">
                <div class="max-w-5xl mx-auto">
                    <div class="grid lg:grid-cols-2 gap-10 lg:gap-12 items-center">
                        <div>
                            <div class="inline-flex items-center gap-2 px-4 py-2 rounded-full bg-white/5 border border-white/10 text-gray-400 text-xs sm:text-sm mb-5 sm:mb-6">
                                <Github class="w-4 h-4" />
                                Código abierto
                            </div>
                            <h2 class="text-2xl sm:text-3xl lg:text-4xl font-bold text-white mb-5 sm:mb-6">¿Por qué GrowthOS?</h2>
                            <p class="text-sm sm:text-base text-gray-400 leading-relaxed mb-4 sm:mb-6">
                                GrowthOS nació de la necesidad de centralizar toda la producción de contenido audiovisual
                                en una sola plataforma. Como creadores, sabemos lo complicado que es gestionar múltiples
                                canales, coordinar equipos y mantener un flujo de trabajo eficiente.
                            </p>
                            <p class="text-sm sm:text-base text-gray-400 leading-relaxed mb-6 sm:mb-8">
                                La plataforma resuelve problemas reales: planificar de forma visual, generar scripts con IA,
                                traducir a varios idiomas, atender las conversaciones de cada red y medir la productividad
                                con reportes.
                            </p>
                            <div class="flex flex-wrap items-center gap-3 sm:gap-4">
                                <a href="https://github.com/scorvachoa/GrowthOs-Laravel" target="_blank" rel="noopener"
                                    class="px-5 sm:px-6 py-2.5 sm:py-3 rounded-xl bg-white/10 border border-white/20 text-white font-medium hover:bg-white/20 transition flex items-center gap-2 text-sm sm:text-base">
                                    <Github class="w-5 h-5" />
                                    Ver en GitHub
                                </a>
                                <Link :href="route('login')"
                                    class="px-5 sm:px-6 py-2.5 sm:py-3 rounded-xl border border-white/20 text-white/80 font-medium hover:bg-white/5 transition text-sm sm:text-base">
                                    Iniciar sesión
                                </Link>
                            </div>
                        </div>

                        <div class="relative">
                            <div class="absolute inset-0 bg-gradient-to-r from-indigo-500/10 to-purple-500/10 rounded-3xl blur-3xl"></div>
                            <div class="relative bg-white/5 border border-white/10 rounded-3xl p-5 sm:p-8 backdrop-blur-sm">
                                <div class="space-y-5 sm:space-y-6">
                                    <div v-for="item in stack" :key="item.title" class="flex items-start gap-3 sm:gap-4">
                                        <div class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0"
                                            :class="colorMap[item.color].bg">
                                            <component :is="item.icon" class="w-5 h-5" :class="colorMap[item.color].text" />
                                        </div>
                                        <div class="min-w-0">
                                            <h4 class="text-white font-semibold mb-1">{{ item.title }}</h4>
                                            <p class="text-sm text-gray-400">{{ item.description }}</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </main>

        <footer class="border-t border-white/10 py-8 px-4 text-center text-xs sm:text-sm text-gray-500">
            <p>GrowthOS &mdash; Plataforma de gestión de contenido audiovisual</p>
            <p class="mt-2 flex flex-wrap items-center justify-center gap-x-3 gap-y-1">
                <a href="https://github.com/scorvachoa/GrowthOs-Laravel" target="_blank" rel="noopener"
                    class="text-indigo-400 hover:text-indigo-300 transition">GitHub</a>
                <span class="text-white/20">&bull;</span>
                <span>Licencia MIT</span>
                <span class="text-white/20">&bull;</span>
                <span>Creado por
                    <a href="https://github.com/scorvachoa" target="_blank" rel="noopener"
                        class="text-indigo-400 hover:text-indigo-300 transition">scorvachoa</a>
                </span>
            </p>
        </footer>
    </div>
</template>
