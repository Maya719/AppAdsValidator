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

    public function test_verified_networks_are_shipped(): void
    {
        $rules = new ProviderRules();

        $this->assertSame('c3e20eee3f780d68', $rules->for('facebook.com')['cert_authority_id']);
        $this->assertSame('0aeed750c80d6423', $rules->for('mintegral.com')['cert_authority_id']);
        $this->assertSame('83e75a7ae333ca9d', $rules->for('inmobi.com')['cert_authority_id']);
        $this->assertSame('96cabb5fbdde37a7', $rules->for('unity3d.com')['cert_authority_id']);

        foreach (['applovin.com', 'ironsrc.com', 'pangleglobal.com', 'chartboost.com'] as $domain) {
            $rule = $rules->for($domain);
            $this->assertNotNull($rule, $domain);
            $this->assertArrayNotHasKey('cert_authority_id', $rule, "{$domain} documents no TAG ID");
            $this->assertArrayNotHasKey('publisher_id', $rule, "{$domain} documents no ID format");
        }
    }

    public function test_unverified_networks_are_not_shipped(): void
    {
        // Liftoff/Vungle's official page could not be read; nothing is guessed.
        $this->assertNull((new ProviderRules())->for('vungle.com'));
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
