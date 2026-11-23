<?php

namespace Tests\Unit;

use App\Rules\SafeUrl;
use App\Sections\SectionSettings;
use App\Support\Fields\Field;
use App\Support\HtmlSanitizer;
use App\Support\Locales;
use Tests\TestCase;

class FieldTest extends TestCase
{
    public function test_translatable_text_normalizes_and_resolves_with_fallback(): void
    {
        $field = Field::text('title')->translatable();

        $this->assertSame(['id' => 'Halo'], $field->normalize(['id' => '  Halo ', 'en' => '', 'fr' => 'Salut']));
        $this->assertSame('Halo', $field->resolve(['id' => 'Halo'], 'en'));
        $this->assertSame('Hello', $field->resolve(['id' => 'Halo', 'en' => 'Hello'], 'en'));
        $this->assertSame('', $field->resolve(null, 'en'));
        $this->assertSame([], $field->normalize('bukan array'));
    }

    public function test_repeater_keeps_order_drops_garbage_and_limits_items(): void
    {
        $field = Field::repeater('items', [Field::text('value'), Field::toggle('on')])->maxItems(2);

        $this->assertSame(
            [['value' => 'b', 'on' => true], ['value' => 'a', 'on' => false]],
            $field->normalize(['x' => ['value' => 'b', 'on' => '1'], 'y' => ['value' => 'a', 'on' => '0'], 'z' => ['value' => 'c'], 'junk' => 'string']),
        );
        $this->assertSame([], $field->normalize(null));
    }

    public function test_select_checkboxes_tags_and_number(): void
    {
        $select = Field::select('size', ['3' => 'Tiga', '2' => 'Dua']);
        $this->assertSame('2', $select->normalize('2'));
        $this->assertSame('3', $select->normalize('99')); // tidak valid → default
        $this->assertSame('3', $select->resolve(null, 'id'));

        $checks = Field::checkboxes('s', ['a' => 'A', 'b' => 'B']);
        $this->assertSame(['a'], $checks->normalize(['a', 'z', ['x']]));

        $tags = Field::tags('t');
        $this->assertSame(['Laravel', 'vue'], $tags->normalize('Laravel, vue , LARAVEL,, Vue')); // dedupe tanpa beda huruf besar/kecil

        $number = Field::number('n');
        $this->assertSame(5, $number->normalize('5'));
        $this->assertNull($number->normalize('abc'));
    }

    public function test_toggle_uses_default_when_missing(): void
    {
        $on = Field::toggle('animate')->default(true);

        $this->assertTrue($on->normalize(null));
        $this->assertFalse($on->normalize('0'));
        $this->assertTrue($on->normalize('1'));
        $this->assertTrue(SectionSettings::normalize([])['animate']);
    }

    public function test_image_normalize_rejects_paths_outside_uploads(): void
    {
        $image = Field::image('img');

        $this->assertNull($image->normalize('../../.env'));
        $this->assertNull($image->normalize('2026/11/notexisting12345.png'));
        $this->assertNull($image->normalize(['array']));
    }

    public function test_rules_cover_nested_paths(): void
    {
        $rules = Field::rulesFor([
            Field::text('title')->translatable()->required(),
            Field::repeater('items', [Field::text('label')->translatable()]),
            Field::link('cta'),
        ], 'content');

        $this->assertContains('required', $rules['content.title.'.Locales::default()]);
        $this->assertContains('nullable', $rules['content.title.en']);
        $this->assertArrayHasKey('content.items.*.label.en', $rules);
        $this->assertArrayHasKey('content.cta.url', $rules);
    }

    public function test_html_sanitizer(): void
    {
        $this->assertSame('', HtmlSanitizer::clean('<p></p>'));
        $this->assertSame('', HtmlSanitizer::clean('   '));

        $clean = HtmlSanitizer::clean('<h2 style="x">Hi</h2><img src=x onerror=alert(1)><a href="javascript:x">a</a><a href="https://a.id" target="_blank">b</a>');
        $this->assertStringContainsString('<h2>Hi</h2>', $clean);
        $this->assertStringNotContainsString('img', $clean);
        $this->assertStringNotContainsString('javascript', $clean);
        $this->assertStringContainsString('rel="noopener noreferrer"', $clean);
    }

    public function test_safe_url(): void
    {
        foreach (['#about', '/projects', 'https://kodesign.id', 'mailto:a@b.co', 'tel:+62812'] as $ok) {
            $this->assertTrue(SafeUrl::isValid($ok), $ok);
        }

        foreach (['javascript:alert(1)', '//evil.com', 'data:text/html,x', 'http://a b', '"><script>', ''] as $bad) {
            $this->assertFalse(SafeUrl::isValid($bad), $bad);
        }
    }

    public function test_helpers(): void
    {
        $this->assertSame('NA', initials('NusaPay — Aplikasi Pembayaran'));
        $this->assertSame('•', initials('—'));
        $this->assertSame('a <span class="text-accent">b</span> c', highlight_text('a b c', 'b'));
        $this->assertSame('&lt;i&gt;x&lt;/i&gt;', highlight_text('<i>x</i>', 'tidak ada'));
    }
}
