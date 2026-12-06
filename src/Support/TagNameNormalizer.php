<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Support;

use Normalizer;
use Pharaonic\Laravel\Tags\Contracts\TagNormalizer;

/**
 * The default normalizer.
 *
 * display(): Unicode NFC, control and format characters turned into spaces, every run of
 * whitespace (any Unicode space, tab or line break) turned into one space,
 * trimmed. The case is kept.
 *
 * normalize(): the display form in NFKC (so full-width and other compatibility
 * forms match their plain letters), then Unicode case folding, which works for
 * every script that has case ("Straße" and "STRASSE" match).
 *
 * Invalid UTF-8 normalizes to an empty string, which the package refuses as a name.
 */
class TagNameNormalizer implements TagNormalizer
{
    public function display(string $name): string
    {
        if ($name === '' || preg_match('//u', $name) !== 1) {
            return '';
        }

        $name = Normalizer::normalize($name, Normalizer::FORM_C);

        if (! is_string($name)) {
            return '';
        }

        // Control and format characters (zero-width spaces, direction marks, ...).
        $name = (string) preg_replace('/[\p{Cc}\p{Cf}]+/u', ' ', $name);
        $name = (string) preg_replace('/[\s\p{Z}]+/u', ' ', $name);

        return trim($name, ' ');
    }

    public function normalize(string $name): string
    {
        $name = $this->display($name);

        if ($name === '') {
            return '';
        }

        $name = Normalizer::normalize($name, Normalizer::FORM_KC);

        if (! is_string($name)) {
            return '';
        }

        $name = mb_convert_case($name, MB_CASE_FOLD, 'UTF-8');

        // Folding and compatibility forms can produce new spaces or sequences.
        $name = Normalizer::normalize($name, Normalizer::FORM_KC);

        if (! is_string($name)) {
            return '';
        }

        return trim((string) preg_replace('/[\s\p{Z}]+/u', ' ', $name), ' ');
    }
}
