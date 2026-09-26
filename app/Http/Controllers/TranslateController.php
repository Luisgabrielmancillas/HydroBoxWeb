<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Stichoza\GoogleTranslate\GoogleTranslate;

class TranslateController extends Controller
{
    public function traducir(Request $request)
    {
        $validated = $request->validate([
            'textos' => ['required', 'array', 'min:1', 'max:50'],
            'textos.*' => ['required', 'string', 'max:500'],
            'idioma' => ['required', 'in:es,en'],
        ]);
        $textos = $validated['textos'];
        $idioma = $validated['idioma'];

        $tr = new GoogleTranslate;
        $tr->setTarget($idioma);

        $traducciones = [];
        foreach ($textos as $texto) {
            try {
                $traducciones[] = $tr->translate($texto);
            } catch (\Throwable $e) {
                $traducciones[] = $texto;
            }
        }

        return response()->json([
            'idioma' => $idioma,
            'traducciones' => $traducciones,
        ]);
    }
}
