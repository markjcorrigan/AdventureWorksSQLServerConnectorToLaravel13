<?php

namespace Tests\Feature;

use App\Livewire\Docs;
use Tests\AdventureWorksTestCase;

class DocsPageTest extends AdventureWorksTestCase
{
    public function test_every_role_can_read_the_about_page_and_it_shows_summary_md(): void
    {
        foreach (['viewer', 'editor', 'admin'] as $role) {
            $this->actingAs($this->userWithRole($role))->get('/about')->assertOk()
                ->assertSee('About this lab')->assertSee('Contents')->assertSee('Phase 7 results', false);
        }
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        auth()->logout();
        $this->get('/about')->assertRedirect('/login');
    }

    public function test_markdown_tables_render_and_headings_get_unique_ids(): void
    {
        $doc = Docs::render_markdown("# T\n\n## Same\n\n| a | b |\n|---|---|\n| 1 | 2 |\n\n## Same\n\n### Sub `code`\n");

        $this->assertStringContainsString('<table>', $doc['html']);
        $this->assertSame(['same', 'same-2', 'sub-code'], array_column($doc['toc'], 'id'));
        $this->assertStringContainsString('id="same-2"', $doc['html']);
    }

    public function test_raw_html_and_script_links_in_the_markdown_are_neutralised(): void
    {
        $html = Docs::render_markdown("<script>alert(1)</script>\n\n[x](javascript:alert(1))\n\n<img src=x onerror=alert(1)>")['html'];

        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringNotContainsString('<img', $html);
    }

    public function test_the_live_summary_contains_no_secrets(): void
    {
        $text = file_get_contents(Docs::file());
        foreach (['LAB_SUPERADMIN_PASSWORD=', env('AW_DB_PASSWORD'), env('LAB_SUPERADMIN_PASSWORD')] as $secret) {
            if ($secret) {
                $this->assertStringNotContainsString($secret, $text, 'summary.md is shown to every signed-in user');
            }
        }
    }
}
