<?php

namespace iti\craftitiplugin\tests\seo;

use iti\craftitiplugin\seo\SeoDataFactory;
use PHPUnit\Framework\TestCase;

class SeoDataFactoryTest extends TestCase
{
    public function testMissingSeoDataProducesEmptyValues(): void
    {
        $seoData = SeoDataFactory::fromDetailResponse([], 'https://mysite.com/events/e/123');

        $this->assertSame('', $seoData->title);
        $this->assertSame('', $seoData->description);
        $this->assertSame('https://mysite.com/events/e/123', $seoData->canonicalUrl);
        $this->assertSame([], $seoData->structuredData);
    }

    public function testTitleAndDescriptionPassThroughVerbatim(): void
    {
        $seoData = SeoDataFactory::fromDetailResponse([
            'metaTitle' => '14th Annual Richmond Hill Red Hot Chili Pepper 5k',
            'metaDescription' => 'A 5k, a 10k, and a half-mile Kids Fun Run.',
        ], 'https://mysite.com/events/e/123');

        $this->assertSame('14th Annual Richmond Hill Red Hot Chili Pepper 5k', $seoData->title);
        $this->assertSame('A 5k, a 10k, and a half-mile Kids Fun Run.', $seoData->description);
    }

    public function testCanonicalUrlIsAlwaysTheCurrentUrlNeverTheApiField(): void
    {
        $seoData = SeoDataFactory::fromDetailResponse([
            'canonicalUrl' => 'https://savannahvirtualvisitorcenter.com/events/e/some-other-slug-123',
        ], 'https://mysite.com/events/e/123');

        $this->assertSame('https://mysite.com/events/e/123', $seoData->canonicalUrl);
    }

    public function testEmptyStructuredDataInputReturnsEmptyArray(): void
    {
        $seoData = SeoDataFactory::fromDetailResponse(['structuredData' => []], 'https://mysite.com/events/e/123');

        $this->assertSame([], $seoData->structuredData);
    }

    public function testStructuredDataHostIsRewrittenToCurrentUrlHost(): void
    {
        $seoData = SeoDataFactory::fromDetailResponse([
            'structuredData' => [
                [
                    '@context' => 'https://schema.org',
                    '@type' => 'BreadcrumbList',
                    'itemListElement' => [
                        [
                            '@type' => 'ListItem',
                            'position' => 1,
                            'name' => 'Events',
                            'item' => 'https://savannahvirtualvisitorcenter.com/events/',
                        ],
                    ],
                ],
                [
                    '@context' => 'https://schema.org',
                    '@type' => 'Event',
                    'name' => 'Some Event',
                    'url' => 'https://savannahvirtualvisitorcenter.com/events/e/some-other-slug-123',
                    'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
                    'eventStatus' => 'https://schema.org/EventScheduled',
                    'image' => 'https://cdn.example.com/event-image.jpg',
                    'organizer' => [
                        'url' => 'https://eventorganizer.example.com/profile',
                    ],
                    'offers' => [
                        'url' => 'https://runsignup.com/Race/NY/NewYork/Richmond',
                        'availability' => 'https://schema.org/InStock',
                    ],
                ],
            ],
        ], 'https://mysite.com/events/e/123');

        // BreadcrumbList item URL should be rewritten to current site
        $this->assertSame('https://mysite.com/events/', $seoData->structuredData[0]['itemListElement'][0]['item']);

        // @context should remain unchanged (vocabulary marker, not a link)
        $this->assertSame('https://schema.org', $seoData->structuredData[1]['@context']);

        // Event url should be rewritten to current site
        $this->assertSame('https://mysite.com/events/e/some-other-slug-123', $seoData->structuredData[1]['url']);

        // Enum values should remain unchanged
        $this->assertSame('https://schema.org/OfflineEventAttendanceMode', $seoData->structuredData[1]['eventAttendanceMode']);
        $this->assertSame('https://schema.org/EventScheduled', $seoData->structuredData[1]['eventStatus']);
        $this->assertSame('https://schema.org/InStock', $seoData->structuredData[1]['offers']['availability']);

        // External CDN image URL should remain unchanged
        $this->assertSame('https://cdn.example.com/event-image.jpg', $seoData->structuredData[1]['image']);

        // External organizer URL should remain unchanged
        $this->assertSame('https://eventorganizer.example.com/profile', $seoData->structuredData[1]['organizer']['url']);

        // External ticketing URL should remain unchanged
        $this->assertSame('https://runsignup.com/Race/NY/NewYork/Richmond', $seoData->structuredData[1]['offers']['url']);
    }

