<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\ApiV1Exception;
use App\Http\Controllers\Controller;
use App\Services\Auth\OwnProfileService;
use App\Support\Auth\ProfileInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class PasswordController extends Controller
{
    /**
     * Update the user's password.
     */
    public function update(Request $request, OwnProfileService $profiles): RedirectResponse
    {
        $validated = $request->validateWithBag('updatePassword', [
            'current_password' => ['required', 'current_password'],
            'password' => ProfileInput::newPasswordRules(),
            'password_confirmation' => ['required', 'string'],
            'profile_uuid' => ['required', 'uuid'],
            'account_version' => ['required', 'integer', 'between:1,4294967295'],
        ]);
        try {
            $profiles->changePassword($request->user(), $validated['profile_uuid'], (int) $validated['account_version'], $validated);
        } catch (ValidationException $error) {
            throw $error->errorBag('updatePassword');
        } catch (ApiV1Exception $error) {
            if ($error->status === 412) {
                return redirect()->route('profile.edit')->withErrors(['account_version' => 'La cuenta cambió. Se cargó la información actual; revisa antes de guardar.'], 'updatePassword');
            }
            abort($error->status, 'La cuenta ya no está disponible. Inicia sesión de nuevo.');
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'password-updated');
    }
}
