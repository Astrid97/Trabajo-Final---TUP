<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\Cuenta;
use App\Models\Categoria;
use App\Models\ReglaFinanciera;
class Movimiento extends Model
{
    use HasFactory;

    protected $fillable = [
        'cuenta_id',
        'categoria_id',
        'tipo',
        'monto',
        'fecha',
        'descripcion',
        'estado',
        'client_uuid',
    ];

    protected function casts(): array
    {
        return [
            'monto' => 'decimal:2',
            'fecha' => 'datetime',
            'version' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // Cada modificacion sube la version (ver sincronizacion offline).
        static::updating(function (Movimiento $movimiento): void {
            $movimiento->version = ((int) $movimiento->getOriginal('version') ?: 1) + 1;
        });
    }

    /**
     * Forma en que la PWA guarda el movimiento en el dispositivo.
     */
    public function paraSincronizacion(): array
    {
        return [
            'id' => $this->id,
            'client_uuid' => $this->client_uuid,
            'tipo' => $this->tipo,
            'categoria_id' => $this->categoria_id,
            'monto' => (float) $this->monto,
            'fecha' => $this->fecha?->format('Y-m-d'),
            'descripcion' => $this->descripcion,
            'estado' => $this->estado,
            'version' => (int) ($this->version ?: 1),
            'actualizado_en' => $this->updated_at?->toIso8601String(),
        ];
    }

    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(Cuenta::class);
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class);
    }
}