    public function testPlaceSubtypeUrlIsRewrittenCorrectly(): void
    {
        $seoData = SeoDataFactory::fromDetailResponse([
            'structuredData' => [
                [
                    '@context' => 'https://schema.org',
                    '@type' => 'BreadcrumbList',
                    'itemListElement' => [
                        [
                            '@type' => 'ListItem',
                            'position' => 1,
                            'name' => 'Places',
                            'item' => 'https://savannahvirtualvisitorcenter.com/places/',
                        ],
                        [
                            '@type' => 'ListItem',
                            'position' => 2,
                            'name' => 'Hotels',
                            'item' => 'https://savannahvirtualvisitorcenter.com/places/hotels/',
                        ],
                    ],
                ],
                [
                    '@context' => 'https://schema.org',
                    '@type' => 'LodgingBusiness',
                    'name' => 'Downtown Hotel',
                    'url' => 'https://savannahvirtualvisitorcenter.com/places/p/downtown-hotel-456',
                    'image' => 'https://s3.amazonaws.com/hotel-photos/downtown.jpg',
                    'priceRange' => '$$',
                    'address' => [
                        'addressCountry' => 'US',
                        'addressLocality' => 'Savannah',
                    ],
                ],
            ],
        ], 'https://mysite.com/places/p/downtown-hotel-456');

        // BreadcrumbList items should be rewritten to current site
        $this->assertSame('https://mysite.com/places/', $seoData->structuredData[0]['itemListElement'][0]['item']);
        $this->assertSame('https://mysite.com/places/hotels/', $seoData->structuredData[0]['itemListElement'][1]['item']);

        // LodgingBusiness (a Place subtype, not literal 'Place') url should be rewritten to current site
        $this->assertSame('https://mysite.com/places/p/downtown-hotel-456', $seoData->structuredData[1]['url']);

        // @context should remain unchanged
        $this->assertSame('https://schema.org', $seoData->structuredData[1]['@context']);

        // External CDN image URL should remain unchanged
        $this->assertSame('https://s3.amazonaws.com/hotel-photos/downtown.jpg', $seoData->structuredData[1]['image']);

        // Other fields should remain unchanged
        $this->assertSame('Downtown Hotel', $seoData->structuredData[1]['name']);
        $this->assertSame('$$', $seoData->structuredData[1]['priceRange']);
    }

    public function testMalformedStructuredDataPassesThroughUnchanged(): void
    {
        $seoData = SeoDataFactory::fromDetailResponse([
            'structuredData' => [
                'not-an-array-string',
                [
                    '@context' => 'https://schema.org',
                    '@type' => 'BreadcrumbList',
                    'itemListElement' => [
                        [
                            '@type' => 'ListItem',
                            'position' => 1,
                            'item' => 'https://savannahvirtualvisitorcenter.com/page1/',
                        ],
                        'bare-string-item',
                    ],
                ],
            ],
        ], 'https://mysite.com/page/123');

        // Non-array entry at root should pass through unchanged
        $this->assertSame('not-an-array-string', $seoData->structuredData[0]);

        // BreadcrumbList array entry should still be processed
        $this->assertIsArray($seoData->structuredData[1]);

        // Array item in itemListElement should be rewritten
        $this->assertSame('https://mysite.com/page1/', $seoData->structuredData[1]['itemListElement'][0]['item']);

        // Non-array item in itemListElement should pass through unchanged
        $this->assertSame('bare-string-item', $seoData->structuredData[1]['itemListElement'][1]);
    }

