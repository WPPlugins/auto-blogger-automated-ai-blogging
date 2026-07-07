<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

final class Auto_Blogger_Api_Client
{
    public function __construct(
        private readonly Auto_Blogger_OAuth_Client $oauth = new Auto_Blogger_OAuth_Client(),
    ) {}

    /**
     * @return array{user: array<string, mixed>, account: array<string, mixed>|null}|null
     */
    public function me(): ?array
    {
        $response = $this->request('GET', '/api/me');

        if (($response['status'] ?? 500) !== 200) {
            return null;
        }

        $body = $response['body'] ?? null;

        return is_array($body) && isset($body['user']) ? $body : null;
    }

    /**
     * @return array{websites: array<int, array<string, mixed>>, matched: array<string, mixed>|null}|null
     */
    public function listWebsites(?string $siteUrl = null): ?array
    {
        $path = '/api/websites';
        if ($siteUrl !== null && trim($siteUrl) !== '') {
            $path .= '?'.http_build_query(['site_url' => $siteUrl]);
        }

        $response = $this->request('GET', $path);

        if (($response['status'] ?? 500) !== 200) {
            return null;
        }

        $body = $response['body'] ?? null;
        if (! is_array($body)) {
            return null;
        }

        $websites = $body['data'] ?? null;

        return [
            'websites' => is_array($websites) ? $websites : [],
            'matched' => is_array($body['matched'] ?? null) ? $body['matched'] : null,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function createWebsite(string $url): ?array
    {
        $response = $this->request('POST', '/api/websites', [
            'url' => $url,
        ]);

        $status = (int) ($response['status'] ?? 500);
        if ($status !== 201 && $status !== 200) {
            return null;
        }

        $body = $response['body'] ?? null;
        if (! is_array($body) || ! is_array($body['data'] ?? null)) {
            return null;
        }

        return $body['data'];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function updateWebsitePermalink(string $websiteUuid, string $permalinkStructure): ?array
    {
        $response = $this->request('PATCH', '/api/websites/'.$websiteUuid, [
            'post_permalink_structure' => $permalinkStructure,
        ]);

        if (($response['status'] ?? 500) !== 200) {
            return null;
        }

        $body = $response['body'] ?? null;
        if (! is_array($body) || ! is_array($body['data'] ?? null)) {
            return null;
        }

        return $body['data'];
    }

    /**
     * @return array{data: array<int, array<string, mixed>>, meta: array<string, mixed>}|null
     */
    public function listPublishedPosts(string $websiteUuid, int $page = 1, int $perPage = 50): ?array
    {
        $path = '/api/websites/'.$websiteUuid.'/published-posts?'.http_build_query([
            'page' => max(1, $page),
            'per_page' => min(100, max(1, $perPage)),
        ]);

        $response = $this->request('GET', $path);

        if (($response['status'] ?? 500) !== 200) {
            return null;
        }

        $body = $response['body'] ?? null;
        if (! is_array($body) || ! is_array($body['data'] ?? null)) {
            return null;
        }

        return [
            'data' => $body['data'],
            'meta' => is_array($body['meta'] ?? null) ? $body['meta'] : [],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function createWebhookIntegration(string $websiteUuid, string $webhookUrl, string $secret): ?array
    {
        $response = $this->request('POST', '/api/websites/'.$websiteUuid.'/integrations', [
            'name' => 'WordPress',
            'url' => $webhookUrl,
            'secret' => $secret,
        ]);

        $status = (int) ($response['status'] ?? 500);
        if ($status !== 201 && $status !== 200) {
            return null;
        }

        $body = $response['body'] ?? null;
        if (! is_array($body) || ! is_array($body['data'] ?? null)) {
            return null;
        }

        return $body['data'];
    }

    public function deleteWebhookIntegration(string $websiteUuid, int $integrationId): bool
    {
        $response = $this->request(
            'DELETE',
            '/api/websites/'.$websiteUuid.'/integrations/'.$integrationId,
            null,
            expectJson: false,
        );

        return ($response['status'] ?? 500) === 204;
    }

    /**
     * @param  array<string, mixed>|null  $body
     * @return array{status: int, body?: array<string, mixed>, error?: string}
     */
    private function request(string $method, string $path, ?array $body = null, bool $expectJson = true): array
    {
        if (! $this->oauth->refreshTokenIfNeeded()) {
            return ['status' => 401, 'error' => 'not_authenticated'];
        }

        $settings = Auto_Blogger_Settings::get();
        $token = (string) ($settings['access_token'] ?? '');
        $base = rtrim((string) $settings['api_base_url'], '/');

        $args = [
            'method' => $method,
            'timeout' => 30,
            'headers' => [
                'Authorization' => 'Bearer '.$token,
                'Accept' => 'application/json',
            ],
        ];

        if ($body !== null) {
            $args['headers']['Content-Type'] = 'application/json';
            $args['body'] = wp_json_encode($body);
        }

        $response = wp_remote_request($base.$path, $args);

        if (is_wp_error($response)) {
            return ['status' => 0, 'error' => $response->get_error_message()];
        }

        $status = (int) wp_remote_retrieve_response_code($response);

        if (! $expectJson) {
            return ['status' => $status];
        }

        $decoded = json_decode((string) wp_remote_retrieve_body($response), true);

        return [
            'status' => $status,
            'body' => is_array($decoded) ? $decoded : [],
        ];
    }
}
