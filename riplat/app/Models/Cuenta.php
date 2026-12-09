<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\MensajeChat;
use App\Models\Movimiento;
use App\Models\User;
class Cuenta extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'nombre',
        'moneda',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function movimientos(): HasMany
    {
        return $this->hasMany(Movimiento::class);
    }

    public function mensajesChat(): HasMany
    {
        return $this->hasMany(MensajeChat::class);
    }
}
