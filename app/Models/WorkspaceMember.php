<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkspaceMember extends Model
{
    protected $primaryKey = 'workspace_member_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'workspace_member_id',
        'workspace_id',
        'user_id',
        'invited_email',
        'member_status',
        'workspace_role',
        'joined_at',
    ];

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class, 'workspace_id', 'workspace_id');
    }
}
