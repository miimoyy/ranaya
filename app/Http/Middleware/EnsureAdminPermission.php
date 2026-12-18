<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminPermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();

        if (! $user || ! $user->hasAdminPermission($permission)) {
            abort(403, 'Akun admin Anda tidak memiliki hak akses untuk modul ini.');
        }

        return $next($request);
    }
}
