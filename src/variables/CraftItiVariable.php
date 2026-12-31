<?php

namespace iti\craftitiplugin\variables;

use iti\craftitiplugin\helpers\UncacheableResponse;
use Craft;
use craft\helpers\StringHelper;
use craft\helpers\UrlHelper;
use iti\craftitiplugin\errors\ContentApiException;
use iti\craftitiplugin\errors\ContentNotFoundException;
use iti\craftitiplugin\errors\ContentUnavailableException;
use iti\craftitiplugin\helpers\ListingRequest;
use iti\craftitiplugin\helpers\SsrHtmlSanitizer;
use iti\craftitiplugin\helpers\SubmissionFormRouteResolver;
use iti\craftitiplugin\Plugin;
use iti\craftitiplugin\seo\CanonicalUrlResolver;
use iti\craftitiplugin\seo\SeoDataFactory;
use iti\craftitiplugin\services\AbstractContentApi;
use iti\craftitiplugin\services\ItineraryRenderer;
use iti\craftitiplugin\web\assets\eventshadowdom\EventShadowDomAsset;
use iti\craftitiplugin\web\assets\listinginit\ListingInitAsset;
use iti\craftitiplugin\web\assets\placeshadowdom\PlaceShadowDomAsset;
use Twig\Markup;

class CraftItiVariable
{
    public function eventsList(array $filters = []): Markup
    {
        return $this->markup($this->renderListing('events', $filters));
    }

    public function placesList(array $filters = []): Markup
    {
        return $this->markup($this->renderListing('places', $filters));
    }

    public function eventDetail(string $id): Markup
    {
        return $this->markup($this->renderDetail('events', $id)['html']);
    }

    public function placeDetail(string $id): Markup
    {
        return $this->markup($this->renderDetail('places', $id)['html']);
    }

    public function eventSubmissionForm(): Markup
    {
        return $this->markup($this->renderSubmissionForm('event'));
    }

    public function placeSubmissionForm(): Markup
    {
        return $this->markup($this->renderSubmissionForm('place'));
    }

    public function eventDetailWithSeo(string $id): array
    {
        $result = $this->renderDetail('events', $id);

        return ['html' => $this->markup($result['html']), 'seo' => $result['seo'], 'contentType' => 'events'];
    }

    public function placeDetailWithSeo(string $id): array
    {
        $result = $this->renderDetail('places', $id);

        return ['html' => $this->markup($result['html']), 'seo' => $result['seo'], 'contentType' => 'places'];
    }

    public function searchEvents(mixed $term, ?string $detailBaseUrl = null): array
    {
        return $this->search('events', $term, $detailBaseUrl);
    }

    public function searchPlaces(mixed $term, ?string $detailBaseUrl = null): array
    {
        return $this->search('places', $term, $detailBaseUrl);
    }

    public function itinerariesList(array $options = []): Markup
    {
        return $this->markup((new ItineraryRenderer())->renderListing($options));
    }

    public function itineraryDetail(?string $id = null): Markup
    {
        return $this->markup((new ItineraryRenderer())->renderDetail($id));
    }

