<?php

declare(strict_types=1);

namespace Flasher\Tests\Prime\Http;

use Flasher\Prime\Http\TagReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TagReaderTest extends TestCase
{
    /**
     * @param list<array{string, string, int}> $expected
     */
    #[DataProvider('pageProvider')]
    public function testTagsOfThePageAreRead(string $page, array $expected): void
    {
        $tags = [];
        foreach (TagReader::read($page) as [$name, $text, $position]) {
            $tags[] = [$name, $text, $position];
        }

        $this->assertSame($expected, $tags);
    }

    public function testFirstTagOfAScriptIsKnown(): void
    {
        $lengths = [];
        foreach (TagReader::read('<script data-a="a>b" >if (a>b) {}</script><link href="a.css"></head>') as [, , , $length]) {
            $lengths[] = $length;
        }

        $this->assertSame([22, 19, 7], $lengths);
    }

    /**
     * @return iterable<string, array{string, list<array{string, string, int}>}>
     */
    public static function pageProvider(): iterable
    {
        yield 'no tag' => ['a text', []];
        yield 'page' => ['<head><link href="a.css"></head><body></body>', [['link', '<link href="a.css">', 6], ['/head', '</head>', 25], ['/body', '</body>', 38]]];
        yield 'any case' => ['<LINK></HEAD></Body>', [['link', '<LINK>', 0], ['/head', '</HEAD>', 6], ['/body', '</Body>', 13]]];
        yield 'any case, with a content' => ['<SCRIPT>"</head>"</Script></HEAD>', [['script', '<SCRIPT>"</head>"</Script>', 0], ['/head', '</HEAD>', 26]]];
        yield 'space in an end tag' => ["</head ></body\n>", [['/head', '</head >', 0], ['/body', "</body\n>", 8]]];
        yield 'script with its content' => ['<script a="b">if (a < b) {}</script>', [['script', '<script a="b">if (a < b) {}</script>', 0]]];
        yield 'style with its content' => ['<style>a > b {}</style >', [['style', '<style>a > b {}</style >', 0]]];
        yield 'end of the head in a script' => ['<script>"</head>"</script></head>', [['script', '<script>"</head>"</script>', 0], ['/head', '</head>', 26]]];
        yield 'end of a style in a script' => ['<script>"</style>"</script>', [['script', '<script>"</style>"</script>', 0]]];
        yield 'end of another tag in a script' => ['<script>"</scripts>"</script>', [['script', '<script>"</scripts>"</script>', 0]]];
        yield 'comment' => ['<!-- <script></head> --></head>', [['/head', '</head>', 24]]];
        yield 'empty comments' => ['<!--></head><!---></head>', [['/head', '</head>', 5], ['/head', '</head>', 18]]];
        yield 'comment that ends with a mark' => ['<!-- a --!></head>', [['/head', '</head>', 11]]];
        yield 'text of a title' => ['<title><!-- <script></title></head>', [['/head', '</head>', 28]]];
        yield 'text of a field' => ['<textarea><script></script></textarea></body>', [['/body', '</body>', 38]]];
        yield 'title of a drawing that is empty' => ['<svg><title/><style /></svg></body>', [['style', '<style />', 13], ['/body', '</body>', 28]]];
        yield 'script written as an empty tag' => ['<script src="a.js"/></head></script></head>', [['script', '<script src="a.js"/></head></script>', 0], ['/head', '</head>', 36]]];
        yield 'names that begin the same' => ['<scripts></scripts><link-list></head>', [['/head', '</head>', 30]]];
        yield 'script that has no end' => ['</head><script></body>', [['/head', '</head>', 0]]];
        yield 'comment that has no end' => ['</head><!-- </body>', [['/head', '</head>', 0]]];
        yield 'tag that has no end' => ['</head><script src="</body>', [['/head', '</head>', 0]]];
        yield 'link that has no end' => ['</head><link href="a.css"', [['/head', '</head>', 0]]];
        yield 'end of the head in a value' => ['<meta content="</head>"><a title=\'</body>\' b = "</head>"></a></head>', [['/head', '</head>', 61]]];
        yield 'script, comment and title in values' => ['<b a="<script>" b="<!--" c=\'<title>\'></b></head>', [['/head', '</head>', 41]]];
        yield 'end of a tag in a value' => ['<script data-a="a>b">c</script></head>', [['script', '<script data-a="a>b">c</script>', 0], ['/head', '</head>', 31]]];
        yield 'quotes that open no value' => ['<p title=it\'s "></head><p ="></head>', [['/head', '</head>', 16], ['/head', '</head>', 29]]];
        yield 'quote in a text' => ['<p>it\'s "</p></head>', [['/head', '</head>', 13]]];
        yield 'value that has no end' => ['</head><p title="</body>', [['/head', '</head>', 0]]];
        yield 'link whose value has no end' => ['</head><link href="a.css>', [['/head', '</head>', 0]]];
        yield 'declarations' => ['<!doctype html><?xml a="<script>" ?><! <script> ></ <script> ></head>', [['/head', '</head>', 62]]];
    }

    /**
     * @param int<0, max> $expected
     */
    #[DataProvider('largePageProvider')]
    public function testLargePageIsReadToItsEnd(string $page, int $expected): void
    {
        $count = 0;
        foreach (TagReader::read($page) as $tag) {
            ++$count;
        }

        $this->assertSame($expected, $count);
        // An expression that gives up reads nothing more, and says so here only
        $this->assertSame(\PREG_NO_ERROR, preg_last_error(), preg_last_error_msg());
    }

    /**
     * What a regular expression with a limit, or one that starts again at each tag, does not read.
     *
     * @return iterable<string, array{string, int<0, max>}>
     */
    public static function largePageProvider(): iterable
    {
        yield 'comment of a million dashes' => ['<!-- '.str_repeat('- ', 1_000_000).'--></head>', 1];
        yield 'script of a million tags' => ['<script>'.str_repeat('a<b ', 1_000_000).'</script></head>', 2];
        yield 'scripts' => [str_repeat('<script>a</script>', 20_000).'</head>', 20_001];
        yield 'comments that have no end' => ['</head>'.str_repeat('<!-- a ', 20_000), 1];
        yield 'scripts that have no end' => ['</head>'.str_repeat('<script>a', 20_000), 1];
        yield 'tags that have no end' => ['</head>'.str_repeat('<script ', 20_000), 1];
        yield 'links that have no end' => ['</head>'.str_repeat('<link ', 20_000), 1];
        yield 'names that have no end' => ['</head>'.str_repeat('<a', 20_000), 1];
        yield 'values that have no end' => ['</head>'.str_repeat('<p a="', 20_000), 1];
        yield 'values that have no end, of two kinds' => ['</head><p '.str_repeat('a=\'"', 20_001), 1];
        yield 'spaces of a tag that has no end' => ['</head><p a'.str_repeat(' ', 1_000_000), 1];
        yield 'attributes' => ['<p '.str_repeat('a="b" ', 50_000).'></head>', 1];
        yield 'other tags' => [str_repeat('<p a="b">', 200_000).'</head>', 1];
    }
}
