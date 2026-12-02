<?php

use App\Ai\Agents\Assistant;
use App\Filament\Pages\AgentChat;
use App\Models\User;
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

it('redirects guests to sign in', function () {
    $this->get('/admin/chat')->assertRedirect('/admin/login');
});

it('renders the Filament chat page for a signed-in user', function () {
    $this->actingAs(studioUser())
        ->get('/admin/chat')
        ->assertOk()
        ->assertSee('Chat with Assistant')
        ->assertSee('Send message');
});

it('keeps earlier turns when prompting the agent and resumes after reload', function () {
    config()->set('ai.providers.openai.key', 'fake-key');
    $user = studioUser();
    $this->actingAs($user);

    Assistant::fake(['I noted the sample booking for two.', 'You said two people.'])->preventStrayPrompts();

    $chat = Livewire::test(AgentChat::class)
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

    expect($user->conversations()->count())->toBe(1);
    expect($user->conversations()->first()->messages()->count())->toBe(4);

    Livewire::test(AgentChat::class)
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
    $conversation = (new Assistant)->forUser($owner)->prompt('Private sample.');

    $this->actingAs($other);
    Livewire::test(AgentChat::class)
        ->assertSet('conversationId', null)
        ->assertDontSee('Only the owner should read this.')
        ->call('openConversation', $conversation->conversationId)
        ->assertStatus(404);
    Assistant::assertPromptedTimes(1);
});

it('shows a setup message and does not call the model when the key is absent', function () {
    config()->set('ai.providers.openai.key', null);
    Assistant::fake()->preventStrayPrompts();
    $this->actingAs(studioUser());

    Livewire::test(AgentChat::class)
        ->assertSee('Setup required')
        ->set('data.message', 'Hello')
        ->call('send')
        ->assertHasErrors(['data.message'])
        ->assertSee('Set OPENAI_API_KEY');

    Assistant::assertNeverPrompted();
});
