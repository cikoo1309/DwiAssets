<?php

test('the application sends unauthenticated visitors to login', function () {
    $response = $this->get('/');

    $response->assertRedirect(route('login'));
});
