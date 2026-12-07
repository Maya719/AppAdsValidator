<?php

namespace Maya719\AppAds\Tests\Feature;

use Maya719\AppAds\Models\Revision;
use Maya719\AppAds\Tests\TestCase;

class FileApiTest extends TestCase
{
    private const GOOD = "google.com, pub-1234567890123456, DIRECT, f08c47fec0942fa0\nunity.example.io, 42, RESELLER\n";

    private function api(): static
    {
        return $this->withToken('test-token');
    }

    public function test_requires_token(): void
    {
        $this->getJson('/api/app-ads/file')->assertUnauthorized();
        $this->putJson('/api/app-ads/file', ['content' => self::GOOD])->assertUnauthorized();
        $this->postJson('/api/app-ads/validate', ['content' => self::GOOD])->assertUnauthorized();
        $this->assertSame(0, Revision::count());
    }

    public function test_get_file_empty(): void
    {
        $this->api()->getJson('/api/app-ads/file')
            ->assertOk()
            ->assertExactJson(['content' => '', 'revision_id' => null, 'entries_count' => 0, 'updated_at' => null]);
    }

    public function test_put_then_get_round_trip(): void
    {
        $put = $this->api()->putJson('/api/app-ads/file', ['content' => self::GOOD]);

        $put->assertOk()
            ->assertExactJson(['revision_id' => $put->json('revision_id'), 'content' => self::GOOD, 'entries_count' => 2]);

        $this->api()->getJson('/api/app-ads/file')
            ->assertOk()
            ->assertJsonPath('content', self::GOOD)
            ->assertJsonPath('revision_id', $put->json('revision_id'))
            ->assertJsonPath('entries_count', 2);

        $this->get('/app-ads.txt')->assertOk();
        $this->assertSame(self::GOOD, $this->get('/app-ads.txt')->getContent());
    }

    public function test_put_saves_invalid_and_duplicate_lines_as_is(): void
    {
        $content = "google.com, 12345, DIRECT, wrongcert\nbad line\nopenx.com,540679900,RESELLER\nOPENX.com, 540679900, reseller\n";

        $this->api()->putJson('/api/app-ads/file', ['content' => $content])
            ->assertOk()
            ->assertJsonPath('content', $content)
            ->assertJsonPath('entries_count', 4);

        $this->assertSame($content, $this->get('/app-ads.txt')->getContent());
    }

    public function test_put_ignores_old_validation_flags(): void
    {
        $this->api()->putJson('/api/app-ads/file', ['content' => self::GOOD, 'force' => true, 'dry_run' => true])
            ->assertOk();

        $this->assertSame(1, Revision::count());
    }

    public function test_put_without_content_is_422(): void
    {
        $this->api()->putJson('/api/app-ads/file', [])->assertStatus(422);
        $this->api()->putJson('/api/app-ads/file', ['content' => ['x']])->assertStatus(422);
    }

    public function test_put_empty_refused_and_allowed(): void
    {
        $this->api()->putJson('/api/app-ads/file', ['content' => self::GOOD])->assertOk();

        $this->api()->putJson('/api/app-ads/file', ['content' => ''])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Refusing to save an empty file. Send allow_empty=true to clear it.');
        $this->assertSame(self::GOOD, $this->get('/app-ads.txt')->getContent());

        $this->api()->putJson('/api/app-ads/file', ['content' => '', 'allow_empty' => true])->assertOk();
        $this->get('/app-ads.txt')->assertNotFound();
    }

    public function test_put_stale_base_revision_409(): void
    {
        $first = $this->api()->putJson('/api/app-ads/file', ['content' => self::GOOD])->json('revision_id');
        $second = $this->api()->putJson('/api/app-ads/file', ['content' => "x.example.io, 1, DIRECT\n"])->json('revision_id');

        $this->api()->putJson('/api/app-ads/file', ['content' => self::GOOD, 'base_revision_id' => $first])
            ->assertStatus(409)
            ->assertJsonPath('latest_revision_id', $second)
            ->assertJsonPath('message', 'The file was changed by someone else.');
    }

    public function test_validate_endpoint_is_advisory_and_does_not_write(): void
    {
        $this->api()->postJson('/api/app-ads/validate', ['content' => "bad\n".self::GOOD])
            ->assertOk()
            ->assertJsonPath('valid', false)
            ->assertJsonPath('errors.0.line', 1);

        $this->assertSame(0, Revision::count());
    }
}
