<?php

return [
    'multi_tenancy' => filter_var(env('AGENT_STUDIO_MULTI_TENANCY', false), FILTER_VALIDATE_BOOL),
];
