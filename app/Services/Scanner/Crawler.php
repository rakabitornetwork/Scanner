<?php

namespace App\Services\Scanner;

use App\Models\Endpoint;
use App\Models\Scan;
use App\Services\Scanner\Http\HttpExchange;
use App\Services\Scanner\Http\ScanHttpClient;
use App\Services\Scanner\Http\TargetScope;
use App\Services\Scanner\Support\UrlKey;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Support\Str;

/**
 * Discovers endpoints. The endpoints table doubles as the crawl queue, so a scan can be resumed at any time.
 */
class Crawler
{
    private const string STATIC_ASSET = '~\.(?:css|js|mjs|map|png|jpe?g|gif|svg|webp|avif|ico|woff2?|ttf|eot|otf|mp[34]|webm|ogg|pdf|zip|gz|tgz|rar|7z|docx?|xlsx?|pptx?|exe|dmg|iso)$~i';

    private const int MAX_SITEMAP_URLS = 100;

    private const string LINKS = 'a[href], area[href], iframe[src], frame[src]';

    private const string EMPTY_APP_ROOT = '#app:empty, #root:empty, #__next:empty, #__nuxt:empty, [data-page]:empty';

    /**
     * Whether a URL is in scope, safe to request and not a static file.
     */
    public static function isCrawlable(TargetScope $scope, string $url): bool
    {
        return $scope->contains($url)
            && ! $scope->isDangerous($url)
            && preg_match(self::STATIC_ASSET, (string) parse_url($url, PHP_URL_PATH)) !== 1;
    }

    /**
     * Queue a URL for crawling when it is in scope, safe to request and not known yet.
     */
    public function enqueue(Scan $scan, TargetScope $scope, string $url, string $source, int $depth): ?Endpoint
    {
        $url = Str::before($url, '#');

        if (! self::isCrawlable($scope, $url)) {
            return null;
        }

        return $this->store($scan, 'GET', $url, UrlKey::query($url), $source, $depth);
    }

    /**
     * @param  array<string, string>  $params
     */
    public function store(Scan $scan, string $method, string $url, array $params, string $source, int $depth): ?Endpoint
    {
        $key = UrlKey::endpoint($method, $url, array_map(strval(...), array_keys($params)));
        $existing = $scan->endpoints()->firstWhere('params_hash', $key);

        if ($existing !== null || $scan->endpoints()->count() >= config('scanner.limits.max_endpoints')) {
            return $existing;
        }

        return $scan->endpoints()->create([
            'method' => $method,
            'url' => $url,
            'params_hash' => $key,
            'params' => $params,
            'source' => $source,
            'depth' => $depth,
        ]);
    }

    /**
     * Queue everything a crawled response refers to.
     */
    public function discover(Scan $scan, TargetScope $scope, Endpoint $from, HttpExchange $exchange): void
    {
        if ($exchange->isRedirect()) {
            $location = ScanHttpClient::resolve($exchange->url, (string) $exchange->header('location'));

            if ($location !== null) {
                $this->enqueue($scan, $scope, $location, 'redirect', $from->depth);
            }

            return;
        }

        if ($exchange->isHtml()) {
            $this->discoverInHtml($scan, $scope, $from, $exchange->url, $exchange->body);
        }
    }

    /**
     * Whether a page is an empty shell whose links and forms only appear after its scripts ran.
     */
    public function needsRendering(Endpoint $endpoint, HttpExchange $exchange): bool
    {
        if (! $exchange->isHtml() || ! $exchange->isSuccessful() || $endpoint->depth >= config('scanner.limits.max_depth')) {
            return false;
        }

        $document = HTMLDocument::createFromString($exchange->body, LIBXML_NOERROR);

        return $document->querySelector('script') !== null
            && ($document->querySelector(self::EMPTY_APP_ROOT) !== null || $document->querySelector(self::LINKS.', form') === null);
    }

