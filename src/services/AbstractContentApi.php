<?php

namespace iti\craftitiplugin\services;

use Craft;
use GuzzleHttp\ClientInterface;
use iti\craftitiplugin\errors\ContentApiException;
use iti\craftitiplugin\errors\ContentNotFoundException;
use iti\craftitiplugin\errors\ContentUnavailableException;
use iti\craftitiplugin\helpers\TrailingSlashDetector;
use Psr\Http\Message\ResponseInterface;
use yii\base\Component;
use yii\caching\CacheInterface;

abstract class AbstractContentApi extends Component
{
    private const API_BASE = 'https://api.imgoingcalendar.com/api/v2.0/';
    private const TIMEOUT = 10;
    private const CONNECT_TIMEOUT = 3;
    private const SEARCH_LIMIT_DEFAULT = 50;
    private const SEARCH_CACHE_TTL = 900;

    /**
     * A detail response can come back with a 2xx status and still describe
     * something that's no longer reachable (the hub marks it this way instead
     * of just 404ing) - these are the status values that count as "gone" the
     * same way a non-2xx status code does.
     */
    private const NOT_AVAILABLE_STATUSES = ['not_found', 'expired', 'gone'];

    public ?ClientInterface $httpClient = null;
    public ?CacheInterface $cache = null;

    /**
     * Null means "work it out from the live request" (see resolveTrailingSlashFromRequest()) -
     * exposed as a settable property so tests can pin the value instead of needing a booted
     * Craft app.
     */
    public ?bool $trailingSlash = null;

    abstract protected function typeSegment(): string;

    abstract public function sitemapType(): string;

    abstract protected function notFoundStatusCode(): int;

    abstract protected function ceilingLimit(): int;

    abstract protected function mapListingFilters(array $filters, int $resolvedLimit, string $listingBaseUrl, string $detailBaseUrl, int $page): array;

