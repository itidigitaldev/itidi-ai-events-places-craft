<?php

namespace iti\craftitiplugin\helpers;

final class LegacyRedirectResolver
{
    public static function resolve(
        bool $enabled,
        string $listingUrl,
        string $idParam,
        array $queryParams,
        string $suffix = 'e',
    ): ?string {
        if (!$enabled || $listingUrl === '' || $idParam === '') {
            return null;
        }

        $value = $queryParams[$idParam] ?? null;

        if (!is_string($value) && !is_int($value)) {
            return null;
        }

        $value = (string) $value;

        if ($value === '') {
            return null;
        }

        return rtrim($listingUrl, '/') . '/' . $suffix . '/' . rawurlencode($value);
    }

    /** Whether a request path is the listing page itself, where an old link would not 404. */
    public static function isListingPath(string $listingUrl, string $requestPath): bool
    {
        if ($listingUrl === '') {
            return false;
        }

        return trim((string) parse_url($listingUrl, PHP_URL_PATH), '/') === trim($requestPath, '/');
    }
}