    private function renderDetail(string $type, string $id): array
    {
        $settings = Plugin::getInstance()->getSettings();

        if ($type === 'events' && !$settings->enableEvents) {
            return ['html' => 'Events are disabled.', 'seo' => null];
        }

        if ($type === 'places' && !$settings->enablePlaces) {
            return ['html' => 'Places are disabled.', 'seo' => null];
        }

        Plugin::getInstance()->tripPlanner->markModuleContentRendered();

        $api = $type === 'events' ? Plugin::getInstance()->eventsApi : Plugin::getInstance()->placesApi;

        try {
            // The detail page lives at <listing>/e/<id> (or /p/<id>); derive the listing
            // and detail bases from the current URL by dropping that trailing segment pair.
            $detailSuffix = $type === 'events' ? 'e' : 'p';
            $singleRoute = $type === 'events'
                ? ($settings->singleEventRoute ?: 'event')
                : ($settings->singlePlaceRoute ?: 'place');
            // The hub expects the detail base to end in "/e/" or "/p/", trailing slash included.
            [$listingBaseUrl, $detailBaseUrl] = ListingRequest::detailPageBases($this->siteRequestUrl(), $detailSuffix, $singleRoute);

            $response = $api->fetchDetail($settings->hubname, $settings->resolvedApiKey(), $id, $listingBaseUrl, $detailBaseUrl);
        } catch (ContentNotFoundException $e) {
            Craft::$app->getResponse()->setStatusCode($e->statusCode);
            UncacheableResponse::markErrorPage();

            $html = Craft::$app->getView()->renderTemplate('iti-events-places/_partials/detail-not-found', [
                'title' => $e->getMessage(),
                'message' => $e->bodyMessage,
            ]);

            return ['html' => $html . UncacheableResponse::MARKER, 'seo' => null];
        } catch (ContentUnavailableException $e) {
            // 503, not 404/410: search engines come back for this instead of dropping it.
            Craft::warning('Detail page unavailable: ' . $e->getMessage(), __METHOD__);
            Craft::$app->getResponse()->setStatusCode(503);
            Craft::$app->getResponse()->getHeaders()->set('Retry-After', '120');
            UncacheableResponse::markErrorPage();

            $html = Craft::$app->getView()->renderTemplate('iti-events-places/_partials/detail-not-found', [
                'title' => 'Temporarily unavailable',
                'message' => 'This page could not be loaded right now. Please try again in a few minutes.',
            ]);

            return ['html' => $html . UncacheableResponse::MARKER, 'seo' => null];
        }

        $notAvailable = !empty($response['notAvailable']);

        if ($notAvailable) {
            Craft::$app->getResponse()->setStatusCode($response['notAvailableStatusCode'] ?? $this->notFoundStatusCode($type));
            UncacheableResponse::markErrorPage();
        }

        $this->registerCssFiles($response['assets']['css'] ?? []);
        $this->registerJsFiles($response['assets']['js'] ?? []);
        Craft::$app->getView()->registerAssetBundle(
            $type === 'events' ? EventShadowDomAsset::class : PlaceShadowDomAsset::class
        );

        $prefix = 'craft-iti-' . $type;
        $uuid = StringHelper::UUID();

        $currentUrl = $this->siteRequestUrl();
        $seo = $response['seo'] ?? [];
        $rawId = AbstractContentApi::extractRawId($id);

        $seoData = null;

        if (!$notAvailable) {
            $canonicalSourceUrl = CanonicalUrlResolver::resolve(
                $settings->canonicalUrlSource,
                Plugin::getInstance()->sitemapApi,
                $settings->hubname,
                $settings->resolvedApiKey(),
                $api->sitemapType(),
                $rawId,
                $seo['canonicalUrl'] ?? null,
                $settings->sitemapTrailingSlash,
                Craft::$app->getConfig()->getGeneral()->addTrailingSlashesToUrls,
            );

            $seoData = SeoDataFactory::fromDetailResponse($seo, $currentUrl, $canonicalSourceUrl);
        }

        $html = Craft::$app->getView()->renderTemplate('iti-events-places/_partials/detail', [
            'sourceId' => $prefix . '-source-' . $uuid,
            'shadowId' => $prefix . '-shadow-' . $uuid,
            'sanitizedHtml' => SsrHtmlSanitizer::sanitize($response['html']),
            'globalName' => $type === 'events' ? 'itiEventShadowDom' : 'itiPlaceShadowDom',
            'bootstrap' => $response['bootstrap'] ?? [],
            'cssAssets' => $response['assets']['css'] ?? [],
            'analyticsData' => [
                'itidi_type' => $type === 'events' ? 'event' : 'place',
                'itidi_id' => $rawId,
                'itidi_name_id' => $id,
                'itidi_canonical_url' => $seoData->canonicalUrl ?? $currentUrl,
                'itidi_visited_url' => $currentUrl,
            ],
        ]);

        return ['html' => $notAvailable ? $html . UncacheableResponse::MARKER : $html, 'seo' => $seoData];
    }

    /**
     * Fallback for the (should-never-happen) case where a "not available" marker comes
     * back without the status code the service layer normally carries alongside it.
     */
    private function notFoundStatusCode(string $type): int
    {
        return $type === 'events' ? 410 : 404;
    }

    private function renderListing(string $type, array $filters): string
    {
        $settings = Plugin::getInstance()->getSettings();

        if ($type === 'events' && !$settings->enableEvents) {
            return 'Events are disabled.';
        }

        if ($type === 'places' && !$settings->enablePlaces) {
            return 'Places are disabled.';
        }

        Plugin::getInstance()->tripPlanner->markModuleContentRendered();

        $listingBaseUrl = $filters['listingBaseUrl'] ?? null;
        $detailBaseUrl = $filters['detailBaseUrl'] ?? null;

        if ($listingBaseUrl === null || $detailBaseUrl === null) {
            [$defaultListingBaseUrl, $defaultDetailBaseUrl] = ListingRequest::baseUrls(
                $this->siteRequestUrl(),
                $type === 'events' ? 'e' : 'p',
            );
            $listingBaseUrl ??= $defaultListingBaseUrl;
            $detailBaseUrl ??= $defaultDetailBaseUrl;
        }

        $page = $filters['page'] ?? ListingRequest::pageNumber(Craft::$app->getRequest()->getQueryParam('page_no'));

        $filters['limit'] ??= $type === 'events' ? $settings->eventListingLimit : $settings->placeListingLimit;

        $api = $type === 'events' ? Plugin::getInstance()->eventsApi : Plugin::getInstance()->placesApi;

        try {
            $response = $api->fetchListing($settings->hubname, $settings->resolvedApiKey(), $filters, $listingBaseUrl, $detailBaseUrl, $page);
        } catch (ContentApiException) {
            UncacheableResponse::mark();

            return Craft::$app->getView()->renderTemplate('iti-events-places/_partials/widget-fallback', [
                'hubname' => $settings->hubname,
                'typeSegment' => $type,
            ]) . UncacheableResponse::MARKER;
        }

        $this->registerCssFiles($response['assets']['css'] ?? []);
        $this->registerJsFiles($response['assets']['js'] ?? []);
        Craft::$app->getView()->registerAssetBundle(ListingInitAsset::class);

        return Craft::$app->getView()->renderTemplate('iti-events-places/_partials/listing', [
            'containerId' => 'craft-iti-' . $type . '-' . StringHelper::UUID(),
            'sanitizedHtml' => SsrHtmlSanitizer::sanitize($response['html']),
            'initMethod' => $type === 'events' ? 'initEventListing' : 'initPlaceListing',
            'bootstrap' => $response['bootstrap'] ?? [],
            'structuredData' => $response['seo']['structuredData'] ?? [],
        ]);
    }

