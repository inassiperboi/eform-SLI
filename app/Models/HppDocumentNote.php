<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HppDocumentNote extends Model
{
    use HasFactory;

    protected $fillable = [
        'hpp_revision_id',
        'content',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(HppRevision::class, 'hpp_revision_id');
    }

    /**
     * Sanitize rich-text note HTML allowing safe inline formatting (bold, italic, underline, stabilo/highlight).
     */
    public static function sanitizeRichHtml(?string $raw): string
    {
        $input = trim((string) $raw);
        if ($input === '') {
            return '';
        }

        // Convert plain newlines when content has no HTML tags
        $hasHtmlTag = preg_match('/<[a-z][\s\S]*>/i', $input) === 1;
        if (!$hasHtmlTag) {
            return nl2br(e($input));
        }

        // Strip dangerous tags and keep safe formatting tags
        $allowed = '<b><strong><i><em><u><s><mark><span><br><p><div><ul><ol><li>';
        $clean = strip_tags($input, $allowed);

        // Strip event handlers (on*) and javascript: URIs, keeping only safe style attributes (color / background-color / font-weight / font-style / text-decoration)
        $clean = preg_replace_callback('/<([a-z0-9]+)([^>]*)>/i', static function (array $m): string {
            $tag = strtolower($m[1]);
            $attrs = $m[2] ?? '';

            if ($tag === 'br') {
                return '<br>';
            }

            $safeStyle = '';
            if (preg_match('/style\s*=\s*(["\'])(.*?)\1/is', $attrs, $sm)) {
                $styleBody = $sm[2];
                $keptProps = [];
                foreach (explode(';', $styleBody) as $decl) {
                    $parts = explode(':', $decl, 2);
                    if (count($parts) !== 2) {
                        continue;
                    }
                    $prop = strtolower(trim($parts[0]));
                    $val = trim($parts[1]);
                    if (
                        in_array($prop, ['background-color', 'background', 'color', 'font-weight', 'font-style', 'text-decoration'], true)
                        && !preg_match('/(expression|javascript|url\s*\()/i', $val)
                        && preg_match('/^[#a-z0-9\s(),.%-]+$/i', $val)
                    ) {
                        $keptProps[] = "{$prop}: {$val}";
                    }
                }
                if ($keptProps !== []) {
                    $safeStyle = ' style="' . e(implode('; ', $keptProps)) . '"';
                }
            }

            if ($tag === 'mark' && $safeStyle === '') {
                $safeStyle = ' style="background-color: #fef08a;"';
            }

            return "<{$tag}{$safeStyle}>";
        }, $clean) ?? '';

        return trim($clean);
    }

    /**
     * Check whether a rich HTML note has visible text content.
     */
    public static function hasPlainContent(?string $raw): bool
    {
        $text = html_entity_decode(strip_tags((string) $raw), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\u{00A0}", ' ', $text);

        return trim($text) !== '';
    }
}
