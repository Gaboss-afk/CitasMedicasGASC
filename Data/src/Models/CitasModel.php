<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CitasModel extends Model
{
    protected $table = 'citas';

    public $timestamps = false;

    protected $fillable = [
        'paciente_id',
        'medico_id',
        'fecha_hora',
        'estado',
        'motivo',
    ];

    protected $casts = [
        'id' => 'integer',
        'paciente_id' => 'integer',
        'medico_id' => 'integer',
    ];

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(PacienteModel::class, 'paciente_id');
    }

    public function medico(): BelongsTo
    {
        return $this->belongsTo(Medico::class, 'medico_id');
    }
}
