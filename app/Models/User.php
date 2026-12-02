<?php

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Collection;
use Laravel\Ai\Concerns\HasConversations;

class User extends Authenticatable implements FilamentUser, HasTenants
{
    use HasConversations;

    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed'];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'agent-studio';
    }

    public function workspaces(): BelongsToMany
    {
        return $this->belongsToMany(Workspace::class, 'workspace_memberships');
    }

    public function getTenants(Panel $panel): Collection
    {
        return $this->workspaces()->orderBy('workspaces.name')->orderBy('workspaces.id')->get();
    }

    public function canAccessTenant(Model $tenant): bool
    {
        return $tenant instanceof Workspace && $this->workspaces()->whereKey($tenant->getKey())->exists();
    }
}
