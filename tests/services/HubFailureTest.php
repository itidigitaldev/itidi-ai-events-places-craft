<?php

namespace iti\craftitiplugin\tests\services;

use yii\caching\ArrayCache;
use iti\craftitiplugin\services\SitemapApi;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use iti\craftitiplugin\errors\ContentApiException;
use iti\craftitiplugin\errors\ContentNotFoundException;
use iti\craftitiplugin\errors\ContentUnavailableException;
use iti\craftitiplugin\services\ApiHttpRequest;
use iti\craftitiplugin\services\EventsApi;
use iti\craftitiplugin\services\PlacesApi;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Reply shapes below were observed on the live hub. */
class HubFailureTest extends TestCase
{
    private static function api(string $class, mixed $reply): EventsApi|PlacesApi
    {
        $handler = HandlerStack::create(new MockHandler([$reply]));

        return new $class(['httpClient' => new Client(['handler' => $handler])]);
    }

    public static function outages(): array
    {
        return [
            'unreachable' => [new ConnectException('timed out', new Request('GET', 'https://hub.example'))],
            'server error' => [new Response(500, [], 'error')],
            'rate limited' => [new Response(429, [], '{}')],
            'bad key' => [new Response(200, [], '{"error":"The provided API key is invalid.","code":"API_KEY_INVALID"}')],
            'unknown hub web page' => [new Response(404, [], '<section><h1>Not found</h1></section>')],
            'empty reply' => [new Response(200, [], '')],
        ];
    }

    #[DataProvider('outages')]
    public function testAnOutageIsNotReportedAsAGoneEvent(mixed $reply): void
    {
        $this->expectException(ContentUnavailableException::class);

        self::api(EventsApi::class, $reply)->fetchDetail('hub', 'key', 'abc');
    }

    public function testAMissingPlaceIsNotFound(): void
    {
        $this->expectException(ContentNotFoundException::class);

        self::api(PlacesApi::class, new Response(404, [], '{"error":"Place not found"}'))->fetchDetail('hub', 'key', 'abc');
    }

    public function testAMissingEventWithFallbackContentIsMarkedNotAvailable(): void
    {
        $reply = new Response(404, [], '{"error":"Event not found","status":"not_found","html":"<p>gone</p>"}');

        $data = self::api(EventsApi::class, $reply)->fetchDetail('hub', 'key', 'abc');

        $this->assertTrue($data['notAvailable']);
        $this->assertSame(410, $data['notAvailableStatusCode']);
    }

    public function testFieldsOfTheWrongTypeAreDroppedInsteadOfBreakingThePage(): void
    {
        $reply = new Response(200, [], json_encode([
            'html' => '<p>ok</p>',
            'assets' => ['css' => 'not-a-list', 'js' => ['https://a.example/x.js', ['nested']]],
            'bootstrap' => 'text',
            'seo' => ['metaTitle' => ['x'], 'canonicalUrl' => 'https://a.example/e/1', 'structuredData' => 'text'],
        ]));

        $data = self::api(EventsApi::class, $reply)->fetchDetail('hub', 'key', 'abc');

        $this->assertSame(['css' => [], 'js' => ['https://a.example/x.js']], $data['assets']);
        $this->assertSame([], $data['bootstrap']);
        $this->assertSame(['canonicalUrl' => 'https://a.example/e/1'], $data['seo']);
    }

    public function testHtmlThatIsNotTextCountsAsNoContent(): void
    {
        $this->expectException(ContentUnavailableException::class);

        self::api(EventsApi::class, new Response(200, [], '{"html":["x"]}'))->fetchDetail('hub', 'key', 'abc');
    }

    public function testTheApiKeyNeverAppearsInAnException(): void
    {
        $request = new Request('GET', 'https://hub.example/x?key=sup3r-secret');
        $reply = new ConnectException('cURL error 28 for https://hub.example/x?key=sup3r-secret', $request);
        $client = new Client(['handler' => HandlerStack::create(new MockHandler([$reply]))]);

        try {
            ApiHttpRequest::get($client, 'https://hub.example/x', ['key' => 'sup3r-secret'], 'application/json');
            $this->fail('Expected ContentApiException');
        } catch (ContentApiException $e) {
            $this->assertStringNotContainsString('sup3r-secret', (string) $e);
        }
    }

    public function testARefusedKeyDoesNotBecomeTheSitemap(): void
    {
        $reply = new Response(200, [], '{"error":"The provided API key is invalid.","code":"API_KEY_INVALID"}');
        $api = new SitemapApi(['httpClient' => new Client(['handler' => HandlerStack::create(new MockHandler([$reply]))])]);

        $this->expectException(ContentApiException::class);

        $api->fetchSitemapXml('hub', 'key');
    }

    public function testAnEmptyButRealSitemapIsAccepted(): void
    {
        $reply = new Response(200, [], '<?xml version="1.0"?><urlset/>');
        $api = new SitemapApi(['httpClient' => new Client(['handler' => HandlerStack::create(new MockHandler([$reply]))])]);

        $this->assertStringContainsString('<urlset', $api->fetchSitemapXml('hub', 'key'));
    }

    public function testARefusedKeyIsNotCachedAsAnEmptySearchResult(): void
    {
        $api = self::api(EventsApi::class, new Response(200, [], '{"error":"The provided API key is invalid."}'));
        $api->cache = new ArrayCache();
        $api->trailingSlash = false;

        $this->expectException(ContentApiException::class);

        $api->search('hub', 'key', 'jazz');
    }
}
