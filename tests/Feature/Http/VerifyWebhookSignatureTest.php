<?php

use Illuminate\Support\Facades\Route;

const WEBHOOK_SECRET = 'test-webhook-secret';
const WEBHOOK_BODY = '{"event":"ping"}';

beforeEach(function () {
    config(['services.soli_admin_webhook.secret' => WEBHOOK_SECRET]);

    Route::post('/_test/webhook', fn () => response()->json(['ok' => true]))
        ->middleware('webhook.signature');
});

function postWebhook(array $headers, string $body = WEBHOOK_BODY)
{
    $server = ['CONTENT_TYPE' => 'application/json'];

    foreach ($headers as $name => $value) {
        $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
    }

    return test()->call('POST', '/_test/webhook', [], [], [], $server, $body);
}

function timestampedHeaders(int $timestamp, string $body = WEBHOOK_BODY, string $secret = WEBHOOK_SECRET): array
{
    return [
        'X-Webhook-Timestamp' => (string) $timestamp,
        'X-Webhook-Signature' => 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $secret),
    ];
}

function legacyHeaders(string $body = WEBHOOK_BODY): array
{
    return ['X-Webhook-Signature' => 'sha256='.hash_hmac('sha256', $body, WEBHOOK_SECRET)];
}

test('accepts a fresh timestamped signature', function () {
    postWebhook(timestampedHeaders(time()))->assertOk();
});

test('accepts a timestamped signature when the legacy scheme is off', function () {
    config(['services.soli_admin_webhook.allow_legacy_signature' => false]);

    postWebhook(timestampedHeaders(time()))->assertOk();
});

test('rejects a stale timestamp', function () {
    postWebhook(timestampedHeaders(time() - 301))->assertUnauthorized();
});

test('rejects a timestamp too far in the future', function () {
    postWebhook(timestampedHeaders(time() + 301))->assertUnauthorized();
});

test('accepts a timestamp inside the tolerance', function () {
    postWebhook(timestampedHeaders(time() - 240))->assertOk();
});

test('honours a configured tolerance', function () {
    config(['services.soli_admin_webhook.tolerance' => 60]);

    postWebhook(timestampedHeaders(time() - 120))->assertUnauthorized();
});

test('rejects a non-numeric timestamp', function (string $timestamp) {
    $headers = [
        'X-Webhook-Timestamp' => $timestamp,
        'X-Webhook-Signature' => 'sha256='.hash_hmac('sha256', $timestamp.'.'.WEBHOOK_BODY, WEBHOOK_SECRET),
    ];

    postWebhook($headers)->assertUnauthorized();
})->with(['', 'now', '-1', '1e9', '12.5']);

test('rejects a timestamped request signed with another secret', function () {
    postWebhook(timestampedHeaders(time(), WEBHOOK_BODY, 'wrong-secret'))->assertUnauthorized();
});

test('rejects a timestamp that was changed after signing', function () {
    $headers = timestampedHeaders(time() - 600);
    $headers['X-Webhook-Timestamp'] = (string) time();

    postWebhook($headers)->assertUnauthorized();
});

test('rejects a body that was changed after signing', function () {
    postWebhook(timestampedHeaders(time()), '{"event":"catalog.updated"}')->assertUnauthorized();
});

test('rejects a body-only signature sent with a timestamp header', function () {
    $headers = legacyHeaders() + ['X-Webhook-Timestamp' => (string) time()];

    postWebhook($headers)->assertUnauthorized();
});

test('rejects a second delivery of the same signed request', function () {
    $headers = timestampedHeaders(time());

    postWebhook($headers)->assertOk();
    postWebhook($headers)->assertUnauthorized();
});

test('accepts the body-only signature while the legacy scheme is allowed', function () {
    expect(config('services.soli_admin_webhook.allow_legacy_signature'))->toBeTrue();

    postWebhook(legacyHeaders())->assertOk();
});

test('rejects the body-only signature once the legacy scheme is off', function () {
    config(['services.soli_admin_webhook.allow_legacy_signature' => false]);

    postWebhook(legacyHeaders())->assertUnauthorized();
});

test('rejects a request without a signature', function () {
    postWebhook([])->assertUnauthorized();
});

test('rejects every request when no secret is configured', function () {
    config(['services.soli_admin_webhook.secret' => null]);

    postWebhook(timestampedHeaders(time()))->assertUnauthorized();
});

test('the admin webhook route is behind the signature check', function () {
    $this->postJson('/api/webhooks/admin', ['event' => 'ping'])->assertUnauthorized();
});
