<?php

namespace Maya719\AppAds\Tests\Unit;

use Maya719\AppAds\Validation\ProviderRules;
use PHPUnit\Framework\TestCase;

class ProviderRulesTest extends TestCase
{
    public function test_google_rule_shipped(): void
    {
        $rule = (new ProviderRules())->for('google.com');

        $this->assertSame('f08c47fec0942fa0', $rule['cert_authority_id']);
        $this->assertSame(1, preg_match($rule['publisher_id'], 'pub-1234567890123456'));
        $this->assertSame(0, preg_match($rule['publisher_id'], 'pub-123'));
    }

    public function test_lookup_is_case_insensitive(): void
    {
        $this->assertNotNull((new ProviderRules())->for('Google.com'));
    }

    public function test_override_replaces_domain(): void
    {
        $rules = new ProviderRules(['google.com' => ['name' => 'X', 'docs' => 'u']]);

        $this->assertSame(['name' => 'X', 'docs' => 'u'], $rules->for('google.com'));
    }

    public function test_false_disables_domain(): void
    {
        $rules = new ProviderRules(['google.com' => false]);

        $this->assertNull($rules->for('google.com'));
        $this->assertArrayNotHasKey('google.com', $rules->all());
    }

    public function test_override_adds_domain(): void
    {
        $rules = new ProviderRules(['Acme.com' => ['name' => 'Acme', 'docs' => 'u']]);

        $this->assertSame('Acme', $rules->for('acme.com')['name']);
    }

    public function test_unknown_domain_is_null(): void
    {
        $this->assertNull((new ProviderRules())->for('nope.example'));
    }

    public function test_every_shipped_rule_has_docs_url(): void
    {
        foreach ((new ProviderRules())->all() as $domain => $rule) {
            $this->assertIsString($rule['name'] ?? null, $domain);
            $this->assertStringStartsWith('https://', $rule['docs'] ?? '', $domain);
            if (isset($rule['publisher_id'])) {
                $this->assertNotFalse(@preg_match($rule['publisher_id'], ''), $domain);
            }
        }
    }
}
