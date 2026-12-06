<?php

declare(strict_types=1);

namespace App\Agovena\Content;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * Text blocks may only carry one alignment class; every other class token is dropped,
 * so editors cannot restyle the storefront through arbitrary class names.
 */
final class PageTextAlignmentSanitizer implements AttributeSanitizerInterface
{
    /** @var list<string> */
    public const ELEMENTS = ['p', 'h2', 'h3', 'h4'];

    public function getSupportedElements(): array
    {
        return self::ELEMENTS;
    }

    public function getSupportedAttributes(): array
    {
        return ['class'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        $alignment = null;

        foreach (preg_split('/\s+/', trim($value)) ?: [] as $token) {
            if (preg_match('/\Aag-align-(left|center|right)\z/', $token, $match) === 1) {
                $alignment = $match[1];
            }
        }

        return $alignment === null || $alignment === 'left' ? null : 'ag-align-'.$alignment;
    }
}
