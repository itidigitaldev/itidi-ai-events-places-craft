<?php

namespace iti\craftitiplugin\services;

use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use iti\craftitiplugin\errors\ContentApiException;
use Psr\Http\Message\ResponseInterface;
use Yii;

final class ApiHttpRequest
{
    public static function get(ClientInterface $client, string $url, #[\SensitiveParameter] array $query, string $acceptHeader, bool $throwOnError = true): ResponseInterface
    {
        try {
            $response = $client->get($url, [
                'query' => $query,
                'headers' => ['Accept' => $acceptHeader],
                'http_errors' => false,
            ]);
        } catch (GuzzleException $e) {
            // Guzzle's message carries the full URL, API key included - log it masked
            // and don't chain it, or the key lands in logs and error pages.
            Yii::warning('ITI Digital request failed: ' . preg_replace('/([?&]key=)[^&\s"\']+/', '$1***', $e->getMessage()), __METHOD__);

            throw new ContentApiException("Couldn't reach ITI Digital. Check your connection and try again.");
        }

        if ($throwOnError && ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300)) {
            throw new ContentApiException('ITI Digital returned an error response.');
        }

        return $response;
    }
}
