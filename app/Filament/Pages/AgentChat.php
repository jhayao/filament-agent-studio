<?php

namespace App\Filament\Pages;

use App\Ai\Agents\Assistant;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMembership;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Ai\Enums\MessageStatus;
use Livewire\Attributes\Locked;
use Throwable;

class AgentChat extends Page
{
    protected static ?string $title = 'Agent Chat';

    protected static ?string $slug = 'chat';

    protected string $view = 'filament.pages.agent-chat';

    #[Locked]
    public ?int $workspaceId = null;

    #[Locked]
    public ?string $conversationId = null;

    public ?array $data = [];

    public function mount(): void
    {
        if (config('agent-studio.multi_tenancy')) {
            $workspace = Filament::getTenant();
            abort_unless($workspace instanceof Workspace, 404);
            $this->workspaceId = $workspace->getKey();
        }

        $this->conversationId = $this->participant()->conversations()->latest('updated_at')->value('id');
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Textarea::make('message')
                ->label('Message')
                ->helperText('Use sample data only. Messages are stored in this app and sent to the configured AI provider.')
                ->required()
                ->maxLength(2000)
                ->rows(3),
        ])->statePath('data');
    }

    public function startNew(): void
    {
        $this->participant();
        $this->conversationId = null;
        $this->resetValidation();
        $this->form->fill();
    }

    public function openConversation(string $id): void
    {
        $this->participant()->conversations()->whereKey($id)->firstOrFail();
        $this->conversationId = $id;
        $this->resetValidation();
        $this->form->fill();
    }

    public function send(): void
    {
        $participant = $this->participant();
        $message = trim($this->form->getState()['message']);

        if ($message === '') {
            $this->addError('data.message', 'Enter a message before sending.');

            return;
        }

        if ($this->conversationId !== null) {
            $participant->conversations()->whereKey($this->conversationId)->firstOrFail();
        }

        if (blank(config('ai.providers.openai.key'))) {
            $this->addError('data.message', 'Set OPENAI_API_KEY on the server to send a message.');

            return;
        }

        $key = 'agent-studio:user:'.$this->viewer()->getKey();
        $lock = Cache::lock($key.':in-flight', 90);

        if (! $lock->get()) {
            $this->addError('data.message', 'A reply is already in progress. Try again when it finishes.');

            return;
        }

        try {
            if (RateLimiter::tooManyAttempts($key, 10)) {
                $this->addError('data.message', 'Too many messages. Try again in a minute.');

                return;
            }

            RateLimiter::hit($key, 60);

            $response = (new Assistant)
                ->continueOrStart($this->conversationId, as: $participant)
                ->prompt($message, timeout: 45);

            $this->conversationId = $response->conversationId;
            $this->form->fill();
            $this->resetValidation();
        } catch (Throwable $exception) {
            Log::warning('Agent Studio could not finish the turn.', ['exception_type' => $exception::class]);
            $this->addError('data.message', 'No reply was received. Check the server configuration or try again.');
        } finally {
            $lock->release();
        }
    }

    protected function getViewData(): array
    {
        $participant = $this->participant();
        $conversations = $participant->conversations()->latest('updated_at')->limit(12)->get();
        $messages = collect();

        if ($this->conversationId !== null && ($conversation = $participant->conversations()->whereKey($this->conversationId)->first())) {
            $messages = $conversation->messages()
                ->where('participant_type', $participant->getMorphClass())
                ->where('participant_id', $participant->getKey())
                ->whereIn('role', ['user', 'assistant'])
                ->where('status', MessageStatus::Completed->value)
                ->whereNotNull('content')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(50)
                ->get(['id', 'role', 'content'])
                ->reverse()
                ->values();
        }

        return [
            'conversations' => $conversations,
            'messages' => $messages,
            'hasProviderKey' => filled(config('ai.providers.openai.key')),
        ];
    }

    private function viewer(): User
    {
        $user = Filament::auth()->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function participant(): User|WorkspaceMembership
    {
        $user = $this->viewer();

        // Never reinterpret a snapshot opened under the other mode.
        if (! config('agent-studio.multi_tenancy')) {
            abort_unless($this->workspaceId === null, 404);

            return $user;
        }

        abort_if($this->workspaceId === null, 404);

        // The initial tenant comes from Filament's authorized route. Recheck
        // membership on every render and Livewire action, including stale tabs.
        return WorkspaceMembership::query()
            ->where('workspace_id', $this->workspaceId)
            ->where('user_id', $user->getKey())
            ->firstOrFail();
    }
}
