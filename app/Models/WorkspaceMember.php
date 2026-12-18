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
        'invitation_token_hash',
        'invited_by_user_id',
        'invited_at',
        'invitation_expires_at',
        'joined_at',
    ];

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class, 'workspace_id', 'workspace_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    protected function casts(): array
    {
        return [
            'joined_at' => 'immutable_datetime',
            'invited_at' => 'immutable_datetime',
            'invitation_expires_at' => 'immutable_datetime',
        ];
    }
}
