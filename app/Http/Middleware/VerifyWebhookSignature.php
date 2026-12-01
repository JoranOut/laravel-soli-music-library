<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Verifies the admin webhook: HMAC over "{timestamp}.{body}" with a fresh timestamp.
 * The body-only signature is accepted only while allow_legacy_signature is on.
 */
class VerifyWebhookSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = config('services.soli_admin_webhook.secret');

        if (empty($secret)) {
            abort(401, 'Webhook secret not configured');
        }

        $signature = (string) $request->header('X-Webhook-Signature', '');
        $timestamp = $request->header('X-Webhook-Timestamp');

        if ($timestamp === null) {
            $this->verifyLegacy($request, $signature, $secret);

            return $next($request);
        }

        $tolerance = (int) config('services.soli_admin_webhook.tolerance', 300);

        if (! ctype_digit($timestamp) || abs(time() - (int) $timestamp) > $tolerance) {
            abort(401, 'Webhook timestamp missing or stale');
        }

        $expected = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $secret);

        if (! hash_equals($expected, $signature)) {
            abort(401, 'Invalid webhook signature');
        }

        // A valid request is single-use, so a capture cannot be replayed inside the tolerance window.
        if (! Cache::add('webhook-seen:'.hash('sha256', $signature), true, $tolerance * 2)) {
            abort(401, 'Webhook already processed');
        }

        return $next($request);
    }

    private function verifyLegacy(Request $request, string $signature, string $secret): void
    {
        if (! config('services.soli_admin_webhook.allow_legacy_signature', true)) {
            abort(401, 'Webhook timestamp missing or stale');
        }

        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);

        if (! hash_equals($expected, $signature)) {
            abort(401, 'Invalid webhook signature');
        }
    }
}
