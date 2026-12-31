# Release Notes for ITI Digital AI-Ready Events & Places

## 1.0.2 - 2026-12-31

### Added
- The API key and webhook secret can name an environment variable, such as `$ITI_API_KEY`.

### Changed
- Detail, sitemap and llms.txt routes are registered only when the feature is enabled, and detail routes only match ITI Digital ids, so they no longer take over a site's own pages.
- Requests to ITI Digital give up after 10 seconds (3 to connect) instead of 30.
- While ITI Digital can't be reached, `itinerariesList()` and `itineraryDetail()` output an HTML comment instead of an empty string.

### Fixed
- When ITI Digital can't be reached, detail pages and the sitemap answer 503 instead of reporting events as gone (410) or returning a server error.
- Listing and detail links are built from the site's Base URL, not from request headers. Set the Base URL to a fixed address, not `@web` or `/`.
- The API key is no longer written to logs or shown on error pages.
- Legacy redirects also work when the old link points at the new listing page, and only the listing URL of the module in use is required.
- Cached listing pages are refreshed by the webhook when the listing URL is relative (such as `/events`), and single-item pages are refreshed too.
- Unexpected data from ITI Digital no longer causes a server error.
- Pages rendered during an outage are not stored by Blitz, SEOmatic or `{% cache %}` and are sent with no-cache headers, so a page can't stay marked "noindex" or empty after ITI Digital is back. A `{% cache %}` block around search results can keep an empty result for 30 seconds, or longer when blocks are nested or Blitz is used, so avoid caching search output.
- A rejected API key returns 503 for the sitemap instead of an error message served as XML.
- Module-status webhooks answer 409, not 500, where admin changes are disabled.
- The sitemap lists only enabled modules, and links on `/event/<id>` pages no longer nest.
- Uninstalling removes the plugin's section of `llms.txt`.
- The Travel Planner no longer breaks a `<body>` tag whose attributes contain `>`.
- Search functions accept an empty term; data printed into scripts is escaped.

## 1.0.1 - 2026-12-31

### Fixed
- Event and Business Listing detail pages no longer return a server error on sites that have no `_layout` template.
- Canonical URLs, structured data and sitemap URLs now use the site's configured base URL, not the hostname of the incoming request, which SEOmatic could cache and serve to later visitors.
- Structured data wrapped in `@graph` now has its URLs rewritten to the site's domain.

## 1.0.0 - 2026-12-09

Initial public release.

### Added
- Connect a site to an ITI Digital hub with a hub name and API key (Settings → ITI Digital AI-Ready Events & Places); only modules enabled for the hub are shown.
- Server-side rendered Events and Business Listings listings and detail pages, available in Twig through `craft.craftIti` (`eventsList()`, `placesList()`, `eventDetail()`, `placeDetail()`).
- Clean, crawler-visible detail URLs (`/e/<id>` and `/p/<id>`), with overridable default templates and fallback single-item routes.
- Optional 301 redirects from legacy `?event_id=` / `?place_id=` links to the clean URLs.
- SEO metadata, canonical URLs and structured data on detail pages, with SEOmatic integration.
- Dynamic events and business listings XML sitemap, also added to SEOmatic's sitemap index when SEOmatic is installed.
- Authenticated webhook endpoint for Event, Business Listing, Itinerary and module-status updates, with cache purging (Blitz supported).
- Itineraries module: `craft.craftIti.itinerariesList()` and `itineraryDetail()`.
- `/llms.txt` generation pointing to the Event and Business Listing pages, safe to append to an existing hand-written file, plus a `iti-events-places/llms/generate` console command.
- Travel Planner widget injection with configurable placement and include/exclude path rules.
- Event and Business Listing submission form embeds.
- Analytics-friendly `dataLayer` tracking on detail pages.
- Configurable default listing limits.
- Expired events respond with a 410 and a friendly message.
- Optional Craft search integration for Events and Business Listings.
- Uninstall cleanup of plugin data.
