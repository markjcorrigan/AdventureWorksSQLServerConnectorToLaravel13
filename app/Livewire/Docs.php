<?php

namespace App\Livewire;

use Illuminate\Support\Str;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\MarkdownConverter;
use Livewire\Component;

/** Shows summary.md (the project log: plan, what was built, findings, teardown) inside the app. */
class Docs extends Component
{
    public static function file(): string
    {
        return base_path('summary.md');
    }

    /** @return array{html: string, toc: list<array{level: int, id: string, title: string}>, updated: ?string} */
    public static function render_markdown(string $markdown): array
    {
        $env = new Environment(['html_input' => 'strip', 'allow_unsafe_links' => false]);
        $env->addExtension(new CommonMarkCoreExtension());
        $env->addExtension(new GithubFlavoredMarkdownExtension());
        $html = (new MarkdownConverter($env))->convert($markdown)->getContent();

        // Give h2 and h3 headings unique ids and collect them for the contents list.
        $toc = [];
        $used = [];
        $html = preg_replace_callback('/<h([23])>(.*?)<\/h\1>/s', function ($m) use (&$toc, &$used) {
            $title = trim(html_entity_decode(strip_tags($m[2])));
            $id = Str::slug($title) ?: 'section';
            $used[$id] = ($used[$id] ?? 0) + 1;
            if ($used[$id] > 1) {
                $id .= '-'.$used[$id];
            }
            $toc[] = ['level' => (int) $m[1], 'id' => $id, 'title' => $title];

            return '<h'.$m[1].' id="'.e($id).'">'.$m[2].'</h'.$m[1].'>';
        }, $html);

        return ['html' => $html, 'toc' => $toc];
    }

    public function render()
    {
        abort_unless(auth()->user()?->can('docs.view'), 403);

        $file = self::file();
        $exists = is_file($file);
        $doc = $exists ? self::render_markdown((string) file_get_contents($file)) : ['html' => '', 'toc' => []];

        return view('livewire.docs', $doc + [
            'exists' => $exists,
            'updated' => $exists ? date('Y-m-d H:i', filemtime($file)) : null,
        ])->title('About this lab');
    }
}