    public function testNonDefaultPortIsPreservedInRewrittenUrls(): void
    {
        $seoData = SeoDataFactory::fromDetailResponse([
            'structuredData' => [
                [
                    '@context' => 'https://schema.org',
                    '@type' => 'BreadcrumbList',
                    'itemListElement' => [
                        [
                            '@type' => 'ListItem',
                            'position' => 1,
                            'item' => 'https://savannahvirtualvisitorcenter.com/events/',
                        ],
                    ],
                ],
                [
                    '@context' => 'https://schema.org',
                    '@type' => 'Event',
                    'name' => 'Dev Event',
                    'url' => 'https://savannahvirtualvisitorcenter.com/events/e/dev-event-789',
                ],
            ],
        ], 'http://mysite.local:8080/events/e/dev-event-789');

        // Port should be preserved in rewritten BreadcrumbList item
        $this->assertSame('http://mysite.local:8080/events/', $seoData->structuredData[0]['itemListElement'][0]['item']);

        // Port should be preserved in rewritten Event url
        $this->assertSame('http://mysite.local:8080/events/e/dev-event-789', $seoData->structuredData[1]['url']);

        // Canonical URL should also have port (for consistency)
        $this->assertSame('http://mysite.local:8080/events/e/dev-event-789', $seoData->canonicalUrl);
    }

    public function testRewriteLocTagsRewritesMultipleLocValues(): void
    {
        $xml = '<urlset><url><loc>https://savannahvirtualvisitorcenter.com/e/one</loc></url>'
            . '<url><loc>https://savannahvirtualvisitorcenter.com/p/two</loc></url></urlset>';

        $result = SeoDataFactory::rewriteLocTags($xml, 'https://mysite.com/sitemap-events-places.xml');

        $this->assertStringContainsString('<loc>https://mysite.com/e/one</loc>', $result);
        $this->assertStringContainsString('<loc>https://mysite.com/p/two</loc>', $result);
    }

    public function testRewriteLocTagsRewritesRegardlessOfOriginalHost(): void
    {
        $xml = '<urlset><url><loc>https://some-other-domain.example/e/one</loc></url></urlset>';

        $result = SeoDataFactory::rewriteLocTags($xml, 'https://mysite.com/sitemap-events-places.xml');

        $this->assertStringContainsString('<loc>https://mysite.com/e/one</loc>', $result);
    }

    public function testRewriteLocTagsPreservesPortAndQueryAndFragment(): void
    {
        $xml = '<urlset><url><loc>https://savannahvirtualvisitorcenter.com/e/one?utm=x#section</loc></url></urlset>';

        $result = SeoDataFactory::rewriteLocTags($xml, 'http://mysite.local:8080/sitemap-events-places.xml');

        $this->assertStringContainsString('<loc>http://mysite.local:8080/e/one?utm=x#section</loc>', $result);
    }

    public function testRewriteLocTagsWithNoLocTagsReturnsInputUnchanged(): void
    {
        $xml = '<urlset></urlset>';

        $result = SeoDataFactory::rewriteLocTags($xml, 'https://mysite.com/sitemap-events-places.xml');

        $this->assertSame('<urlset></urlset>', $result);
    }

    public function testCanonicalSourceUrlIsHostRewrittenToCurrentSite(): void
    {
        $seoData = SeoDataFactory::fromDetailResponse(
            [],
            'https://mysite.com/e/some-event-abc123',
            'https://savannahvirtualvisitorcenter.com/events/e/some-event-abc123/',
        );

        $this->assertSame('https://mysite.com/events/e/some-event-abc123/', $seoData->canonicalUrl);
    }

    public function testCanonicalSourceUrlHostRewritePreservesPort(): void
    {
        $seoData = SeoDataFactory::fromDetailResponse(
            [],
            'http://mysite.local:8080/e/some-event-abc123',
            'https://savannahvirtualvisitorcenter.com/events/e/some-event-abc123/',
        );

        $this->assertSame('http://mysite.local:8080/events/e/some-event-abc123/', $seoData->canonicalUrl);
    }

