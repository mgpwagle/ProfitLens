<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkspaceMembership extends Model
{
    protected $table = 'workspace_memberships';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $guarded = [];
}
