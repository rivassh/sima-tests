<?php

namespace App\Modules\MobileAuth\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Mobile-only authentication endpoints.
 *
 * Uses phone number + OTP for authentication. This guard requires no email/password,
 * making it ideal for mobile-first registration flows.
 */
class MobileAuthController extends Controller
{
    /**
     * Send OTP code to a phone number.
     */
    public function sendOtp(Request $request): JsonResponse
    {
        $phoneNumber = $request->input('phone');

        if (! preg_match('/^[+]?98[0-9]{10,14}$/', $phoneNumber)) {
            return response()->json([
                'success' => false,
                'error' => 'invalid_phone',
                'message' => 'Phone number must be a valid Iranian mobile number.',
            ], 400);
        }

        $devMode = $this->isLocalDevOtpEnabled();
        $otp = $devMode
            ? config('auth.mobile_otp.dev_code')
            : str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        // Store in Redis with TTL (5 minutes)
        cache()->put("mobile_otp:{$phoneNumber}", [
            'code' => $otp,
            'expires_at' => now()->addMinutes(5)->timestamp,
            'dev_mode' => $devMode,
        ], 300);

        // In production: integrate SMS provider here (Twilio, etc.)
        // For now, return a placeholder — real SMS dispatch is TODO

        return response()->json([
            'status' => 'success',
            'message' => 'OTP sent successfully.',
        ]);
    }

    /**
     * Verify OTP and authenticate user.
     */
    public function verifyOtp(Request $request): JsonResponse
    {
        try {
            $phoneNumber = $request->input('phone');
            $code = $request->input('code');

            if ($phoneNumber === '' || $code === '') {
                return response()->json([
                    'success' => false,
                    'error' => 'missing_fields',
                    'message' => 'Phone number and code are required.',
                ], 400);
            }

            $stored = cache()->get("mobile_otp:{$phoneNumber}");
            $devMode = $this->isLocalDevOtpEnabled();
            $devCode = (string) config('auth.mobile_otp.dev_code', '123456');

            if (! ($devMode && hash_equals($devCode, (string) $code))) {
                if (! $stored || time() > (int) $stored['expires_at']) {
                    return response()->json([
                        'success' => false,
                        'error' => 'expired',
                        'message' => 'OTP expired. Please request a new one.',
                    ], 401);
                }

                if (($stored['dev_mode'] ?? false) && ! $devMode) {
                    return response()->json([
                        'success' => false,
                        'error' => 'expired',
                        'message' => 'OTP expired. Please request a new one.',
                    ], 401);
                }

                if (! hash_equals((string) $stored['code'], (string) $code)) {
                    return response()->json([
                        'success' => false,
                        'error' => 'invalid_code',
                        'message' => 'Invalid OTP code.',
                    ], 401);
                }

                // Consume the OTP so it can't be reused
                cache()->forget("mobile_otp:{$phoneNumber}");
            } elseif ($stored) {
                cache()->forget("mobile_otp:{$phoneNumber}");
            }

            // Find or create user by phone number
            $user = User::where('phone_number', $phoneNumber)->first();

            if (! $user) {
                $user = new User;
                $user->phone_number = $phoneNumber;
                $user->name = 'کاربر موبایل';
                $user->email = $phoneNumber.'@mobile.local';
                $user->password = 'placeholder';
                $user->save();
            }

            if (! $user->email_verified_at) {
                $user->email_verified_at = now();
                $user->save();
            }

            $user->update(['phone_verified_at' => now()]);

            // Establish web session so browser navigations to protected pages
            // (e.g. /hr/kanban under ensureOtp) recognize the authenticated
            // user, not only API callers that send the Bearer token.
            auth()->login($user);
            $request->session()->regenerate();

            // Create Sanctum personal access token for API auth
            $token = $user->createToken('chat-session')->plainTextToken;

            return response()->json([
                'status' => 'success',
                'message' => 'Authentication successful.',
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name ?? '',
                    'phone_number' => $user->phone_number,
                    'role' => [],
                ],
                'token' => $token,
            ]);
        } catch (\Throwable $t) {
            \Log::error($t->getMessage(), ['exception' => $t]);

            return response()->json([
                'success' => false,
                'error' => 'server_error',
                'message' => 'Authentication failed. Please try again later.',
            ], 500);
        }
    }

    private function isLocalDevOtpEnabled(): bool
    {
        return app()->environment('local', 'development') && (bool) config('auth.mobile_otp.dev_mode');
    }
}
