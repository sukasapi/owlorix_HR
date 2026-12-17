<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Actions\ChangeOwnPassword;
use App\Modules\Identity\Auth\PasswordRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PasswordController extends Controller
{
    public function edit(Request $request): Response
    {
        return Inertia::render('auth/ChangePassword', [
            'forced' => $request->user()->must_change_password,
        ]);
    }

    public function update(Request $request, ChangeOwnPassword $change): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', 'different:current_password', PasswordRules::default()],
        ]);

        $revoked = $change($request->user(), $validated['password'], keepSession: $request->session()->getId());

        // The old session id goes too: a copied cookie must not outlive the password it was made with
        $request->session()->regenerate(destroy: true);

        $message = array_sum($revoked) > 0 ? 'auth.password_changed_others' : 'auth.password_changed';

        return redirect()->route('my-day')->with('status', __($message));
    }
}
