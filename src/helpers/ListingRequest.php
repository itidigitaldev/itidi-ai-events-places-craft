<?php

namespace iti\craftitiplugin\helpers;

final class ListingRequest
{
    /**
     * Listing and detail base URLs for the page being rendered. The query string
     * (e.g. ?page_no=2) must not leak into them, or every card link ends up as
     * ".../events?page_no=2/e/<id>".
     *
     * @return array{0: string, 1: string} [listingBaseUrl, detailBaseUrl]
     */
    public static function baseUrls(string $currentUrl, string $detailSuffix): array
    {
        $listing = preg_replace('/[?#].*$/', '', $currentUrl) ?? $currentUrl;

        return [$listing, rtrim($listing, '/') . '/' . $detailSuffix . '/'];
    }

    /**
     * The same pair worked out from a detail page's own URL, whether that is
     * <listing>/e/<id> or the single-item route (/event/<id>).
     *
     * @return array{0: string, 1: string} [listingBaseUrl, detailBaseUrl]
     */
    public static function detailPageBases(string $currentUrl, string $detailSuffix, string $singleRoute): array
    {
        $url = preg_replace('/[?#].*$/', '', $currentUrl) ?? $currentUrl;
        $segments = preg_quote($detailSuffix, '#') . '|' . preg_quote($singleRoute, '#');
        $listing = preg_replace('#/(?:' . $segments . ')/[^/]+/?$#', '', $url) ?? $url;

        return [$listing, rtrim($listing, '/') . '/' . $detailSuffix . '/'];
    }

    public static function pageNumber(mixed $raw): int
    {
        $page = filter_var($raw, FILTER_VALIDATE_INT);

        return $page !== false && $page >= 1 ? $page : 1;
    }
}
