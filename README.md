# ITI Digital AI-Ready Events & Places for Craft CMS

Turn your ITI Digital events, business listings and itineraries into crawlable Craft pages built for Google and AI search.

ITI Digital AI-Ready Events & Places is built for destination marketing organizations, CVBs, chambers and the agencies that run their Craft sites. It brings your live events, business listings and itineraries from ITI Digital into Craft CMS as real, server-rendered pages that search engines and AI assistants can read, index and recommend. Every event and business listing gets its own clean URL, structured data and a spot in your sitemap, and llms.txt points AI assistants to your listing pages.

## Before you install

This plugin requires an active ITI Digital subscription with the Events Calendar and/or Business Listings modules, plus an API key from your ITI Digital account. It will not work without one. Not an ITI Digital client yet? [Contact us](https://iti-digital.com) to see a demo. Already a client? Contact your Client Success Manager for your API key.

## Features

- API key authentication against your ITI Digital hub
- Server-side rendered Events, Business Listings and Itineraries
- Clean detail URLs under `/e/` (Events) and `/p/` (Business Listings), with overridable templates
- Optional 301 redirects for legacy `?event_id=` / `?place_id=` links
- SEO metadata, canonical URLs and structured data on detail pages (Open Graph through SEOmatic)
- Dynamic events and business listings sitemap, added to SEOmatic's sitemap index automatically
- Authenticated webhook for real-time cache invalidation (Blitz supported)
- `/llms.txt` generation for AI crawler discovery
- Travel Planner widget with placement and path rules
- Event and Business Listing submission forms
- `dataLayer` analytics events on detail pages
- Optional Craft search integration

## Screenshots

| Events listing | Event detail |
| --- | --- |
| ![Events listing](screenshots/events-listing.png) | ![Event detail](screenshots/event-detail.png) |

| Business Listings | Business Listing detail |
| --- | --- |
| ![Business Listings](screenshots/places-listing.png) | ![Business Listing detail](screenshots/place-detail.png) |

**Plugin settings** — connect your hub, enable modules, and configure the webhook and sitemap.

![Plugin settings](screenshots/settings.png)

![Webhook and sitemap settings](screenshots/settings-webhook-sitemap.png)

**llms.txt** — the setting and the generated file.

![llms.txt settings and generated file](screenshots/llms-txt.png)

**Sitemap** — the setting and the generated Events and Business Listings sitemap.

![Sitemap settings and generated sitemap](screenshots/sitemap.png)

**Submission form** — the setting and the embedded form on a page.

![Submission form setting and embedded form](screenshots/submission-form.png)

**Travel Planner** — the widget on a regular site page, opened from the floating button.

![Travel Planner widget](screenshots/travel-planner.png)

## Requirements

- Craft CMS 5.9.0 or later
- PHP 8.2 or later
- An active ITI Digital hub and API key. The plugin does not work without one.
- A fixed Base URL for your site, such as `$PRIMARY_SITE_URL` set to your domain. With `@web` or `/`, Craft takes the address from each request, which visitors can forge.

## Installation

From the Craft Plugin Store, search for "ITI Digital AI-Ready Events & Places", or with Composer:

```bash
composer require iti-digital/craft-ai-events-places
php craft plugin/install iti-events-places
```

## Setup

1. Open **Settings → ITI Digital AI-Ready Events & Places**.
2. Enter the hub name and API key from ITI Digital and click **Connect**. Modules enabled for your hub then appear. The API key field also accepts an environment variable name such as `$ITI_API_KEY`; a literal key is stored as plain text in project config, which is usually committed to git.
3. Enable the Events, Business Listings, Itineraries, llms.txt and Travel Planner modules you need.
4. Enter your listing page URLs (used to refresh cached listings and for legacy redirects), pick the entries for itineraries and llms.txt, and save.

## Templates

Render content from any Twig template. Use **one ITI Digital widget per page**, so put each of these on its own page:

```twig
{# events page #}      {{ craft.craftIti.eventsList() }}
{# listings page #}    {{ craft.craftIti.placesList() }}
{# itineraries page #} {{ craft.craftIti.itinerariesList({ widgetCode: 'default' }) }}
```

Detail pages are served at `<listing page>/e/<id>` and `<listing page>/p/<id>`. The default templates use your site's `_layout` if it has one (it needs `content`, `title` and `metaDescription` blocks), and a plain built-in page if it doesn't. To override them, create `templates/iti-events-places/event-detail.twig` or `place-detail.twig`.

## llms.txt

When enabled, `web/llms.txt` is generated from the listing pages you pick, between `<!-- BEGIN/END ITI Digital llms.txt -->` markers so an existing file can be appended to safely. Regenerate manually with:

```bash
php craft iti-events-places/llms/generate
```

Run it as the web server's user so the file stays writable by PHP.

## Webhook

Configure the webhook URL and secret shown in the plugin settings in your ITI Digital hub. Listing and detail content is fetched live; with Blitz installed, the webhook also refreshes the cached pages (the whole Blitz cache when SEOmatic is installed too, so no page keeps old head tags). Purge host or CDN caches yourself. Where admin changes are disabled, module-status updates can't be saved (the webhook answers 409): change modules in development and deploy.

## Important notes

- Detail URLs live under `/e/` and `/p/` relative to the listing page. Avoid creating entries with those reserved path segments beneath a listing page, as they would conflict with dynamic detail URLs.
- If ITI Digital can't be reached, detail pages and the sitemap answer 503 so search engines keep them.
- Detail routes exist only for enabled modules and only match ITI Digital ids, so your own `/event/...` or `/p/...` pages are left alone.

## FAQ

**What does this plugin require?**
An active ITI Digital hub with a valid API key. It depends on ITI Digital API responses and does not work without one.

**Why are some settings hidden?**
The plugin checks your hub and only shows modules enabled for it.

**How do I reset the connection?**
Use the Disconnect button on the settings page. It clears the saved hub connection and returns the plugin to first-time setup.

**Does the plugin add structured data?**
Yes. Detail pages output ITI Digital's schema and canonical URL. Full Open Graph tags need SEOmatic.

**Can I use more than one listing page?**
Yes. Pick as many listing entries as you need; detail URLs resolve relative to the page they are opened from.

**Does it support cache-invalidation webhooks?**
Yes. Point the ITI Digital hub at the webhook URL and secret shown in settings; Event, Business Listing and Itinerary changes refresh listings and purge cached detail pages.

**Why is my canonical URL different from what I expect?**
Check the canonical URL source and sitemap trailing-slash options in settings.

**Can I customize the detail templates?**
Yes. Place your own template at the same relative path under your site's `templates/` directory.

## Development

```bash
composer install
vendor/bin/phpunit
```

## Support

- Email: support@itidigital.freshdesk.com
- Documentation: https://iti-digital.com/docs/itidi-ai-events-places/craft-documentation.html
- Issues: https://github.com/itidigitaldev/itidi-ai-events-places-craft/issues
- ITI Digital: https://iti-digital.com

## License

MIT, see [LICENSE.md](LICENSE.md).
