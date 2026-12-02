<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\WorkspaceTestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Unit', 'Feature/SinglePanelTest.php', 'Evals');

pest()->extend(WorkspaceTestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature/AgentChatTest.php');
