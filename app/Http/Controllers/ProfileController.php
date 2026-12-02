<?php

namespace App\Http\Controllers;

use App\Exceptions\ApiV1Exception;
use App\Http\Requests\ProfileUpdateRequest;
use App\Services\Auth\AccountLifecycleService;
use App\Services\Auth\OwnProfileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request, OwnProfileService $profiles): RedirectResponse
    {
        try {
            $profiles->update($request->user(), $request->validated('profile_uuid'),
                (int) $request->validated('account_version'), $request->safe()->except(['profile_uuid', 'account_version']));
        } catch (ApiV1Exception $error) {
            if ($error->status === 412) {
                // Load current server values, never automatically replay stale edits.
                return Redirect::route('profile.edit')->withErrors(['account_version' => 'La cuenta cambió. Se cargó la información actual; revisa tus cambios antes de guardar.']);
            }
            abort($error->status, 'La cuenta ya no está disponible. Inicia sesión de nuevo.');
        }

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Deactivate the user's account while preserving its identity and history.
     */
    public function destroy(Request $request, AccountLifecycleService $accounts): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $accounts->deactivateOwn($request->user(), (string) $request->input('password'));
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