    public function fetchListing(string $hubname, #[\SensitiveParameter] string $resolvedApiKey, array $filters, string $listingBaseUrl, string $detailBaseUrl, int $page = 1): array
    {
        $limit = $this->resolveLimit($filters['limit'] ?? null);
        $queryArgs = $this->mapListingFilters($filters, $limit, $listingBaseUrl, $detailBaseUrl, $page);

        $data = self::normalizePayload($this->request($hubname, $resolvedApiKey, $this->typeSegment() . '/ssr-listing', $queryArgs));

        if (empty($data['html'])) {
            throw new ContentApiException('No listing content returned.');
        }

        return $data;
    }

    /**
     * Unlike fetchListing()/search(), a detail fetch has to inspect the body even when
     * the hub answers with a non-2xx status: an expired/gone event still comes back with
     * fallback html worth rendering, just flagged as unavailable rather than thrown away.
     */
    public function fetchDetail(string $hubname, #[\SensitiveParameter] string $resolvedApiKey, string $id, ?string $listingBaseUrl = null, ?string $detailBaseUrl = null): array
    {
        $queryArgs = ['id' => self::extractRawId($id), 'format' => 'fragment', 'assetMode' => 'external'];

        // Without these the hub builds share/copy links as hub-relative paths
        // (/<hub>/events/e/<id>) that 404 on the Craft site.
        if ($listingBaseUrl !== null) {
            $queryArgs['listingBaseUrl'] = $listingBaseUrl;
        }

        if ($detailBaseUrl !== null) {
            $queryArgs['detailBaseUrl'] = $detailBaseUrl;
        }

        try {
            $response = $this->sendRequest($hubname, $resolvedApiKey, $this->typeSegment() . '/ssr-detail', $queryArgs, throwOnError: false);
        } catch (ContentApiException $e) {
            throw new ContentUnavailableException($e->getMessage());
        }

        $statusCode = $response->getStatusCode();

        try {
            $data = self::decodeJsonBody($response);
        } catch (ContentApiException) {
            $data = [];
        }

        $gone = self::saysGone($statusCode, $data);
        $data = self::normalizePayload($data);

        if ($gone) {
            if (empty($data['html'])) {
                throw new ContentNotFoundException($this->notFoundStatusCode());
            }

            $data['notAvailable'] = true;
            $data['notAvailableStatusCode'] = $this->notFoundStatusCode();

            return $data;
        }

        if ($statusCode < 200 || $statusCode >= 300 || empty($data['html'])) {
            throw new ContentUnavailableException("ITI Digital returned no usable content (HTTP $statusCode).");
        }

        return $data;
    }

    /**
     * Only the hub's own "this item is gone" answer counts. A bare 404 doesn't: an unknown
     * hub name answers with a 404 web page, and search engines drop pages reported as gone.
     */
    private static function saysGone(int $statusCode, array $data): bool
    {
        if (in_array($statusCode, [401, 403, 408, 429], true) || $statusCode >= 500) {
            return false;
        }

        if ($statusCode === 410) {
            return true;
        }

        $status = $data['status'] ?? null;

        if (is_string($status) && in_array(strtolower($status), self::NOT_AVAILABLE_STATUSES, true)) {
            return true;
        }

        $error = $data['error'] ?? null;

        return is_string($error) && preg_match('/^(event|place|business listing|listing) not found\.?$/i', trim($error)) === 1;
    }

    /**
     * Drops any field that isn't the type the templates expect, so an unexpected reply
     * costs that field rather than a 500 on the customer's page.
     */
    private static function normalizePayload(array $data): array
    {
        if (!is_string($data['html'] ?? null)) {
            unset($data['html']);
        }

        $assets = is_array($data['assets'] ?? null) ? $data['assets'] : [];
        $stringList = fn (mixed $list): array => is_array($list) ? array_values(array_filter($list, 'is_string')) : [];
        $data['assets'] = ['css' => $stringList($assets['css'] ?? null), 'js' => $stringList($assets['js'] ?? null)];

        $data['bootstrap'] = is_array($data['bootstrap'] ?? null) ? $data['bootstrap'] : [];

        $seo = is_array($data['seo'] ?? null) ? $data['seo'] : [];

        foreach (['metaTitle', 'metaDescription', 'canonicalUrl'] as $key) {
            if (isset($seo[$key]) && !is_string($seo[$key])) {
                unset($seo[$key]);
            }
        }

        if (isset($seo['structuredData']) && !is_array($seo['structuredData'])) {
            unset($seo['structuredData']);
        }

        $data['seo'] = $seo;

        return $data;
    }

    public function search(string $hubname, #[\SensitiveParameter] string $resolvedApiKey, string $term, int $limit = self::SEARCH_LIMIT_DEFAULT): array
    {
        $cache = $this->cache ?? Craft::$app->getCache();
        $trailingSlash = $this->shouldAddTrailingSlash();
        $cacheKey = 'craft-iti-search-' . $this->typeSegment() . '-' . md5($hubname . '|' . $term . '|' . $limit . '|' . ($trailingSlash ? '1' : '0'));

        return $cache->getOrSet($cacheKey, function() use ($hubname, $resolvedApiKey, $term, $limit) {
            $data = $this->request($hubname, $resolvedApiKey, $this->typeSegment() . '/', [
                'search' => $term,
                'limit' => $limit,
            ]);

            // Thrown rather than returned empty, so the failure isn't cached as "no results".
            if (isset($data['error'])) {
                throw new ContentApiException('ITI Digital returned an error response.');
            }

            $items = $data[$this->typeSegment()] ?? [];
            return is_array($items) ? array_values(array_filter($items, 'is_array')) : [];
        }, self::SEARCH_CACHE_TTL);
    }

    private function resolveLimit(?int $requested): int
    {
        $limit = $requested && $requested > 0 ? $requested : $this->ceilingLimit();
        return min($limit, $this->ceilingLimit());
    }

    /**
     * Listing links generated by the SSR widget embed a human-readable slug
     * ahead of the real id (e.g. "some-event-name-6a251e6360e8033e32950389").
     * The detail endpoint only recognizes the raw id, so strip everything
     * before the last hyphen - the same assumption the WordPress reference
     * plugin's own id extraction makes.
     */
    public static function extractRawId(string $id): string
    {
        $segments = explode('-', $id);
        return trim((string) end($segments), '/');
    }

    protected function request(string $hubname, #[\SensitiveParameter] string $resolvedApiKey, string $route, array $queryArgs): array
    {
        $response = $this->sendRequest($hubname, $resolvedApiKey, $route, $queryArgs, throwOnError: true);

        return self::decodeJsonBody($response);
    }

    private function sendRequest(string $hubname, #[\SensitiveParameter] string $resolvedApiKey, string $route, #[\SensitiveParameter] array $queryArgs, bool $throwOnError): ResponseInterface
    {
        $url = self::API_BASE . rawurlencode($hubname) . '/' . $route;
        $client = $this->httpClient ?? Craft::createGuzzleClient(['timeout' => self::TIMEOUT, 'connect_timeout' => self::CONNECT_TIMEOUT]);

        if ($this->shouldAddTrailingSlash()) {
            $queryArgs['trailingSlash'] = 'true';
        }

        return ApiHttpRequest::get($client, $url, array_merge($queryArgs, ['key' => $resolvedApiKey]), 'application/json', $throwOnError);
    }

    private function shouldAddTrailingSlash(): bool
    {
        if ($this->trailingSlash !== null) {
            return $this->trailingSlash;
        }

        return $this->resolveTrailingSlashFromRequest();
    }

    /**
     * this plugin's own isolated test suite has no Craft class on its autoloader at all
     * (see Settings::slugify()) - guard the same way so production call sites can leave
     * $trailingSlash null and still get a sensible default.
     */
    private function resolveTrailingSlashFromRequest(): bool
    {
        if (!class_exists(\Craft::class) || Craft::$app === null) {
            return false;
        }

        $request = Craft::$app->getRequest();

        if ($request->getIsConsoleRequest()) {
            return false;
        }

        $path = parse_url($request->getUrl(), PHP_URL_PATH) ?? '';

        return TrailingSlashDetector::shouldAddTrailingSlash($path, Craft::$app->getConfig()->getGeneral()->addTrailingSlashesToUrls);
    }

    private static function decodeJsonBody(ResponseInterface $response): array
    {
        $data = json_decode((string) $response->getBody(), true);

        if (!is_array($data)) {
            throw new ContentApiException('ITI Digital returned a malformed response.');
        }

        return $data;
    }
}