    /**
     * Queue the links and forms of a page, given as received or as rendered by a browser.
     */
    public function discoverInHtml(Scan $scan, TargetScope $scope, Endpoint $from, string $pageUrl, string $html): void
    {
        if ($from->depth >= config('scanner.limits.max_depth')) {
            return;
        }

        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
        $base = $document->querySelector('base[href]')?->getAttribute('href');
        $baseUrl = $base ? (ScanHttpClient::resolve($pageUrl, $base) ?? $pageUrl) : $pageUrl;

        foreach ($document->querySelectorAll(self::LINKS) as $element) {
            $url = ScanHttpClient::resolve($baseUrl, $element->getAttribute('href') ?? $element->getAttribute('src') ?? '');

            if ($url !== null) {
                $this->enqueue($scan, $scope, $url, 'link', $from->depth + 1);
            }
        }

        foreach ($document->querySelectorAll('form') as $form) {
            $this->enqueueForm($scan, $scope, $form, $baseUrl, $from->depth + 1);
        }
    }

    /**
     * Queue the pages the operator listed for the target.
     */
    public function seedFromStartUrls(Scan $scan, TargetScope $scope): void
    {
        foreach ($scan->target->start_urls ?? [] as $startUrl) {
            $url = ScanHttpClient::resolve($scan->target->base_url, $startUrl);

            if ($url !== null) {
                $this->enqueue($scan, $scope, $url, 'start', 0);
            }
        }
    }

    /**
     * Queue the paths announced by robots.txt and sitemap.xml.
     */
    public function seedFromSiteFiles(Scan $scan, ScanHttpClient $client, string $baseUrl): void
    {
        $sitemaps = [ScanHttpClient::resolve($baseUrl, '/sitemap.xml')];
        $robots = $client->get((string) ScanHttpClient::resolve($baseUrl, '/robots.txt'), tolerateFailure: true);

        if ($robots->isSuccessful() && ! $robots->isHtml()) {
            preg_match_all('/^\s*(allow|disallow|sitemap)\s*:\s*(\S+)/im', $robots->body, $directives, PREG_SET_ORDER);

            foreach (array_slice($directives, 0, self::MAX_SITEMAP_URLS) as [, $name, $value]) {
                $url = ScanHttpClient::resolve($baseUrl, $value);

                if (Str::lower($name) === 'sitemap') {
                    $sitemaps[] = $url;
                } elseif ($url !== null && ! Str::contains($value, ['*', '$'])) {
                    $this->enqueue($scan, $client->scope(), $url, 'robots', 1);
                }
            }
        }

        foreach (array_slice(array_unique(array_filter($sitemaps)), 0, 3) as $sitemap) {
            if (! $client->scope()->contains($sitemap)) {
                continue;
            }

            $response = $client->get($sitemap, tolerateFailure: true);

            if ($response->isSuccessful()) {
                preg_match_all('~<loc>\s*([^<\s]+)\s*</loc>~i', $response->body, $locations);

                foreach (array_slice($locations[1], 0, self::MAX_SITEMAP_URLS) as $location) {
                    $this->enqueue($scan, $client->scope(), html_entity_decode($location), 'sitemap', 1);
                }
            }
        }
    }

    private function enqueueForm(Scan $scan, TargetScope $scope, Element $form, string $pageUrl, int $depth): void
    {
        $action = ScanHttpClient::resolve($pageUrl, $form->getAttribute('action') ?: $pageUrl);

        if ($action === null || ! $scope->contains($action) || $scope->isDangerous($action)) {
            return;
        }

        $params = [];

        foreach ($form->querySelectorAll('input[name], select[name], textarea[name]') as $field) {
            $type = Str::lower((string) $field->getAttribute('type'));

            if ($type !== 'file') {
                $params[$field->getAttribute('name')] = $this->fieldValue($field, $type);
            }
        }

        if (Str::upper((string) $form->getAttribute('method')) === 'POST') {
            $this->store($scan, 'POST', $action, $params, 'form', $depth);

            return;
        }

        $this->enqueue($scan, $scope, UrlKey::withQuery($action, $params), 'form', $depth);
    }

    private function fieldValue(Element $field, string $type): string
    {
        $value = match (Str::lower($field->tagName)) {
            'select' => $field->querySelector('option[selected], option')?->getAttribute('value'),
            'textarea' => $field->textContent,
            default => $field->getAttribute('value'),
        };

        return filled($value) ? (string) $value : match ($type) {
            'email' => 'scan@example.com',
            'number', 'range' => '1',
            default => 'test',
        };
    }
}
