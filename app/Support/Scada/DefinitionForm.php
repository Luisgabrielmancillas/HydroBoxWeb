<?php

namespace App\Support\Scada;

use App\Exceptions\ApiV1Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class DefinitionForm
{
    public static function version(Request $request): int
    {
        return (int) $request->validate(['version' => ['required', 'integer', 'between:1,4294967295']])['version'];
    }

    public static function save(string $route, string $message, callable $operation): RedirectResponse
    {
        try {
            $operation();
        } catch (ApiV1Exception $error) {
            if ($error->status === 422) {
                return back()->withInput()->withErrors(['definition' => 'Revisa los datos de la definición y su relación con el catálogo.']);
            }

            if (in_array($error->status, [409, 412], true)) {
                return redirect()->route($route)->withErrors(['definition' => 'La definición cambió o ya no admite esta operación. Actualiza la vista e inténtalo de nuevo.']);
            }

            abort($error->status);
        }

        return redirect()->route($route)->with('definition_status', $message);
    }
}
