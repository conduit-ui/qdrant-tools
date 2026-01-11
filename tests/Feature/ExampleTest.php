<?php

declare(strict_types=1);

test('application runs', function () {
    $this->artisan('list')
        ->assertSuccessful();
});
