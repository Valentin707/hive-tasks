<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Livewire\RichTextSanitizer;
use Tests\TestCase;

class RichTextSanitizerTest extends TestCase
{
    public function test_keeps_supported_formatting_and_removes_executable_markup(): void
    {
        $sanitized = RichTextSanitizer::sanitize(
            '<p>Hello <strong>team</strong><script>alert(1)</script><img src=x onerror=alert(2)></p>',
        );

        self::assertSame('<p>Hello <strong>team</strong></p>', $sanitized);
    }

    public function test_removes_unsafe_link_schemes_and_preserves_safe_link_text(): void
    {
        $sanitized = RichTextSanitizer::sanitize(
            '<a href="javascript:alert(1)">Unsafe</a><a href="https://example.test/a?x=1&amp;y=2">Safe</a>',
        );

        self::assertSame(
            'Unsafe<a href="https://example.test/a?x=1&amp;y=2" target="_blank" rel="noopener noreferrer">Safe</a>',
            $sanitized,
        );
    }

    public function test_removes_unsupported_wrappers_but_keeps_plain_text(): void
    {
        $sanitized = RichTextSanitizer::sanitize('<section>Keep <mark>this</mark></section>');

        self::assertSame('Keep this', $sanitized);
    }

    public function test_escapes_markup_encoded_as_user_text(): void
    {
        $sanitized = RichTextSanitizer::sanitize('<p>Use &lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt; literally</p>');

        self::assertSame('<p>Use &lt;script&gt;alert("x")&lt;/script&gt; literally</p>', $sanitized);
    }

    public function test_returns_an_empty_string_for_empty_input(): void
    {
        self::assertSame('', RichTextSanitizer::sanitize(''));
    }
}
