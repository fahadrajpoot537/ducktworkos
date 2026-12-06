<?php

declare(strict_types=1);

it('sends a nonce based content security policy without inline scripts', function () {
    $response = $this->get('/');

    $response->assertOk();
    $response->assertHeader('X-Frame-Options', 'DENY');
    $response->assertHeader('X-Content-Type-Options', 'nosniff');
    $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    $response->assertHeaderMissing('Strict-Transport-Security');

    $policy = (string) $response->headers->get('Content-Security-Policy');

    expect($policy)->toMatch("/script-src [^;]*'nonce-[a-f0-9]+'/")
        ->and($policy)->not->toMatch('/script-src [^;]*unsafe-inline/')
        ->and($policy)->not->toMatch('/script-src [^;]*unsafe-eval/')
        ->and($policy)->toContain("frame-ancestors 'none'")
        ->and($policy)->toContain("object-src 'none'");
});

it('uses a fresh content security policy nonce on each response', function () {
    $first = scriptNonce((string) $this->get('/')->headers->get('Content-Security-Policy'));
    $second = scriptNonce((string) $this->get('/')->headers->get('Content-Security-Policy'));

    expect($first)->not->toBe('')
        ->and($second)->not->toBe('')
        ->and($first)->not->toBe($second);
});

it('sends hsts when the request is https', function () {
    $this->get('https://localhost/')
        ->assertOk()
        ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
});

it('keeps security headers on the not found page', function () {
    $this->get('/missing-page')
        ->assertNotFound()
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
});

function scriptNonce(string $policy): string
{
    preg_match("/script-src [^;]*'nonce-([a-f0-9]+)'/", $policy, $matches);

    return $matches[1] ?? '';
}
