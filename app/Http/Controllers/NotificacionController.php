<?php

namespace App\Http\Controllers;

use App\Contracts\CropStatusDataSource;
use Illuminate\Support\Facades\Log;

class NotificacionController extends Controller
{
    public function __construct(
        private readonly CropStatusDataSource $dataSource,
    ) {}

    public function obtenerNotificaciones()
    {
        try {
            $snapshot = $this->dataSource->snapshot();
            $selectedCrop = $snapshot['selected_crop'];

            if ($selectedCrop === null) {
                return response()->json([
                    'notificaciones' => [],
                    'id_medicion' => 'no_crop_'.now()->timestamp,
                    'total' => 0,
                ]);
            }

            $latest = $snapshot['latest'];
            if ($latest === null) {
                return response()->json([
                    'notificaciones' => [],
                    'id_medicion' => 'no_data_'.now()->timestamp,
                    'total' => 0,
                ]);
            }

            $notificaciones = [];
            foreach ($snapshot['ranges'] as $key => $range) {
                $valor = $snapshot['measurements'][$key] ?? null;
                if ($valor === null) {
                    continue;
                }

                if ($valor < $range['min']) {
                    $notificaciones[] = [
                        'tipo' => 'bajo',
                        'mensaje' => "{$range['label']} está por debajo del rango ({$valor}{$range['unit']})",
                        'fecha' => $latest->fecha?->format('H:i') ?? now()->format('H:i'),
                    ];
                } elseif ($valor > $range['max']) {
                    $notificaciones[] = [
                        'tipo' => 'alto',
                        'mensaje' => "{$range['label']} está por encima del rango ({$valor}{$range['unit']})",
                        'fecha' => $latest->fecha?->format('H:i') ?? now()->format('H:i'),
                    ];
                }
            }

            return response()->json([
                'notificaciones' => $notificaciones,
                'id_medicion' => $snapshot['measurement_key'],
                'total' => count($notificaciones),
                'ultima_medicion' => $latest->fecha?->toDateTimeString(),
                'status' => 'success',
            ]);
        } catch (\Exception $e) {
            Log::error('Error en NotificacionController', [
                'exception' => $e::class,
            ]);

            return response()->json([
                'notificaciones' => [],
                'id_medicion' => 'error_'.now()->timestamp,
                'total' => 0,
                'status' => 'error',
                'message' => 'Error al cargar notificaciones',
            ], 500);
        }
    }
}
