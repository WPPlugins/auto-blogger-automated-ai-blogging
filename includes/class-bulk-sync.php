<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

final class Auto_Blogger_Bulk_Sync
{
    private const MAX_PAGES = 50;

    /**
     * @return array{imported: int, skipped: int, failed: int}|null
     */
    public function syncWebsite(string $websiteUuid): ?array
    {
        $api = new Auto_Blogger_Api_Client();
        $sync = new Auto_Blogger_Post_Sync();
        $counts = [
            'imported' => 0,
            'skipped' => 0,
            'failed' => 0,
        ];

        $page = 1;
        $lastPage = 1;

        do {
            $batch = $api->listPublishedPosts($websiteUuid, $page);
            if ($batch === null) {
                return $page === 1 ? null : $counts;
            }

            $items = $batch['data'] ?? [];
            if (! is_array($items) || $items === []) {
                break;
            }

            foreach ($items as $payload) {
                if (! is_array($payload)) {
                    $counts['failed']++;
                    continue;
                }

                $result = $sync->importPublishedPayload($payload, purgeCache: false);
                if (isset($counts[$result])) {
                    $counts[$result]++;
                } else {
                    $counts['failed']++;
                }
            }

            $meta = $batch['meta'] ?? [];
            $lastPage = is_array($meta) ? max(1, (int) ($meta['last_page'] ?? $page)) : 1;
            $page++;
        } while ($page <= $lastPage && $page <= self::MAX_PAGES);

        if ($counts['imported'] > 0) {
            Auto_Blogger_Cache_Purge::maybePurgeAfterBulkImport();
        }

        Auto_Blogger_Settings::appendRunLog(
            sprintf(
                'Sync finished: %d imported, %d skipped, %d failed.',
                $counts['imported'],
                $counts['skipped'],
                $counts['failed'],
            ),
        );

        return $counts;
    }
}
