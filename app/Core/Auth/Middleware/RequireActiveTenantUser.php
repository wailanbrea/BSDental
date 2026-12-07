<?php

namespace App\Core\Auth\Middleware;

use App\Core\Auth\Models\User;
use App\Platform\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

class RequireActiveTenantUser
{
    public function __construct(
        protected TenantContext $tenantContext,
    ) {}

    /**
     * Handle an incoming request for clinic user and enforce strict tenant session binding.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('web');

        if (! $guard->check()) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }

            return redirect()->guest(route('login'));
        }

        $currentTenant = $this->tenantContext->current();
        if ($currentTenant === null) {
            $guard->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw new HttpException(403, 'Contexto de clínica no resuelto.');
        }

        $sessionTenantId = $request->session()->get('active_tenant_id');
        if ($sessionTenantId !== null && $sessionTenantId !== $currentTenant->id) {
            $guard->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json(['message' => 'Sesión no corresponde a la clínica activa.'], 403);
            }

            return redirect()->guest(route('login'))
                ->withErrors(['email' => 'Tu sesión pertenecía a otra clínica. Inicia sesión nuevamente.']);
        }

        /** @var User|null $user */
        $user = $guard->user();

        if ($user === null || ! $user->isActive()) {
            $guard->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw new HttpException(403, 'La cuenta de usuario de la clínica está inactiva o deshabilitada.');
        }

        if ($user->isLocked()) {
            $guard->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw new HttpException(403, 'La cuenta de usuario está bloqueada por seguridad.');
        }

        if ($sessionTenantId === null) {
            $request->session()->put('active_tenant_id', $currentTenant->id);
        }

        return $next($request);
    }
}
