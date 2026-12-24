<?php

use Tests\Support\TestCase;

require_once SRC_ROOT . '/helpers/subdomain_alias.inc.php';

/**
 * Unit tests for subdomain alias helpers.
 */
class SubdomainAliasTest extends TestCase
{
    /** @dataProvider labelCases */
    public function testLabel(string $host, string $mainDomain, ?string $expected): void
    {
        $this->assertSame($expected, subdomain_alias_label($host, $mainDomain));
    }

    public function labelCases(): array
    {
        return [
            'extracts alias label from subdomain host' => ['dihalt.events.local', 'events.local', 'dihalt'],
            'extracts single-character label' => ['d.events.local', 'events.local', 'd'],
            'label comparison is case-insensitive' => ['Dihalt.Events.Local', 'events.local', 'dihalt'],
            'port in request host is ignored' => ['dihalt.events.local:8080', 'events.local', 'dihalt'],
            'port in configured domain is ignored' => ['dihalt.events.local', 'events.local:8080', 'dihalt'],
            'multi-level subdomain takes the first label' => ['a.b.events.local', 'events.local', 'a'],
            'production alias subdomain takes label' => ['dihalt.retroscene.org', 'events.retroscene.org', 'dihalt'],
            'production alias subdomain with port' => ['dihalt.retroscene.org:8080', 'events.retroscene.org', 'dihalt'],
            'production main domain itself has no label' => ['events.retroscene.org', 'events.retroscene.org', null],
            'main domain itself has no label' => ['events.local', 'events.local', null],
            'host outside the domain zone has no label' => ['example.com', 'events.local', null],
            'suffix lookalike is not a match' => ['dihalt.events.local.evil.com', 'events.local', null],
            'bare suffix lookalike is not a match' => ['myevents.local', 'events.local', null],
            'empty host has no label' => ['', 'events.local', null],
            'empty domain disables the feature' => ['dihalt.events.local', '', null],
        ];
    }

    /** @dataProvider redirectUrlCases */
    public function testRedirectUrl(
        string $scheme,
        string $mainDomain,
        ?string $alias,
        string $expected
    ): void {
        $this->assertSame($expected, subdomain_alias_redirect_url($scheme, $mainDomain, $alias));
    }

    public function redirectUrlCases(): array
    {
        return [
            'festival page url' => ['http', 'events.local', 'dh2026summer', 'http://events.local/dh2026summer'],
            'festival page url keeps https' => ['https', 'events.local', 'dh2026summer', 'https://events.local/dh2026summer'],
            'main page url when there is no festival' => ['http', 'events.local', null, 'http://events.local/'],
            'empty alias means main page url' => ['http', 'events.local', '', 'http://events.local/'],
            'configured domain keeps its port in url' => [
                'http', 'events.local:8080', 'dh2026summer', 'http://events.local:8080/dh2026summer',
            ],
            'production festival page url' => [
                'https', 'events.retroscene.org', 'dh2026summer', 'https://events.retroscene.org/dh2026summer',
            ],
        ];
    }
}
