<?php

use App\Models\WorkspaceMembership;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspaces', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100);
            $table->timestamps();
        });

        Schema::create('workspace_memberships', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['workspace_id', 'user_id']);
        });
    }

    public function down(): void
    {
        // Leave conversations intact. An empty membership table created on a later
        // migrate must not reassign the numeric participant IDs of old chats.
        // This prototype therefore treats workspace IDs as durable once introduced.
        if (DB::table(config('ai.conversations.tables.conversations', 'agent_conversations'))
            ->where('participant_type', (new WorkspaceMembership)->getMorphClass())->exists()) {
            throw new RuntimeException('Workspace conversations exist. Export and explicitly remove them before rolling back workspaces.');
        }

        Schema::dropIfExists('workspace_memberships');
        Schema::dropIfExists('workspaces');
    }
};
