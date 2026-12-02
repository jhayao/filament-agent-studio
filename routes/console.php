<?php

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Artisan;

Artisan::command('workspace:add-member {workspace : Numeric workspace ID} {email : Email of an existing account}', function (): int {
    if (! config('agent-studio.multi_tenancy')) {
        $this->error('Workspace mode is disabled.');

        return 1;
    }

    $workspace = Workspace::query()->find($this->argument('workspace'));
    $user = User::query()->where('email', $this->argument('email'))->first();

    if (! $workspace || ! $user) {
        $this->error('Workspace or user not found.');

        return 1;
    }

    $workspace->memberships()->firstOrCreate(['user_id' => $user->getKey()]);
    $this->info('Workspace membership active.');

    return 0;
})->purpose('Give an existing Agent Studio account access to a workspace');
