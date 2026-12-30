# GrowthOS

GrowthOS es una plataforma SaaS interna para gestión de contenido audiovisual, construida con **Laravel 12**, **Vue 3** e **Inertia.js**. Incluye autenticación, RBAC con 41 permisos, planificación semanal de tareas de video con sesiones de trabajo multi-día, módulo de ideas (con paginación, filtros, selección múltiple y edición en masa), historial de cambios por tarea, modelo **una tarea por idioma** (cada canal admite uno o varios idiomas y cada tarea elige el suyo) con traducción de tareas a través de tareas vinculadas usando DeepL, reportes PDF con logo/color corporativo, dashboard con KPIs reales y resumen semanal generado con IA que analiza la semana considerando las sesiones de trabajo, generación de contenido con IA (Gemini + ElevenLabs), interfaz 100 % en español latino, e integración con YouTube API.

> **Repositorio:** [https://github.com/scorvachoa/GrowthOs-Laravel](https://github.com/scorvachoa/GrowthOs-Laravel)

---

## Inicio rápido

### Opción 1 — Sin consolas (recomendado)

Haz doble clic en `GrowthOS.vbs`. El script verificará si MySQL está corriendo, iniciará Laragon si es necesario, luego arrancará el servidor PHP, Vite y abrirá el navegador automáticamente.

### Opción 2 — Composer

```bash
composer dev
```

Levanta servidor Laravel, cola, logs (Pail) y Vite en paralelo.

### Opción 3 — Dos terminales

```bash
# Terminal 1
php artisan serve

# Terminal 2
npm run dev
```

## Stack tecnológico

### Backend
| Tecnología | Uso |
|------------|-----|
| PHP 8.3+ | Runtime |
| Laravel 12 | Framework |
| MySQL | Base de datos |
| [Spatie Laravel Permission](https://github.com/spatie/laravel-permission) | Roles y permisos |
| [Spatie Activity Log](https://github.com/spatie/laravel-activitylog) | Auditoría de cambios en usuarios y video tareas |
| Inertia Laravel 2 | SPA server-driven |

### Frontend
| Tecnología | Uso |
|------------|-----|
| Vue 3 | UI reactiva |
| Inertia.js 2 | Navegación SPA sin API REST propia |
| Tailwind CSS 3 | Estilos |
| Vite 6 | Bundler |
| Ziggy | Rutas Laravel en JavaScript |
| Lucide Vue | Iconos del sidebar |

### Entorno de desarrollo recomendado
- Windows + [Laragon](https://laragon.org/)
- Composer
- Node.js 18+ y npm

---

## Módulos implementados

| Módulo | Ruta | Permiso requerido |
|--------|------|-------------------|
| Dashboard | `/dashboard` | `view dashboard` |
| Búsqueda global (Ctrl+K) | `/search` (JSON) | Filtrada por permisos en el controlador |
| Usuarios (ver) | `/users` | `view users` |
| Usuarios (crear) | `/users/create` | `create users` |
| Usuarios (editar) | `/users/{id}/edit` | `edit users` |
| Usuarios (eliminar) | — | `delete users` |
| Roles (ver) | `/roles` | `view roles` |
| Roles (crear) | `/roles/create` | `create roles` |
| Roles (editar) | `/roles/{id}/edit` | `edit roles` |
| Roles (eliminar) | — | `delete roles` |
| Planificación (ver) | `/planning` | `view planning` |
| Planificación (crear) | — | `create planning` |
| Planificación (editar) | — | `edit planning` |
| Planificación (eliminar) | — | `delete planning` |
| Planificación (exportar PDF) | — | `export planning` |
| Planificación (tareas pendientes) | `/planning` (vista Pendientes) | `view planning` |
| Tareas extra (ver) | — | `view extra tasks` |
| Tareas extra (crear) | — | `create extra tasks` |
| Tareas extra (editar) | — | `edit extra tasks` |
| Tareas extra (eliminar) | — | `delete extra tasks` |
| Ideas (ver) | `/ideas` | `view ideas` |
| Ideas (crear) | — | `create ideas` |
| Ideas (editar) | — | `edit ideas` |
| Ideas (eliminar) | — | `delete ideas` |
| Ideas (importar/exportar) | — | `import ideas`, `export ideas` |
| Compartir tareas | — | `edit planning` |
| Tareas de video (detalle) | `/tasks/{id}` | `view planning` |
| Tareas pendientes (ver) | `/tasks/pending` | `view planning` |
| Mover a pendientes / Restaurar | `/tasks/{id}` | `edit planning` |
| Sesiones de trabajo (crear/editar) | — | `edit planning` |
| Sesiones de trabajo (eliminar) | — | `delete planning` |
| Traducción DeepL | `/tasks/translate` | `generate ai` (10 req/min) |
| Traducir tarea (crea hermana) | `/tasks/{id}/translate` | `create planning` + `generate ai` (10 req/min) |
| Traducir contenido (rellena form) | `/tasks/{id}/translate-content` | `create planning` + `generate ai` (10 req/min) |
| Candidatas a traducir | `/tasks/translate-candidates` | `view planning` |
| Reportes PDF (ver) | `/dashboard`, `/planning` | `view reports` |
| Reportes PDF (exportar) | — | `download reports` |
| Historial de reportes (ver) | `/report-history` | `view reports` |
| Historial de reportes (descargar) | — | `download reports` |
| YouTube (canales + API stats) | `/youtube` | `view youtube` |
| Facebook (hub) | `/facebook` | `view facebook` |
| Facebook comentarios | `/facebook/comments` | `view facebook comments` |
| Facebook mensajes | `/facebook/messages` | `view facebook messages` |
| Instagram (hub) | `/instagram` | `view instagram` |
| Instagram comentarios | `/instagram/comments` | `view instagram comments` |
| Instagram mensajes | `/instagram/messages` | `view instagram messages` |
| Redes sociales (publicar/responder/editar) | — | `edit empresa` |
| Empresa (editar) | `/company` | `edit empresa` |
| Grupos de trabajo (ver) | `/company` | `view empresa` |
| Grupos de trabajo (CRUD/asignar) | `/company/groups` | `edit empresa` |
| Canales (CRUD) | — | `create channels`, `edit channels`, `delete channels` |
| AI Generator | `/ai` | `view ai` |
| AI Generar contenido | `/ai` | `generate ai` |
| AI Historial (ver) | `/ai/history` | `view ai history` |
| AI Historial (descargar) | — | `download ai` |
| Perfil | `/profile` | Usuario autenticado |
| Manual | `/manual` | Todos los autenticados |

### Autenticación (Laravel Breeze + Inertia)
- Login / Logout
- Registro
- Recuperación de contraseña
- Verificación de email (rutas preparadas)
- Correo de bienvenida al completar el registro, con el rol asignado (sólo email; se envía en la misma request y un fallo de SMTP no rompe el registro)

### RBAC
Roles por defecto tras `db:seed`:

| Rol | Alcance | Permisos |
|-----|---------|----------|
| **Super Admin** | Global (sin empresa fija) | Todos + puede cambiar de empresa |
| **Admin** | Por empresa | Todos excepto gestión de roles |
| **Employee** | Por empresa | Ninguno por defecto (asignable) |

Permisos del sistema (41 en total, agrupados por módulo):

```
Dashboard:       view dashboard
Usuarios:        view users, create users, edit users, delete users
Roles:           view roles, create roles, edit roles, delete roles
Planificación:   view planning, create planning, edit planning, delete planning, export planning
Ideas:           view ideas, create ideas, edit ideas, delete ideas, import ideas, export ideas
Reportes:        view reports, download reports, delete reports
YouTube:         view youtube
Facebook:        view facebook, view facebook comments, view facebook messages
Instagram:       view instagram, view instagram comments, view instagram messages
IA:              generate ai, view ai history, download ai
Empresa:         view empresa, create empresa, edit empresa, delete empresa
Configuración:   view configuracion, configure work hours, configure youtube, configure dashboard
```

### CRUD de usuarios
- Listado paginado con búsqueda en tiempo real
- Crear, editar y eliminar
- Asignación de rol
- Validación vía Form Requests
- Capa de servicio (`UserService`)
- Policy basada en permisos (`UserPolicy`)
- Solo Super Admin puede editar/eliminar a otros Super Admins (bloqueado en Policy y en UI)

### Roles y permisos
- CRUD de roles
- Sincronización de permisos por rol
- Protección de rutas con middleware `can:*`

### Grupos de trabajo y alcances del calendario
- Cada empresa puede tener **uno o muchos grupos de trabajo** (áreas) en `work_groups`; cada usuario pertenece como máximo a uno (`users.work_group_id`, nullable).
- Los grupos se administran dentro de **Empresa** (`/company`): crear/editar/eliminar con color y descripción, y asignar miembros desde la tabla de usuarios. Reutiliza los permisos `view empresa` / `edit empresa` (no hay permisos nuevos).
- Las tareas de video y las tareas extra guardan su propio `work_group_id`. Si se envía `null`, el trait `InheritsCreatorWorkGroup` hereda el grupo del creador; un manager (Super Admin/Admin) puede reasignarlo desde el formulario de tarea.
- **Alcances del calendario** (`scope=mine|group|global`): `mine` = tareas propias + compartidas aceptadas, `group` = tareas del grupo seleccionado, `global` = toda la empresa. Sólo managers pueden pedir `group`/`global` (un Employee se fuerza a `mine` en el backend); el default es `global` para Admin y `mine` para Employee.
- El alcance se aplica a las tareas y el selector muestra "Mi calendario / Grupo: X / Toda la empresa". Las notas de día (`DayObservation`) y el contador de pendientes quedan fuera del alcance.

### Traducción multi-idioma (DeepL)
- **Una tarea = un idioma**: cada canal puede tener **uno o varios idiomas** (chips en Empresa, `channels.locales` JSON) y cada tarea guarda su propio idioma en `video_tasks.locale`, elegido entre los idiomas de su canal (selector "Idioma" en el editor).
- Botón **"Traducir"** en el detalle de tarea: modal con idioma, canal destino (filtrado por idioma), fecha y bloque; crea una tarea hermana con título/guion/copy traducidos por DeepL (`status: pending`, sin URL ni frases clave) y queda vinculada a la original.
- En el formulario de crear tarea, sección **"Traducir desde una tarea existente"** (detrás de un botón desplegable, plegada por defecto y disponible **sólo al crear**): busca una tarea origen (`GET /tasks/translate-candidates`), la selecciona y con `POST /tasks/{id}/translate-content` rellena título/guion/copy ya traducidos; guarda `translated_from_task_id` en el nuevo registro.
- Vinculación: columnas `video_tasks.translation_group_id` (agrupa la familia) y `translated_from_task_id` (origen). El detalle de tarea muestra **"Tareas vinculadas por traducción"** (`translation_history`) con badges Original/Actual.
- La tabla `video_task_translations` fue eliminada; las traducciones existentes se explotaron a tareas nuevas en la migración (asignando sus sesiones a la tarea creada).
- Columna `locales` en canales (`channels.locales`, JSON, default `["es"]`), columna `video_tasks.locale` (default `es`) e idioma heredado a las sesiones de trabajo.
- Endpoints: `POST /tasks/translate` (rellena campos, `generate ai` + 10 req/min), `POST /tasks/{id}/translate` y `POST /tasks/{id}/translate-content` (con `create planning` + `generate ai` + throttle), `GET /tasks/translate-candidates` (`view planning`); requiere la clave de DeepL guardada en `/settings/keys`.
- El canal destino debe soportar el idioma seleccionado (422 si no coincide); al guardar la tarea, `locale` debe pertenecer a `channel.locales`; se mantiene la regla global de bloque ocupado.

### Resumen semanal con IA (session-aware)
- Botón en el Dashboard: genera un análisis con Gemini en 4 bloques (RESUMEN GENERAL, LO QUE FUNCIONÓ, ATENCIÓN REQUERIDA, PROXIMOS PASOS), cacheado por semana y organización.
- El análisis considera las **sesiones de trabajo**: una tarea con todas sus sesiones completadas cuenta como "Completado" aunque su estado siga en "Edición"; cada fila incluye `estado_tarea` y `sesiones x/y completadas`.
- La IA señala en ATENCIÓN REQUERIDA los estados desactualizados para que el equipo los actualice.

### PDF - Reportes
- Observaciones por día con subtítulo "Observaciones" en el color de la empresa y borde izquierdo coloreado
- Tareas extra con diseño de tarjeta y borde izquierdo gris oscuro (mismo estilo que observaciones)

### UI / UX
- Layout con sidebar dinámico según permisos
- Topbar fijo con perfil, logout y selector de empresa (Super Admin); en modo plataforma ofrece "Volver a la plataforma"
- Modo plataforma del Super Admin: dashboard global en `/admin`, menú SaaS de 8 secciones y selección de empresa como acción secundaria (sin modal obligatorio)
- Auditoría global en `/admin/audit`: lee todo el `activity_log` sin scoping de empresa, con filtros por texto (descripción o usuario), empresa, evento, canal de log y rango de fechas, filas expandibles con los datos registrados y resumen de eventos totales/hoy/7 días
- Panel de suscripciones en `/admin/subscriptions`: KPIs (empresas, activas, en trial, sin acceso, trials que vencen en 7 días), filtros por empresa/estado/plan, tabla con plan y días de trial restantes e historial paginado de altas, trials, cambios de plan, suspensiones y reactivaciones (con nota y autor)
- Configuración de plataforma en `/admin/settings`: nombre de la marca (barra lateral), email de soporte (página de cuenta bloqueada), días de trial por defecto para empresas nuevas y override del modo/techo de cuotas de IA (vacío = hereda `config/quotas.php`), con el valor efectivo siempre visible
- Flash messages y toasts
- Modal centrado de error 403 para respuestas Inertia (con backdrop, icono, botón "Entendido")
- Modal de confirmación para eliminaciones
- Componentes reutilizables (formularios, botones, paginación, modales, StatCard con color)
- Soporte modo claro / oscuro (Tailwind `dark:`)
- Dark theme en Welcome, Login, Register y Forgot Password con diseño glassmorphism
- Vista cards / lista toggleable en sección de videos recientes
- Auto-selección del primer bloque horario libre al crear tarea (salta bloque ocupados)
- Botón "+" se oculta cuando el bloque o día están completos
- Selector de color con círculos blancos y círculo interior de color en formularios
- Campos de contraseña y tokens con botón de ojo (mostrar/ocultar) en login, registro, perfil, usuarios y conexión de Meta
- StatCards con borde superior y valor coloreados según métrica
- Dashboard responsivo: stats 2 columnas en mobile, 5 en desktop
- Modales con tamaño acotado (`max-w-sm`…`max-w-2xl`), scroll interno y márgenes laterales en mobile: ninguno ocupa el ancho ni el alto completo de la pantalla
- Página /ideas con scroll solo en lista de ideas; sidebars y buscador estáticos
- Calendario mensual con cards independientes, días de otros meses visibles en baja opacidad
- Configuración en grid de 2 columnas en desktop
- Botón copiar con animación check (pop-in) en invitaciones
- Búsquedas con debounce (400ms) en usuarios y roles
- **Búsqueda global (Ctrl+K / Cmd+K)**: command palette desde cualquier página (o el botón "Buscar" del Topbar) que devuelve páginas, tareas, tareas extra, ideas, usuarios y canales. Navegación con flechas/Enter, `Esc` para cerrar; cada grupo se poda por permiso y las tareas respetan `visibleTo()` (propias + compartidas aceptadas). Las extra abren el calendario en su día (`/planning?date=...`)
- Paginación en tabla de roles
- Nombre de app desde variable de entorno (`VITE_APP_NAME`)
- DaySidebar: secciones colapsables (Tareas de video, Tareas extra, Observaciones) con iconos ChevronDown/ChevronRight
- DaySidebar: selectores de estado más anchos (`min-w-[130px]`)
- **Ideas**: paginación (50 por página), filtro Todas/Pendientes/Usadas, selección múltiple con checkboxes, barra de acciones masivas (Marcar como usadas, pendientes, eliminar, editar contenido), paginación mantiene filtros (channel_id, búsqueda, sort, status)
- **Dashboard adaptativo**: grid de columnas se ajusta dinámicamente si el usuario no tiene permiso `view users`
- **Dashboard sesiones del día**: muestra las sesiones de trabajo activas de hoy con indicador ámbar "Sesión"
- **Sidebar reordenado**: por flujo de trabajo (Dashboard → Planificación → Tareas → YouTube → Ideas → AI → Historial → Usuarios → Roles → Empresa → Configuración → Manual)
- **Marca del sidebar clicable**: el logo y el nombre de la empresa llevan al Panel (`/dashboard`) y, en modo plataforma del Super Admin, al dashboard global (`/admin`)
- **Planning mes**: tareas extra visibles como barras ámbar individuales lado a lado
- **YouTube**: gráficos con Chart.js (vue-chartjs) en vez de SVG custom
- **403 personalizado**: página SPA con botones "Volver" e "Ir al Dashboard"
- **Configuración**: rediseñada en grid balanceado (2 filas de 2 columnas: Horario+Bloques, YouTube+Dashboard)
- **Sesiones de trabajo multi-día**: tabla `work_sessions` permite continuar tareas en días posteriores. Las tareas se muestran en el calendario tanto en su fecha original como en las fechas de sesión, cada una con su propio bloque horario y estado.
- **Gestión de sesiones desde sidebar**: botón "+ Sesión" crea sesión con mini-modal (fecha y bloque horario) usando el primer bloque libre disponible; botón "Completar" marca la sesión como completada; editar/eliminar sesión con selector de bloque verificado. El idioma se hereda de la tarea.
- **Chips de idioma por tarea y sesión**: cada tarea y sesión muestra su idioma (ES, EN, PT...) en el calendario y en la vista de detalle, según el idioma de la tarea.
- **Traducción con DeepL**: botón "Traducir" en el detalle de tarea (crea tarea hermana vinculada) y sección "Traducir desde una tarea existente" en el formulario de crear (rellena el contenido ya traducido).
- **Modales del sistema**: los `alert`/`confirm` nativos del navegador fueron reemplazados por `AlertModal` (errores y avisos) y `ConfirmDelete` (confirmaciones).
- **Resumen semanal session-aware**: el análisis IA de la semana cuenta como "Completado" toda tarea con todas sus sesiones completadas, incluye el estado real de la tarea y las sesiones `x/y`, y cachea el resultado con clave versionada.
- **Compartir tareas**: desde el sidebar del calendario o la vista de detalle, puedes compartir tareas con otros usuarios asignando roles (editor puede editar, lector solo ve). Gestión desde `/tasks/{id}`.
- **Tarea pendiente en el detalle**: la vista muestra un aviso informativo y un único botón "Restaurar" que abre un modal acotado con fecha y bloque horario libre (mismas reglas que Planificación: día laborable y bloque disponible).
- **Vista previa de video**: marco neutro sin borde de color y etiqueta de plataforma junto al título del video: rojo para YouTube / YouTube Shorts y morado para TikTok.
- **Dependencias filtradas por canal e idioma**: el selector "Depende de" sólo ofrece tareas del mismo canal y del mismo idioma que la tarea, con la leyenda "Mostrando tareas de … · …" y un aviso cuando no hay candidatas.
- **Traducir desde una tarea existente**: el panel vive detrás de un botón desplegable (plegado por defecto), sólo en el formulario de creación, y carga las tareas candidatas bajo demanda.
- **Historial de cambios en tareas**: cada tarea muestra un historial con las modificaciones realizadas, ordenado por fecha. Las entradas personalizadas muestran "Movido a pendiente" y "Restaurado desde pendiente". Haz clic en una entrada para ver los detalles completos.
- **URLs generalizadas**: rutas unificadas bajo `/tasks/*` para tareas de video y `/tasks/extra/*` para tareas extra. Las URLs antiguas (`/video-tasks`, `/extra-tasks`) siguen funcionando como redirects. El historial de tareas se eliminó (duplicaba Planificación); el detalle vive en `/tasks/{id}`.
- **Búsqueda en planificación**: campo de búsqueda en el header del calendario que filtra tareas por título, con resultados dropdown y navegación directa a la fecha de la tarea. Días con resultados resaltados con borde indigo.
- **Gemini multi-key**: rotación automática de hasta 2 claves por proveedor guardadas y cifradas en la base de datos (principal y respaldo, desde `/settings/keys`), retry por clave, manejo de rate-limit con delay progresivo y respaldo automático de modelo (`gemini-flash-lite-latest`) si el elegido se retira o se satura. El `.env` no se usa como respaldo en runtime.

---

## Requisitos previos

- PHP >= 8.3 con extensiones: `mbstring`, `openssl`, `pdo`, `tokenizer`, `xml`, `ctype`, `json`, `bcmath`
- Composer
- Node.js >= 18 y npm
- MySQL 8+ (o MariaDB)
- Laragon u otro stack local

---

## Instalación

### 1. Clonar el repositorio

```bash
git clone https://github.com/scorvachoa/GrowthOs-Laravel.git
cd GrowthOs-Laravel
```

### 2. Dependencias

```bash
composer install
npm install
```

### 3. Entorno

```bash
cp .env.example .env
php artisan key:generate
```

Configurar base de datos en `.env`:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=growthos
DB_USERNAME=root
DB_PASSWORD=
```

Opcional — contraseña del administrador al sembrar datos:

```env
ADMIN_PASSWORD=tu_contraseña_segura
```

> En `local` y `testing`, si `ADMIN_PASSWORD` no está definida, se usa `password`.  
> En otros entornos se genera una contraseña aleatoria si no se configura.

### 4. Base de datos

```bash
php artisan migrate
php artisan db:seed
```

### 5. Ejecutar en desarrollo

**Opción A — Sin consolas (recomendado)**

Haz doble clic en `GrowthOS.vbs`. El script iniciará el servidor PHP, Vite y abrirá el navegador automáticamente.

**Opción B — Composer (una terminal)**

```bash
composer dev
```

Levanta servidor Laravel, cola, logs (Pail) y Vite en paralelo.

**Opción C — Dos terminales**

```bash
# Terminal 1
php artisan serve

# Terminal 2
npm run dev
```

### 6. Acceder

- URL: `http://127.0.0.1:8000`
- Admin por defecto (solo en local sin `ADMIN_PASSWORD`):

| Campo | Valor |
|-------|-------|
| Email | `admin@growthos.com` |
| Password | `password` |

### 7. Credenciales de servicios externos

Las claves de IA (Gemini) y las integraciones (YouTube, app de Meta, ElevenLabs y DeepL) **no se leen del `.env`**: se cargan desde el panel y se guardan cifradas en la base de datos.

- IA (Gemini) y ElevenLabs/DeepL: Configuración → Claves de API (`/settings/keys`), en la pestaña **Personal** o **De la empresa**. También se elige el modelo de IA.
- YouTube y Facebook/Instagram: Empresa → Conexiones sociales.
- Si ya tenías claves de Gemini en el `.env`, puedes importarlas una sola vez con `php artisan ai:import-env-keys {organization}`.
- Sin credenciales, las funciones que dependen de cada proveedor quedan deshabilitadas y muestran el acceso directo para configurarlas.

---

## Estructura del proyecto

```
app/
├── Console/Commands/        # GenerateIdeas (tanda semanal de ideas por canal)
├── Enums/                   # VideoTaskStatus (backed string enum PHP 8)
├── Http/
│   ├── Controllers/         # Dashboard, Planning, VideoTask, ExtraTask, Search, TaskReport, ReportHistory,
│   │                        # Settings, Users, Roles, Profile, Youtube, Idea, AI,
│   │                        # Manual, Company, Notification
│   ├── Middleware/          # HandleInertiaRequests (auth + flash compartidos)
│   └── Requests/           # Validación (Store/Update User, Profile, etc.)
├── Models/                  # User, VideoTask, WorkSession, ExtraTask, ReportHistory,
│   │                        # Organization, Channel, Idea, GeneratedVideo, DayObservation
├── Policies/                # User, Organization, Channel, VideoTask, WorkSession, Idea, ExtraTask,
│   │                        # GeneratedVideo, ReportHistory (9 policies)
├── Services/
│   ├── AI/                  # GeminiService, ElevenLabsService, DeepLService, AIContentService, Prompts,
│   │                        # ScriptCleaner, CopyParser, PhraseCleaner, TitlesParser, AiPromptResolver, PromptComposer
│   └── PlanningCalendarService, PlanningValidator, PeruHolidayService, DashboardService,
│       UserService, IdeaService, YouTubeService, ReportService
├── Support/                 # WorkBlocks (lógica de bloques de trabajo)
└── Traits/                  # BelongsToOrganization, OwnedByUser, SharedWithUser (global scopes)

database/
├── migrations/              # users, permissions, activity_log, video_tasks, extra_tasks, report_history,
│                           # organizations, channels, ideas, generated_videos, day_observations,
│                           # vacations, time_offs, work_sessions, add_locale_to_channels,
│                           # add_translation_links_to_video_tasks, explode/drop_video_task_translations,
│                           # multi_language_channels_and_task_locale
└── seeders/                 # RolesAndPermissionsSeeder, AdminUserSeeder

tests/
├── Feature/                 # auth, policies, servicios, traducción de tareas, sesiones, planning, dashboard semanal
└── Unit/                    # WorkBlocks, PlanningValidator, CopyParser, PhraseCleaner, VideoTaskStatus, holidays

resources/views/pdf/         # report.blade.php (template PDF con logo, color empresa y footer)

resources/js/
├── Components/
│   ├── AI/                  # UseTaskModal (envío al planificador desde AI Generator)
│   ├── ExportPdfModal.vue   # Modal reutilizable para exportar PDF (Dashboard + Planning)
│   ├── Forms/               # TextInput, SearchInput
│   ├── Modals/              # Modal, ConfirmDelete, AlertModal, ShareModal
│   ├── Navigation/          # Sidebar, Topbar, SidebarItem, CommandPalette (Ctrl+K)
│   └── UI/                  # PrimaryButton, FlashMessage, Pagination, StatCard
├── Composables/             # useTheme, usePermissions, useNavigation, useDebounce, useCopyFeedback, useFormat, useModalA11y, useTimeAgo, useMessagesInbox, useCommentThreads, useSocialHub
├── config/
│   └── navigation.js        # Menú lateral filtrado por permiso
├── Layouts/
│   └── AppLayout.vue        # Layout principal autenticado
└── Pages/
    ├── AI/                  # Index (generador 4 columnas) + History (historial con descarga TXT y envío a planificador)
    ├── Auth/
    ├── Dashboard/           # KPIs reales con statcards + gráficos Chart.js + Exportar PDF
    ├── Ideas/               # Index (tabs por canal, búsqueda, sort, paginación con filtros, filtro estado, selección múltiple, edición en masa, CRUD, import/export txt)
    ├── Manual/              # Manual.vue (documentación del sistema)
    ├── Notifications/       # Index (tabs Notificaciones + Shares)
    ├── Planning/            # Calendario mes/semana + sidebar tareas del día + extra tasks modal + Exportar PDF + Pendientes
    ├── Profile/
    ├── Reports/             # History.vue (historial de reportes PDF)
    ├── Roles/               # Index + Create + Edit + RoleForm
    ├── Settings/            # Index (horario laboral, YouTube, dashboard, empresa + canales inline)
    │                        # Keys (claves de IA por usuario/empresa, modelo y credenciales de ElevenLabs y DeepL)
    │                        # Prompts (opciones de prompts IA por empresa/usuario con vista previa en vivo)
    ├── Users/               # Index + Create + Edit
    ├── VideoTasks/          # Create, Edit, Show (historial + sesiones + compartir + traducciones vinculadas + modal Traducir),
    │                        # Components/VideoTaskForm (selector de idioma + traducir desde una tarea existente)
    └── Youtube/             # Index (tabs canal, gráficos Chart.js, cards/lista videos)

GrowthOS.vbs                  # Inicio rápido sin consolas (doble clic)
start-growthos.bat            # Alternativa batch para inicio rápido
INICIAR.txt                   # Instrucciones de uso del script de inicio
```

---

## Arquitectura

- **Service Layer** — lógica de negocio desacoplada de controladores (`UserService`, `DashboardService`, `PlanningCalendarService`, `IdeaService`)
- **Enums nativos** — `VideoTaskStatus` como backed enum PHP 8 con labels y helpers
- **Policies + middleware `can`** — autorización en backend (no solo en UI)
- **Inertia** — una sola app Vue sin API REST duplicada para el panel
- **Componentes Vue reutilizables** — DRY en formularios y UI
- **Activity Log** — `spatie/laravel-activitylog` registra automáticamente cambios en `User`, `VideoTask` (incluyendo `script`, `copy`, `key_phrases`) y `WorkSession` (quién, qué, cuándo)
- **PDF generation** — `barryvdh/laravel-dompdf` con plantilla Blade agrupada por días, logo empresa (base64), color corporativo, links en cursiva y footer con nombre del sistema. Incluye tareas extra con descripción detallada.
- **AI Generator** — Módulo de generación de contenido con **Google Gemini 3.8 Flash** (rotación de las claves guardadas en el panel, con retry automático, manejo de rate-limit y respaldo automático de modelo si el elegido se retira o satura) y **ElevenLabs** (TTS a MP3). Servicios: `GeminiService`, `ElevenLabsService`, `AIContentService`, `ScriptCleaner`, `CopyParser`, `PhraseCleaner`, `TitlesParser`, `Prompts`, `AiPromptResolver`, `PromptComposer`. Prompts reestructurados: Hook→Promesa→Desarrollo→Revelación→Cierre, 7 tipos de gancho, 6 fórmulas de contenido, micro-ganchos cada 5-10s; las opciones de cada acción (nicho, audiencia, tono, idioma, emojis, CTA, duración, hook, estilo, cantidad, límites…) se configuran por empresa y por usuario en `/settings/prompts` (esquema en `config/ai_prompts.php`, jerarquía personal → empresa → defaults, guardado disperso) y se pueden sobrescribir por generación. La generación de títulos devuelve sólo títulos. Persistencia en tabla `generated_videos` con flag `used_in_planner`. Envío directo al planificador desde el generador y el historial.
- **Permisos granulares** — cada acción CRUD tiene su propio permiso (41 permisos en 12 grupos). Las rutas se protegen con middleware `can:*` en backend y la UI oculta botones según los permisos del usuario.
- **Traducciones (DeepL)** — `DeepLService` con la clave de DeepL guardada en `/settings/keys`; una tarea por idioma, tareas hermanas vinculadas vía `translation_group_id`/`translated_from_task_id`, historial de traducciones en el detalle y candidatas a traducir con búsqueda.
- **Resumen semanal session-aware** — `DashboardService::weeklySummaryContext()` calcula el estado efectivo de cada tarea contando sus sesiones completadas (`withCount`) y cachea el resultado con clave versionada `weekly_summary:v2:{empresa}:{semana}`.
- **CSRF handling** — token refrescado cliente-side en cada navegación Inertia, recarga automática en error 419
- **Blade 403** — página de error personalizada con Vite CSS en vez de CDN Tailwind
- **Inicio rápido** — script `GrowthOS.vbs` para iniciar el entorno de desarrollo sin consolas (servidor PHP + Vite + navegador)

---

## Comandos útiles

### Backend

```bash
php artisan serve
php artisan migrate
php artisan db:seed
php artisan optimize:clear
php artisan permission:cache-reset
php artisan subscriptions:sync-expired   # Marca trials vencidos como expirados (también programado a diario)
php artisan tasks:publish-scheduled      # Auto-publica tareas programadas cuyo video ya está en YouTube
php artisan ai:import-env-keys {organization}  # Importación puntual: copia GEMINI_* del .env a la BD (--provider=gemini --dry-run)
php artisan tinker
```

### Frontend

```bash
npm run dev      # Desarrollo con HMR
npm run build    # Build de producción
```

### Calidad de código

```bash
./vendor/bin/pint    # Formateo PHP (Laravel Pint)
php artisan test     # Tests PHPUnit
```


---

## Despliegue en producción

1. **Entorno:** usar `.env.production` como plantilla (copia a `.env` con `php artisan key:generate` o exporta `APP_ENV=production` en el servidor para que Laravel lo cargue).
2. **Cookies seguras:** `SESSION_SECURE_COOKIE` queda en `true` automáticamente cuando `APP_ENV=production` (ver `config/session.php`).
3. **Scheduler (obligatorio):** las tareas de `routes/console.php` (ideas con IA los lunes 06:00 y auto-publicación de videos cada 15 min) solo se ejecutan si corre `schedule:run` cada minuto:

```cron
* * * * * cd /ruta/al/growthos && php artisan schedule:run >> /dev/null 2>&1
```

Windows (Programador de tareas, cada 1 minuto): `C:\ruta\php\php.exe C:\ruta\al\growthos\artisan schedule:run`

4. **Post-despliegue:** `php artisan migrate --force`, `php artisan optimize` y `php artisan permission:cache-reset`.

5. **Ventana de mantenimiento (migraciones destructivas):** cualquier migración que reescriba o elimine datos (p. ej. `explode_video_task_translations_into_tasks`, `drop_*`) se ejecuta con la app en mantenimiento y con un volcado físico previo de la base de datos. El rollback de Laravel **no revierte datos** ya escritos; el volcado es la única garantía de recuperación.

```bash
# 1) Modo mantenimiento (los usuarios ven la página de "estamos en mantenimiento")
php artisan down --retry=30

# 2) Volcado físico de la base de datos (ajustar credenciales)
mysqldump --single-transaction --routines --triggers \
  -u USUARIO -p NOMBRE_BD | gzip > respaldo_$(date +%Y%m%d_%H%M%S).sql.gz

# 3) Migrar con el modo producción forzado
php artisan migrate --force

# 4) Volver a dar servicio
php artisan up
```

Si la migración falla, restaurar desde el volcado antes de reintentar:

```bash
gunzip -c respaldo_YYYYMMDD_HHMMSS.sql.gz | mysql -u USUARIO -p NOMBRE_BD
php artisan up
```

Verificar el resultado (`php artisan migrate:status` en verde) y solo entonces levantar `php artisan up`.

---

## Variables de entorno relevantes

| Variable | Descripción |
|----------|-------------|
| `APP_URL` | URL base de la aplicación |
| `DB_*` | Conexión MySQL |
| `ADMIN_PASSWORD` | Contraseña del usuario admin al ejecutar seeders |
| `VITE_APP_NAME` | Nombre mostrado en el frontend |
| `APP_TIMEZONE` | Zona horaria de la aplicación (`America/Lima`) |
| `APP_PREVIOUS_KEYS` | Claves de cifrado anteriores (rotación) |
| `DB_CHARSET` | Charset de base de datos (`utf8mb4`) |
| `DB_COLLATION` | Collation de base de datos (`utf8mb4_unicode_ci`) |
| `SESSION_DRIVER` | Driver de sesión (`file`, `database`) |
| `SESSION_SECURE_COOKIE` | Cookie segura para sesión en producción (`true`) |
| `LOG_DAILY_DAYS` | Días de retención de logs (`14`) |
| `DB_QUEUE_CONNECTION` | Conexión de cola (`database`) |
| `DB_QUEUE_TABLE` | Tabla de cola (`jobs`) |
| `APP_MAINTENANCE_STORE` | Almacén de mantenimiento (`file`) |
| `GEMINI_MODEL` | Modelo de Gemini por defecto si ni el usuario ni la empresa eligieron uno (`gemini-3.8-flash`) |
| `GEMINI_FALLBACK_MODEL` | Modelo al que se cae si el elegido devuelve 404 o 503 (`gemini-flash-lite-latest`) |

> **Credenciales de servicios externos:** las claves de IA (Gemini), YouTube, la app de Meta, ElevenLabs y DeepL se configuran **desde el panel** (`/settings/keys` y Empresa → Conexiones sociales) y se guardan cifradas en la base de datos. El `.env` **no** es respaldo en runtime: `YOUTUBE_API_KEY`, `GEMINI_API_KEY`/`GEMINI_KEY_1..4`, `FACEBOOK_APP_ID`/`FACEBOOK_APP_SECRET`, `ELEVENLABS_*` y `DEEPL_API_KEY` sólo se leen con el comando puntual `php artisan ai:import-env-keys {organization}` (importación de claves de IA a la BD).

---

## Roadmap

### Completado
- [x] Autenticación Breeze + Inertia
- [x] RBAC con Spatie Permission
- [x] CRUD usuarios con búsqueda
- [x] CRUD roles y permisos
- [x] Sidebar dinámico por permisos
- [x] Toasts y flash messages
- [x] Modal de confirmación (delete)
- [x] Activity log en usuarios y video tareas (spatie/laravel-activitylog)
- [x] CRUD completo Video Tasks (Create, Edit, Show, formulario reutilizable)
- [x] Planificación con calendario (vista mes/semana, sidebar de tareas por día, feriados Perú)
- [x] Tareas extra (CRUD inline en sidebar del calendario, indicador oficina/fuera)
- [x] Reportes PDF con dompdf (scope anual/mensual/semanal/día, agrupado por día, logo empresa base64, color corporativo, links cursiva, footer)
- [x] Historial de reportes (listado + re-descarga exacta)
- [x] Dashboard con KPIs reales + botón Exportar PDF
- [x] Configuración empresa (nombre, logo, color principal) y canales (CRUD inline)
- [x] YouTube section con estadísticas via API (suscriptores, vistas, videos recientes, toggle cards/lista)
- [x] Ideas (CRUD, tabs por canal, búsqueda, sort, import/export txt)

- [x] PDF Report: observaciones por día (subtítulo "Observaciones" con color empresa, borde izquierdo)
- [x] PDF Report: tareas extra con diseño de borde izquierdo gris oscuro
- [x] DaySidebar: secciones colapsables (Tareas de video, Tareas extra, Observaciones)
- [x] Planning: botón "+" oculto cuando bloque/día completo
- [x] VideoTaskForm: auto-selección del primer bloque libre (salta ocupados al cargar)
- [x] Show: layout 3 columnas (guion, copy, video) + YouTube/TikTok embed
- [x] PDF mejorado: line-height 1.6, escalado proporcional, footer, color en links
- [x] AI Generator con Gemini 3.8 Flash (guion, copy, frases, audio ElevenLabs), con respaldo automático de modelo y claves solo en la base de datos
- [x] Historial de generaciones AI (descarga TXT, envío a planificador, cargar en editor, filtro usado en planner)
- [x] Dark theme en Welcome, Login, Register y Forgot Password
- [x] Permisos granulares (32 permisos en 10 grupos, reemplazando `manage users`, `manage tasks`, `view ai`)
- [x] Modal de error 403 con redirect a página anterior (Inertia)
- [x] Protección Super Admin: solo otro Super Admin puede editar/eliminar su cuenta
- [x] StatCard con prop `color` (borde + valor coloreado)
- [x] ColorPicker circular inline en formularios
- [x] Dashboard responsivo: stats 2 col mobile, KPIs coloreados, actividad limitada a 5, ocultar secciones a no-admin, excluir Super Admin de usuarios recientes
- [x] Ideas: layout 3 columnas con scroll solo en lista central
- [x] SearchInput con debounce (400ms) en todos los módulos
- [x] Roles: paginación en tabla
- [x] Localización: Logout → Cerrar sesión, Search → Buscar, GrowthOS → VITE_APP_NAME
- [x] YouTube: stats coloreadas, 2 cards por fila en mobile
- [x] Topbar: memory leak corregido (removeEventListener en unmount)
- [x] Planning: navegación SPA con router.visit/replace (sin window.location)
- [x] VideoTaskForm: auto-liberar bloque ocupado si el seleccionado vía URL está ocupado
- [x] CalendarMonth: cards independientes, días fuera de mes en baja opacidad
- [x] Settings: grid 2 columnas, color con círculos
- [x] Botón copiar con animación check (pop-in) en invitaciones
- [x] Overflow-x-hidden global para mobile
- [x] Topbar sticky → fixed con padding compensado
- [x] Vacaciones y Permisos (CRUD, aprobar/rechazar, formulario modal, tabla con búsqueda)
- [x] Permisos granulares en Configuración (`configure work hours`, `configure youtube`, `configure dashboard`)
- [x] Eliminado permiso master `edit configuracion`
- [x] Chart.js en /youtube (reemplaza SVG custom)
- [x] 403 personalizado (SPA + Blade con Vite CSS)
- [x] Planning: tareas extra como barras ámbar en vista mensual
- [x] Dashboard adaptativo (grid dinámico según permisos)
- [x] Sidebar reordenado por flujo de trabajo
- [x] Manual del sistema
- [x] Dashboard multi-empresa (Super Admin ve stats de todas o por empresa)
- [x] Ideas: paginación, filtro Todas/Pendientes/Usadas, selección múltiple con checkboxes, edición en masa
- [x] Company picker forzoso para Super Admin sin empresa activa → reemplazado por el **modo plataforma** (dashboard global + menú SaaS; entrar a una empresa es una acción secundaria)
- [x] Auditoría global de plataforma en `/admin/audit` (filtros por empresa, usuario, evento, canal y fechas; detalle expandible de cambios)
- [x] Suscripciones de plataforma: historial de eventos por empresa (`organization_subscription_events`), panel `/admin/subscriptions`, notas en cambios de plan/suspensión y expiración automática de trials (`subscriptions:sync-expired`)
- [x] Configuración de plataforma en `/admin/settings`: identidad (nombre + email de soporte), trial por defecto de empresas nuevas y override de modo/techo de cuotas (`platform_settings`)
- [x] CSRF token refrescado cliente-side, recarga en 419
- [x] Sesiones de trabajo multi-día (WorkSessions): tareas continuadas en días posteriores, visibles en calendario y PDF
- [x] Multi-idioma en VideoTasks: una tarea por idioma (columna `video_tasks.locale`), canales con uno o varios idiomas (`channels.locales`), tareas vinculadas por traducción
- [x] Leyenda de colores unificada en planificación con todos los estados de tarea y sesión
- [x] Gestión de sesiones desde sidebar: crear sesión en fecha actual, completar sesión
- [x] Edición y eliminación de sesiones con modal de confirmación desde el formulario de tarea
- [x] Activity log expandido: seguimiento de cambios en `script`, `copy`, `translations`, `key_phrases` de VideoTask + logging propio en WorkSession
- [x] Sección Idiomas de `/settings` eliminada (el idioma de cada tarea se elige entre los idiomas de su canal; el modal Traducir lista los idiomas con canal)
- [x] `youtube_url` por idioma (ES en columna directa, otros en `translations[lang].youtube_url`)
- [x] Modal de detalle (ojo) en Vacaciones y Permisos
- [x] Dashboard muestra sesiones activas del día
- [x] Orphan sessions: sesiones visibles en calendario aunque la tarea original esté en otra semana
- [x] PDF incluye sesiones de trabajo con youtube_url
- [x] Interfaz completa traducida a español latino con tildes y ortografía correctas
- [x] Archivos de localización Laravel (auth, pagination, passwords, validation) en `lang/es/`
- [x] `locale` configurado a `es` por defecto en `config/app.php`
- [x] `OrganizationPolicy::delete` validación de pertenencia + bypass Super Admin
- [x] `UpdateUserRequest` corrección de referencia `$this->user` → `$this->route('user')`
- [x] TimeOffController/VacationController usan `activeOrganizationId()` en vez de `organization_id`
- [x] `VideoTask` cast `key_phrases` como `array`
- [x] `@tailwindcss/vite` eliminado: dependencia sin uso (Tailwind v3 corre por `postcss.config.js`) cuyo rango `^3.0.0` estaba desincronizado de `package-lock.json` y rompía `npm ci`
- [x] `organization_id` añadido a tablas `work_sessions`, `time_off`, `vacations` con migración retroactiva
- [x] `BelongsToOrganization` trait aplicado a modelos `WorkSession`, `TimeOff`, `Vacation`
- [x] `HandleInertiaRequests` lazy load de compañía activa para Super Admin
- [x] `PlanningValidator` excluye sesiones de la misma tarea al validar slot
- [x] `phpunit.xml` SQLite en memoria para tests
- [x] `composer.json` versiones fijas (sin `*`)
- [x] Paginación en Ideas mantiene filtros (channel_id, búsqueda, sort, status) al navegar páginas
- [x] Tareas extra con campo de descripción (detalle de lo realizado)
- [x] Descripción de tareas extra visible en sidebar del calendario y en reportes PDF
- [x] Página de bienvenida mejorada (nuevas secciones: features, cómo funciona, flujo de trabajo, por qué GrowthOS)
- [x] Inicio rápido sin consolas (`GrowthOS.vbs`)
- [x] Tareas pendientes: mover tareas del calendario a una vista dedicada de pendientes
- [x] Vista Pendientes: tarjetas 4-columnas con lista de tareas pendientes
- [x] Restaurar tarea pendiente: modal con selector de fecha y bloque horario
- [x] Botones de acciones con iconos (ver, editar, pendiente, eliminar) en sidebar del día
- [x] Toggle MES / SEMANA / PENDIENTES como grupo único de selección
- [x] Modal de tareas extra mejorado: selector de rango horario con hora y minuto individuales
- [x] URLs generalizadas: `/tasks/*`, `/tasks/extra/*` (redirecciones desde URLs antiguas)
- [x] Notificaciones + Shares unificados en `/notifications` con tabs
- [x] Compartir tareas desde sidebar del calendario y vista de detalle
- [x] Gestión de sesiones desde sidebar: editar y eliminar con modal inline
- [x] Edición/eliminación de sesiones desde vista de detalle `/tasks/{id}`
- [x] Botón Cancelar (rojo) en formulario de edición de tareas
- [x] Historial de cambios en tareas con entradas personalizadas (Movido a pendiente, Restaurado desde pendiente)
- [x] Activity log mejorado: layout timeline, avatar gradiente, español, expandible/collapse, fechas formateadas
- [x] Diseño consistente entre Edit.vue y Show.vue (mismo header, card, sesión, botones)
- [x] Limpieza de archivos no utilizados (9 componentes Vue, directorio vacío)
- [x] Traducciones multi-idioma con DeepL (botón "Traducir" en detalle, traducir desde tarea existente, endpoints con throttle 10 req/min)
- [x] Sesiones de trabajo con `locale` heredado de la tarea y chips de idioma en el calendario
- [x] Mini-modal de sesión rápida en planificación (fecha y bloque horario)
- [x] Resumen semanal con IA session-aware (estado efectivo por sesiones, clave de caché versionada v2)
- [x] `alert`/`confirm` nativos reemplazados por modales del sistema (`AlertModal`, `ConfirmDelete`)
- [x] Suite de tests PHPUnit con SQLite en memoria (auth, policies, servicios, traducción de tareas, sesiones, planning, dashboard semanal)
- [x] Limpieza de flags de IA/DeepL (`title_ai_generated`, `copy_ai_generated`, `translated_with`, `translation_engines` eliminados de código y BD)
- [x] Manual y página de bienvenida actualizados con el modelo una tarea por idioma, sesiones con idioma y resumen semanal IA
- [x] Cobertura de tests ampliada al CRUD restante (usuarios, roles, configuración, empresa/canales, notificaciones y shares)
- [x] Notificaciones in-app y por email (compartir tarea y aprobación/rechazo de vacaciones y permisos)
- [x] Arrastrar y soltar en calendario semanal (tareas de video, tareas extra y sesiones de trabajo)
- [x] Dependencias y bloqueos entre tareas (ciclos, tenant, bloqueo de publicación y de borrado)
- [x] Búsqueda global (Cmd+K / Ctrl+K): command palette de páginas, tareas, extras, ideas, usuarios y canales
- [x] Grupos de trabajo por empresa (áreas) con asignación de miembros y grupo por tarea (`work_groups`, `users.work_group_id`, `video_tasks.work_group_id`, `extra_tasks.work_group_id`)
- [x] Alcances del calendario `mine | group | global`: propio, por grupo de trabajo o toda la empresa (sólo managers acceden a grupo/global)
- [x] Selector de grupo en el formulario de tareas (sólo managers) y en el modal de tareas extra
- [x] Credenciales de IA e integraciones solo en la base de datos (cifradas, por usuario y por empresa), sin respaldo `.env` en runtime; `ai:import-env-keys` queda como importación puntual
- [x] Modelo de Gemini por usuario y por empresa con respaldo automático: si el modelo elegido devuelve 404 (retirado) o 503 (saturado) se usa `gemini-flash-lite-latest` sin cortar la generación
- [x] Catálogo de Gemini actualizado a la familia 3.x (`gemini-3.8-flash` por defecto, alias `gemini-flash-latest` / `gemini-flash-lite-latest`) y claves nuevas con prefijo `AQ.`
- [x] Tarea pendiente en el detalle: aviso informativo y un único botón "Restaurar" con modal acotado (fecha + bloque libre)
- [x] Programado y Publicado exigen la URL del video (YouTube/TikTok) al crear y actualizar la tarea, también desde el cambio rápido de estado
- [x] Selector de dependencias filtrado por canal e idioma de la tarea
- [x] "Traducir desde una tarea existente" como panel desplegable y sólo en el formulario de creación
- [x] Vista previa de video sin borde de color y etiqueta de plataforma junto al título (YouTube rojo / TikTok morado)
- [x] Modales del sistema unificados con ancho máximo y `max-h-[90vh]`: ninguno ocupa el ancho ni el alto completo
- [x] Marca del sidebar (logo + nombre) como enlace al Panel (`/dashboard`; `/admin` en modo plataforma)
- [x] Correo de bienvenida al registrarse (sólo email, envío en la misma request y tolerante a fallos de SMTP)

### Pendiente
- [ ] 2FA (autenticación de dos factores)
- [ ] Atajos de teclado (Ctrl+Enter, Escape)
- [ ] Reportes PDF programados vía cron

---

## Licencia

[Elastic License 2.0 (ELv2)](https://www.elastic.co/licensing/elastic-license) — Gratis para uso, modificación y distribución.

**Prohibido:**
- Ofrecer GrowthOS como servicio SaaS o managed (hosting de terceros)
- Vender el software o versiones modificadas como producto

**Permitido:**
- Usar internamente en tu empresa/organización
- Modificar y distribuir el código fuente
- Crear y publicar mejoras

Ver [LICENSE.txt](LICENSE.txt) para los términos completos.
