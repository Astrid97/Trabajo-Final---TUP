<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConsultaSoporte extends Model
{
    protected $table = 'consultas_soporte';

    protected $fillable = [
        'user_id',
        'email',
        'asunto',
        'mensaje',
        'estado',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
