<?php

namespace Noo\LocaleRedirect;

class BrowserLocaleMatcher
{
    /**
     * @param array<int, string> $availableLocales
     */
    public function match(array $availableLocales, string $acceptLanguageHeader): ?string
    {
        if ($acceptLanguageHeader === '' || $availableLocales === []) {
            return null;
        }

        $ranges = $this->parseAcceptLanguage($acceptLanguageHeader);
        $tags = array_map(self::normalize(...), $availableLocales);
        foreach ($ranges as $tag => $quality) {
            if ($quality <= 0) {
                continue;
            }
            $tag = (string) $tag;
            $exact = array_search($tag, $tags, true);
            if ($exact !== false) {
                return $availableLocales[$exact];
            }

            $language = explode('-', $tag, 2)[0];
            foreach ($tags as $key => $candidate) {
                if ($tag !== '*' && explode('-', $candidate, 2)[0] !== $language) {
                    continue;
                }

                // A more specific preference for this variant wins, including
                // when its quality is zero. Defer it to its own turn.
                $range = $this->matchingRange($candidate, $ranges);
                if ($range !== null && $range !== $tag) {
                    continue;
                }

                return $availableLocales[$key];
            }
        }

        return null;
    }

    /** @param array<string, float> $ranges */
    private function matchingRange(string $candidate, array $ranges): ?string
    {
        while (true) {
            if (isset($ranges[$candidate])) {
                return $candidate;
            }
            $separator = strrpos($candidate, '-');
            if ($separator === false) {
                return isset($ranges['*']) ? '*' : null;
            }
            $candidate = substr($candidate, 0, $separator);
        }
    }

    public static function normalize(string $locale): string
    {
        return strtolower(str_replace('_', '-', $locale));
    }

    /**
     * Parse Accept-Language header into a priority-sorted list of language codes.
     *
     * @return array<string, float>
     */
    private function parseAcceptLanguage(string $header): array
    {
        $ranges = [];

        foreach (explode(',', $header) as $part) {
            $part = trim($part);

            if ($part === '') {
                continue;
            }

            $segments = explode(';', $part);
            $locale = self::normalize(trim($segments[0]));
            $quality = 1.0;

            foreach (array_slice($segments, 1) as $segment) {
                $segment = trim($segment);
                if (str_starts_with(strtolower($segment), 'q=')) {
                    $quality = min(1.0, (float) substr($segment, 2));
                }
            }

            if ($locale !== '') {
                $ranges[$locale] = max($quality, $ranges[$locale] ?? 0.0);
            }
        }

        arsort($ranges, SORT_NUMERIC);

        return $ranges;
    }
}
