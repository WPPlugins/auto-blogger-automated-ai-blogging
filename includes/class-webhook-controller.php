<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

final class Auto_Blogger_Webhook_Controller
{
    private const IDEMPOTENCY_TTL = WEEK_IN_SECONDS;

    public function registerRoutes(): void
    {
        register_rest_route('auto-blogger/v1', '/webhook', [
            'methods' => 'POST',
            'callback' => [$this, 'handle'],
            'permission_callback' => [$this, 'allowUnsignedWebhookRequests'],
        ]);
    }

    /**
     * Webhooks are verified with an HMAC signature in handle(), not WordPress auth.
     */
    public function allowUnsignedWebhookRequests(): bool
    {
        return true;
    }

    public function handle(WP_REST_Request $request): WP_REST_Response
    {
        $settings = Auto_Blogger_Settings::get();
        $secret = (string) ($settings['webhook_secret'] ?? '');

        if ($secret === '') {
            return new WP_REST_Response(['message' => 'Webhook not configured.'], 503);
        }

        $rawBody = $request->get_body();
        $signature = $request->get_header('x-webhook-signature');
        $expected = 'sha256='.hash_hmac('sha256', $rawBody, $secret);

        if (! is_string($signature) || ! hash_equals($expected, $signature)) {
            return new WP_REST_Response(['message' => 'Invalid signature.'], 401);
        }

        $idempotencyKey = $request->get_header('idempotency-key');
        $hasIdempotencyKey = is_string($idempotencyKey) && $idempotencyKey !== '';
        if ($hasIdempotencyKey) {
            if ($this->idempotencySeen($idempotencyKey)) {
                return new WP_REST_Response(['message' => 'Already processed.'], 200);
            }
            $this->rememberIdempotency($idempotencyKey);
        }

        $payload = json_decode($rawBody, true);
        if (! is_array($payload)) {
            if ($hasIdempotencyKey) {
                $this->forgetIdempotency($idempotencyKey);
            }

            return new WP_REST_Response(['message' => 'Invalid JSON.'], 400);
        }

        $sync = new Auto_Blogger_Post_Sync();
        if (! $sync->handlePublished($payload)) {
            if ($hasIdempotencyKey) {
                $this->forgetIdempotency($idempotencyKey);
            }

            return new WP_REST_Response(['message' => 'Import failed.'], 500);
        }

        return new WP_REST_Response(['message' => 'OK'], 200);
    }

    private function idempotencySeen(string $key): bool
    {
        return get_transient($this->idempotencyTransientKey($key)) !== false;
    }

    private function rememberIdempotency(string $key): void
    {
        set_transient($this->idempotencyTransientKey($key), '1', self::IDEMPOTENCY_TTL);
    }

    private function forgetIdempotency(string $key): void
    {
        delete_transient($this->idempotencyTransientKey($key));
    }

    private function idempotencyTransientKey(string $key): string
    {
        return 'auto_blogger_idem_'.md5($key);
    }
}
