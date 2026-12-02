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

Open [http://127.0.0.1:8000/admin](http://127.0.0.1:8000/admin) and sign in with the account you just created. By default, sign-in opens the single chat panel without a workspace. Public sign-up is disabled. Run `composer setup` for initial setup only; it generates the local app key. For later installs or updates use `composer install`, then run migrations or republish Filament assets as required.

For real replies, set `OPENAI_API_KEY` in your local `.env`. Leave it blank to inspect the panel without calling a provider. Do not commit the key or share the SQLite file. Use fictional conversation data: the app saves chat text locally and sends it to the configured provider. Provider-side storage is disabled by default through `OPENAI_STORE=false`, which does not change the provider's data-retention terms.

Try:
1. “Two guests need an accessible room for our sample booking.”
2. “What did the guests ask for?”
3. Select **New conversation** to start with no previous context. Return to the saved thread to continue it.

## Enable workspace mode

Multi-tenancy is **off by default** in `config/agent-studio.php`. To enable it, set this in `.env`:

```dotenv
AGENT_STUDIO_MULTI_TENANCY=true
```

Then run `php artisan migrate`. If you cache configuration or routes, rebuild them after changing the flag (locally, use `php artisan config:clear` and `php artisan route:clear`). Restart any long-running web processes and reload the panel. Open `/admin`, create your first workspace if prompted, and use the workspace menu to switch between memberships.

Set the flag back to `false` to return to `/admin/chat`. Changing the mode does not move or delete messages. Personal threads stay in single-panel mode, and workspace threads stay available when workspace mode is enabled again.

### Workspace membership

Any account provisioned by the operator can create a workspace. Chat history is private to each member within that workspace, not shared among members. To grant another existing account access, the operator can run:

```sh
php artisan workspace:add-member 1 teammate@example.test
```

Replace `1` with the workspace ID shown in its URL. This command does not create accounts or send invitations.

Updating from the original prototype: run `php artisan migrate`. Pre-workspace chats remain available in single-panel mode but do not appear in any workspace. Nothing is assigned to a shared workspace automatically.

## How it works

- `app/Ai/Agents/Assistant.php`: The starter kit's Laravel AI SDK assistant and its built-in database conversation memory.
- `/admin/chat` by default, or `/admin/workspaces/{workspace}/chat` in workspace mode: Filament + Livewire interface with server-side conversation ownership checks and membership checks where required. Shows the latest 12 saved threads and the latest 50 completed messages in the selected thread.
- `routes/bot.php`: The same Assistant registered with Laravel Converse. With an API key, run `php artisan converse:chat assistant` for terminal chat. Terminal chat is not scoped to a Filament workspace. No Slack, Telegram, GitHub, or public widget connection is enabled. The Filament page runs synchronous turns and needs no queue worker; enabling external Converse channels would require configuring those channels and running a queue worker.
- `config/mcp.php` and Laravel Boost are included as in the starter. No remote MCP tool is exposed to the assistant by default. The Assistant's tool list is empty.
- SQLite is the local default. This prototype is not configured for public deployment. Workspaces use a shared database with application-level access checks; they do not use separate databases.

## Tests

```sh
php vendor/bin/pest
```

The automated tests use fake provider responses and cover both modes, authenticated access, thread isolation, and conversation memory. Agent Kit's sample eval is opt-in (`php vendor/bin/pest --evals`) and requires a real provider key; that can incur API charges.

Basis: [Laravel Agent Kit](https://github.com/laravel/agent-kit/tree/de9a74735b290b485f51b5c29d7bd1270c75287e) (MIT).
