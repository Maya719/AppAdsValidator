<?php

namespace Maya719\AppAds\Validation;

/**
 * Shipped provider rules merged per domain with the app's overrides.
 * An override array replaces that domain's rule; false removes it.
 */
final class ProviderRules
{
    /** @var array<string, array<string, string>> */
    private array $rules = [];

    /**
     * @param  array<string, array<string, string>|false>  $overrides
     */
    public function __construct(array $overrides = [])
    {
        foreach (DefaultProviders::rules() as $domain => $rule) {
            $this->rules[strtolower($domain)] = $rule;
        }

        foreach ($overrides as $domain => $rule) {
            $domain = strtolower(trim($domain));
            if ($rule === false || $rule === null) {
                unset($this->rules[$domain]);
            } else {
                $this->rules[$domain] = $rule;
            }
        }
    }

    /**
     * @return array<string, string>|null
     */
    public function for(string $domain): ?array
    {
        return $this->rules[strtolower(trim($domain))] ?? null;
    }

    /**
     * @return array<string, array<string, string>>
     */
    public function all(): array
    {
        return $this->rules;
    }
}
