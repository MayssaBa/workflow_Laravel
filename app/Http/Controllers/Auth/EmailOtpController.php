<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\SendOtpNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Log;

class EmailOtpController extends Controller
{
    /**
     * Display the OTP verification page.
     */
    public function show(): View|RedirectResponse
    {
        $user = auth()->user();

        if ($user->hasVerifiedEmail()) {
            return redirect()->route('dashboard');
        }

        return view('auth.verify-otp');
    }

    /**
     * Generate and send a new OTP.
     */
    public function send(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return redirect()->route('dashboard');
        }

        $otp = (string) random_int(100000, 999999);

        $user->forceFill([
            'email_otp' => Hash::make($otp),
            'email_otp_expires_at' => now()->addMinutes(5),
            'email_otp_attempts' => 0,
        ])->save();

        Log::info('OTP recipient diagnostic', [
            'user_id' => $user->id,
            'user_email' => $user->email,
            'notification_email' => $user->routeNotificationFor('mail'),
        ]);
        $user->notify(new SendOtpNotification($otp));

        return back()->with('status', 'A new verification code has been sent to your email.');
    }

    /**
     * Verify the submitted OTP.
     */
    public function verify(Request $request): RedirectResponse
    {
        $request->validate([
            'otp' => ['required', 'digits:6'],
        ]);

        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return redirect()->route('dashboard');
        }

        if (
            !$user->email_otp || !$user->email_otp_expires_at ||
            $user->email_otp_expires_at->isPast()
        ) {

            $user->forceFill([
                'email_otp' => null,
                'email_otp_expires_at' => null,
                'email_otp_attempts' => 0,
            ])->save();

            return back()->withErrors([
                'otp' => 'Your code has expired. Please request a new one.',
            ]);
        }

        if ($user->email_otp_attempts >= 5) {
            return back()->withErrors([
                'otp' => 'Too many incorrect attempts. Please request a new code.',
            ]);
        }

        if (!Hash::check($request->otp, $user->email_otp)) {
            $user->increment('email_otp_attempts');

            if ($user->fresh()->email_otp_attempts >= 5) {
                $user->forceFill([
                    'email_otp' => null,
                    'email_otp_expires_at' => null,
                    'email_otp_attempts' => 0,
                ])->save();
            }

            return back()->withErrors([
                'otp' => 'The verification code is incorrect.',
            ]);
        }

        $user->markEmailAsVerified();

        $user->forceFill([
            'email_otp' => null,
            'email_otp_expires_at' => null,
            'email_otp_attempts' => 0,
        ])->save();

        event(new Verified($user));

        return redirect()->route('dashboard')
            ->with('status', 'Your email has been verified successfully!');
    }
}
