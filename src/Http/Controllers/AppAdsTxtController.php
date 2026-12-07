<?php

namespace Maya719\AppAds\Http\Controllers;

use Illuminate\Http\Response;
use Maya719\AppAds\AppAdsManager;
use Maya719\AppAds\Exceptions\ContentUnavailable;

/**
 * Serves the public /app-ads.txt. Never answers an error with an empty 200:
 * no entries is a 404 (same as "no file"), a failure is a 503.
 */
class AppAdsTxtController
{
    public function __invoke(AppAdsManager $manager): Response
    {
        try {
            $content = $manager->served();
        } catch (ContentUnavailable $e) {
            report($e);

            return $this->text('Service temporarily unavailable', 503, ['Retry-After' => '60']);
        }

        if ($content === '') {
            return $this->text('Not Found', 404);
        }

        return $this->text($content, 200);
    }

    private function text(string $body, int $status, array $headers = []): Response
    {
        return new Response($body, $status, ['Content-Type' => 'text/plain; charset=utf-8'] + $headers);
    }
}
