<?php

namespace App\Modules\Identity\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Actions\ChangeOwnPassword;
use App\Modules\Identity\Auth\PasswordRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** Password change from the desktop app, forced at first sign-in when the password was issued by Superadmin (Q12). */
class DevicePasswordController extends Controller
{
    public function __invoke(Request $request, ChangeOwnPassword $change): JsonResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string', 'max:255'],
            'password' => ['required', 'confirmed', 'different:current_password', PasswordRules::default()],
        ]);

        $user = $request->user();

        if (! Hash::check($validated['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => __('auth.password')]);
        }

        $change($user, $validated['password'], keepToken: $user->currentAccessToken()->getKey());

        return response()->json([
            'message' => __('auth.password_changed'),
            'must_change_password' => false,
        ]);
    }
}
