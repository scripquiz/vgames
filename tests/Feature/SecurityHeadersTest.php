<?php

it('sends hardening headers on web responses', function () {
    $this->get('/rules')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Permissions-Policy')
        ->assertHeader('Content-Security-Policy')
        ->assertHeaderMissing('Strict-Transport-Security');
});

it('sends HSTS only over https', function () {
    $this->get('https://localhost/rules')
        ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
});
