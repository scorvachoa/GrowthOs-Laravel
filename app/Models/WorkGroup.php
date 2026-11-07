<?php

namespace App\Models;

use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Grupo de trabajo (área) de una empresa. Un usuario pertenece como máximo a
 * uno (`users.work_group_id`); las tareas guardan su propio `work_group_id`
 * para que el calendario por grupo no cambie si alguien se mueve de área.
 */
class WorkGroup extends Model
{
    use BelongsToOrganization, HasFactory;

    protected $fillable = [
        'organization_id',
        'name',
        'color',
        'description',
    ];

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function videoTasks()
    {
        return $this->hasMany(VideoTask::class);
    }

    public function extraTasks()
    {
        return $this->hasMany(ExtraTask::class);
    }
}
