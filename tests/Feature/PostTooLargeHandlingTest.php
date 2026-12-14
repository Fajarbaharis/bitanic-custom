<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PostTooLargeHandlingTest extends TestCase
{
    use RefreshDatabase;

    private function tooLargeContentLength(): string
    {
        $raw = trim((string) ini_get('post_max_size'));
        if ($raw === '' || $raw === '0') {
            $this->markTestSkipped('PHP post_max_size is unlimited (0).');
        }

        $unit = strtolower(substr($raw, -1));
        $bytes = (int) $raw;
        $bytes = match ($unit) {
            'g' => $bytes * 1024 * 1024 * 1024,
            'm' => $bytes * 1024 * 1024,
            'k' => $bytes * 1024,
            default => $bytes,
        };

        return (string) ($bytes + (10 * 1024 * 1024));
    }

    public function test_web_post_too_large_redirects_back_with_friendly_error(): void
    {
        $response = $this->call('POST', '/login', [], [], [], [
            'CONTENT_LENGTH' => $this->tooLargeContentLength(),
            'HTTP_REFERER' => '/modules/1/edit',
        ]);

        $response->assertRedirect('/modules/1/edit');
        $response->assertSessionHasErrors('upload');
    }

    public function test_json_post_too_large_returns_413_json_response(): void
    {
        $response = $this->call('POST', '/login', [], [], [], [
            'CONTENT_LENGTH' => $this->tooLargeContentLength(),
            'HTTP_ACCEPT' => 'application/json',
        ]);

        $response->assertStatus(413);
        $response->assertJsonStructure(['message']);
    }
}
