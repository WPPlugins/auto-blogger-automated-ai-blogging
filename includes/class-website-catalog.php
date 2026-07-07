<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

final class Auto_Blogger_Website_Catalog
{
    public static function wordpressSiteUrl(): string
    {
        return rtrim(home_url('/', 'https'), '/');
    }

    /**
     * @param  array<int, array<string, mixed>>  $websites
     * @return array<int, array<string, mixed>>
     */
    public static function filterSelectable(array $websites): array
    {
        $filtered = [];

        foreach ($websites as $website) {
            if (! is_array($website)) {
                continue;
            }

            $uuid = trim((string) ($website['uuid'] ?? ''));
            if ($uuid === '') {
                continue;
            }

            $filtered[] = $website;
        }

        return $filtered;
    }

    /**
     * @param  array<string, mixed>|null  $matched
     */
    public static function label(?array $matched): string
    {
        if (! is_array($matched)) {
            return '';
        }

        $label = trim((string) ($matched['label'] ?? ''));
        if ($label !== '') {
            return $label;
        }

        return trim((string) ($matched['url'] ?? ''));
    }
}
