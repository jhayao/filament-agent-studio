<?php

namespace App\Filament\Pages\Tenancy;

use App\Models\User;
use App\Models\Workspace;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Tenancy\RegisterTenant;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;

class RegisterWorkspace extends RegisterTenant
{
    public static function getLabel(): string
    {
        return 'Create workspace';
    }

    public static function canView(): bool
    {
        return config('agent-studio.multi_tenancy') && parent::canView();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Workspace name')->trim()->required()->maxLength(100),
        ]);
    }

    protected function handleRegistration(array $data): Workspace
    {
        $user = Filament::auth()->user();
        abort_unless($user instanceof User, 403);

        return DB::transaction(function () use ($data, $user): Workspace {
            $workspace = Workspace::query()->create(['name' => $data['name']]);
            $workspace->memberships()->create(['user_id' => $user->getKey()]);

            return $workspace;
        });
    }
}
