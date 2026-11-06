<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\PlatformDashboardService;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(PlatformDashboardService $platform): Response
    {
        return Inertia::render('Admin/Dashboard', [
            'stats' => $platform->stats(),
        ]);
    }
}
