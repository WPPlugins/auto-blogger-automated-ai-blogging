<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

final class Auto_Blogger_OAuth_Client
{
    private const CONFIG_CACHE_TTL = DAY_IN_SECONDS;

    public function authorizationUrl(): string
    {
        $verifier = $this->generateCodeVerifier();
        $challenge = $this->codeChallenge($verifier);

        set_transient($this->transientKey(), [
            'code_verifier' => $verifier,
        ], 15 * MINUTE_IN_SECONDS);

        $returnUrl = admin_url('options-general.php?page=auto-blogger&auto_blogger_oauth=1');
        $base = $this->apiBaseUrl();

        return $base.'/oauth/wordpress/connect?'.http_build_query([
            'return_url' => $returnUrl,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ]);
    }

    /**
     * @return array{access_token: string, refresh_token: string, expires_in: int}|null
     */
    public function exchangeCode(string $code): ?array
    {
        $stored = get_transient($this->transientKey());
        delete_transient($this->transientKey());

        if (! is_array($stored) || empty($stored['code_verifier'])) {
            return null;
        }

        $clientId = $this->clientId();
        if ($clientId === '') {
            return null;
        }

        $base = $this->apiBaseUrl();
        $redirectUri = $this->redirectUri($base);

        $response = wp_remote_post($base.'/oauth/token', [
            'timeout' => 30,
            'body' => [
                'grant_type' => 'authorization_code',
                'client_id' => $clientId,
                'redirect_uri' => $redirectUri,
                'code' => $code,
                'code_verifier' => (string) $stored['code_verifier'],
            ],
        ]);

        if (is_wp_error($response)) {
            return null;
        }

        $status = wp_remote_retrieve_response_code($response);
        if ($status < 200 || $status >= 300) {
            return null;
        }

        $body = json_decode((string) wp_remote_retrieve_body($response), true);
        if (! is_array($body) || empty($body['access_token'])) {
            return null;
        }

        return [
            'access_token' => (string) $body['access_token'],
            'refresh_token' => (string) ($body['refresh_token'] ?? ''),
            'expires_in' => (int) ($body['expires_in'] ?? 0),
        ];
    }

    public function refreshTokenIfNeeded(): bool
    {
        $settings = Auto_Blogger_Settings::get();
        $expiresAt = (int) ($settings['expires_at'] ?? 0);

        if ($expiresAt > time() + 120) {
            return true;
        }

        $refreshToken = (string) ($settings['refresh_token'] ?? '');
        if ($refreshToken === '') {
            return false;
        }

        $clientId = $this->clientId();
        if ($clientId === '') {
            return false;
        }

        $base = $this->apiBaseUrl();
        $response = wp_remote_post($base.'/oauth/token', [
            'timeout' => 30,
            'body' => [
                'grant_type' => 'refresh_token',
                'refresh_token' => $refreshToken,
                'client_id' => $clientId,
            ],
        ]);

        if (is_wp_error($response)) {
            return false;
        }

        $body = json_decode((string) wp_remote_retrieve_body($response), true);
        if (! is_array($body) || empty($body['access_token'])) {
            return false;
        }

        Auto_Blogger_Settings::save([
            'access_token' => (string) $body['access_token'],
            'refresh_token' => (string) ($body['refresh_token'] ?? $refreshToken),
            'expires_at' => time() + (int) ($body['expires_in'] ?? 0),
        ]);

        return true;
    }

    public function clientId(): string
    {
        if (defined('AUTO_BLOGGER_OAUTH_CLIENT_ID')) {
            return (string) AUTO_BLOGGER_OAUTH_CLIENT_ID;
        }

        $filtered = (string) apply_filters('auto_blogger_oauth_client_id', '');
        if ($filtered !== '') {
            return $filtered;
        }

        $config = $this->fetchRemoteConfig();

        return is_array($config) ? (string) ($config['oauth_client_id'] ?? '') : '';
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchRemoteConfig(): ?array
    {
        $base = $this->apiBaseUrl();
        $cacheKey = 'auto_blogger_oauth_cfg_'.md5($base);

        $cached = get_transient($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }
        $response = wp_remote_get($base.'/oauth/wordpress/oauth-config', [
            'timeout' => 15,
            'headers' => ['Accept' => 'application/json'],
        ]);

        if (is_wp_error($response)) {
            return null;
        }

        $status = wp_remote_retrieve_response_code($response);
        if ($status < 200 || $status >= 300) {
            return null;
        }

        $body = json_decode((string) wp_remote_retrieve_body($response), true);
        if (! is_array($body) || empty($body['oauth_client_id'])) {
            return null;
        }

        set_transient($cacheKey, $body, self::CONFIG_CACHE_TTL);

        return $body;
    }

    private function apiBaseUrl(): string
    {
        return rtrim((string) Auto_Blogger_Settings::get()['api_base_url'], '/');
    }

    private function redirectUri(string $base): string
    {
        $config = $this->fetchRemoteConfig();
        if (is_array($config) && ! empty($config['oauth_redirect_uri'])) {
            return (string) $config['oauth_redirect_uri'];
        }

        return $base.'/oauth/wordpress/callback';
    }

    private function transientKey(): string
    {
        return 'auto_blogger_oauth_'.md5((string) get_current_user_id());
    }

    private function generateCodeVerifier(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(64)), '+/', '-_'), '=');
    }

    private function codeChallenge(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }
}
