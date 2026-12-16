<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    /**
     * Pastikan akun yang sedang login masih berstatus aktif; bila nonaktif/ditangguhkan,
     * segera hentikan sesi agar tidak dapat mengakses portal selama masa berlaku cookie.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && ! $user->isActive()) {
            Auth::guard('web')->logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            if ($request->expectsJson() || $request->hasHeader('X-Livewire')) {
                abort(403, 'Akun Anda sedang tidak aktif.');
            }

            return redirect()->route('login')->withErrors([
                'email' => 'Akun Anda sedang tidak aktif. Silakan hubungi Admin Hub.',
            ]);
        }

        return $next($request);
    }
}
