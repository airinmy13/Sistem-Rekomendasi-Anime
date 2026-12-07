<?php

namespace Tests\Unit\Support;

use App\Support\ExternalUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ExternalUrlTest extends TestCase
{
    public function test_it_allows_an_https_url_from_an_exact_allowed_host(): void
    {
        $url = 'https://cdn.myanimelist.net/images/anime/1/12345l.jpg';

        $this->assertSame($url, ExternalUrl::allow($url, ['cdn.myanimelist.net']));
    }

    #[DataProvider('unsafeUrls')]
    public function test_it_rejects_unsafe_or_unapproved_urls(?string $url): void
    {
        $this->assertNull(ExternalUrl::allow($url, ['cdn.myanimelist.net']));
    }

    /**
     * @return array<string, array{string|null}>
     */
    public static function unsafeUrls(): array
    {
        return [
            'missing URL' => [null],
            'empty URL' => [''],
            'JavaScript URL' => ['javascript:alert(1)'],
            'unencrypted HTTP URL' => ['http://cdn.myanimelist.net/image.jpg'],
            'unapproved host' => ['https://example.com/image.jpg'],
            'host suffix spoofing' => ['https://cdn.myanimelist.net.evil.example/image.jpg'],
            'credential spoofing' => ['https://cdn.myanimelist.net@evil.example/image.jpg'],
            'embedded credentials' => ['https://user:secret@cdn.myanimelist.net/image.jpg'],
            'nonstandard port' => ['https://cdn.myanimelist.net:8443/image.jpg'],
        ];
    }
}
