<?php

use App\Ai\Agents\Assistant;
use App\Filament\Pages\AgentChat;
use App\Filament\Pages\Tenancy\RegisterWorkspace;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMembership;
use Filament\Facades\Filament;
use Laravel\Ai\Prompts\AgentPrompt;
use Livewire\Livewire;

function studioUser(string $email = 'operator@example.test'): User
{
    return User::query()->create([
        'name' => 'Sample Operator',
        'email' => $email,
        'password' => 'test-only-password',
    ]);
}

function studioMembership(User $user, string $name = 'Sample Workspace'): WorkspaceMembership
{
    return Workspace::query()->create(['name' => $name])->memberships()->create(['user_id' => $user->getKey()]);
}

function studioChatPath(WorkspaceMembership $member): string
{
    return "/admin/workspaces/{$member->workspace_id}/chat";
}

function studioChat(WorkspaceMembership $member)
{
    Filament::setTenant($member->workspace);

    return Livewire::test(AgentChat::class);
}

it('redirects guests to sign in', function () {
    $this->get(studioChatPath(studioMembership(studioUser())))->assertRedirect('/admin/login');
});

it('renders the Filament chat page for a signed-in user', function () {
    $user = studioUser();
    $member = studioMembership($user);
    $this->actingAs($user)
        ->get(studioChatPath($member))
        ->assertOk()
        ->assertSee('Chat with Assistant')
        ->assertSee('Send message');
});

it('keeps earlier turns when prompting the agent and resumes after reload', function () {
    config()->set('ai.providers.openai.key', 'fake-key');
    $user = studioUser();
    $this->actingAs($user);
    $member = studioMembership($user);

    Assistant::fake(['I noted the sample booking for two.', 'You said two people.'])->preventStrayPrompts();

    $chat = studioChat($member)
        ->set('data.message', 'I want a sample booking for two people.')
        ->call('send')
        ->assertHasNoErrors()
        ->assertSee('I noted the sample booking for two.');

    $id = $chat->get('conversationId');
    expect($id)->not->toBeNull();

    $chat->set('data.message', 'How many people did I mention?')
        ->call('send')
        ->assertHasNoErrors()
        ->assertSet('conversationId', $id)
        ->assertSee('You said two people.');

    Assistant::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === 'How many people did I mention?'
        && str_contains(json_encode(collect($prompt->agent->messages())->all(), JSON_THROW_ON_ERROR), 'I want a sample booking for two people.'));

    expect($member->conversations()->count())->toBe(1);
    expect($member->conversations()->first()->messages()->count())->toBe(4);

    studioChat($member)
        ->assertSet('conversationId', $id)
        ->assertSee('You said two people.')
        ->call('startNew')
        ->assertSet('conversationId', null)
        ->assertDontSee('You said two people.')
        ->call('openConversation', $id)
        ->assertSee('You said two people.');
});

it('does not let another signed-in user open a saved thread', function () {
    config()->set('ai.providers.openai.key', 'fake-key');
    Assistant::fake(['Only the owner should read this.'])->preventStrayPrompts();

    $owner = studioUser();
    $other = studioUser('other@example.test');
    $member = studioMembership($owner);
    $otherMember = $member->workspace->memberships()->create(['user_id' => $other->getKey()]);
    $conversation = (new Assistant)->forParticipant($member)->prompt('Private sample.');

    $this->actingAs($other);
    studioChat($otherMember)
        ->assertSet('conversationId', null)
        ->assertDontSee('Only the owner should read this.')
        ->call('openConversation', $conversation->conversationId)
        ->assertStatus(404);
    Assistant::assertPromptedTimes(1);
});

it('shows a setup message and does not call the model when the key is absent', function () {
    config()->set('ai.providers.openai.key', null);
    Assistant::fake()->preventStrayPrompts();
    $user = studioUser();
    $this->actingAs($user);

    studioChat(studioMembership($user))
        ->assertSee('Setup required')
        ->set('data.message', 'Hello')
        ->call('send')
        ->assertHasErrors(['data.message'])
        ->assertSee('Set OPENAI_API_KEY');

    Assistant::assertNeverPrompted();
});

it('allows a signed-in user to create a workspace and starts them as a member', function () {
    $user = studioUser();
    $this->actingAs($user)->get('/admin')->assertRedirect('/admin/new');

    Livewire::test(RegisterWorkspace::class)
        ->set('data.name', '  New Workspace  ')
        ->call('register')
        ->assertHasNoErrors();

    $workspace = $user->workspaces()->sole();
    expect($workspace->name)->toBe('New Workspace');
    $this->get("/admin/workspaces/{$workspace->id}/chat")->assertOk();
});

