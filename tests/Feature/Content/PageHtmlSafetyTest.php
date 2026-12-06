<?php

declare(strict_types=1);

use App\Agovena\Content\PageBodySanitizer;
use App\Agovena\Content\SavePage;
use App\Models\Page;

it('rejects active markup and visual overrides while preserving the limited editorial structure', function (): void {
    $html = '<h1>Wrong title</h1><h2 style="color:red" onclick="alert(1)">Section</h2>'
        .'<p>Text <strong>strong</strong> <em>emphasis</em></p>'
        .'<script>alert(1)</script><a href="javascript:alert(1)" target="_blank">bad</a>'
        .'<a href="https://example.com" target="_blank" style="display:none">good</a>';

    $safe = app(PageBodySanitizer::class)->sanitize($html);

    expect($safe)->toContain('<h2>Section</h2>', '<strong>strong</strong>', '<em>emphasis</em>', 'https://example.com')
        ->not->toContain('<h1', 'style=', 'onclick=', '<script', 'javascript:', 'alert(1)');
    expect($safe)->toContain('noopener noreferrer');
});

it('allows only uploaded local page images and preserves their alt text', function (): void {
    $valid = '/storage/pages/'.str_repeat('a', 40).'.png';
    $safe = app(PageBodySanitizer::class)->sanitize('<img src="'.$valid.'" alt="Diagram" width="900">'
        .'<img src="https://evil.example/tracker.png" alt="Tracker">'
        .'<img src="/storage/../secrets.png" alt="Traversal">');

    expect($safe)->toContain('src="'.$valid.'"', 'alt="Diagram"')
        ->not->toContain('width=', 'evil.example', '../secrets.png');
});

it('removes images missing an accessible description or a safe source after sanitization', function (): void {
    $valid = '/storage/pages/'.str_repeat('a', 40).'.png';
    $safe = app(PageBodySanitizer::class)->sanitize('<p>Keep this</p>'
        .'<img src="'.$valid.'">'
        .'<img src="'.$valid.'" alt="  ">'
        .'<img src="'.$valid.'" alt="&nbsp;">'
        .'<img src="https://example.com/track.png" alt="Tracker">'
        .'<img src="'.$valid.'" alt="An accessible chart">');
    expect($safe)->toContain('<p>Keep this</p>', 'alt="An accessible chart"')
        ->not->toContain('Tracker', 'alt="  "', 'alt="&nbsp;"');
    expect(substr_count($safe, '<img'))->toBe(1);
});

it('keeps existing plain text escaped and sanitizes only explicitly marked HTML on the storefront', function (): void {
    $plain = Page::query()->create([
        'title' => 'Plain', 'slug' => 'plain', 'body' => '<script>alert(1)</script>'."\n".'Second line', 'status' => 'published',
    ]);
    $html = Page::query()->create([
        'title' => 'Rich', 'slug' => 'rich', 'body' => '<h2>Safe</h2><script>alert(2)</script>',
        'body_format' => 'html', 'status' => 'published',
    ]);

    $this->get('/plain')->assertOk()->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
    $this->get('/rich')->assertOk()->assertSee('<h2>Safe</h2>', false)->assertDontSee('<script>alert(2)</script>', false);
});

it('sanitizes explicitly rich content at the domain write boundary, including updates', function (): void {
    $save = app(SavePage::class);
    $page = $save->create([
        'title' => 'Rich', 'slug' => 'rich', 'status' => 'draft', 'body_format' => 'html',
        'body' => '<h2 onclick="attack()">Safe</h2><script>attack()</script>',
    ]);
    expect($page->body)->toBe('<h2>Safe</h2>');

    $save->update($page->id, [
        'title' => 'Rich', 'slug' => 'rich', 'status' => 'published', 'body_format' => 'html',
        'body' => '<a href="javascript:attack()">Unsafe link</a>',
    ]);
    expect($page->fresh()->body)->not->toContain('javascript:', 'attack()');
});

