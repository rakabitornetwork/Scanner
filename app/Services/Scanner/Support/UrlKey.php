<?php

namespace App\Services\Scanner\Support;

use Illuminate\Support\Str;

/**
 * Identifies "the same" endpoint across pages and scans, ignoring record ids and parameter values.
 */
final class UrlKey
{
    /**
     * @param  list<string>  $parameterNames
     */
    public static function endpoint(string $method, string $url, array $parameterNames): string
    {
        sort($parameterNames);

        return hash('sha256', Str::upper($method).'|'.self::path($url).'|'.implode('&', array_unique($parameterNames)));
    }

    public static function path(string $url): string
    {
        $path = '/'.ltrim((string) parse_url($url, PHP_URL_PATH), '/');

        return (string) preg_replace(
            ['~/\d+(?=/|$)~', '~/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}(?=/|$)~i'],
            '/{id}',
            $path,
        );
    }

    /**
     * Parse a query string without PHP's name mangling.
     *
     * @return array<string, string>
     */
    public static function query(string $url): array
    {
        $parameters = [];

        foreach (explode('&', (string) parse_url($url, PHP_URL_QUERY)) as $pair) {
            if ($pair === '') {
                continue;
            }

            [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $parameters[urldecode($name)] = urldecode($value);
        }

        return $parameters;
    }

    /**
     * @param  array<string, string>  $parameters
     */
    public static function withQuery(string $url, array $parameters): string
    {
        $pairs = [];

        foreach ($parameters as $name => $value) {
            $pairs[] = rawurlencode((string) $name).'='.rawurlencode((string) $value);
        }

        $base = Str::before(Str::before($url, '#'), '?');

        return $pairs === [] ? $base : $base.'?'.implode('&', $pairs);
    }
}
