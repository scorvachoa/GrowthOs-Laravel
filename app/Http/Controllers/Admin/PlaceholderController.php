<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Secciones del menú de plataforma que todavía no se implementan. La ruta
 * existe para que el menú sea navegable, pero la página lo dice abiertamente
 * en lugar de mostrar datos inventados.
 */
class PlaceholderController extends Controller
{
    public const SECTIONS = [
        'subscriptions' => [
            'title' => 'Suscripciones',
            'description' => 'Planes, altas, renovaciones y estado de las suscripciones de cada empresa.',
        ],
        'billing' => [
            'title' => 'Pagos y facturación',
            'description' => 'Pagos recibidos, ingresos del mes y facturas emitidas por empresa.',
        ],
        'support' => [
            'title' => 'Soporte',
            'description' => 'Incidencias y solicitudes de las empresas, con su seguimiento.',
        ],
        'roles' => [
            'title' => 'Roles y permisos',
            'description' => 'Configuración de accesos y privilegios de los administradores de plataforma.',
        ],
        'audit' => [
            'title' => 'Auditoría',
            'description' => 'Registro de acciones realizadas en el sistema, filtrable por empresa y usuario.',
        ],
        'settings' => [
            'title' => 'Configuración',
            'description' => 'Ajustes generales del SaaS: identidad, moneda, impuestos y límites por defecto.',
        ],
    ];

    public function show(Request $request): Response
    {
        $key = (string) $request->route('section');

        abort_unless(isset(self::SECTIONS[$key]), 404);

        return Inertia::render('Admin/ComingSoon', [
            'section' => [
                'key' => $key,
                ...self::SECTIONS[$key],
            ],
        ]);
    }
}
