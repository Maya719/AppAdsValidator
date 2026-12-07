<?php

namespace Maya719\AppAds\Validation;

/**
 * Provider rules shipped with the package.
 *
 * Every value here is taken from the network's own app-ads.txt documentation,
 * linked in "docs". Keys a network does not document are left out on purpose:
 * a missing key means "not checked", never "anything goes wrong".
 */
final class DefaultProviders
{
    /**
     * @return array<string, array{name: string, docs: string, publisher_id?: string, cert_authority_id?: string}>
     */
    public static function rules(): array
    {
        return [
            'google.com' => [
                'name' => 'Google AdMob',
                'publisher_id' => '/^pub-\d{16}$/',
                'cert_authority_id' => 'f08c47fec0942fa0',
                'docs' => 'https://support.google.com/admob/answer/9363762',
            ],
        ];
    }
}
