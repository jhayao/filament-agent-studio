<x-filament-panels::page>
    <x-filament::section>
        <x-slot name="heading">Conversations</x-slot>
        <x-slot name="description">Continue a saved conversation or start with a clean context.</x-slot>

        <div class="flex flex-wrap items-center gap-2">
            <x-filament::button type="button" wire:click="startNew" wire:loading.attr="disabled">
                New conversation
            </x-filament::button>
            @foreach ($conversations as $thread)
                <x-filament::button
                    type="button"
                    color="gray"
                    :outlined="$thread->id !== $conversationId"
                    :aria-pressed="$thread->id === $conversationId ? 'true' : 'false'"
                    wire:click="openConversation('{{ $thread->id }}')"
                    wire:loading.attr="disabled"
                    wire:key="thread-{{ $thread->id }}"
                >
                    {{ Str::limit($thread->title, 44) }}
                </x-filament::button>
            @endforeach
        </div>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Chat with Assistant</x-slot>

        @unless ($hasProviderKey)
            <p class="mb-4 text-sm">Setup required: add an OpenAI API key to the server environment.</p>
        @endunless

        <div role="log" aria-label="Conversation messages" aria-live="polite" class="space-y-4">
            @forelse ($messages as $message)
                <article wire:key="message-{{ $message->id }}">
                    <p class="font-semibold">{{ $message->role === 'user' ? 'You' : 'Assistant' }}</p>
                    <p class="whitespace-pre-wrap break-words">{{ $message->content }}</p>
                </article>
            @empty
                <p>No messages yet. Try describing a sample customer request and asking the assistant about it in a follow-up.</p>
            @endforelse
        </div>
    </x-filament::section>

    <x-filament::section>
        <form method="POST" wire:submit="send" aria-label="Send a message">
            {{ $this->form }}
            <div class="mt-3 flex flex-wrap items-center gap-3">
                <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="send">
                    Send message
                </x-filament::button>
                <span role="status" wire:loading wire:target="send">Waiting for the assistant…</span>
            </div>
        </form>
    </x-filament::section>
</x-filament-panels::page>
