<?php

namespace Maya719\AppAds\Tests\Feature;

use Maya719\AppAds\Tests\TestCase;

class RevisionApiTest extends TestCase
{
    private const A = "google.com, pub-1234567890123456, DIRECT, f08c47fec0942fa0\n";

    private const B = "unity.example.io, 42, RESELLER\n";

    private function save(string $content): int
    {
        return $this->withToken('test-token')
            ->putJson('/api/app-ads/file', ['content' => $content])
            ->assertOk()
            ->json('revision_id');
    }

    public function test_requires_token(): void
    {
        $this->getJson('/api/app-ads/revisions')->assertUnauthorized();
        $this->postJson('/api/app-ads/revisions/1/restore')->assertUnauthorized();
    }

    public function test_lists_revisions_newest_first(): void
    {
        $first = $this->save(self::A);
        $second = $this->save(self::A.self::B);

        $this->withToken('test-token')->getJson('/api/app-ads/revisions')
            ->assertOk()
            ->assertJsonPath('data.0.id', $second)
            ->assertJsonPath('data.1.id', $first)
            ->assertJsonPath('data.0.entries_count', 2)
            ->assertJsonPath('data.0.source', 'api')
            ->assertJsonMissingPath('data.0.content');
    }

    public function test_show_includes_content(): void
    {
        $id = $this->save(self::A);

        $this->withToken('test-token')->getJson("/api/app-ads/revisions/{$id}")
            ->assertOk()
            ->assertJsonPath('id', $id)
            ->assertJsonPath('content', self::A);
    }

    public function test_restore_brings_back_old_file(): void
    {
        $first = $this->save(self::A.self::B);
        $this->save(self::A);

        $restore = $this->withToken('test-token')->postJson("/api/app-ads/revisions/{$first}/restore");

        $restore->assertOk()->assertJsonPath('content', self::A.self::B);
        $this->withToken('test-token')->getJson('/api/app-ads/file')
            ->assertJsonPath('content', self::A.self::B);
        $this->withToken('test-token')->getJson('/api/app-ads/revisions/'.$restore->json('revision_id'))
            ->assertJsonPath('source', 'restore')
            ->assertJsonPath('restored_from_id', $first);
        $this->assertSame(self::A.self::B, $this->get('/app-ads.txt')->getContent());
    }

    public function test_restore_missing_is_404(): void
    {
        $this->withToken('test-token')->postJson('/api/app-ads/revisions/999/restore')->assertNotFound();
        $this->withToken('test-token')->getJson('/api/app-ads/revisions/999')->assertNotFound();
    }

    public function test_no_delete_routes_exist(): void
    {
        $id = $this->save(self::A);

        $this->withToken('test-token')->deleteJson("/api/app-ads/revisions/{$id}")->assertStatus(405);
    }
}
