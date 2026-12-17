<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlanVersion extends Model
{
    protected $primaryKey = 'plan_version_id';

    public $incrementing = false;

    protected $keyType = 'string';
}
