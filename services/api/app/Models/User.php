<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Crypt;

class User extends Authenticatable
{
    protected $table = 'users';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['id', 'email_ciphertext', 'email_lookup_hash', 'display_name', 'password_hash', 'email_verified_at', 'status'];

    protected $hidden = ['email_ciphertext', 'email_lookup_hash', 'password_hash'];

    public function getAuthPassword(): string
    {
        return $this->password_hash;
    }

    public function emailAddress(): string
    {
        return Crypt::decryptString($this->email_ciphertext);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(WorkspaceMembership::class, 'user_id');
    }
}
