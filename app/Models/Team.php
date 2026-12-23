<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Team extends Model
{
    protected $primaryKey = 'team_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'team_id',
        'workspace_id',
        'team_name',
        'description',
        'created_by_user_id',
    ];
}
