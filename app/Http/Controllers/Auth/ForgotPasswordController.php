<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ForgotPasswordController extends Controller
{
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
        ], [], ['email' => 'email']);

        $user = User::query()->where('email', $validated['email'])->first();

        if (! $user) {
            return back()->with('status', 'Jika email terdaftar, tautan reset kata sandi telah dikirim.');
        }

        $token = Str::random(64);

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $user->email],
            [
                'token' => Hash::make($token),
                'created_at' => now(),
            ],
        );

        $resetUrl = route('password.reset', ['token' => $token, 'email' => $user->email]);

        if (app()->environment('local', 'testing')) {
            return back()
                ->with('status', 'Tautan reset kata sandi dibuat (mode demo/lokal).')
                ->with('demo_reset_url', $resetUrl);
        }

        Password::sendResetLink(['email' => $user->email]);

        return back()->with('status', 'Jika email terdaftar, tautan reset kata sandi telah dikirim.');
    }
}
