<?php

namespace App\Http\Services\AtencionCiudadano;

use Illuminate\Http\{
    Request,
    JsonResponse
};
use App\Models\Registro;

class ShowCasosService {

    /**
     * Obtiene un registro específico con toda su información relacionada,
     * incluyendo el estado y municipio de la parroquia de la persona.
     *
     * @param int $id ID del registro
     * @return JsonResponse
     */
    public static function show(int $id): JsonResponse
    {
        try {
            // Obtener el registro con todas las relaciones necesarias
            $registro = Registro::with([
                'eventoPersona.persona.parroquia.municipio.estado',
                'tipoCaso',
                'puntoCuenta.memorandum.proveedores',
                'recaudos',
                'pago.estatus',
                'pago.proveedores',
            ])->findOrFail($id);

            // Obtener persona relacionada
            $persona = $registro->eventoPersona->persona ?? null;
            $parroquia = $persona->parroquia ?? null;
            $municipio = $parroquia->municipio ?? null;
            $estado = $municipio->estado ?? null;
            $pago = $registro->pago ?? null;

            // Construir la respuesta
            $response = [
                'registro_id' => $registro->id,
                'voto' => $registro->voto,
                'descripcion' => $pago->descripcion ?? $registro->descripcion,
                'hora_voto' => $registro->hora_voto,
                'observacion' => $registro->observacion,
                'referencia' => $registro->referencia,
                'fecha_registro' => optional($registro->created_at)->format('d/m/Y H:i:s'),
                'estatus_caso' => $pago?->estatus?->nombre ?? $registro->estatus_caso,

                // Datos del Pago de Administración
                'pago_id' => $pago->id ?? null,
                'nro_orden_pago' => $pago->orden_pago ?? null,
                'orden_pago' => $pago->orden_pago ?? null,
                'fecha_orden_pago' => $pago->fecha_orden_pago ?? null,
                'monto' => $pago->monto ?? null,
                'nro_factura' => $pago->nro_factura ?? null,
                'saldo_deudor' => $pago->saldo_deudor ?? null,
                'saldo_acreedor' => $pago->saldo_acreedor ?? null,
                'beneficiario' => $pago->beneficiario ?? $persona->nombre_completo ?? null,
                'diagnostico' => $pago->diagnostico ?? null,
                'estatus_pago' => $pago?->estatus ? [
                    'id' => $pago->estatus->id,
                    'nombre' => $pago->estatus->nombre,
                ] : null,
                'estatus_pago_id' => $pago->estatus_pago_id ?? null,
                'tipo_pago_id' => $pago->tipo_pago_id ?? null,
                'tipo_pago' => $pago?->tipoPago ? [
                    'id' => $pago->tipoPago->id,
                    'nombre' => $pago->tipoPago->nombre,
                ] : null,
                'fecha_pago_financiero' => $pago->fecha_pago_financiero ?? null,
                'nro_referencia_financiero' => $pago->nro_referencia_financiero ?? null,
                'nro_referencia_pago' => $pago->nro_referencia_financiero ?? null,

                // Información de tipo de caso
                'tipo_caso' => [
                    'id' => $registro->tipoCaso->id ?? null,
                    'tipo' => $registro->tipoCaso->tipo ?? 'Sin tipo',
                ],

                // Información de persona
                'persona' => [
                    'id' => $persona->id ?? null,
                    'nombre_completo' => $persona->nombre_completo ?? 'No disponible',
                    'ministerio_id' => $persona->ministerio_id ?? 'No disponible',
                    'genero' => self::formatearGenero($persona->sexo ?? null),
                    'cedula' => $persona->cedula ?? 'No disponible',
                    'fecha_nacimiento' => $persona->fecha_nacimiento ?? 'No disponible',
                    'telefono' => $persona->telefono ?? 'No disponible',
                    'sexo' => $persona->sexo ?? 'No disponible',
                    'direccion' => $persona->direccion ?? 'No disponible',
                    'parroquia' => [
                        'id' => $parroquia->id ?? null,
                        'nombre' => $parroquia->parroquias ?? 'No disponible',
                    ],
                    'municipio' => [
                        'id' => $municipio->id ?? null,
                        'nombre' => $municipio->municipio ?? 'No disponible',
                    ],
                    'estado' => [
                        'id' => $estado->id ?? null,
                        'nombre' => $estado->estado ?? 'No disponible',
                    ],
                ],

                // Información de punto de cuenta
                'punto_cuenta' => $registro->puntoCuenta ? [
                    'id' => $registro->puntoCuenta->id,
                    'numero_punto' => $registro->puntoCuenta->numero_punto,
                    'asunto' => $registro->puntoCuenta->asunto,
                    'decision' => $registro->puntoCuenta->decision,
                    'estatus' => $registro->puntoCuenta->estatus_pc,
                    'memorandum' => $registro->puntoCuenta->memorandum ? [
                        'id' => $registro->puntoCuenta->memorandum->id,
                        'codigo' => $registro->puntoCuenta->memorandum->codigo,
                        'de' => $registro->puntoCuenta->memorandum->de,
                        'para' => $registro->puntoCuenta->memorandum->para,
                        'asunto' => $registro->puntoCuenta->memorandum->asunto,
                        'fecha' => optional($registro->puntoCuenta->memorandum->fecha)->format('Y-m-d'),
                        'cuerpo' => $registro->puntoCuenta->memorandum->cuerpo,
                        'monto' => $registro->puntoCuenta->memorandum->monto,
                        'proveedores' => optional($registro->puntoCuenta->memorandum->proveedores)->map(function($p) {
                            return [
                                'nombre' => $p->nombre,
                                'rif' => $p->cedula_rif,
                                'monto' => (float)($p->pivot->monto_relacionado ?? 0),
                                'banco' => $p->pivot->banco ?? $p->banco ?? '',
                                'numero_cuenta' => $p->pivot->numero_cuenta ?? $p->numero_cuenta ?? '',
                            ];
                        }) ?? [],
                        'header_img' => $registro->puntoCuenta->memorandum->header_img,
                        'footer_img' => $registro->puntoCuenta->memorandum->footer_img,
                        'firma_img' => $registro->puntoCuenta->memorandum->firma_img,
                    ] : null,
                ] : null,

                // Lista de proveedores (si hay en pago se toman de allí o del memorandum)
                'proveedores' => ($pago && $pago->proveedores->isNotEmpty()) ? $pago->proveedores->map(function($proveedor) {
                    return [
                        'nombre' => $proveedor->nombre,
                        'cedula_rif' => $proveedor->cedula_rif ?? '',
                        'monto' => (float)($proveedor->pivot->monto_relacionado ?? 0),
                        'banco' => $proveedor->pivot->banco ?? $proveedor->banco ?? '',
                        'numero_cuenta' => $proveedor->pivot->numero_cuenta ?? $proveedor->numero_cuenta ?? '',
                    ];
                })->toArray() : (optional($registro->puntoCuenta?->memorandum?->proveedores)->map(function($proveedor) {
                    return [
                        'nombre' => $proveedor->nombre,
                        'cedula_rif' => $proveedor->cedula_rif,
                        'monto' => (float)($proveedor->pivot->monto_relacionado ?? 0),
                        'banco' => $proveedor->pivot->banco ?? $proveedor->banco ?? '',
                        'numero_cuenta' => $proveedor->pivot->numero_cuenta ?? $proveedor->numero_cuenta ?? '',
                    ];
                })?->toArray() ?? []),

                // Lista de recaudos
                'recaudos' => $registro->recaudos->map(function($recaudo) {
                    return [
                        'id' => $recaudo->id,
                        'nombre' => $recaudo->nombre,
                        'path' => $recaudo->path,
                        'mime_type' => $recaudo->mime_type,
                    ];
                })->toArray()
            ];

            return response()->json([
                'success' => true,
                'data' => $response
            ]);

        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Registro no encontrado'
            ], 404);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al obtener el registro',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Formatea el género para una mejor presentación
     */
    private static function formatearGenero(?string $genero): string
    {
        return match ($genero) {
            'M' => 'Masculino',
            'F' => 'Femenino',
            default => 'No especificado'
        };
    }
}