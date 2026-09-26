<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

/** SaaS operator account for the /admin panel. */
class Admin extends Authenticatable
{
    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed'];
    }
}
