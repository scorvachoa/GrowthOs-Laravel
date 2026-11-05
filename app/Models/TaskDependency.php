<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una fila = "la tarea `task_id` depende de `depends_on_task_id`".
 *
 * Sin global scope de organización a propósito: el pivote une dos tareas que ya
 * vienen acotadas por `VideoTask` y `VideoTask` a su vez por
 * `BelongsToOrganization`. La escritura sólo ocurre en
 * `TaskDependencyService`, que valida ambas puntas contra la empresa activa.
 */
class TaskDependency extends Model
{
    protected $fillable = [
        'task_id',
        'depends_on_task_id',
        'created_by',
    ];

    public function task(): BelongsTo
    {
        return $this->belongsTo(VideoTask::class, 'task_id');
    }

    public function dependsOn(): BelongsTo
    {
        return $this->belongsTo(VideoTask::class, 'depends_on_task_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
