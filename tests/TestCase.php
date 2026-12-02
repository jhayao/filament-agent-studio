<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected bool $workspaceMode = false;

    public function createApplication(): Application
    {
        // Panel routes are selected during boot, before Pest setup hooks.
        $key = 'AGENT_STUDIO_MULTI_TENANCY';
        $previousEnv = $_ENV[$key] ?? null;
        $previousServer = $_SERVER[$key] ?? null;
        $_ENV[$key] = $_SERVER[$key] = $this->workspaceMode ? 'true' : 'false';

        try {
            return parent::createApplication();
        } finally {
            if ($previousEnv === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $previousEnv;
            }

            if ($previousServer === null) {
                unset($_SERVER[$key]);
            } else {
                $_SERVER[$key] = $previousServer;
            }
        }
    }
}
