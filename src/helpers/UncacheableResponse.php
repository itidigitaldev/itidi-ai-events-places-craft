<?php

namespace iti\craftitiplugin\helpers;

use Craft;
use nystudio107\seomatic\Seomatic;
use putyourlightson\blitz\Blitz;
use yii\web\Response;

/**
 * Keeps a fallback or error response out of the caches. Stored, it would go on being
 * served long after ITI Digital is back.
 */
final class UncacheableResponse
{
    /**
     * Appended to fallback output. Craft's {% cache %} and Blitz both refuse to store anything
     * containing this string (meant for pending image transforms), and it is the only way to
     * stop them that also covers nested {% cache %} blocks and a later hit on an inner one.
     */
    public const MARKER = '<!-- assets/generate-transform -->';

    private const SEARCH_CACHE_SECONDS = 30;

    public static function mark(): void
    {
        // Console renders (queued emails and the like) have no response or page cache.
        if (Craft::$app->getRequest()->getIsConsoleRequest()) {
            return;
        }

        // Search returns an array, so it can't carry the marker: cap what a {% cache %} block
        // may keep. Craft ignores the lifetime unless the block has collected at least one tag.
        Craft::$app->getElements()->collectCacheTags(['iti-events-places-fallback']);
        Craft::$app->getElements()->setCacheExpiryDate(new \DateTime('+' . self::SEARCH_CACHE_SECONDS . ' seconds'));
        // Hosts and CDNs.
        Craft::$app->getResponse()->setNoCacheHeaders();

        if (class_exists(Blitz::class) && Craft::$app->getPlugins()->isPluginEnabled('blitz')) {
            Blitz::$plugin->generateCache->options->cachingEnabled = false;
        }
    }

    /**
     * For a detail page that failed: SEOmatic loaded this URL's head tags before the failure
     * was known and caches them as rendered, "noindex" included. Forget them afterwards.
     */
    public static function markErrorPage(): void
    {
        self::mark();

        if (Craft::$app->getRequest()->getIsConsoleRequest()) {
            return;
        }

        if (!class_exists(Seomatic::class) || !Craft::$app->getPlugins()->isPluginEnabled('seomatic')) {
            return;
        }

        $path = Craft::$app->getRequest()->getPathInfo();
        $siteId = Craft::$app->getSites()->getCurrentSite()->id;

        // Craft renders templates while preparing the response, after the request events.
        Craft::$app->getResponse()->on(Response::EVENT_AFTER_PREPARE, function() use ($path, $siteId) {
            Seomatic::$plugin->metaContainers->invalidateContainerCacheByPath($path, $siteId);
        });
    }
}