it('keeps left, center and right alignment classes on text blocks and drops every other class or style', function (): void {
    $safe = app(PageBodySanitizer::class)->sanitize(
        '<h2 class="ag-align-center">Centered</h2>'
        .'<p class="ag-align-right evil-banner">Right</p>'
        .'<h3 class="ag-align-left">Left is the default</h3>'
        .'<p class="hidden">No alignment</p>'
        .'<p style="text-align: center; background: url(javascript:alert(1))">Styled</p>'
        .'<p><u>Underlined</u> and <code>inline code</code></p>'
        .'<ul><li class="ag-align-center">List item</li></ul>'
    );

    expect($safe)->toContain(
        '<h2 class="ag-align-center">Centered</h2>',
        '<p class="ag-align-right">Right</p>',
        '<h3>Left is the default</h3>',
        '<p>No alignment</p>',
        '<p>Styled</p>',
        '<u>Underlined</u>',
        '<code>inline code</code>',
        '<li>List item</li>',
    )->not->toContain('evil-banner', 'hidden', 'style=', 'javascript:');
});

it('never lets alignment markup smuggle scripts or event handlers', function (): void {
    $safe = app(PageBodySanitizer::class)->sanitize(
        '<p class="ag-align-center" onclick="alert(1)" onmouseover="alert(2)">Click</p>'
        .'<h2 class="ag-align-right" style="color:red"><script>alert(3)</script>Title</h2>'
        .'<p class="ag-align-center&quot; onfocus=&quot;alert(4)">Quoted</p>'
        .'<code onclick="alert(5)">x</code><u onmouseover="alert(6)">y</u>'
    );

    expect($safe)->toContain('<p class="ag-align-center">Click</p>', '<h2 class="ag-align-right">Title</h2>', '<code>x</code>', '<u>y</u>')
        ->not->toContain('onclick', 'onmouseover', 'onfocus', '<script', 'alert(', 'style=');
});

it('renders aligned page content on the storefront page view', function (): void {
    app(SavePage::class)->create([
        'title' => 'Aligned', 'slug' => 'aligned', 'status' => 'published', 'body_format' => 'html',
        'body' => '<h2 class="ag-align-center" onclick="attack()">Welcome</h2><p class="ag-align-right">Signed</p><script>attack()</script>',
    ]);

    $this->get('/aligned')->assertOk()
        ->assertSee('<h2 class="ag-align-center">Welcome</h2>', false)
        ->assertSee('<p class="ag-align-right">Signed</p>', false)
        ->assertDontSee('attack()', false);

    expect(file_get_contents(base_path('themes/default/resources/css/components/store/_home-blocks.css')))
        ->toContain('.store-page__body .ag-align-center', '.store-page__body .ag-align-right');
});

it('keeps pretty-printed editor HTML intact through the sanitizer and the storefront render', function (): void {
    $image = '/storage/pages/'.str_repeat('b', 40).'.png';
    $formatted = implode("\n", [
        '<h2>Title</h2>',
        '<p>Hello <strong>world</strong>, <a href="https://example.com" target="_blank">link</a><br>next</p>',
        '<ul>',
        '  <li>',
        '    <p>One</p>',
        '  </li>',
        '</ul>',
        '<blockquote>',
        '  <p>Quote</p>',
        '</blockquote>',
        '<img src="'.$image.'" alt="Diagram">',
        '<!-- note -->',
        '<p class="ag-align-center">Centered</p>',
    ]);

    $safe = app(PageBodySanitizer::class)->sanitize($formatted);

    expect($safe)->toContain('<h2>Title</h2>', '<strong>world</strong>', 'href="https://example.com"', '<br', '<ul>', '<li>', '<p>One</p>', '</ul>', '<blockquote>', '<p>Quote</p>', 'src="'.$image.'"', 'alt="Diagram"', '<p class="ag-align-center">Centered</p>')
        ->not->toContain('<!--', 'note');
    expect(preg_match_all('/<p\b/', $safe))->toBe(4);

    Page::query()->create(['title' => 'Formatted', 'slug' => 'formatted', 'status' => 'published', 'body_format' => 'html', 'body' => $formatted]);

    $this->get('/formatted')->assertOk()
        ->assertSee('<h2>Title</h2>', false)
        ->assertSee('<p>Hello <strong>world</strong>', false)
        ->assertSee('<p class="ag-align-center">Centered</p>', false)
        ->assertDontSee('<!-- note -->', false);
});
