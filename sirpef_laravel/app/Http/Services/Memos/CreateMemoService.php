<?php

namespace App\Http\Services\Memos;

use App\Models\Memorandum;
use App\Models\PuntoCuenta;
use App\Models\Proveedor;
use App\Models\Auditoria;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class CreateMemoService
{
    /**
     * Busca un Punto de Cuenta por su número y devuelve los datos de la persona asociada.
     *
     * @param string $numero
     * @return JsonResponse
     */
    public static function buscarPuntoCuenta(string $numero): JsonResponse
{
    // Buscamos el registro que contenga el punto de cuenta solicitado
    $registro = \App\Models\Registro::whereHas('puntoCuenta', function ($query) use ($numero) {
        $query->where('numero_punto', 'LIKE', trim($numero));
    })
    ->with([
        'puntoCuenta.memorandum.proveedores' => function($query) {
            $query->withPivot('monto_relacionado', 'banco', 'numero_cuenta');
        }, 

    ])
    ->first();

    if (!$registro || !$registro->puntoCuenta) {
        return response()->json([
            'message' => 'Punto de Cuenta no encontrado a través de los registros',
            'success' => false
        ], 404);
    }

    $puntoCuenta = $registro->puntoCuenta;
    $persona = ($registro->eventoPersona) ? $registro->eventoPersona->persona : null;

    $memorandum = $puntoCuenta->memorandum;

    // 💡 Ajustamos la asignación: si hay memo, extrae sus proveedores; si no, inicializa una colección vacía
    $proveedores = ($memorandum && $memorandum->proveedores->isNotEmpty()) 
        ? $memorandum->proveedores 
        : collect(); // Evita llamar a $puntoCuenta->proveedores
        
    $montoTotal = (float) $proveedores->sum('pivot.monto_relacionado');

    // ... (El resto del código de retorno se mantiene idéntico)
        Log::info('Checking memorandum existence for PC:', [
            'pc_id' => $puntoCuenta->id,
            'memo_exists' => !is_null($memorandum)
        ]);

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $puntoCuenta->id,
                'numero_punto' => $puntoCuenta->numero_punto,
                'fecha' => $puntoCuenta->fecha->format('Y-m-d'),
                'solicitante' => $persona ? $persona->nombre_completo : 'No vinculado',
                'solicitante_id' => $persona ? $persona->id : null,
                'cedula' => $persona ? $persona->cedula : 'N/A',
                'asunto' => $puntoCuenta->asunto,
                'monto' => $montoTotal,
                'proveedores' => $proveedores->map(function ($p) {
                    return [
                        'nombre' => $p->nombre,
                        'monto' => (float) ($p->pivot->monto_relacionado ?? 0),
                        'cedula_rif' => $p->cedula_rif,
                        'banco' => $p->pivot->banco ?? $p->banco ?? '',
                        'numero_cuenta' => $p->pivot->numero_cuenta ?? $p->numero_cuenta ?? '',
                    ];
                }),
                'monto_total' => $montoTotal,
                'existing_memo' => $memorandum ? [
                    'id' => $memorandum->id,
                    'codigo' => $memorandum->codigo,
                    'de_nombre' => $memorandum->de,
                    'para_nombre' => $memorandum->para,
                    'asunto' => $memorandum->asunto,
                    'fecha' => $memorandum->fecha->format('Y-m-d'),
                    'motivo' => $memorandum->cuerpo,
                    'monto' => (float) $memorandum->proveedores->sum('pivot.monto_relacionado'),
                    'proveedores' => $memorandum->proveedores->map(function ($p) {
                        return [
                            'nombre' => $p->nombre,
                            'monto' => (float) ($p->pivot->monto_relacionado ?? 0),
                            'cedula_rif' => $p->cedula_rif,
                            'banco' => $p->pivot->banco ?? $p->banco ?? '',
                            'numero_cuenta' => $p->pivot->numero_cuenta ?? $p->numero_cuenta ?? '',
                        ];
                    })->toArray(),
                    'header_img' => $memorandum->header_img,
                    'footer_img' => $memorandum->footer_img,
                    'firma_img' => $memorandum->firma_img,
                ] : null,
            ]
        ]);
    }

    /**
     * Resuelve el proveedor de un memorándum:
     * - Si el RIF ya existe, reutiliza el registro (sin cambiar su nombre).
     * - Si el RIF no existe, lo crea con el nombre indicado.
     * - Si no hay RIF, mantiene el comportamiento anterior (crear por nombre).
     */
    private static function resolveProveedor(array $prov): ?Proveedor
    {
        $nombre = trim((string) ($prov['nombre'] ?? ''));
        $rif = strtoupper(preg_replace('/\s+/', '', trim((string) ($prov['cedula_rif'] ?? ''))) ?? '');
        $banco = trim((string) ($prov['banco'] ?? ''));
        $numeroCuenta = trim((string) ($prov['numero_cuenta'] ?? ''));

        if ($nombre === '' && $rif === '') {
            return null;
        }

        if ($rif !== '') {
            $rifSinSeparadores = preg_replace('/[^A-Z0-9]/', '', $rif) ?? '';

            $existente = Proveedor::where('cedula_rif', $rif)
                ->orWhereRaw(
                    "UPPER(REPLACE(REPLACE(REPLACE(cedula_rif, '-', ''), ' ', ''), '.', '')) = ?",
                    [$rifSinSeparadores]
                )
                ->first();

            if ($existente) {
                $updates = [];
                if ($banco !== '' && $existente->banco !== $banco) {
                    $updates['banco'] = $banco;
                }
                if ($numeroCuenta !== '' && $existente->numero_cuenta !== $numeroCuenta) {
                    $updates['numero_cuenta'] = $numeroCuenta;
                }
                if (!empty($updates)) {
                    $existente->update($updates);
                }

                return $existente;
            }

            return Proveedor::create([
                'nombre' => $nombre !== '' ? $nombre : $rif,
                'cedula_rif' => $rif,
                'banco' => $banco !== '' ? $banco : null,
                'numero_cuenta' => $numeroCuenta !== '' ? $numeroCuenta : null,
            ]);
        }

        return Proveedor::create([
            'nombre' => $nombre,
            'banco' => $banco !== '' ? $banco : null,
            'numero_cuenta' => $numeroCuenta !== '' ? $numeroCuenta : null,
        ]);
    }

    /**
     * Store a new memorandum record.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public static function store(Request $request): JsonResponse
    {
        Log::info('Memo Store Request Data:', $request->all());
        return DB::transaction(function () use ($request) {
            try {
                $user = auth()->user();
                if (!$user) {
                    return response()->json(['message' => 'No autorizado', 'success' => false], 401);
                }

                $validated = $request->validate([
                    'punto_cuenta_id' => 'required|exists:tbl_punto_cuenta,id',
                    'codigo' => ['required', 'string'],
                    'de' => 'required|string',
                    'para' => 'required|string',
                    'asunto' => 'required|string',
                    'fecha' => 'required|date',
                    'cuerpo' => 'required|string',
                    'monto' => 'nullable',
                    'header_img' => 'nullable|string',
                    'footer_img' => 'nullable|string',
                    'firma_img' => 'nullable|string',
                ]);

                $puntoCuenta = PuntoCuenta::findOrFail($validated['punto_cuenta_id']);

                // Verificar si ya existe un memorándum para este punto de cuenta
                $existe = Memorandum::where('punto_cuenta_id', $validated['punto_cuenta_id'])->first();
                if ($existe) {
                    return response()->json([
                        'message' => "Ya existe un memorándum registrado para el Punto de Cuenta N° {$puntoCuenta->numero_punto} (Código: {$existe->codigo}).",
                        'success' => false
                    ], 422);
                }

                $memorandum = Memorandum::create([
                    'punto_cuenta_id' => $validated['punto_cuenta_id'],
                    'codigo' => $validated['codigo'],
                    'de' => $validated['de'],
                    'para' => $validated['para'],
                    'asunto' => $validated['asunto'],
                    'fecha' => $validated['fecha'],
                    'cuerpo' => $validated['cuerpo'],
                    'header_img' => $validated['header_img'] ?? null,
                    'footer_img' => $validated['footer_img'] ?? null,
                    'firma_img' => $validated['firma_img'] ?? null,
                ]);

                if ($request->has('proveedores') && is_array($request->input('proveedores'))) {
                    foreach ($request->input('proveedores') as $prov) {
                        $proveedor = self::resolveProveedor($prov);

                        if ($proveedor) {
                            $bancoProv = trim((string) ($prov['banco'] ?? ''));
                            $cuentaProv = trim((string) ($prov['numero_cuenta'] ?? ''));

                            // Vincular en la tabla pivote con el monto y datos bancarios
                            $memorandum->proveedores()->attach($proveedor->id, [
                                'monto_relacionado' => (float) ($prov['monto'] ?? 0),
                                'banco' => $bancoProv !== '' ? $bancoProv : $proveedor->banco,
                                'numero_cuenta' => $cuentaProv !== '' ? $cuentaProv : $proveedor->numero_cuenta,
                            ]);
                        }
                    }
                }

                // Auditoría
                $auditoria = new Auditoria();
                $auditoria->user_id = $user->id;
                $auditoria->evento_id = $user->configUser->evento_activo ?? null;
                $auditoria->descripcion = "El usuario {$user->name} creó el memorándum {$memorandum->codigo} asociado al Punto de Cuenta N° {$puntoCuenta->numero_punto}.";
                $auditoria->save();

                return response()->json([
                    'message' => 'Memorándum guardado exitosamente',
                    'success' => true,
                    'data' => $memorandum
                ], 201);

            } catch (\Exception $e) {
                return response()->json([
                    'message' => 'Error al guardar el memorándum: ' . $e->getMessage(),
                    'success' => false
                ], 500);
            }
        });
    }

    /**
     * Get all memorandums with related PuntoCuenta and Persona data.
     *
     * @return JsonResponse
     */
    public static function index(): JsonResponse
    {
        $memos = Memorandum::with(['puntoCuenta.registros.eventoPersona.persona', 'proveedores'])
            ->orderBy('created_at', 'desc')
            ->get();

        $formattedMemos = $memos->map(function ($memo) {
            $puntoCuenta = $memo->puntoCuenta;
            $registro = $puntoCuenta ? $puntoCuenta->registros->whereNotNull('evento_persona_id')->first() : null;
            $persona = ($registro && $registro->eventoPersona) ? $registro->eventoPersona->persona : null;

            return [
                'id' => $memo->id,
                'created_at' => $memo->created_at->format('Y-m-d'),
                'punto_cuenta_id' => $memo->punto_cuenta_id,
                'registro_id' => $registro ? $registro->id : null,
                'codigo' => $memo->codigo,
                'para_nombre' => $memo->para,
                'de_nombre' => $memo->de,
                'asunto' => $memo->asunto,
                'motivo' => $memo->cuerpo,
                'tabla' => [
                    'pto_cta' => $puntoCuenta ? $puntoCuenta->numero_punto : 'N/A',
                    'fecha' => $memo->fecha ? $memo->fecha->format('Y-m-d') : 'N/A',
                    'solicitante' => $persona ? $persona->nombre_completo : 'N/A',
                    'cedula' => $persona ? $persona->cedula : 'N/A',
                    'proveedores' => $memo->proveedores->map(function ($p) {
                        return [
                            'nombre' => $p->nombre,
                            'monto' => (float) ($p->pivot->monto_relacionado ?? 0),
                            'cedula_rif' => $p->cedula_rif,
                            'banco' => $p->pivot->banco ?? $p->banco ?? '',
                            'numero_cuenta' => $p->pivot->numero_cuenta ?? $p->numero_cuenta ?? '',
                        ];
                    })->toArray(),
                    'total' => (float) $memo->proveedores->sum('pivot.monto_relacionado')
                ],
                'headerImg' => $memo->header_img,
                'footerImg' => $memo->footer_img,
                'firmaImg' => $memo->firma_img,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $formattedMemos
        ]);
    }

    /**
     * Update an existing memorandum.
     */
    public static function update(Request $request, $id): JsonResponse
    {
        Log::info('Memo Update Request Data:', $request->all());
        return DB::transaction(function () use ($request, $id) {
            try {
                $user = auth()->user();
                $memorandum = Memorandum::findOrFail($id);

                $validated = $request->validate([
                    'codigo' => ['required', 'string'],
                    'de' => 'required|string',
                    'para' => 'required|string',
                    'asunto' => 'required|string',
                    'fecha' => 'required|date',
                    'cuerpo' => 'required|string',
                    'monto' => 'nullable|numeric',
                    'proveedor' => 'nullable|string',
                    'header_img' => 'nullable|string',
                    'footer_img' => 'nullable|string',
                    'firma_img' => 'nullable|string',
                ]);

                $memorandum->update([
                    'codigo' => $validated['codigo'],
                    'de' => $validated['de'],
                    'para' => $validated['para'],
                    'asunto' => $validated['asunto'],
                    'fecha' => $validated['fecha'],
                    'cuerpo' => $validated['cuerpo'],
                    'header_img' => $validated['header_img'] ?? $memorandum->header_img,
                    'footer_img' => $validated['footer_img'] ?? $memorandum->footer_img,
                    'firma_img' => $validated['firma_img'] ?? $memorandum->firma_img,
                ]);

                if ($request->has('proveedores') && is_array($request->input('proveedores'))) {
                    // Desvincular proveedores anteriores de la tabla pivote
                    $memorandum->proveedores()->detach();
                    
                    foreach ($request->input('proveedores') as $prov) {
                        $proveedor = self::resolveProveedor($prov);

                        if ($proveedor) {
                            $bancoProv = trim((string) ($prov['banco'] ?? ''));
                            $cuentaProv = trim((string) ($prov['numero_cuenta'] ?? ''));

                            $memorandum->proveedores()->attach($proveedor->id, [
                                'monto_relacionado' => (float) ($prov['monto'] ?? 0),
                                'banco' => $bancoProv !== '' ? $bancoProv : $proveedor->banco,
                                'numero_cuenta' => $cuentaProv !== '' ? $cuentaProv : $proveedor->numero_cuenta,
                            ]);
                        }
                    }
                }

                // Auditoría
                $auditoria = new Auditoria();
                $auditoria->user_id = $user->id;
                $auditoria->descripcion = "El usuario {$user->name} actualizó el memorándum {$memorandum->codigo}.";
                $auditoria->save();

                return response()->json([
                    'message' => 'Memorándum actualizado exitosamente',
                    'success' => true,
                    'data' => $memorandum
                ]);
            } catch (\Exception $e) {
                return response()->json([
                    'message' => 'Error al actualizar: ' . $e->getMessage(),
                    'success' => false
                ], 500);
            }
        });
    }

    /**
     * Delete a memorandum.
     */
    public static function destroy($id): JsonResponse
    {
        try {
            $user = auth()->user();
            $memorandum = Memorandum::findOrFail($id);
            $codigo = $memorandum->codigo;
            $memorandum->delete();

            // Auditoría
            $auditoria = new Auditoria();
            $auditoria->user_id = $user->id;
            $auditoria->descripcion = "El usuario {$user->name} eliminó el memorándum {$codigo}.";
            $auditoria->save();

            return response()->json([
                'message' => 'Memorándum eliminado exitosamente',
                'success' => true
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Error al eliminar: ' . $e->getMessage(),
                'success' => false
            ], 500);
        }
    }
}