it('shows only workspaces the user belongs to and rejects the other workspace URL', function () {
    $user = studioUser();
    $visible = studioMembership($user, 'Visible Sample Workspace');
    $hidden = studioMembership(studioUser('hidden@example.test'), 'Hidden Restricted Workspace');
    $this->actingAs($user);

    $this->get(studioChatPath($visible))->assertOk()
        ->assertSee('Visible Sample Workspace')
        ->assertDontSee('Hidden Restricted Workspace');
    $this->get(studioChatPath($hidden))->assertNotFound();
});

it('separates the same user’s conversations across workspaces, including prompt context', function () {
    config()->set('ai.providers.openai.key', 'fake-key');
    Assistant::fake(['First reply', 'Second reply'])->preventStrayPrompts();
    $user = studioUser();
    $first = studioMembership($user, 'Alpha');
    $second = studioMembership($user, 'Beta');
    $this->actingAs($user);

    $chat = studioChat($first)->set('data.message', 'private Alpha memory')->call('send')->assertHasNoErrors();
    $firstId = $chat->get('conversationId');

    $otherChat = studioChat($second)
        ->assertSet('conversationId', null)
        ->assertDontSee('private Alpha memory')
        ->set('data.message', 'fresh Beta message')
        ->call('send')
        ->assertHasNoErrors()
        ->assertSee('Second reply');

    expect($otherChat->get('conversationId'))->not->toBe($firstId);
    Assistant::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === 'fresh Beta message'
        && ! str_contains(json_encode(collect($prompt->agent->messages())->all(), JSON_THROW_ON_ERROR), 'private Alpha memory'));
    $otherChat->call('openConversation', $firstId)->assertNotFound();
    studioChat($first)->assertSet('conversationId', $firstId)->assertSee('First reply');
});

it('rechecks membership before serving a stale chat action', function () {
    config()->set('ai.providers.openai.key', 'fake-key');
    Assistant::fake()->preventStrayPrompts();
    $user = studioUser();
    $member = studioMembership($user);
    $this->actingAs($user);

    $chat = studioChat($member)->set('data.message', 'Message in an already open tab.');
    $member->delete();
    $chat->call('send')->assertNotFound();

    Assistant::assertNeverPrompted();
});

it('lets a local operator grant workspace access only to an existing account', function () {
    $owner = studioUser();
    $invitee = studioUser('invitee@example.test');
    $member = studioMembership($owner);

    $this->artisan('workspace:add-member', ['workspace' => $member->workspace_id, 'email' => 'not-a-user@example.test'])->assertFailed();
    $this->artisan('workspace:add-member', ['workspace' => $member->workspace_id, 'email' => $invitee->email])->assertSuccessful();
    $this->artisan('workspace:add-member', ['workspace' => $member->workspace_id, 'email' => $invitee->email])->assertSuccessful();

    expect($member->workspace->memberships()->count())->toBe(2);
    $this->actingAs($invitee)->get(studioChatPath($member))->assertOk();
});

it('keeps pre-workspace chats intact without attaching them to a workspace', function () {
    config()->set('ai.providers.openai.key', 'fake-key');
    Assistant::fake(['Legacy reply'])->preventStrayPrompts();
    $user = studioUser();
    $old = (new Assistant)->forUser($user)->prompt('Legacy private context.');
    $member = studioMembership($user);
    $this->actingAs($user);

    studioChat($member)->assertSet('conversationId', null)->assertDontSee('Legacy private context.');

    $this->assertDatabaseHas('agent_conversations', [
        'id' => $old->conversationId,
        'participant_type' => $user->getMorphClass(),
        'participant_id' => $user->getKey(),
    ]);
});

it('rejects stale workspace chat and registration requests after disabling the mode', function () {
    config()->set('ai.providers.openai.key', 'fake-key');
    Assistant::fake()->preventStrayPrompts();
    $user = studioUser();
    $member = studioMembership($user);
    $this->actingAs($user);

    $chat = studioChat($member)->set('data.message', 'Do not send');
    $registration = Livewire::test(RegisterWorkspace::class)->set('data.name', 'Do not create');
    config()->set('agent-studio.multi_tenancy', false);

    $chat->call('send')->assertNotFound();
    $registration->call('register')->assertNotFound();
    Assistant::assertNeverPrompted();
    expect(Workspace::query()->count())->toBe(1);
});
