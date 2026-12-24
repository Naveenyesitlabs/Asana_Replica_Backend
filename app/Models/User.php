<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'user_id',
        'email',
        'email_normalized',
        'password_hash',
        'full_name',
        'profile_picture_storage_key',
        'contact_number',
        'designation',
        'account_status',
        'user_role',
        'selected_workspace_id',
        'email_verified_at',
        'action_token_hash',
        'action_token_type',
        'action_token_issued_at',
        'action_token_expires_at',
        'pending_email',
        'account_preferences',
        'notification_preferences',
        'registered_at',
        'password_changed_at',
        'last_login_at',
        'deactivated_at',
    ];

    protected $hidden = [
        'password_hash',
        'action_token_hash',
    ];

    protected function casts(): array
    {
        return [
            'password_hash' => 'hashed',
            'email_verified_at' => 'immutable_datetime',
            'action_token_issued_at' => 'immutable_datetime',
            'action_token_expires_at' => 'immutable_datetime',
            'account_preferences' => 'array',
            'notification_preferences' => 'array',
            'registered_at' => 'immutable_datetime',
            'password_changed_at' => 'immutable_datetime',
            'last_login_at' => 'immutable_datetime',
            'deactivated_at' => 'immutable_datetime',
        ];
    }

    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    public function getAuthPassword(): string
    {
        return $this->password_hash;
    }
}
