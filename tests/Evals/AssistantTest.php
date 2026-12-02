<?php

use App\Ai\Agents\Assistant;

it('is helpful', function () {
    expect(Assistant::class)
        ->prompt('Are you a helpful assistant?')
        ->toBeCorrect(expected: 'Yes');
});
