<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** @property UserRole $name */
class Role extends Model
{
    protected $fillable = ['name', 'description'];

    protected function casts(): array
    {
        return ['name' => UserRole::class];
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
