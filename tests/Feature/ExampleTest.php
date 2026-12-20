<?php

use App\Models\User;

test('the application returns a successful response', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->withSession(['roles' => ['admin']])
        ->get('/')
        ->assertOk();
});
