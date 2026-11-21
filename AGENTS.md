# GrowthOS — System Reference for Agents

## Stack
- **Backend:** PHP 8.2+, Laravel 12, MySQL
- **Frontend:** Vue 3 (Composition API, `<script setup>`), Inertia.js 2, Tailwind CSS 3, Vite 6
- **Auth:** Laravel Breeze + Inertia (login, register, password reset, email verification)
- **Packages:** Spatie Permission (RBAC), Spatie Activity Log (audit), barryvdh/laravel-dompdf (PDF), lucide-vue-next (icons)

---

## Architecture

### Inertia SPA
All authenticated routes render Vue pages via Inertia. No REST API for the panel. Shared data (auth user, flash) passed via `HandleInertiaRequests` middleware.

### Service Layer
Business logic lives in `app/Services/`. Controllers call services and return Inertia responses.
External platform integrations live in per-provider subfolders (`AI/`, `YouTube/`, `Facebook/`); internal domain services and cross-platform orchestration stay at the root. Platform folders never import each other — cross-platform flows go through a root-level orchestrator. **Exception:** the Instagram services (`InstagramService`, `InstagramCommentsService`) live inside `Facebook/` because they ride on the exact same Graph API, page token and `SocialConnection` (the account is resolved via the page's `instagram_business_account` field).

### Policies
`app/Policies/` es la **fuente única de autorización**. Los controladores llaman `Gate::authorize(...)` / `$this->authorize(...)`; las rutas sólo llevan `can:*` como primer filtro grueso. Ya **no** existen traits de autorización en controladores (se eliminaron `TaskAuthorization` y `AuthorizesAbsences`). Reglas:
- **`Concerns/ChecksTenant`** — trait compartido por las policies: `inOrg($user, $model)` (misma empresa activa; un Super Admin **sin** empresa activa conserva el acceso global), `isManager($user)` (Super Admin/Admin) e `isSuperAdminWithoutActiveOrg($user)`.
- **VideoTaskPolicy / ExtraTaskPolicy** — `view` = permiso + empresa + (manager | dueño | share aceptado | share pendiente); `update` = permiso + empresa + (manager | dueño | share `editor`); `delete` = permiso + empresa + (manager | dueño). Un share `reader` sólo lee; uno pendiente sólo permite ver la tarjeta para aceptar/rechazar.
- **WorkSessionPolicy** — delega en la tarea padre: `create` recibe la tarea; `view/update/delete` exigen que la sesión tenga tarea y que el usuario pueda verla/editarla. El controlador **además** valida que la sesión pertenezca a la tarea de la URL (404).
- **IdeaPolicy** — `viewAll` (managers) para listados y acciones en lote; `view/update/delete` = dueño o manager.
- **ChannelPolicy** — los canales se administran con `view|create|edit|delete empresa` + empresa (`CompanyController` autoriza store/update/destroy y `generateInviteCode` vía `OrganizationPolicy::update`).
- **WorkGroupPolicy** — `view` con `view empresa` + empresa; `create/update/delete` con `edit empresa` + empresa; un Super Admin sin empresa activa conserva acceso global. Los grupos se administran dentro de `/company` (no hay permisos nuevos).
- **GeneratedVideoPolicy** — privacidad por usuario (scope `OwnedByUser`): `view/delete/download` sólo del dueño, salvo Super Admin (global); el controlador usa `baseQuery()` antes del `Gate` para devolver 404 (no 403) si el registro no entra en el scope.
- **ReportHistoryPolicy** — `viewAny` + `viewAll` (reportes de toda la empresa) y `download`/`delete` con permiso + empresa + propiedad/manager.
- **AiCredentialPolicy** — `viewAny` con `generate ai` **o** `edit empresa`; `createOwn` con `generate ai`; `createCompany` con `edit empresa`; `view/update/delete` = misma empresa + (dueño de la clave personal con `generate ai` | `edit empresa` para las de la empresa). Sin permisos nuevos: reutiliza los existentes.
- **IntegrationCredentialPolicy** — credenciales de YouTube, Facebook, ElevenLabs y DeepL (las dos primeras se administran en Empresa → Conexiones sociales; las otras en `/settings/keys`). `viewAny` con `generate ai`, `edit empresa` o `configure youtube`. `manageCompany(provider)` = `edit empresa` (YouTube acepta además `configure youtube`); `manageOwn(provider)` = proveedor con scope `both` + `generate ai`. `view/update/delete` = `ChecksTenant::inOrg` + (credencial de empresa → `manageCompany` | personal → `manageOwn` + dueño). Sin permisos nuevos.
- **UserPolicy / OrganizationPolicy** — un Super Admin sólo puede ser editado/borrado por otro Super Admin; org-scoped.
- **Sharing:** no existe `TaskSharePolicy` — la autorización vive en `TaskShareController` (sólo el creador comparte/deshace; aceptar/rechazar sólo el destinatario) y en las reglas de shares de `VideoTaskPolicy`/`ExtraTaskPolicy`.

### Global Scopes (Traits)
- `BelongsToOrganization` — auto-filters all queries by `organization_id` from `Auth::user()->activeOrganizationId()`. Fail-closed: no Auth → no filter (console/seed), authenticated Super Admin without org → sees all orgs, authenticated non–Super Admin without org → `whereRaw('1 = 0')` (matches nothing). Applied to: `VideoTask`, `Channel`, `Idea`, `ExtraTask`, `GeneratedVideo`, `ReportHistory`, `DayObservation`, `UsageEvent`, `SocialConnection`, `WorkSession`, `WorkGroup`, `AiCredential`, `IntegrationCredential`. También define `tapActivity()` — si el modelo usa LogsActivity estampa `organization_id` en el `activity_log` (idem `User::tapActivity`)
- `OwnedByUser` — auto-filters by `user_id`. Applied to: `GeneratedVideo`
- `InheritsCreatorWorkGroup` — hook `creating`: si `work_group_id` es `null` lo rellena con el `work_group_id` del creador (`created_by`). Applied to: `VideoTask`, `ExtraTask`. Un `null` explícito **no** significa "sin grupo", sino "hereda el del creador"
- `SharedWithUser` — **scope local, no global**: `scopeVisibleTo()` deja pasar todo a Super Admin/Admin; al resto le da `created_by = yo` **o** tareas con un `TaskShare` aceptado (`accepted_at` no nulo). Añade `shares()` (morphMany → `TaskShare`) y los helpers `isSharedWithUser()`, `isPendingForUser()`, `shareRoleForUser()`. Applied to: `VideoTask`, `ExtraTask`. **Hay que llamar `->visibleTo()` explícitamente** en las consultas de negocio — lo hacen `DashboardService` (8 usos), `PlanningCalendarService` (9), `PlanningController`, `VideoTaskController` y `ExtraTaskController`; sin él un Employee vería tareas ajenas de su org

### Enums (PHP 8)
`app/Enums/VideoTaskStatus.php` — backed string enum with `label()` (Spanish), `values()`, `labels()`, `options()`, `isValid()`.

### Suscripción y cuotas
- **Middleware `subscription`** (`EnsureSubscriptionActive`, alias en `bootstrap/app.php`) — en el grupo `auth` de `routes/web.php`; redirige a `/subscription/blocked` si la org está `suspended`/`expired` (trial vencido se evalúa en-request vía `Organization::effectiveStatus()`, sin cron). Exentos: Super Admin, rutas `logout` y `profile.*`.
- **Historial de suscripciones** — `organization_subscription_events` guarda cada alta, inicio/vencimiento de trial, cambio de plan, suspensión y reactivación. Lo escribe **sólo** `SubscriptionService` (desde `CompanyController::store` y `OrganizationController::suspend|activate|setPlan`). El cron `subscriptions:sync-expired` (diario 00:15) persiste el paso `trial → expired` que `effectiveStatus()` ya calcula en-request; el panel `/admin/subscriptions` ejecuta la misma sincronización para no depender del scheduler. `organizations.status` sigue siendo la única fuente de verdad del acceso.
- **Middleware `quota:{event}`** (`CheckQuota`) — en las 12 rutas de generación IA; chequea el límite, y si la respuesta es < 400 registra el uso vía `UsageTrackingService`. El **techo de seguridad** (`quotas.safety_ceiling`, default 10000/mes por org+event) se aplica siempre → redirect back con flash `error` (o 429 JSON); los límites de plan (`quotas.limits.*`, todos `null` por ahora) solo bloquean con `QUOTA_MODE=enforce` — por defecto `observe` (log + medición durante ~2 semanas antes de fijar planes). Tanto el modo como el techo pueden sobreescribirse desde `/admin/settings`: si `platform_settings.quota_mode`/`safety_ceiling` están vacíos se usa `config/quotas.php`; los límites por evento siguen viviendo sólo en `config/quotas.php`.
- **Middleware `permission.any:a,b,c`** (`EnsureAnyPermission`) — autoriza si el usuario tiene **al menos uno** de los permisos; el `can:` nativo los combina con AND. Recorta los espacios de cada parámetro (Laravel separa por coma sin `trim`). Se usa en `/task-reports/pdf` y `PUT /settings`.
- **Middleware `company.context`** (`EnsureCompanyContext`) — en el grupo `auth`; si un Super Admin **sin empresa activa** intenta una ruta tenant, redirige a `/admin` (403 JSON si la petición espera JSON). Exentos: `admin*`, `company*`, `search`, `profile*`, `notifications*`, `logout`. Es la barrera que evita que el scope global fail-open exponga datos cross-org.
- **Licencia:** `LICENSE.txt` = MIT (relicenciada en Fase 5, coincide con `composer.json`).

---

## Roles & Permissions

### Default Roles (from `RolesAndPermissionsSeeder`)
| Role | Scope | Permissions |
|------|-------|-------------|
| **Super Admin** | Global (no org) | All 41 permissions + can switch companies |
| **Admin** | Per-org | All permissions except role management |
| **Employee** | Per-org | None by default (assignable per-org) |

### All 41 Permissions
```
Dashboard:   view dashboard
Usuarios:    view users, create users, edit users, delete users
Roles:       view roles, create roles, edit roles, delete roles
Planning:    view planning, create planning, edit planning, delete planning, export planning
Ideas:       view ideas, create ideas, edit ideas, delete ideas, import ideas, export ideas
Reportes:    view reports, download reports, delete reports
YouTube:     view youtube
Facebook:    view facebook, view facebook comments, view facebook messages
Instagram:   view instagram, view instagram comments, view instagram messages
AI:          generate ai, view ai history, download ai
Empresa:     view empresa, create empresa, edit empresa, delete empresa
Config:      view configuracion, configure work hours, configure youtube, configure dashboard
```

**Redes sociales:** las páginas de Facebook e Instagram ya no dependen de `view empresa`. El hub usa `view facebook`/`view instagram`, y cada bandeja su propio permiso (`view facebook comments`, `view facebook messages`, `view instagram comments`, `view instagram messages`). Las acciones de escritura (publicar, editar/borrar post, responder/ocultar/borrar comentario, enviar mensaje, conectar/desconectar) siguen exigiendo `edit empresa`. La migración `2026_11_05_000001` crea los 6 permisos y los concede a todo rol que ya tenía `view empresa`, así nadie pierde acceso.

### Super Admin Special Behavior
- `activeOrganizationId()` returns `session('active_company_id', $this->organization_id)` — entra/sale de empresas vía `/company/switch` y `/company/platform`
- **Modo plataforma:** sin empresa activa el Super Admin aterriza en `/admin` (dashboard global) con el menú SaaS de 8 secciones. `platform_mode` se comparte como prop Inertia y es `true` si no hay empresa activa **o** si navega rutas `admin.*`. La selección de empresa es una acción secundaria (Topbar / lista de empresas), no un modal obligatorio.
- `PlatformDashboardService` agrega métricas globales sin depender de la empresa activa (usa `withoutGlobalScope('organization')` explícito).
- `UserPolicy::update/delete` — `false` if target is Super Admin and actor is not
- Excluded from `recent_users` in DashboardService

### Navigation Filtering
`resources/js/config/navigation.js` — 14 top-level items (no incluye Notificaciones: vive en el Topbar); **YouTube, Facebook e Instagram llevan `children`** (submenú desplegable: YouTube→Comentarios; Facebook/Instagram→Mensajes+Comentarios) y cada entrada/child tiene `permission` (string, optional) y opcionalmente `roles` (array, optional). Facebook e Instagram se gatean con `view facebook` / `view facebook messages` / `view facebook comments` (e `view instagram ...`), no con `view empresa`. El filtrado por `auth.user.permissions`/`auth.user.roles` vive en **`useNavigation()`** (fuente única que consumen el `Sidebar` y el command palette); items sin reglas son siempre visibles (los hijos se filtran con la misma regla; un grupo con hijos requiere al menos un hijo visible). El estado expandido de los grupos persiste en `localStorage.sidebar_expanded` con comportamiento **acordeón** (solo un grupo abierto a la vez; navegar al hijo de otro grupo cierra el anterior) y el grupo se auto-expande cuando su hijo es la ruta activa. `SidebarItem` alterna el submenú por bubbling en un `div` (`data-parent-row`) porque Inertia `<Link>` anula el `@click` propio (los hijos se cierran el drawer móvil vía evento raíz).

**Menú de plataforma:** `resources/js/config/adminNavigation.js` define las 8 secciones del Super Admin en modo plataforma (Dashboard `/admin`, Empresas `/admin/companies`, Suscripciones `/admin/subscriptions`, Pagos y facturación, Soporte, Roles y permisos, Auditoría `/admin/audit`, Configuración `/admin/settings`). Las pendientes llevan `comingSoon: true`, que `SidebarItem` pinta como badge "Pronto" y la ruta muestra `Admin/ComingSoon`; ya están implementadas **Auditoría** (`Admin/Audit.vue`), **Suscripciones** (`Admin/Subscriptions.vue`) y **Configuración** (`Admin/Settings.vue`). `useNavigation()` conmuta entre este menú y el tenant según `platform_mode`; `CommandPalette` no consulta `/search` en modo plataforma.

---

## Project Structure

### Key Directories
```
app/
├── Enums/              # VideoTaskStatus (backed string enum)
├── Http/
│   ├── Controllers/    # One per module, thin (delegate to services)
│   ├── Middleware/      # HandleInertiaRequests, SecurityHeaders, CheckQuota, EnsureSubscriptionActive, EnsureAnyPermission
│   └── Requests/       # Form request validation
├── Notifications/      # TaskSharedNotification (database+mail)
├── Models/             # Eloquent models (18 total)
├── Policies/           # 11 policies + Concerns/ChecksTenant (tenancy compartida)
├── Services/           # Business logic (platform subfolders: AI/, YouTube/, Facebook/)
├── Support/            # WorkBlocks (block time logic)
└── Traits/             # BelongsToOrganization, OwnedByUser, SharedWithUser, InheritsCreatorWorkGroup

resources/js/
├── Components/
│   ├── Forms/          # TextInput, SearchInput
│   ├── Modals/         # Modal, ConfirmDelete
│   ├── Navigation/     # Sidebar, SidebarItem, Topbar, CommandPalette (Ctrl+K)
│   ├── UI/             # StatCard, Pagination, FlashMessage, ErrorModal, PrimaryButton
│   └── AI/             # UseTaskModal, AiKeySlot
├── Composables/        # useTheme, usePermissions, useNavigation, useDebounce, useCopyFeedback, useFormat, useModalA11y, useTimeAgo, useMessagesInbox, useCommentThreads, useSocialHub
├── config/
│   ├── navigation.js   # Sidebar menu definition
│   ├── statusConstants.js # statusLabels/statusColors/calendarStatusColors (canonical frontend status maps)
│   └── localeLabels.js # localeLabels + localeLabel() for ES/EN/PT... chips
├── Layouts/
│   └── AppLayout.vue   # Main authenticated layout
└── Pages/              # One directory per route module (Planning/ has composables/usePlanning.js)
```

---

## Models

| Model | Table | Traits | Key Relations | Fillable Highlights |
|-------|-------|--------|---------------|---------------------|
| User | users | HasRoles, LogsActivity, HasFactory, Notifiable | organization(), workGroup() | name, email, password, organization_id, work_group_id, settings |
| VideoTask | video_tasks | SoftDeletes, LogsActivity, HasFactory, BelongsToOrganization, SharedWithUser, InheritsCreatorWorkGroup | channel(), sessions(), shares(), dependencies(), dependents(), workGroup() | task_date, time_range, title, script, copy, youtube_url, status, channel_id, locale, key_phrases, translation_group_id, translated_from_task_id, created_by, work_group_id, is_pending |
| TaskDependency | task_dependencies | — (pivote `video_tasks` ↔ `video_tasks`, **sin** `organization_id`) | task(), dependsOn(), creator() | task_id, depends_on_task_id, created_by |
| ExtraTask | extra_tasks | SoftDeletes, BelongsToOrganization, HasFactory, SharedWithUser, InheritsCreatorWorkGroup | shares(), workGroup() | task_date, time_range, title, status, location, work_group_id, created_by |
| WorkGroup | work_groups | BelongsToOrganization | users(), videoTasks(), extraTasks() | name, color, description — área de trabajo por empresa; único `organization_id+name` |
| Organization | organizations | — | users(), channels() | name, logo_path, primary_color, invite codes, **status** (active/trial/suspended/expired, default active), **plan**, **trial_ends_at**, **ai_models** (JSON `{ proveedor: modelo }`, cast `array`); helpers `effectiveStatus()` (trial vencido → expired en-request, sin cron), `isAccessBlocked()`, `statusLabels()` |
| Channel | channels | BelongsToOrganization | — | name, color, youtube_channel_id, channel_url, locales (JSON array) |
| Idea | ideas | BelongsToOrganization | — | channel_id, content, is_used, tags, priority |
| GeneratedVideo | generated_videos | BelongsToOrganization, OwnedByUser | — | idea, script, copy fields, used_in_planner |
| ReportHistory | report_history | BelongsToOrganization | user() | scope, filename, filters_json |
| DayObservation | day_observations | BelongsToOrganization | author() (`created_by`) | task_date, notes, created_by — una nota privada por usuario y día (único `organization_id+task_date+created_by`) |
| WorkSession | work_sessions | BelongsToOrganization, HasFactory, LogsActivity | videoTask() | video_task_id, date, time_range, status, locale, organization_id; activity log `logOnlyDirty` sobre date/time_range/status/locale |
| SocialConnection | social_connections | BelongsToOrganization | — | provider, page_id, page_name, page_picture, access_token (encrypted), user_token (encrypted, long-lived 60d user token), expires_at (user-token expiry), meta (JSON) |
| TaskShare | task_sharings | — (estampa `organization_id` en el hook `creating`; **sin scope de lectura por org**) | shareable() (morphTo VideoTask/ExtraTask), sharedWithUser(), sharedByUser(), organization() | shareable_type, shareable_id, organization_id, shared_with_user_id, shared_by_user_id, accepted_at, role (`reader`\|`editor`); helper `isAccepted()` |
| UsageEvent | usage_events | BelongsToOrganization, HasFactory | user() | organization_id, user_id, event (p.ej. `ai.generate`), quantity, metadata; índice (organization_id, event, created_at) para agregados mensuales |
| AiCredential | ai_credentials | BelongsToOrganization, LogsActivity | organization(), user() (`owner_id`), creator() (`created_by`) | organization_id, owner_type (`organization`\|`user`), owner_id (**0** en la clave de empresa), provider, slot (1–2: principal y respaldo), label, key_encrypted (cast `encrypted`, `$hidden`), key_hint, is_active, last_used_at, last_status (`untested\|ok\|invalid\|rate_limit\|error`), last_error, last_checked_at, created_by; único (organization_id, owner_type, owner_id, provider, slot). La auditoría registra provider/owner/slot/label/is_active, **nunca** el secreto |
| IntegrationCredential | integration_credentials | BelongsToOrganization, LogsActivity | organization(), user() (`owner_id`), creator() (`created_by`) | organization_id, owner_type (`organization`\|`user`), owner_id (**0** en la credencial de empresa), provider (`youtube\|facebook\|elevenlabs\|deepl`), credentials (JSON, cast `encrypted:array`, `$hidden`), last_status (`untested\|ok\|invalid\|rate_limit\|error`), last_error, last_checked_at, created_by; único (organization_id, owner_type, owner_id, provider). `value()`, `hintFor()` y `toPanelArray()` (sólo pistas de secretos). La auditoría registra provider/owner_type/owner_id, **nunca** `credentials` |
| PlatformSettings | platform_settings | — (fila única `id = 1`, sin tenancy) | — | platform_name, support_email, default_trial_days, quota_mode (nullable), safety_ceiling (nullable); helpers estáticos `current()`, `name()`, `supportEmail()`, `defaultTrialDays()`, `quotaMode()`, `safetyCeiling()`; `MAX_TRIAL_DAYS = 365`. Los ajustes de cuota nullable heredan `config/quotas.php`; `default_trial_days = 0` ⇒ alta directa como `active`. `current()` tolera la tabla inexistente (pre-migración) devolviendo defaults |
| OrganizationSubscriptionEvent | organization_subscription_events | BelongsToOrganization | organization(), causedBy() (`caused_by`) | organization_id, caused_by, type (`created\|trial_started\|trial_expired\|plan_changed\|suspended\|reactivated`), from_plan/to_plan, from_status/to_status, trial_ends_at, note; `toPanelArray()` comparte la representación con el panel de suscripciones y la ficha de empresa |

---

## Key Services

| Service | Key Method | Returns |
|---------|-----------|---------|
| `DashboardService` | `stats(scope, authUser)` | Array with counts, period stats, recent activity, status labels |
| `PlatformDashboardService` | `stats()` | Agregados globales del modo plataforma: totales de empresas/usuarios/tareas, uso IA del mes, desglose por estado, empresas recientes y actividad reciente (queries con `withoutGlobalScope('organization')`) |
| `SubscriptionService` | `created(org)`, `suspended(org, fromStatus, note?)`, `reactivated(org, fromStatus, note?)`, `planUpdated(org, previous, note?)`, `trialExpired(org)`, `syncExpiredTrials()` | Única puerta de escritura de `organization_subscription_events`. Cada evento guarda `from_*` (estado previo) y `to_*` (estado actual). `planUpdated` marca `trial_started` si la empresa queda sin plan y con trial vigente; `syncExpiredTrials` persiste `expired` los trials vencidos y es idempotente (lo llama el comando diario y el panel de suscripciones) |
| `PlanningCalendarService` | `snapshot(year, month, weekStart, workBlocks, filters)`, `tasksForDate(date, orgId, filters)` | Full calendar data with tasks and holidays per day. `filters['scope']` ∈ `mine\|group\|global` acota tareas (`applyScope`); `group` exige `group_id` de la empresa activa |
| `UserService` | `create(data)`, `update(user, data)` | User with role assignment, org-scoped; roles resolved via `RoleProvisioningService` (`ValidationException` on Super Admin/inexistent role, self-heals missing Admin/Employee) |
| `RoleProvisioningService` | `ensureDefaultsFor(orgId)`, `ensureRoleFor(orgId, name)`, `resolveFor(orgId, name)` | Single source of the 41-permission catalog and default roles (Super Admin global / Admin 37 perms / Employee 0). Used by seeder, registration, `CompanyController::store`, `UserService` and the `2026_10_07_000001` backfill migration (unique index `organization_id+name+guard_name` on `roles`) |
| `IdeaService` | `list(channelId, search, sort)` | Collection of ideas ordered by used status + sort |
| `ReportService` | `generateAndSave(scope, start, title, days, company, systemName)`, `buildDayGroups(...)` | Saves PDF to the **private** `local` disk (`reports/`, never web-servible), returns filename. `buildDayGroups` agrupa las observaciones de cada día y, si hay más de una (una por usuario), las prefija con el nombre del autor; compara `task_date` contra strings `Y-m-d` (no `Carbon` con hora) para que MySQL y SQLite se comporten igual |
| `AI\AiKeyResolver` | `keysFor(provider, user?, orgId?)`, `keysForOrganization(orgId, provider)`, `flush()` | Resuelve las claves de IA en orden **usuario → empresa**; la base de datos es la única fuente (el `.env` **no** es respaldo en runtime). Memo por request, se limpia en cada escritura del panel. Una fila con `key_encrypted` ilegible (APP_KEY rotada) se marca `invalid` y se salta en vez de romper la petición |
| `AI\AiModelResolver` | `modelFor(provider, orgId?, user?)`, `personalModelFor(provider, user?)`, `companyModelFor(provider, orgId?)`, `storeForOrganization(...)`, `storeForUser(...)`, `options(provider)`, `defaultFor(provider)`, `isValid(provider, model)` | Modelo de IA con jerarquía **usuario → empresa → default de `config/ai.php`**: el personal vive en `users.settings.ai_models` y el de la empresa en `organizations.ai_models` (ambos `{ proveedor: modelo }`). `options()` arma las opciones del select y añade el default si `GEMINI_MODEL` no está en el catálogo. Con empresa explícita (consola) no aplica el modelo personal. La empresa se resuelve igual que las claves (argumento → `AiRequestContext` → usuario autenticado) |
| `AI\GeminiService` | `generateContent(prompt)`, `forOrganization(orgId)` | Fachada de Gemini: rota las claves del resolver con reintentos y deadline de 20 s, pasa el modelo de `AiModelResolver` al provider y anota `last_used_at`/`last_status` (`ok\|rate_limit\|error`) en la fila usada. Si el modelo elegido devuelve 404 (retirado para claves nuevas) o 503 (saturado) reintenta con `ai.providers.gemini.fallback_model` y lo mantiene para el resto de claves. Ya no lanza en el constructor si faltan claves: el error aparece al generar con un mensaje accionable |
| `AI\AiProviderRegistry` | `catalog()`, `forProvider(id)`, `isEnabled(id)` | Catálogo visible en el panel; Gemini está activo y OpenAI/Anthropic aparecen como "Próximamente" (`ai.providers.*.enabled`). Sumar un proveedor = implementar `Contracts\AiProvider`, registrarlo aquí y activar el flag |
| `AI\AiRequestContext` | `set(orgId)`, `organizationId()`, `forget()` | Singleton con la empresa para procesos **sin usuario** (cron `ideas:generate`); `GeminiService` lo usa cuando no hay usuario autenticado |
| `Integrations\IntegrationKeyResolver` | `value(provider, field, user?, orgId?)`, `valuesFor(provider, user?, orgId?)`, `defaultValue(provider, field)`, `flush()` | Jerarquía por campo de las integraciones externas: **usuario → empresa → default del catálogo** (memo por request, `flush()` tras cada escritura del panel); la base de datos es la única fuente, el `.env` no se lee. Los personales sólo aplican a proveedores con scope `both`; en consola usa `AiRequestContext` y sólo ve la empresa. Una fila con `credentials` ilegible (APP_KEY rotada) se salta en vez de romper la petición |
| `Integrations\IntegrationCredentialTester` | `run(credential)` | Prueba real contra el proveedor (YouTube `videos`, Facebook `oauth/access_token`, ElevenLabs `/v1/user` + voz, DeepL `/v2/usage`), completando los campos que falten con los defaults del catálogo. Devuelve `status` (`ok\|invalid\|rate_limit`), `message` y `error`; el 429 se marca como `rate_limit` |
| `Integrations\IntegrationPanelPresenter` | `forSection(user, orgId, section)` | Props del panel de integraciones para una pantalla: filtra el catálogo por `section` (`keys` en `/settings/keys`, `company` en Empresa → Conexiones sociales) y expone, por proveedor, `can_manage_company`/`can_manage_own`, la fila de empresa y la personal con `source`, `value` (sólo no secretos), `hint` e `is_set`. Nunca devuelve secretos |
| `YouTube\YouTubeService` | `forOrganization(orgId)`, `available()`, stats/channel methods | Cliente de YouTube Data API v3 construido en diferido con la clave del `IntegrationKeyResolver` (empresa activa, guardada en el panel); `forOrganization` fija la empresa en procesos que recorren varias orgs |
| `YouTube\AutoPublishService` | `publishLiveScheduled()` | Auto-publishes "scheduled" tasks whose video is already live. Agrupa las tareas por `organization_id` y fija `AiRequestContext` por grupo para usar la clave de YouTube de cada empresa |
| `YouTube\CommentsService` | `channelThreads(channel, limit)`, `channelAvatars(ids)` | Latest comment threads + channel avatar thumbnails (API key resuelta por `IntegrationKeyResolver`) |
| `Facebook\AuthService` | `connect(token, orgId)`, `connection(orgId)`, `pageInfo(orgId)` | SocialConnection (manual token paste) or page info array; `stale: true` when Graph API fails. **Long-lived tokens:** con `app_id`/`app_secret` guardados en el panel (`IntegrationKeyResolver` → tabla `integration_credentials`), `connect()` auto-exchanges any pasted user token via `fb_exchange_token` (60 days), stores the derived page token + the encrypted `user_token`, and sets `expires_at`; without credentials or when pasting a Page token it behaves as before (short-lived, `expires_at = null`). `connection()` silently calls `refreshIfDue()` — re-exchanges the user token and re-derives the page token when `expires_at` is within 7 days (no-op without a stored user token) |
| `AI\ElevenLabsService` | `generateAudio(script)` | Text-to-speech con `api_key`, `voice_id` y `model_id` (default `eleven_multilingual_v2`) resueltos por `IntegrationKeyResolver`; lanza un error accionable que apunta a `/settings/keys` si faltan |
| `AI\DeepLService` | `translate(texts, targetLang)`, `supportedTargets()` | Traducción con `api_key` de DeepL desde el resolver; el endpoint free/pro se elige por la terminación `:fx` de la clave |
| `Facebook\GraphClient` | `get(path, token, params)`, `post(path, token, params)`, `delete(path, token, params)` | Decoded Graph API payload; throws `FacebookGraphException` on errors (DELETE sends params as query string) |
| `Facebook\PageService` | `feed(orgId, limit)`, `insights(orgId, days=28)`, `publish(orgId, message, link?, photo?)`, `updatePost(orgId, postId, message, link?)`, `deletePost(orgId, postId)` | Recent page posts (5 min cache, 60s negative cache); daily views/engagements/video_views (10 min cache, 60s negative); null/error states when disconnected or Graph fails. Mutations need `pages_manage_posts` and clear the feed cache: publish (photo URL → `/{page}/photos`, else message+link → `/{page}/feed`), edit (`POST /{post-id}`), delete (`DELETE /{post-id}`). Hiding own posts is NOT possible via API (Meta rejects `is_published=false` and `is_hidden` on page-owned posts) |
| `Facebook\CommentsService` | `threads(orgId, limit)`, `reply(orgId, commentId, message)`, `hide(orgId, commentId, hidden)`, `delete(orgId, commentId)` | Comment threads on latest posts via one feed call with nested `comments{comments{}}` expansion (2 min cache, 60s negative; excludes the page's own top-level comments, marks `responded` when the page replied); reply posts as the page (needs `pages_manage_engagement`); hide toggles `is_hidden` (reversible), delete removes permanently (`DELETE /{comment-id}`) — both clear the threads cache |
| `Facebook\MessagesService` | `conversations(orgId, platform=null)`, `messages(orgId, convId)`, `send(orgId, convId, text)` | Inbox for both platforms: conversation list (60s cache, 60s negative) filtered by `platform=messenger\|instagram` (cache key suffixed with the platform), thread messages (30s cache), text reply as the page (needs `pages_messaging`; resolves the participant PSID from `GET /{conv-id}?fields=participants`, posts to `/{page-id}/messages` — same endpoint for Messenger PSIDs and Instagram IGSIDs — clears all three conversation caches + the thread cache) |
| `Facebook\InstagramService` | `account(orgId)`, `feed(orgId, limit)`, `insights(orgId, days=28)`, `publish(orgId, caption, image?, video?, reel?)`, `deleteMedia(orgId, mediaId)` | Resolves the linked IG Business account through `GET /{page-id}?fields=instagram_business_account{...}` (10 min cache on success, 60s when unlinked/on failure; `linked:false` + raw `error` on Graph rejection e.g. missing `instagram_*` scopes). Media feed (5 min/60s negative); account insights with metric fallback chain (`reach,impressions,profile_views,follower_count` → down to `reach`; follower_count mapped to last value not sum; 10 min/60s negative). Publish = create container (`image_url` or `video_url`+caption, `media_type=REELS` for reels) → video containers polled for `status_code` up to ~45s → `media_publish` (needs `instagram_content_publish`); delete = `DELETE /{media-id}`; both clear account/feed/comments caches |
| `Facebook\InstagramCommentsService` | `threads(orgId, mediaLimit=8)`, `reply(orgId, commentId, text)`, `hide(orgId, commentId, hidden)`, `delete(orgId, commentId)`, `setLike(orgId, commentId, liked)` | Comments on latest media: media list + one `/{media-id}/comments` call each with nested `replies{...}` (2 min cache, 60s negative; skips the account's own top-level comments, `responded` when a reply username matches the account); reply via `POST /{comment-id}/replies`, hide toggles `hide=true\|false` (reversible), delete removes permanently (`DELETE /{comment-id}`) — all need `instagram_manage_comments`; like/unlike via `POST\|DELETE /{ig-user-id}/likes` with `comment_id` (needs `instagram_manage_engagement`); every mutation clears the threads cache |
| `QuotaService` | `used(org, event)`, `limitFor(event)`, `safetyCeiling()`, `monthlyUsage(org, months=1)`, `isEnforcing()` | Conteo mensual (mes calendario) por org+event desde `usage_events` (consulta con `withoutGlobalScope`); `mode()`/`safetyCeiling()` leen el override de `PlatformSettings` (`quota_mode`, `safety_ceiling`) y caen a `config/quotas.php` (mode observe/enforce, techo duro, limits por evento null = sin límite) cuando el ajuste está vacío |
| `UsageTrackingService` | `record(event, qty=1, metadata=[])` | Inserta `UsageEvent` para la org activa; try/catch — un fallo de tracking nunca rompe el flujo IA que lo origina |
| `TaskShareService` | `sync(task, userIds, roles[], existingScopedToAuthor=false)` | Reemplaza los shares que el usuario actual creó sobre la tarea (`role` default `editor`, se salta a sí mismo) y notifica **solo** a quienes no tenían acceso previo con `TaskSharedNotification` (canales `database` + `mail`). Filtra `userIds` contra `users.organization_id` de la org activa antes de crear/notificar (los ids de otra empresa se ignoran en silencio; sin org activa, p. ej. Super Admin, no filtra) |
| `TaskDependencyService` | `sync(task, dependsOnIds)`, `wouldCreateCycle(taskId, dependencyId)`, `pendingBlockers(task)`, `isBlocked(task)`, `assertCanPublish(task, status)`, `availableTasks(exceptTaskId)` | Reemplaza las dependencias de una tarea. Rechaza auto-dependencia, ids de otra empresa **o no visibles** (`VideoTask::visibleTo()`) y ciclos directos/transitivos (`ValidationException` en `depends_on_ids`). `pendingBlockers` = dependencias fuera de `RESOLVED_STATUSES` (`published`, `cancelled`); `assertCanPublish` sólo bloquea el paso a `published` (422 en `status`) |

---

## Routes

All authenticated routes are under `Route::middleware('auth')` in `routes/web.php`. Protected with `->middleware('can:*')`. Key patterns:
- Resourceful routes for users, roles, ideas, company
- `/planning/*` group under `can:view planning` — includes snapshot, tasks-by-date, occupied-blocks. El índice acepta `scope=mine|group|global` + `group_id`: `PlanningController::requestFilters()` fuerza `mine` a quien no es manager, valida que `group_id` sea de la empresa activa (si no, cae a `global`) y comparte `work_groups`, `scope`, `my_group_id` y `can_view_all_calendars`. Default: Admin `global`, Employee `mine`; `pending_count` y las notas de día quedan fuera del alcance
- `/planning/observation` (`GET ?fecha=`, `POST`) — nota **privada por usuario y día**: tanto la lectura (`PlanningController::getObservation`) como `observations_map` del snapshot filtran `created_by = Auth::id()` sin excepción de rol (ni un Admin lee la nota de otro). Índice único `(organization_id, task_date, created_by)`
- `/tasks/{id}/*` individually permissioned (create, edit, delete); legacy `/video-tasks*` and `/extra-tasks*` only kept as GET redirects. Las rutas anidadas de sesiones (`PATCH|DELETE /tasks/{videoTask}/sessions/{session}`) además exigen que la sesión pertenezca a la tarea de la URL (`abort_unless(..., 404)`), no sólo autorización sobre la tarea
- `/ai/*` throttled at 10 requests/minute for generation endpoints; all generation endpoints (`ai/*`, `tasks/generate-*`, `tasks/translate*`, `ideas/generate`) también llevan `quota:{event}` (ver "Suscripción y cuotas")
- `/settings/keys` — panel de claves (`Settings\ApiKeyController`, `Settings/Keys.vue`): sección de IA (reutiliza `AiKeySlot`, con **2 huecos por proveedor**: principal y respaldo) + integraciones **ElevenLabs y DeepL**. YouTube y Facebook/Instagram viven en Empresa → Conexiones sociales. La página separa el alcance con pestañas **Personal** y **De la empresa**. Se ve con `permission.any:generate ai,edit empresa` y la policy decide qué se puede tocar. Cada integración expone sus campos con `source` (`user\|company\|default`), `value` sólo para los no secretos y `hint` para los secretos. `POST /settings/keys/integrations` hace upsert (campos vacíos = conservar; `required` sólo si no hay valor efectivo en fila propia/empresa/default) y `DELETE .../{credential}` + `POST .../{credential}/test` usan `IntegrationCredentialPolicy`. Escrituras con `throttle:10,1`. **Modelo de IA:** el select "Modelo" aparece en la tarjeta de Gemini en **ambas pestañas**: en "Personal" guarda la preferencia del usuario en `users.settings.ai_models` (con opción "Heredar de la empresa") y en "De la empresa" guarda en `organizations.ai_models`; ambos usan `PUT /settings/keys/ai-model` (`permission.any:generate ai,edit empresa`, `throttle:10,1`; el controlador exige `generate ai` para el alcance personal y `edit empresa` para el de empresa). `AiModelResolver` resuelve **usuario → empresa → default** y valida el valor contra `config/ai.php → providers.<id>.models`; `GeminiService` lo pasa al provider. El botón "Guardar modelo" va en la misma línea que el select. Entradas: tarjeta en `/settings` y botón "Claves" en `/ai`. Las escrituras de claves de IA siguen en `/ai/keys` (`AiCredentialController`); `GET /ai/keys` sólo redirige a `settings.keys`
- `/company/social/credentials` (+ `DELETE .../{credential}`, `POST .../{credential}/test`) — mismas acciones sobre las credenciales de **YouTube** y de la **app de Meta** desde Empresa → Conexiones sociales (`permission.any:view empresa,configure youtube`, `throttle:10,1`). `CompanyController@index|show` arma `social_integrations` con `IntegrationPanelPresenter` (`section = company`) e `integration_organization_id`; `IntegrationCard` se reutiliza con `endpoint` y `organizationId`. El upsert acepta `organization_id` sólo de un Super Admin: uno con otra empresa activa queda bloqueado (403) y la ficha de esa empresa oculta las credenciales
- `/subscription/blocked` — página Inertia de cuenta bloqueada (`Subscription/Blocked`); los usuarios con org suspendida/expirada son redirigidos aquí por el middleware `subscription` (exento: Super Admin, logout, `profile.*`); trial vencido se detecta en-request
- `/admin` (+ `/admin/companies`, `show`, `PATCH .../suspend|activate|plan`) — consola de plataforma bajo `prefix('admin')` + `role:Super Admin`; dashboard global (`PlatformDashboardService`) y listado/detalle de empresas con `users_count`, estado efectivo, plan, `usage_this_month`, usuarios y actividad. Suspend/activate/setPlan auditados con activity log estampado con `organization_id` y registrados en el historial de suscripciones (aceptan `note` opcional ≤500). En `setPlan` la fecha de trial se guarda como fin del día elegido y, si la empresa estaba `expired` con trial futuro, vuelve a `trial`. `/admin/organizations` queda como redirect a `/admin/companies` por compatibilidad. `/admin/billing|support|roles` renderizan `Admin/ComingSoon` (F5+). `/company/switch` acepta `go_to_dashboard` y `/company/platform` borra la empresa activa
- `/admin/settings` — `GET|PUT` (`Admin\SettingsController`, `Admin/Settings.vue`): configuración global de plataforma en `platform_settings` (fila única). Identidad (`platform_name` usada por el `Sidebar`, `support_email` mostrada en `Subscription/Blocked`), alta de empresas (`default_trial_days`: 0 = activa, N = trial de N días con `trial_ends_at` a fin del día) y cuotas (`quota_mode` y `safety_ceiling` nullable — vacío hereda `config/quotas.php` — con badge del valor efectivo y lista read-only de `quotas.limits`). El `PUT` loguea `admin.platform.settings_updated` en el canal `admin` y devuelve flash `success`, o `info` si no hubo cambios. La prop Inertia `platform` (`name`, `support_email`) se comparte desde `HandleInertiaRequests`
- `/admin/subscriptions` — panel de suscripciones (`Admin\SubscriptionController`, `Admin/Subscriptions.vue`): resumen (empresas, activas, en trial, sin acceso, trials que vencen en 7 días), filtros por empresa/estado/plan y, para el historial, por tipo de evento; tabla de empresas con plan, trial y días restantes + timeline paginado (20) de `organization_subscription_events`. Al abrir la página se ejecuta `SubscriptionService::syncExpiredTrials()`, que persiste el estado `expired` de los trials vencidos. La ficha de empresa muestra los últimos 15 eventos y enlaza aquí
- `/admin/audit` — auditoría global (`Admin\AuditController`, `Admin/Audit.vue`): lee `activity_log` **sin scoping de empresa** y pagina 30 por página; filtros por texto (descripción + nombre/email del causante), empresa, evento (`created|updated|deleted|restored`), canal de log (`default`, `admin`), y rango `from`/`to` (fechas inválidas se ignoran). Cada fila expande los cambios (`attributes`/`old` de Spatie o claves directas de los logs de consola). Incluye resumen total/hoy/7 días y acceso directo desde la ficha de empresa
- Translation: `GET /tasks/translate-candidates` (registered **before** `GET /tasks/{video_task}`, `can:view planning`), `POST /tasks/translate` (fill fields, `can:generate ai` + throttle), `POST /tasks/{id}/translate` and `POST /tasks/{id}/translate-content` (`can:create planning` + `can:generate ai` + throttle)
- `/company/*` CRUD + channel/invite sub-routes. La ficha de empresa (`Company/Index.vue`) se organiza en **pestañas** en este orden: General (identidad + invitaciones) → Equipos (grupos + miembros) → Conexiones (credenciales de API primero, luego Página de Facebook y acceso a claves de IA) → Canales; la pestaña activa se refleja en `?tab=general|teams|connections|channels` con `history.replaceState` (conserva el estado de Inertia y permite compartir/refrescar). `CompanyController` expone `integrations_ready` (`{youtube, facebook}`) resuelto con `IntegrationKeyResolver` (empresa → default) para quien no puede ver las credenciales: **Canales queda deshabilitado** mientras YouTube no tenga `api_key` (un deep link a `?tab=channels` cae a Conexiones) y el formulario de conexión de Facebook se reemplaza por un aviso + botón "Configurar credenciales" hasta que `app_id` y `app_secret` estén resueltos. `update` exige autorización sobre la **empresa destino**, no sólo el permiso `edit empresa`: `UpdateOrganizationRequest::authorize()` → `can('update', $company)` **y** `CompanyController::update` → `$this->authorize('update', $company)` (sin esto, un Admin de la empresa A podía renombrar la empresa B)
- `/company/groups` (+ `PUT|DELETE /company/groups/{id}`, `POST /company/groups/assign`) — CRUD de grupos de trabajo y asignación de miembros (`WorkGroupController` + `WorkGroupPolicy`, permisos `view empresa`/`edit empresa` + org; un SA puede administrar los grupos de la empresa que abre). Al borrar un grupo se limpian en transacción `users.work_group_id`, `video_tasks.work_group_id` y `extra_tasks.work_group_id` (no hay FK física por SQLite). La asignación valida `user_id` y `work_group_id` contra la empresa activa
- `/facebook` — Facebook hub page (page info, insights chart with `?days=7|28|90` range (invalid → 28) + previous-period comparison (delta % + dashed lines), publication health card, top posts, recent feed with engagement totals, connect/disconnect), `can:view facebook`; clicking a post (feed card or top-posts row) opens `Components/Modals/PostPreviewModal.vue` — a native Facebook-style mockup (avatar/page name/time + globe, linkified text with blue hashtags, image **or playable video** — feed requests `attachments{media{source},media_type}` and the modal embeds `video_url` with controls, poster = `full_picture`, play overlay when the source is missing —, like/comment counts, Me gusta/Comentar/Compartir row); the old image lightbox was removed. Sidebar item uses `view facebook`. Insights use only metrics alive after Meta's June 2026 Page Insights deprecation (`page_views_total`, `page_post_engagements`, `page_video_views` — legacy ones like `page_impressions`/`page_engaged_users`/`page_fan_adds` now return "(#100) The value must be a valid insights metric"); on failure the UI shows the raw Graph error
- `/company/facebook/connect|disconnect` — manual token paste (no OAuth redirect flow), `can:edit empresa`; accepts a **User Access Token** (exchanged server-side to a 60-day token when App ID/Secret are configured — flash reports the expiry date) or a legacy Page Access Token (~1h, flash warns); validated via `me/accounts`/`me?fields=id,name,picture{url},followers_count,fan_count`
- `/facebook/comments` — comment inbox of latest posts (todos/sin responder filters, reply form, hide toggle + delete behind `ConfirmDelete`), `can:view facebook comments`; `POST /facebook/comments/reply|/facebook/comments/hide|/facebook/comments/delete` (`can:edit empresa`, throttle 10/min each, `comment_id` regex-validated `[A-Za-z0-9._-]{1,64}`, flash success/error with raw Graph message)
- `/facebook/messages` — Messenger inbox (`platform=messenger` filter; conversation list + chat thread selected via `?conversation={conv-id}`, regex-validated `[A-Za-z0-9._-]{1,128}`), `can:view facebook messages`; `POST /facebook/messages/send` (`can:edit empresa`, throttle 10/min, text ≤1000 chars, flash success/error with raw Graph message; requires the `pages_messaging` token permission)
- `/facebook/publish` — publish a post now from the hub's "Publicar" modal (message required ≤10000, optional `link`/`photo` URLs), `can:edit empresa`, throttle 10/min, flash success/error with raw Graph message; requires `pages_manage_posts` on the token
- `/facebook/posts/update|delete` — per-post actions from the hub feed cards (edit modal with message + optional link replace; delete behind `ConfirmDelete`), `can:edit empresa`, throttle 10/min each, `post_id` regex-validated `[A-Za-z0-9._-]{1,64}`, flash success/error with raw Graph message
- `/instagram` — Instagram hub (account card, insights chart with `?days=7|28|90` + previous-period comparison, media grid with type badges/top-3/health card, publish modal, delete behind `ConfirmDelete`), `can:view instagram`; clicking a media card (grid or top-3 row) opens `PostPreviewModal` — a native Instagram-style mockup (gradient-ring avatar, username, uppercase date, media on black — VIDEO/REELS embedded with native controls, heart/comment/send + bookmark row, likes, linkified caption, "Ver todos los comentarios"); the old image lightbox was removed. Sidebar item uses `view instagram`. Rides on the Facebook connection — states: no FB page (CTA to `/facebook`), page without linked IG (linking steps + refresh), Graph error (raw error + copyable OAuth URL with `instagram_*` scopes). Insights try progressive metric sets and map `follower_count` to the latest value (level metric). Videos poll the container `status_code` (FINISHED/ERROR) before `media_publish`; caption edit is NOT supported by the IG API (no edit button)
- `/instagram/comments` — comment inbox of latest media (todos/sin responder filters, reply form "respondes como @username", heart like button per comment (session-local state — the API has no liked-by-you field), hide toggle + delete behind `ConfirmDelete`), `can:view instagram comments`; `POST /instagram/comments/reply|/hide|/delete|/like` (`can:edit empresa`, throttle 10/min, `comment_id` regex-validated `[A-Za-z0-9._-]{1,64}`, flash success/error with raw Graph message)
- `/instagram/messages` — Instagram DM inbox (`platform=instagram` filter, same conversation/thread/send flow as Messenger via `MessagesService`; entrada propia en el submenú de Instagram), `can:view instagram messages`; `POST /instagram/messages/send` (`can:edit empresa`, throttle 10/min, text ≤1000 chars, flash success/error with raw Graph message; requires `instagram_manage_messages` + the account's "connected tools" toggle). **Status: "En implementación"** — the page shows a badge and, on read failure, an "en implementación" notice explaining that Meta requires App Review/Advanced Access of `instagram_manage_messages` (dev-mode subcode 2534084: conversations from users without an app role make the listing time out); the raw Graph `error_message` is collapsed under "Detalle técnico"
- `/instagram/publish` — publish now (caption ≤2200 optional; `image_url`/`video_url` required_without each other; `reel` flag → `media_type=REELS`), `can:edit empresa`, throttle 10/min; requires `instagram_content_publish`
- `/instagram/media/delete` — delete own media, `can:edit empresa`, throttle 10/min, `media_id` regex-validated, flash success/error
- `/youtube/comments` inbox of latest YouTube comment threads, last 7 days only (`can:view youtube`, API key only, 120s per-user cache)
- `/task-reports/pdf` — `permission.any:download reports,export planning` (middleware propio `EnsureAnyPermission`, alias `permission.any`): el `can:` nativo combina permisos con AND y aquí hay dos vías válidas de acceso. El controlador mantiene el mismo chequeo como defensa en profundidad
- Drag & drop del calendario semanal: `POST /tasks/{video_task}/move` (JSON `task_date` + `time_range`, `Gate::authorize('update')`, valida día laborable/bloque vía `PlanningValidator` y hace bust de caché) y `PATCH /tasks/extra/{extra_task}/move` (mismo contrato, valida además que ninguna otra extra ocupe el bloque). Las sesiones se mueven reutilizando `PATCH /tasks/{video_task}/sessions/{session}` con `date`+`time_range`
- Dependencias entre tareas: `depends_on_ids` se envía en el `POST/PUT` de `/tasks` (validado por `StoreVideoTaskRequest` + `TaskDependencyService`); `tasks.show` expone `dependencies`, `dependents` e `is_blocked`, y `tasks.edit`/`tasks.create` exponen `available_tasks` (tareas visibles de la empresa, sin la propia). Publicar estando bloqueado devuelve 422 en `status`; borrar una tarea con dependientes devuelve 422 (JSON) o `back()->with('error')`
- `/settings` — `GET` con `can:view configuracion`; `PUT` con `permission.any:configure work hours,configure youtube,configure dashboard` (el controlador valida lo mismo con `hasAnyPermission`)
- `/report-history*` — `can:view|download|delete reports` en la ruta y **`ReportHistoryPolicy`** en el controlador (`viewAny` para el listado + `viewAll` para decidir si se ven los reportes de toda la empresa, `download`/`delete` con permiso + org + propiedad/manager). El listado ya no decide con `hasRole` a mano
- `/task-shares/*` — compartir tareas (JSON, no Inertia): `GET /task-shares/users` (`can:view planning`, usuarios de la org menos uno mismo), `POST /task-shares` y `POST /task-shares/unshare` (`can:edit planning`; `shareable_type` ∈ `video_tasks|extra_tasks`, `roles` ∈ `reader|editor`, `user_ids` validados con `Rule::exists(...)->where('organization_id')`), `POST /task-shares/{taskShare}/accept|reject` (`can:view planning`). Solo el creador de la tarea puede compartir/deshacer; aceptar/rechazar solo el destinatario (`abort(403)`). Consumido por `Components/Modals/ShareModal.vue`, `Planning/Components/DaySidebar.vue`, `VideoTaskForm.vue`, `ExtraTaskModal.vue`, `Topbar.vue` y `Pages/Notifications/Index.vue`
- `/search` — búsqueda global del command palette (JSON, `throttle:60,1`, **sin `can:*`**): `SearchController@index` valida `q` (2–100) y poda cada grupo por permiso del actor — tareas y extras (`view planning`, con `visibleTo()` y `is_pending = false`), ideas (`view ideas`), usuarios (`view users`, scoping por org activa y sin Super Admin salvo que el actor lo sea) y canales (`view empresa`). En modo plataforma (Super Admin sin empresa activa) devuelve `total: 0` y `groups: []` para no filtrar datos cross-org. Máximo 5 por grupo; `total` y `groups` vacío cuando no hay match. URLs: tarea `/tasks/{id}`, extra `/planning?date=YYYY-MM-DD` (deep link de `usePlanning`), idea `/ideas?q=...&channel_id=...`, usuario `/users?search=...` y canal `/planning?channel_id=...` con fallback a `/company` si no puede ver planificación
- `/notifications*` — bandeja del Topbar + página `Notifications/Index`: `GET /notifications/unread`, `GET /notifications` (historial), `POST /notifications/{id}/read`, `POST /notifications/read-all`, `POST /notifications/clear-all` (throttle 60/min, sin `can:*`). El payload es genérico (`type` = `task_share`, `actor_name`, `title`, `message`, `action_url` y `task_share_id` / `share_role` / `task_title`), así que el frontend pinta las notificaciones con la misma tarjeta. `TaskSharedNotification` envía por `database` **y** `mail` (sin `ShouldQueue`: el email sale en la misma request)

---

## Frontend Component Conventions

### Layout
- `AppLayout.vue` — provides `sidebarCollapsed`, `toggleSidebar`, `mobileSidebarOpen`, `closeMobileSidebar` via `provide()`; child components (Sidebar/SidebarItem) use `inject()`. Dark mode lives in the `useTheme` composable (used directly by Topbar).
- Sidebar width: `w-64` expanded, `w-16` collapsed. Main content margin adjusts via `lg:ml-64` / `lg:ml-16`.
- Topbar is fixed. Main has `pt-[88px] sm:pt-[112px]`.

### StatCard
Props: `title` (String), `value` (String|Number), `color` (String, optional). When color is set: 3px top border + colored value text.

### Pagination
Used by users, roles, task history. Laravel pagination links rendered as Vue components.

### SearchInput
Props: `modelValue` (String). Emits `update:modelValue`. Placeholder "Buscar...". Width `w-full md:w-80`. Debounce is handled by the parent page via `useDebounce(search, cb)` (400ms).

### Shared Composables (`resources/js/Composables/`)
- `usePermissions()` — `{ can }` for permission checks (canonical; replaces per-page `const can` copies). Exception: `AI/Index.vue` keeps its local copy (part of the untouchable `/ai` block).
- `useNavigation()` — `{ items }` con el menú de `config/navigation.js` ya filtrado por permiso/rol (incluye el colapso de grupos sin hijos visibles). Fuente única que consumen `Sidebar.vue` y `CommandPalette.vue`.
- `useDebounce(source, cb, delay=400)` — watch with debounce (search filters).
- `useCopyFeedback()` — `{ copiedKey, copy(text, key) }` clipboard + 1500ms check feedback.
- `useTimeAgo()` — `{ timeAgo(iso) }` relative time in ES ("hace 3 h", "ayer") with formatted fallback; used by the Facebook hub, comments inbox, messages inbox and Instagram hub/comments.
- `useFormat()` — `{ formatDate, formatDateTime, formatShortDate, formatChartDate, formatNumber }` unified es-PE date helpers + `1500 → "1.5K"` abbreviation; replaces the per-page `formatDate`/`formatNumber` copies (AI history, FB/IG hubs + chart labels, YT comments/index, VideoTasks/Show, Roles/Edit, PostPreviewModal). Do NOT use it in `usePlanning.js` (its `formatDate` is a key for API calls, not display).
- `useMessagesInbox(props, { sendUrl })` — state + Inertia reloads + send flow shared by `Facebook/Messages.vue` and `Instagram/Messages.vue` (conversation list/filter, thread scroll-to-bottom, `selectConversation`, `refresh`, `sendMessage`). Templates stay per-platform for theming (FB blue vs IG gradient).
- `useCommentThreads(props, { replyUrl, hideUrl, deleteUrl, hiddenField, likeUrl })` — shared by `Facebook/Comments.vue` and `Instagram/Comments.vue`: filters, reply form, hide toggle, delete confirm and (IG only) likes. `hiddenField` is `is_hidden` on FB and `hidden` on IG; `likeUrl` is only passed by Instagram.
- `useSocialHub(props, { items, dateField, weekdayMetric, metrics, deltaKeys })` — analytics of the FB/IG hub pages: insights range watcher, previous-period `deltas`, line-chart `chartData`/`chartOptions` (palette per metric), publication `health`, `postStreak`, `weekdayStats`, `thisMonthCount`, `feedTotals`, `avgEngagement` and `topItems`/`rankOf`. Only the metric keys (`views/engagements` vs `reach/impressions/followers`) and the feed date field (`created_time` vs `timestamp`) differ per platform.
- `useModalA11y()` — Escape + focus trap + focus restore for modals; used by Modal, AlertModal, ConfirmDelete and PostPreviewModal (role=dialog/alertdialog + aria-labelledby).
- `useTheme()` — dark mode.

### ErrorModal
Global 403 modal (backdrop, icon, "Entendido" button, navigates back). Triggered by Inertia error responses.

### Modals
- `Modal.vue` — reusable overlay with `max-h-[90vh] overflow-y-auto mx-4`
- `ConfirmDelete.vue` — confirmation dialog for deletions

---

## Key UI Patterns
- **Color picker:** White circle (`w-8 h-8 rounded-full border-2 border-gray-300`) with smaller inner circle (`w-5 h-5 rounded-full`) for the selected color
- **Dashboard stat grid:** 2 columns mobile (`grid-cols-2`), 5 columns desktop
- **Ideas page:** 3-column grid `lg:grid-cols-[220px_1fr_280px]` — only center column scrolls
- **YouTube videos:** 2 cards per row on mobile (`grid-cols-2`)
- **Copy button:** Check icon with pop animation (CSS `pop` keyframes)
- **Password toggle:** `Forms/TextInput.vue` and the Breeze `TextInput.vue` render an Eye/EyeOff button automatically when `type="password"` (`aria-label` + `aria-pressed`); the Meta token inputs in `Company/Index.vue` and `Facebook/Index.vue` keep their own local toggle.
- **Toggle sidebar:** Persisted in localStorage
- **Dark mode:** Tailwind `dark:` classes, toggled via `useTheme` composable
- **Responsive modals:** `mx-4 max-h-[90vh] overflow-y-auto`
- **Drag & drop (calendario semanal):** HTML5 nativo, sin librerías. `CalendarWeek.vue` marca cada placement con `draggable="canEdit"`, escucha `dragstart/end` y `dragenter/over/leave/drop` en las celdas (resaltadas con `ring-inset ring-indigo-500`), ignora días no laborables y emite `moveTask({ task, date, time_range })`; `usePlanning.js` lo traduce a tres endpoints distintos (video / extra / sesión). Los placements llevan `task_date` y, si son sesiones, `is_session` + `session_id`
- **Dependencias:** `VideoTaskForm.vue` pinta una card "Depende de" (búsqueda + checkboxes + chips con fecha y estado) alimentada por la prop `available_tasks`; `Show.vue` añade el banner "Tarea bloqueada", la card Dependencias/Bloquea a y deshabilita el botón "Publicado" cuando `is_blocked`, mostrando el 422 de `status` dentro de `CompleteVideoUrlModal` (prop `server_error`)
- **Grupo de trabajo en tareas:** `VideoTaskForm.vue` y `ExtraTaskModal.vue` muestran un select "Grupo de trabajo" sólo cuando la prop de grupos trae opciones (`available_work_groups` / `work_groups`); la primera opción es `null` = "Sin grupo (usa el del creador)". `VideoTaskController::workGroupOptions()` devuelve `[]` a quien no es Super Admin/Admin y los controladores hacen `unset($validated['work_group_id'])` para no-managers (un Employee nunca reasigna)
- **Alcance del calendario:** `Planning/Index.vue` pinta el selector "Mi calendario / Grupo: X / Toda la empresa" sólo si `can_view_all_calendars`; `usePlanning.js` traduce a `scope` + `group_id` (con `matchesScope()` para los filtros de cliente) y el backend fuerza `mine` a los no-managers

---

## Common Pitfalls

### BelongsToOrganization Global Scope
Every query on scoped models auto-filters by `organization_id`. For Super Admin switching companies, this uses `session('active_company_id')`. The scope is **fail-closed**: authenticated non–Super Admin users without an org match nothing; unauthenticated context (console/seed/queue) is unfiltered. To query across orgs, use `->withoutGlobalScope('organization')`. **Excepción fail-open:** un Super Admin autenticado **sin** empresa activa no filtra nada (ve todas las orgs) — de ahí que el middleware `company.context` bloquee las rutas tenant en modo plataforma y que `PlatformDashboardService`/admin queries usen `withoutGlobalScope` explícito para no depender de la sesión.

### Task sharing (`TaskShare` / `SharedWithUser`)
`TaskShare` **no** lleva `BelongsToOrganization`: estampa `organization_id` en el hook `creating` (contexto del usuario autenticado) pero no filtra lecturas por org. La seguridad depende de `shared_with_user_id`/`shared_by_user_id` y de que `TaskShareController` valide `user_ids` con `Rule::exists('users', 'id')->where('organization_id', $orgId)` **y** de que `TaskShareService::sync()` vuelva a filtrar contra la org activa (defensa en profundidad: `shared_user_ids` también llega desde `StoreVideoTaskRequest`/`StoreExtraTaskRequest`) — si agregás otro punto de escritura de shares, replicá ambas validaciones. Además, cualquier consulta nueva sobre `VideoTask`/`ExtraTask` debe encadenar `->visibleTo()`: el scope no es global y su ausencia hace que un Employee vea tareas de otros usuarios de su org.

### Activity Log
Only logs changes (dirty), not full snapshots. Uses `logOnlyDirty()`. The `activity_log` table **does** have a nullable `organization_id` column (migration `2026_10_09_000003`): `BelongsToOrganization::tapActivity()` and `User::tapActivity` stamp it on every write, so activity queries *can* be scoped by org/model instance.

### Task dependencies (`task_dependencies`)
Pivote `video_tasks` ↔ `video_tasks` **sin `organization_id`** ni global scope: ambas puntas ya las acota `VideoTask`. La escritura vive sólo en `TaskDependencyService::sync()`, que valida tenant **y visibilidad** (`VideoTask::visibleTo()`: propias o compartidas) y ciclos antes de `syncWithPivotValues(['created_by' => auth()->id()])`. `store`/`update` envuelven la escritura + el sync en `DB::transaction` para que un ciclo o un id inválido no deje una tarea huérfana. Sólo `published` y `cancelled` desbloquean (`RESOLVED_STATUSES`), y el bloqueo únicamente se aplica al pasar a `published` (`updateStatus` y `update`). Borrar una tarea con `dependents` devuelve 422 (JSON) o flash `error`. Si agregás otro punto de escritura, llamá siempre al servicio.

### Notificaciones
`TaskSharedNotification` usa `via: ['database', 'mail']` y **no** implementa `ShouldQueue`: se envía en la misma request (no requiere worker). El frontend consume un payload genérico (`type`, `actor_name`, `title`, `message`, `action_url`), así que cualquier notificación nueva debe respetar esas claves.

### Grupos de trabajo (`work_groups`)
Un usuario pertenece como máximo a **un** grupo (`users.work_group_id`, nullable); las tareas llevan su propio `work_group_id` y el trait `InheritsCreatorWorkGroup` lo rellena con el del creador cuando llega `null`. No hay FK física hacia `work_groups` en `users`/`video_tasks`/`extra_tasks` (SQLite de tests): al borrar un grupo, `WorkGroupController::destroy` limpia las tres referencias en transacción. `work_group_id` es un campo **explícito** en `StoreVideoTaskRequest`/`StoreExtraTaskRequest` validado contra la empresa activa; los controladores lo descartan para quien no es Super Admin/Admin, así que un Employee no puede reasignar tareas a otro grupo. Si agregás otro punto de escritura de tareas, respetá esa guarda (o el selector del formulario) — si no, se puede saltar el alcance `group` del calendario.

### Alcances del calendario (`scope`)
`PlanningController::requestFilters()` resuelve `scope` ∈ `mine|group|global` y `group_id`. Sólo managers (Super Admin/Admin) pueden pedir `group`/`global`; cualquier otro usuario queda forzado a `mine` en el backend (no confíes sólo en el selector del frontend). `group` exige un `group_id` que exista en la empresa activa (si no, cae a `global`). `mine` = `created_by = yo OR share aceptado` (no usa `visibleTo()` directamente porque el alcance es una capa encima). `pending_count` y `observations_map` quedan fuera del alcance a propósito.

### Topbar Memory Leak
Topbar listens for `scroll` event on `window`. Must call `removeEventListener('scroll', handler)` in `onUnmounted`.

### VideoTaskForm Block Selection
When URL params set `time_range` and that block is occupied, the form auto-selects the first free block instead. The watch fetches occupied blocks after mount and re-evaluates.

### Task Language (multi-language channels)
Channels have `locales` (JSON array, one or many) and each task stores its own `video_tasks.locale`, which must belong to `channel.locales`. `VideoTaskController::resolveTaskLocale()` validates/default this on store/update; `translateTask` rejects a target channel that doesn't support the chosen locale with 422. Sessions inherit the task's locale.

### CSP & Media (SecurityHeaders middleware)
`app/Http/Middleware/SecurityHeaders.php` sets the CSP on every response. It now includes `media-src 'self' data: https:` — without it, `<video>`/`<audio>` from external CDNs (fbcdn/instagram) are blocked by the browser with the misleading error `MEDIA_ELEMENT_ERROR: Media load rejected by URL safety check` (Blink's `IsSafeToLoadURL` → CSP path; the URL itself may return HTTP 200). `img-src` already allowed `https:`; media-src mirrors it. Vite dev sources are appended only in `local` + `public/hot`.

### Graph API attachments (2026)
`attachments{type}` and `attachments{media{type}}` no longer exist ("Tried accessing nonexisting field (type)"). Use `attachments{media{source},media_type}` — `media_type === 'video'` identifies video posts/reels and `media.source` is a directly playable mp4 URL (used by `PageService::mapPosts` → `is_video`/`video_url`, embedded in `PostPreviewModal`).

### Claves de IA (`ai_credentials`)
Se administran desde `/settings/keys` (personales y de la empresa; antes `/ai/keys`, que hoy sólo redirige). El panel ofrece **2 huecos por proveedor**: principal (slot 1) y respaldo (slot 2); `config/ai.php → max_keys_per_provider = 2`, la validación rechaza slots mayores y `AiKeyResolver` filtra `slot <= 2`. Orden de resolución: **usuario → empresa**; la base de datos es la única fuente y el `.env` (`GEMINI_API_KEY`, `GEMINI_KEY_1..4`) ya **no** es respaldo en runtime — sólo lo lee el comando puntual `ai:import-env-keys` para copiar claves existentes a la BD. La clave de empresa usa `owner_id = 0` porque MySQL permite duplicados en un índice único cuando hay `NULL`; el `provider` y el `slot` completan la unicidad. El secreto va con cast `encrypted` (depende de `APP_KEY`) y `$hidden`: al rotar `APP_KEY` el resolver captura `DecryptException`, marca la fila `invalid` y sigue con la siguiente clave (nunca un 500). Cualquier consulta/servicio nuevo que use IA debe pasar por `AiKeyResolver` (vía `GeminiService`) para no saltarse la jerarquía ni la rotación. En consola el contexto de empresa se declara con `AiRequestContext` (lo hace `ideas:generate`); sin usuario y sin contexto sólo se ven las claves de empresa de la org activa. La auditoría excluye `key_encrypted` y `key_hint` no revela el secreto. **Prefijos de clave:** `ai.providers.<id>.key_prefix` acepta un string o un array; Gemini declara `['AIza', 'AQ.']` porque Google emite ambos formatos. La validación (`StoreAiCredentialRequest`, `UpdateAiCredentialRequest`) y `ai:import-env-keys` usan `AiProviderRegistry::acceptsKey()` / `prefixHint()`; no compares el prefijo a mano.

**Modelo por usuario y por empresa:** el modelo no vive en la fila de la clave: el personal se guarda en `users.settings.ai_models` y el de la empresa en `organizations.ai_models` (ambos `{ proveedor: modelo }`). `AiModelResolver` resuelve **usuario → empresa → default de `config/ai.php`** (con empresa explícita o en consola no aplica el personal), validando siempre contra el catálogo `ai.providers.<id>.models`. El catálogo de Gemini arranca con `gemini-3.8-flash` (default, `GEMINI_MODEL`), incluye los alias `gemini-flash-latest`/`gemini-flash-lite-latest` y conserva la familia 2.5 para claves antiguas; `ai.providers.gemini.fallback_model` (`gemini-flash-lite-latest`) es el modelo al que `GeminiService` cae si el elegido devuelve 404 (retirado para claves nuevas) o 503 (saturado). El panel lo expone por proveedor como `model` (efectivo), `company_model` (el de la empresa), `personal_model` (el del usuario o `null` = hereda), `models` (opciones), `can_edit_model` (sólo `edit empresa` + proveedor con catálogo) y `can_edit_personal_model` (sólo `generate ai` + proveedor con catálogo); se guarda con `PUT /settings/keys/ai-model` enviando `scope` (`user|company`). `AiProvider::generate()` acepta `?string $model` y `GeminiProvider` filtra el nombre antes de interpolarlo en la URL. Un proveedor sin `models` no ofrece selector.

### Credenciales de integraciones (`integration_credentials`)
Cada proveedor declara en `config/integrations.php` su `scope` (`company` para YouTube/Facebook, `both` para ElevenLabs/DeepL), su `section` (**`company`** → Empresa → Conexiones sociales, **`keys`** → `/settings/keys`), `docs_url` y `fields` (label, `secret`, `required`, `rules`, `prefix`, `default`). `IntegrationPanelPresenter::forSection()` arma las props de cada pantalla y `IntegrationCard` se reutiliza con `endpoint`/`organizationId`. Una fila por `organization_id + owner_type + owner_id + provider` con `owner_id = 0` para la empresa; `credentials` va con cast `encrypted:array` y `$hidden`. La jerarquía por campo la resuelve `IntegrationKeyResolver` (**usuario → empresa → default**), memoizado por request y con `flush()` tras cada escritura del panel; en consola toma la empresa de `AiRequestContext`. La base de datos es la única fuente: el `.env` no se consulta en runtime. Todos los servicios que usan estas APIs (`YouTubeService`, `YouTube\CommentsService`, `Facebook\AuthService`, `ElevenLabsService`, `DeepLService`) consultan ese resolver — no leas `config('services.*')` directamente o te saltas el panel. Los campos vacíos en el upsert significan "conservar"; un `required` sólo se exige cuando no hay valor efectivo en ninguna fuente. Las pruebas contra el proveedor las hace `IntegrationCredentialTester` (429 → `rate_limit`, resto → `invalid`). La auditoría registra provider/owner_type/owner_id, **nunca** `credentials`.

### Organization IDs
- Admin/Employee roles have `organization_id` set in roles table
- Super Admin role has `organization_id = null` (global)
- User creation uses `Auth::user()->activeOrganizationId()`

### PDF Generation
Uses `barryvdh/laravel-dompdf`. Templates in `resources/views/pdf/`. Logo passed as base64. Color applied inline. Letter page size.

---

## Commands

```bash
npm run dev        # Vite HMR
npm run build      # Prod build
php artisan migrate
php artisan db:seed
php artisan permission:cache-reset   # After permission changes
php artisan tasks:publish-scheduled  # Auto-publish "scheduled" tasks already live on YouTube (also scheduled every 15 min)
php artisan ai:import-env-keys {organization}  # Importación puntual: copia las claves GEMINI_* del .env a los huecos de la empresa (--provider=gemini --dry-run)
php artisan subscriptions:sync-expired  # Persiste `expired` en empresas con trial vencido + evento de historial (también diario 00:15)
./vendor/bin/pint                     # PHP formatting
php artisan test                      # PHPUnit
composer dev                          # Serve + queue + logs + Vite
```
