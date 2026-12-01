# Agent Studio

A standalone, signed-in Filament 5 chat panel built from the official Laravel Agent Kit. It is separate from LonaAgent and does not use its database, tenant accounts, billing, or queues. No hosted service or external chat channel is enabled by default.

## Run locally

You'll need PHP 8.4+ with the standard Laravel and Filament extensions (including PDO SQLite and Intl), and Composer 2.4 or newer. Node is not needed for this panel.

From a fresh copy of the project:

```sh
composer setup
php artisan make:filament-user
php artisan serve
```

Open [http://127.0.0.1:8000/admin/chat](http://127.0.0.1:8000/admin/chat) and sign in with the account you just created. Sign-up is not public. Run `composer setup` for initial setup only; it generates the local app key. For later installs or updates use `composer install`, then run migrations or republish Filament assets as required.

For real replies, set `OPENAI_API_KEY` in your local `.env`. Leave it blank to inspect the panel without calling a provider. Do not commit the key or share the SQLite file. Use fictional conversation data: the app saves chat text locally and sends it to the configured provider. Provider-side storage is disabled by default through `OPENAI_STORE=false`, which does not change the provider's data-retention terms.

Try:
1. “Two guests need an accessible room for our sample booking.”
2. “What did the guests ask for?”
3. Select **New conversation** to start with no previous context. Return to the saved thread to continue it.

## How it works

- `app/Ai/Agents/Assistant.php`: The starter kit's Laravel AI SDK assistant and its built-in database conversation memory.
- `/admin/chat`: Filament + Livewire interface, with server-side conversation ownership checks. Shows the latest 12 saved threads and the latest 50 completed messages in the selected thread.
- `routes/bot.php`: The same Assistant registered with Laravel Converse. With an API key, run `php artisan converse:chat assistant` for terminal chat. No Slack, Telegram, or GitHub connection is enabled. The Filament page runs synchronous turns and needs no queue worker; enabling external Converse channels would require configuring those channels and running a queue worker.
- `config/mcp.php` and Laravel Boost are included as in the starter. No remote MCP tool is exposed to the assistant by default. The Assistant's tool list is empty.
- SQLite is the local default. This prototype is not configured for public deployment or shared tenancy.

## Tests

```sh
php vendor/bin/pest
```

The automated tests use fake provider responses, cover authenticated access and cross-user thread isolation, and check that the second prompt sees prior context. Agent Kit's sample eval is opt-in (`php vendor/bin/pest --evals`) and requires a real provider key; that can incur API charges.

Basis: [Laravel Agent Kit](https://github.com/laravel/agent-kit/tree/de9a74735b290b485f51b5c29d7bd1270c75287e) (MIT).