    public function testNullCanonicalSourceUrlFallsBackToCurrentUrl(): void
    {
        $seoData = SeoDataFactory::fromDetailResponse(
            [],
            'https://mysite.com/e/some-event-abc123',
            null,
        );

        $this->assertSame('https://mysite.com/e/some-event-abc123', $seoData->canonicalUrl);
    }

    public function testOmittedCanonicalSourceUrlArgumentFallsBackToCurrentUrl(): void
    {
        $seoData = SeoDataFactory::fromDetailResponse([], 'https://mysite.com/e/some-event-abc123');

        $this->assertSame('https://mysite.com/e/some-event-abc123', $seoData->canonicalUrl);
    }

    public function testEmptyStringCanonicalSourceUrlFallsBackToCurrentUrl(): void
    {
        $seoData = SeoDataFactory::fromDetailResponse(
            [],
            'https://mysite.com/e/some-event-abc123',
            '',
        );

        $this->assertSame('https://mysite.com/e/some-event-abc123', $seoData->canonicalUrl);
    }

    public function testSiteUrlTakesItsOriginFromTheSiteBaseUrlNotTheRequestHost(): void
    {
        $url = SeoDataFactory::toSiteUrl('http://other-host.example/events/e/123?page_no=2', 'https://mysite.com/');

        $this->assertSame('https://mysite.com/events/e/123?page_no=2', $url);
    }

    public function testSiteUrlKeepsTheRequestPathForASiteInASubfolder(): void
    {
        $url = SeoDataFactory::toSiteUrl('https://other-host.example/fr/events/e/123', 'https://mysite.com:8443/fr/');

        $this->assertSame('https://mysite.com:8443/fr/events/e/123', $url);
    }

    public function testSiteUrlFallsBackToTheRequestUrlWhenTheSiteBaseUrlHasNoHost(): void
    {
        $this->assertSame('https://mysite.com/e/123', SeoDataFactory::toSiteUrl('https://mysite.com/e/123', '/'));
        $this->assertSame('https://mysite.com/e/123', SeoDataFactory::toSiteUrl('https://mysite.com/e/123', null));
    }

    public function testGraphWrappedStructuredDataHostIsRewritten(): void
    {
        $seoData = SeoDataFactory::fromDetailResponse([
            'structuredData' => [
                '@context' => 'https://schema.org',
                '@graph' => [
                    [
                        '@type' => 'BreadcrumbList',
                        'itemListElement' => [
                            ['@type' => 'ListItem', 'item' => 'https://hub.example/events'],
                        ],
                    ],
                    [
                        '@type' => 'Event',
                        'url' => 'https://hub.example/events/e/123',
                        'organizer' => ['url' => 'https://organizer.example/profile'],
                    ],
                ],
            ],
        ], 'https://mysite.com/events/e/123');

        $graph = $seoData->structuredData['@graph'];
        $this->assertSame('https://schema.org', $seoData->structuredData['@context']);
        $this->assertSame('https://mysite.com/events', $graph[0]['itemListElement'][0]['item']);
        $this->assertSame('https://mysite.com/events/e/123', $graph[1]['url']);
        $this->assertSame('https://organizer.example/profile', $graph[1]['organizer']['url']);
    }

    public function testTheFallbackCanonicalDropsTheQueryString(): void
    {
        $seoData = SeoDataFactory::fromDetailResponse([], 'https://mysite.com/e/abc?utm_source=x');

        $this->assertSame('https://mysite.com/e/abc', $seoData->canonicalUrl);
    }

    public function testSitemapEntriesForADisabledModuleAreRemoved(): void
    {
        $xml = '<urlset><url><loc>https://s.example/events/e/1</loc></url><url><loc>https://s.example/places/p/2</loc></url></urlset>';

        $this->assertSame(
            '<urlset><url><loc>https://s.example/events/e/1</loc></url></urlset>',
            SeoDataFactory::withoutDisabledTypes($xml, true, false),
        );
    }
}
