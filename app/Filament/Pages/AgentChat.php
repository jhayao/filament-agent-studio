<?php

namespace App\Filament\Pages;

use App\Ai\Agents\Assistant;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Relations\MorphMany;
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
    public ?string $conversationId = null;

    public ?array $data = [];

    public function mount(): void
    {
        $this->conversationId = $this->ownedConversations()->latest('updated_at')->value('id');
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
        $this->viewer();
        $this->conversationId = null;
        $this->resetValidation();
        $this->form->fill();
    }

    public function openConversation(string $id): void
    {
        $this->ownedConversations()->whereKey($id)->firstOrFail();
        $this->conversationId = $id;
        $this->resetValidation();
        $this->form->fill();
    }

    public function send(): void
    {
        $user = $this->viewer();
        $message = trim($this->form->getState()['message']);

        if ($message === '') {
            $this->addError('data.message', 'Enter a message before sending.');

            return;
        }

        if ($this->conversationId !== null) {
            $this->ownedConversations()->whereKey($this->conversationId)->firstOrFail();
        }

        if (blank(config('ai.providers.openai.key'))) {
            $this->addError('data.message', 'Set OPENAI_API_KEY on the server to send a message.');

            return;
        }

        $key = 'agent-studio:user:'.$user->getKey();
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
                ->continueOrStart($this->conversationId, as: $user)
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
        $viewer = $this->viewer();
        $conversations = $this->ownedConversations()->latest('updated_at')->limit(12)->get();
        $messages = collect();

        if ($this->conversationId !== null && ($conversation = $this->ownedConversations()->whereKey($this->conversationId)->first())) {
            $messages = $conversation->messages()
                ->where('participant_type', $viewer->getMorphClass())
                ->where('participant_id', $viewer->getKey())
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

    private function ownedConversations(): MorphMany
    {
        return $this->viewer()->conversations();
    }
}
