<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Autoriza la petición si el usuario tiene AL MENOS UNO de los permisos
 * indicados. El middleware nativo `can:` de Laravel combina varios permisos
 * con AND, así que no sirve para rutas que aceptan varias vías de acceso
 * (p. ej. descargar el PDF con `download reports` o con `export planning`).
 */
class EnsureAnyPermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        // Laravel separa los parámetros por coma sin recortar espacios
        // ("configure youtube" llega como " configure youtube").
        $permissions = array_filter(array_map('trim', $permissions));

        abort_unless($user && $permissions !== [] && $user->hasAnyPermission($permissions), 403);

        return $next($request);
    }
}
