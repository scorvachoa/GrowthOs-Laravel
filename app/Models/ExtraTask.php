<?php

namespace App\Models;

use App\Traits\BelongsToOrganization;
use App\Traits\InheritsCreatorWorkGroup;
use App\Traits\SharedWithUser;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ExtraTask extends Model
{
    use BelongsToOrganization, HasFactory, InheritsCreatorWorkGroup, SharedWithUser, SoftDeletes;

    protected $fillable = [
        'task_date',
        'time_range',
        'title',
        'description',
        'status',
        'location',
        'created_by',
        'work_group_id',
    ];

    public function workGroup()
    {
        return $this->belongsTo(WorkGroup::class);
    }

    protected function casts(): array
    {
        return [
            'task_date' => 'date',
        ];
    }
}
