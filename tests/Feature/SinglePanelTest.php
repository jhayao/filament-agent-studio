<?php

use App\Ai\Agents\Assistant;
use App\Filament\Pages\AgentChat;
use App\Filament\Pages\Tenancy\RegisterWorkspace;
use App\Models\User;
use App\Models\Workspace;
use Livewire\Livewire;

it('defaults to the original chat panel and leaves workspace routes off', function () {
    expect(config('agent-studio.multi_tenancy'))->toBeFalse();

    $this->get('/admin/chat')->assertRedirect('/admin/login');
    $user = User::create(['name' => 'Single User', 'email' => 'single@example.test', 'password' => 'test-only-password']);
    $this->actingAs($user)->get('/admin/chat')->assertOk()->assertSee('Chat with Assistant');
    $this->get('/admin/new')->assertNotFound();
    $this->get('/admin/workspaces/1/chat')->assertNotFound();
    expect(RegisterWorkspace::canView())->toBeFalse();
    $this->artisan('workspace:add-member', ['workspace' => 1, 'email' => $user->email])->assertFailed();
});

it('continues original personal chats without seeing workspace chats', function () {
    config()->set('ai.providers.openai.key', 'fake-key');
    Assistant::fake(['Personal reply', 'Workspace reply', 'Continued reply'])->preventStrayPrompts();
    $user = User::create(['name' => 'Single User', 'email' => 'single@example.test', 'password' => 'test-only-password']);
    $member = Workspace::create(['name' => 'Sample Workspace'])->memberships()->create(['user_id' => $user->id]);
    $personal = (new Assistant)->forUser($user)->prompt('Personal context');
    $workspace = (new Assistant)->forParticipant($member)->prompt('Workspace context');
    $this->actingAs($user);

    Livewire::test(AgentChat::class)
        ->assertSet('workspaceId', null)
        ->assertSet('conversationId', $personal->conversationId)
        ->assertSee('Personal reply')
        ->assertDontSee('Workspace reply')
        ->set('data.message', 'Continue the personal chat')
        ->call('send')
        ->assertHasNoErrors()
        ->assertSee('Continued reply')
        ->call('openConversation', $workspace->conversationId)
        ->assertNotFound();

    expect($user->conversations()->count())->toBe(1);
    expect($member->conversations()->count())->toBe(1);
});

it('rejects stale single-panel requests after workspace mode is enabled', function () {
    config()->set('ai.providers.openai.key', 'fake-key');
    Assistant::fake()->preventStrayPrompts();
    $user = User::create(['name' => 'Single User', 'email' => 'single@example.test', 'password' => 'test-only-password']);
    $this->actingAs($user);
    $chat = Livewire::test(AgentChat::class)->set('data.message', 'Do not send');

    config()->set('agent-studio.multi_tenancy', true);
    $chat->call('send')->assertNotFound();

    Assistant::assertNeverPrompted();
});
