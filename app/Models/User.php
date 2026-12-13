<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

/** An admin of the web panel. There are no other kinds of users. */
class User extends Authenticatable
{
    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'last_login_at' => 'datetime',
        ];
    }
}
