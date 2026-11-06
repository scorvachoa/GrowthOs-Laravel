<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Un Super Admin sin empresa activa está en "modo plataforma": sólo puede
 * navegar por /admin, su perfil, notificaciones y las acciones globales de
 * empresa. El resto de rutas son tenant y quedan bloqueadas.
 *
 * Sin este bloqueo el scope global de BelongsToOrganization es fail-open para
 * el Super Admin sin organización: vería (y escribiría) datos de todas las
 * empresas mezclados, con organization_id nulo en los registros nuevos.
 */
class EnsureCompanyContext
{
    /**
     * Rutas permitidas sin empresa activa.
     */
    private const EXEMPT = [
        'admin',
        'admin/*',
        'search',
        'profile',
        'profile/*',
        'notifications',
        'notifications/*',
        'company',
        'company/*',
        'logout',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->hasRole('Super Admin')) {
            return $next($request);
        }

        if ($user->activeOrganizationId()) {
            return $next($request);
        }

        if ($request->is(...self::EXEMPT)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'error' => 'Selecciona una empresa para continuar.',
            ], 403);
        }

        return redirect()->route('admin.dashboard');
    }
}