    private function search(string $type, mixed $term, ?string $detailBaseUrl): array
    {
        $settings = Plugin::getInstance()->getSettings();

        if ($type === 'events' && !$settings->enableEvents) {
            return [];
        }

        if ($type === 'places' && !$settings->enablePlaces) {
            return [];
        }

        // Whatever ?q= held: a visitor can send ?q[]=x.
        $term = is_string($term) ? trim($term) : '';

        if ($term === '') {
            return [];
        }

        $detailSuffix = $type === 'events' ? 'e/' : 'p/';
        // Unlike renderListing(), which is always called FROM the actual listing
        // page (so "current URL + suffix" is a sensible default), search results
        // can be rendered from any page with no relationship to where events/places
        // live - default to the site root instead, relying on the plugin's bare
        // e/<id>/p/<id> route rules to resolve correctly regardless of caller.
        $detailBaseUrl ??= rtrim(UrlHelper::stripQueryString(UrlHelper::siteUrl($detailSuffix)), '/') . '/';

        $api = $type === 'events' ? Plugin::getInstance()->eventsApi : Plugin::getInstance()->placesApi;

        try {
            $items = $api->search($settings->hubname, $settings->resolvedApiKey(), $term);
        } catch (ContentApiException) {
            UncacheableResponse::mark();

            return [];
        }

        return array_map(fn (array $item) => $this->mapSearchItem($item, $type, $detailBaseUrl), $items);
    }

    private function renderSubmissionForm(string $type): string
    {
        $settings = Plugin::getInstance()->getSettings();

        $enabled = $type === 'event' ? $settings->enableEventSubmissionForm : $settings->enablePlaceSubmissionForm;

        if (!$enabled) {
            return $type === 'event' ? 'Event submission form is disabled.' : 'Place submission form is disabled.';
        }

        if ($settings->hubname === '') {
            return 'ITI Digital Hubname is missing. Please configure the plugin settings first.';
        }

        Plugin::getInstance()->tripPlanner->markModuleContentRendered();

        $route = SubmissionFormRouteResolver::resolve($settings->hubname, $type);

        Craft::$app->getView()->registerJsFile('https://imgoingcalendar.com/imgoingscript.js', ['async' => true]);

        return Craft::$app->getView()->renderTemplate('iti-events-places/_partials/submission-form', [
            'route' => $route,
        ]);
    }

    /**
     * This request's URL on the site's configured address. The raw host comes from request
     * headers, and these URLs end up inside cached pages.
     */
    private function siteRequestUrl(): string
    {
        return SeoDataFactory::toSiteUrl(
            Craft::$app->getRequest()->getAbsoluteUrl(),
            Craft::$app->getSites()->getCurrentSite()->getBaseUrl(),
        );
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private function mapSearchItem(array $item, string $type, string $detailBaseUrl): array
    {
        $id = $item['nameId'] ?? '';

        return [
            'type' => $type === 'events' ? 'event' : 'place',
            'title' => self::text($item['title'] ?? ($item['name'] ?? '')),
            'url' => $id !== '' ? $detailBaseUrl . $id : '',
            'image' => $item['cover']['source'] ?? null,
            'description' => self::text($item['descriptionText'] ?? ($item['description'] ?? '')),
        ];
    }

    private function registerCssFiles(array $urls): void
    {
        foreach ($urls as $url) {
            Craft::$app->getView()->registerCssFile($url);
        }
    }

    private function registerJsFiles(array $urls): void
    {
        foreach ($urls as $url) {
            Craft::$app->getView()->registerJsFile($url);
        }
    }

    private function markup(string $text): Markup
    {
        return new Markup($text, 'UTF-8');
    }
}
