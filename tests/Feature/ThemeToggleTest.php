<?php

namespace Tests\Feature;

use Tests\AdventureWorksTestCase;

class ThemeToggleTest extends AdventureWorksTestCase
{
    public function test_every_page_has_the_toggle_and_applies_the_saved_theme_before_painting(): void
    {
        foreach (['/products', '/lab', '/about'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('id="theme-toggle"', $html, $url);
            $this->assertStringContainsString("localStorage.getItem('lab-theme')", $html, $url);
            $this->assertStringContainsString(':root[data-theme="dark"]', $html, $url);
            $this->assertLessThan(strpos($html, '<style>'), strpos($html, 'dataset.theme'), 'theme is set before the styles load, so there is no flash');
        }
    }

    public function test_the_login_page_has_the_toggle_too(): void
    {
        auth()->logout();
        $this->get('/login')->assertOk()->assertSee('id="theme-toggle"', false);
    }

    public function test_views_use_theme_variables_not_light_only_colours(): void
    {
        // Accent and status dots look right on both themes; everything else must come from the variables.
        $allowed = ['#2f6fed', '#e8590c', '#3ebd93', '#e12d39', '#fff'];
        $bad = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views/livewire'))) as $f) {
            if (! str_ends_with($f, '.blade.php')) {
                continue;
            }
            preg_match_all('/#[0-9a-fA-F]{6}\b|#fff\b/', file_get_contents($f), $m);
            foreach ($m[0] as $c) {
                if (! in_array(strtolower($c), $allowed, true)) {
                    $bad[] = basename($f).' '.$c;
                }
            }
        }
        $this->assertSame([], $bad, 'hard-coded light colours would be unreadable in dark mode');
    }

    public function test_every_variable_used_is_defined_for_both_themes(): void
    {
        $layout = file_get_contents(resource_path('views/layouts/app.blade.php'));
        preg_match('/:root \{(.*?)\}/s', $layout, $light);
        preg_match('/:root\[data-theme="dark"\] \{(.*?)\}/s', $layout, $dark);
        preg_match_all('/--[a-z0-9-]+(?=:)/', $light[1], $l);
        preg_match_all('/--[a-z0-9-]+(?=:)/', $dark[1], $d);
        $this->assertEqualsCanonicalizing($l[0], $d[0], 'dark must override every light variable');

        $used = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'))) as $f) {
            if (str_ends_with($f, '.blade.php') && ! str_ends_with($f, 'welcome.blade.php')) {
                preg_match_all('/var\((--[a-z0-9-]+)\)/', file_get_contents($f), $m);
                $used = array_merge($used, $m[1]);
            }
        }
        $this->assertSame([], array_values(array_diff(array_unique($used), $l[0])), 'a view uses a variable that is not defined');
    }
}
