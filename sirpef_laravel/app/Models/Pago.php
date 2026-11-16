<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany; // <--- PASO 1: Importar esto

use Illuminate\Database\Eloquent\SoftDeletes;

class Pago extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'tbl_pagos';

    protected $fillable = [
        'orden_pago',
        'fecha_orden_pago',
        'monto',
        'descripcion',
        'fecha_pago_financiero',
        'nro_referencia_financiero',
        'saldo_deudor',
        'saldo_acreedor',
        'cuota_compromiso_disponible',
        'estatus_pago_id',
        'tipo_pago_id',
        'registro_id',
    ];

    protected $appends = [
        'beneficiario',
        'contacto',
        'telefono',
        'diagnostico',
        'nro_factura',
        'factura_pendiente',
        'tiene_factura',
        'nro_referencia_pago',
    ];

    public function getBeneficiarioAttribute(): ?string
    {
        return $this->registro?->eventoPersona?->persona?->nombre_completo ?? null;
    }

    public function getContactoAttribute(): ?string
    {
        return $this->registro?->eventoPersona?->persona?->telefono ?? null;
    }

    public function getTelefonoAttribute(): ?string
    {
        return $this->registro?->eventoPersona?->persona?->telefono ?? null;
    }

    public function getDiagnosticoAttribute(): ?string
    {
        return $this->registro?->descripcion 
            ?? $this->registro?->puntoCuenta?->memorandum?->cuerpo 
            ?? null;
    }

    public function getNroFacturaAttribute(): ?string
    {
        // Si hay recaudos asociados al pago o registro
        if ($this->relationLoaded('recaudos') && $this->recaudos->isNotEmpty()) {
            $recaudo = $this->recaudos->first(function ($r) {
                return stripos($r->nombre, 'factura') !== false || !empty($r->path);
            });
            return $recaudo ? $recaudo->nombre : $this->recaudos->first()->nombre;
        }

        // Si la descripción contiene el tag [Factura: ...]
        if (preg_match('/\[Factura:\s*([^\]]+)\]/i', $this->descripcion ?? '', $matches)) {
            $val = trim($matches[1]);
            if (strtoupper($val) === 'PENDIENTE') {
                return null;
            }
            return $val;
        }

        return null;
    }

    public function getFacturaPendienteAttribute(): bool
    {
        if (stripos($this->descripcion ?? '', '[Factura: PENDIENTE]') !== false ||
            stripos($this->descripcion ?? '', '[Factura Pendiente]') !== false) {
            return true;
        }

        // Si tiene nro_factura válido, no está pendiente
        if (!empty($this->nro_factura)) {
            return false;
        }

        // Si explícitamente se indicó que tiene factura
        if (stripos($this->descripcion ?? '', '[Posee Factura: SI]') !== false) {
            return true;
        }

        return false;
    }

    public function getTieneFacturaAttribute(): bool
    {
        if ($this->factura_pendiente) {
            return true;
        }
        if (!empty($this->nro_factura)) {
            return true;
        }
        if (stripos($this->descripcion ?? '', '[Posee Factura: SI]') !== false) {
            return true;
        }
        return false;
    }

    public function getNroReferenciaPagoAttribute(): ?string
    {
        return $this->nro_referencia_financiero;
    }

    /**
     * Relación de Recaudos
     */
    public function recaudos(): HasMany
    {
        return $this->hasMany(Recaudo::class, 'pago_id');
    }

    public function estatus(): BelongsTo
    {
        return $this->belongsTo(EstatusPago::class, 'estatus_pago_id');
    }

    public function tipoPago(): BelongsTo
    {
        return $this->belongsTo(TipoPago::class, 'tipo_pago_id');
    }

    public function registro(): BelongsTo
    {
        return $this->belongsTo(Registro::class, 'registro_id');
    }

    public function proveedores(): BelongsToMany
    {
        return $this->belongsToMany(Proveedor::class, 'tbl_pago_proveedor', 'pago_id', 'proveedor_id')
                    ->withPivot('monto_relacionado')
                    ->withTimestamps();
    }

    /**
     * Bitácora de recorrido y contactos con el proveedor.
     */
    public function bitacoras(): HasMany
    {
        return $this->hasMany(BitacoraPago::class, 'pago_id')->orderBy('created_at', 'asc');
    }
}
