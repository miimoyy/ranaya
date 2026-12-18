<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

class EmailVerificationController extends Controller
{
    public function send(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->email_verified_at !== null) {
            return back()->with('success', 'Email Anda sudah terverifikasi.');
        }

        $verifyUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['user' => $user->id, 'hash' => sha1($user->email)],
        );

        if (app()->environment('local', 'testing')) {
            return back()
                ->with('success', 'Tautan verifikasi email dibuat (mode demo/lokal).')
                ->with('demo_verify_url', $verifyUrl);
        }

        $user->notify(new VerifyEmailNotification($verifyUrl));

        return back()->with('success', 'Tautan verifikasi email telah dikirim ke alamat email Anda.');
    }

    public function verify(Request $request, User $user, string $hash): RedirectResponse
    {
        abort_unless($request->hasValidSignature(), 403, 'Tautan verifikasi tidak valid atau kedaluwarsa.');
        abort_unless(hash_equals(sha1($user->email), $hash), 403);
        abort_unless($request->user()->id === $user->id, 403);

        if ($user->email_verified_at === null) {
            $user->update(['email_verified_at' => now()]);
        }

        return redirect()->route('profile.edit')->with('success', 'Email berhasil diverifikasi.');
    }
}
