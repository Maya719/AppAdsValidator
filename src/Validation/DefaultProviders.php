<?php

namespace Maya719\AppAds\Validation;

/**
 * Provider rules shipped with the package.
 *
 * Every value here is quoted from the network's own app-ads.txt documentation
 * (checked 2026-12-07), linked in "docs". Keys a network does not document are
 * left out on purpose: a missing key means "not checked". Networks whose
 * official page could not be read (e.g. Liftoff/Vungle) are not listed at all,
 * so their lines get an "unknown provider" warning instead of a guessed rule.
 *
 * Apps can override or disable any of these in config('app-ads.providers').
 */
final class DefaultProviders
{
    /**
     * @return array<string, array{name: string, docs: string, publisher_id?: string, cert_authority_id?: string}>
     */
    public static function rules(): array
    {
        return [
            // ID format and TAG ID: https://support.google.com/adsense/answer/9785052
            // and https://support.google.com/adsense/answer/12171612
            'google.com' => [
                'name' => 'Google AdMob',
                'publisher_id' => '/^pub-\d{16}$/',
                'cert_authority_id' => 'f08c47fec0942fa0',
                'docs' => 'https://support.google.com/admob/answer/9363762',
            ],
            'applovin.com' => [
                'name' => 'AppLovin',
                'docs' => 'https://support.applovin.com/en/max-dashboard/account/iab-supply-chain-validation',
            ],
            'unity3d.com' => [
                'name' => 'Unity Ads',
                'cert_authority_id' => '96cabb5fbdde37a7',
                'docs' => 'https://docs.unity3d.com/Packages/com.unity.ads@3.3/manual/MonetizationResourcesFaq.html',
            ],
            'ironsrc.com' => [
                'name' => 'ironSource',
                'docs' => 'https://docs.unity.com/en-us/grow/programmatic/ironsource-exchange/app-ads-txt',
            ],
            'facebook.com' => [
                'name' => 'Meta Audience Network',
                'cert_authority_id' => 'c3e20eee3f780d68',
                'docs' => 'https://developers.facebook.com/docs/audience-network/optimization/best-practices/authorized-sellers-app-ads',
            ],
            'mintegral.com' => [
                'name' => 'Mintegral',
                'cert_authority_id' => '0aeed750c80d6423',
                'docs' => 'https://mintegral-1.gitbook.io/mintegral/v1.0.0-english/best-practices/app-ads.txt',
            ],
            'pangleglobal.com' => [
                'name' => 'Pangle',
                'docs' => 'https://www.pangleglobal.com/integration/app-ads-txt',
            ],
            'inmobi.com' => [
                'name' => 'InMobi',
                'cert_authority_id' => '83e75a7ae333ca9d',
                'docs' => 'https://support.inmobi.com/monetize/manage-inventory/app-ads-txt/set-up-an-app-ads.txt-file-for-your-app',
            ],
            'chartboost.com' => [
                'name' => 'Chartboost',
                'docs' => 'https://docs.chartboost.com/en/monetization/publishing/app-ads-txt/',
            ],
        ];
    }
}
