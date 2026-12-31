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

    public static function mark(): void
    {
        // Console renders (queued emails and the like) have no response or page cache.
        if (Craft::$app->getRequest()->getIsConsoleRequest()) {
            return;
        }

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
