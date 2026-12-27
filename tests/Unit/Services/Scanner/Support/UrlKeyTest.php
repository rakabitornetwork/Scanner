<?php

namespace Tests\Unit\Services\Scanner\Support;

use App\Services\Scanner\Support\UrlKey;
use PHPUnit\Framework\TestCase;

class UrlKeyTest extends TestCase
{
    public function test_treats_record_ids_and_parameter_values_as_the_same_endpoint(): void
    {
        $this->assertSame(
            UrlKey::endpoint('GET', 'https://a.test/products/1?sort=asc&page=1', ['sort', 'page']),
            UrlKey::endpoint('get', 'https://a.test/products/27?page=9&sort=desc', ['page', 'sort']),
        );
    }

    public function test_distinguishes_method_path_and_parameter_names(): void
    {
        $keys = [
            UrlKey::endpoint('GET', 'https://a.test/products', ['q']),
            UrlKey::endpoint('POST', 'https://a.test/products', ['q']),
            UrlKey::endpoint('GET', 'https://a.test/orders', ['q']),
            UrlKey::endpoint('GET', 'https://a.test/products', ['s']),
        ];

        $this->assertCount(4, array_unique($keys));
    }

    public function test_query_keeps_parameter_names_php_would_change(): void
    {
        $this->assertSame(['a.b' => '1', 'c[]' => 'x y', 'd' => ''], UrlKey::query('https://a.test/?a.b=1&c[]=x+y&d'));
    }

    public function test_with_query_encodes_payloads_and_drops_the_fragment(): void
    {
        $this->assertSame('https://a.test/s?q=%3Cb%3E%20%26&p=1', UrlKey::withQuery('https://a.test/s?old=1#top', ['q' => '<b> &', 'p' => '1']));
    }
}
