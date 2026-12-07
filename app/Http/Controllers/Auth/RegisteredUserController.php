<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\WelcomeNotification;
use App\Services\RoleProvisioningService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    /**
     * Máximo de códigos fallidos por IP antes de bloquear temporalmente.
     * Complementa el throttle de ruta (5/min) frente a fuerza bruta distribuida
     * en el tiempo. Los códigos tienen ~40 bits de entropía, así que esto es
     * defensa en profundidad, no la primera línea.
     */
    private const MAX_FAILED_ATTEMPTS = 15;

    /** Ventana (segundos) del contador de intentos fallidos y duración del bloqueo. */
    private const ATTEMPT_WINDOW = 1800;

    /**
     * Display the registration view.
     */
    public function create(): Response
    {
        return Inertia::render('Auth/Register');
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'invite_code' => 'required|string|max:60',
            'name' => 'required|string|max:255',
            'email' => 'required|string|lowercase|email|max:255|unique:'.User::class,
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $this->ensureNotLockedOut($request);

        $org = Organization::where('admin_invite_code', $request->invite_code)->orWhere('invite_code', $request->invite_code)->first();

        if (! $org) {
            $this->registerFailedAttempt($request);

            throw ValidationException::withMessages(['invite_code' => 'El código de invitación no es válido']);
        }

        $isAdminCode = $org->admin_invite_code === $request->invite_code;

        if ($isAdminCode) {
            $org->update(['admin_invite_code' => null]);
        } else {
            // Regenerar invite code después de usarlo para prevenir reuso
            $newCode = Organization::generateInviteCode($org->name);
            $org->update(['invite_code' => $newCode]);
        }

        $user = User::create([
            'organization_id' => $org->id,
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
        ]);

        $roleName = $isAdminCode ? RoleProvisioningService::ROLE_ADMIN : RoleProvisioningService::ROLE_EMPLOYEE;

        $user->assignRole(
            app(RoleProvisioningService::class)->resolveFor($org->id, $roleName)
        );

        event(new Registered($user));

        Auth::login($user);

        // Correo de bienvenida: nunca debe romper el registro si el
        // transporte de correo falla (falta de credenciales, SMTP caído…).
        try {
            $user->notify(new WelcomeNotification($roleName));
        } catch (\Throwable $e) {
            report($e);
            Log::warning('No se pudo enviar el correo de bienvenida', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
        }

        return redirect(route('dashboard', absolute: false));
    }

    /**
     * Clave de caché del contador de intentos fallidos por IP.
     */
    private function attemptKey(Request $request): string
    {
        return 'register:invite_attempts:'.sha1((string) $request->ip());
    }

    /**
     * Lanza un error genérico si la IP superó el máximo de intentos fallidos.
     */
    private function ensureNotLockedOut(Request $request): void
    {
        $attempts = Cache::get($this->attemptKey($request), 0);

        if ($attempts >= self::MAX_FAILED_ATTEMPTS) {
            throw ValidationException::withMessages([
                'invite_code' => 'Demasiados intentos fallidos. Intenta de nuevo en unos minutos.',
            ]);
        }
    }

    /**
     * Incrementa el contador de intentos fallidos de la IP.
     */
    private function registerFailedAttempt(Request $request): void
    {
        $key = $this->attemptKey($request);

        if (Cache::get($key) === null) {
            Cache::put($key, 1, self::ATTEMPT_WINDOW);
        } else {
            Cache::increment($key);
        }
    }
}
