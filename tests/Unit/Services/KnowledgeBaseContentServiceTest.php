<?php

namespace Tests\Unit\Services;

use App\Services\KnowledgeBaseContentService;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class KnowledgeBaseContentServiceTest extends TestCase
{
    private function sanitize(string $html): string
    {
        return app(KnowledgeBaseContentService::class)->sanitize($html);
    }

    #[Test]
    public function editor_formatting_round_trips_unchanged(): void
    {
        $html = 'First line<div><b>Bold</b> <span style="color: rgb(255, 0, 0); font-size: 14pt;">red</span> <i>and</i> <u>more</u></div>'
            .'<ul style="list-style-type: &quot;- &quot;;"><li>One</li><li>Two<ol style="list-style-type: lower-alpha;"><li>Nested</li></ol></li></ul>'
            .'<blockquote>Quote</blockquote>'
            .'<div style="line-height: 1.5; text-align: center;">a&nbsp; b &amp; c &lt;d&gt; "e"</div>'
            .'<div><span style="background-color: rgb(255, 255, 0);">mark</span><br></div>'
            .'<a href="https://example.com/a?b=1&amp;c=2">link</a>';

        $this->assertSame($html, $this->sanitize($html));
    }

    #[Test]
    public function scripts_handlers_unsafe_links_and_unsafe_styles_are_removed(): void
    {
        $clean = $this->sanitize(
            '<p onclick="steal()">Hi</p><script>alert(1)</script><style>p{color:red}</style>'
            .'<img src="x" onerror="alert(1)"><iframe src="https://example.com"></iframe>'
            .'<a href="&#106;avascript:alert(1)">one</a><a href=" java&#9;script:alert(1)">two</a><a href="data:text/html,x">three</a>'
            .'<span style="color: red&#59; position: fixed; background-color: url(javascript:alert(1)); font-size: 9999px; margin-top: 500px">styled</span>'
            .'<br on onx=""click=alert(1)><table><tr><td>cell</td></tr></table>'
        );

        $this->assertSame(
            '<p>Hi</p><a>one</a><a>two</a><a>three</a><span style="color: red;">styled</span><br>cell',
            $clean
        );
    }

    #[Test]
    public function legacy_font_tags_become_spans_and_unknown_wrappers_keep_their_text(): void
    {
        $this->assertSame(
            '<span style="color: #ff0000;">red</span><div>Section <b>title</b></div>',
            $this->sanitize('<font color="#ff0000">red</font><section><div>Section <b>title</b></div></section>')
        );
    }

    #[Test]
    public function content_without_visible_text_is_empty(): void
    {
        $this->assertSame('', $this->sanitize('<div><br></div><p>&nbsp; </p><script>alert(1)</script>'));
        $this->assertSame('', $this->sanitize("  \n "));
    }
}
