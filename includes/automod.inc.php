<?php
declare(strict_types=1);

/**
 * Spineless Bound Auto-Moderation Helper
 *
 * Enforces automatic language filtering and mature/explicit book blocking
 * for all clubs that do NOT have the 18+ flag (`isAdult = 1`) enabled.
 */

function isClubAdult(array $club): bool {
    return !empty($club['isAdult']) && (int) $club['isAdult'] === 1;
}

/**
 * Normalize text for obfuscated word matching while preserving word boundaries.
 */
function normalizeAutoModText(string $text): string {
    $s = mb_strtolower($text, 'UTF-8');
    // Remove zero-width & soft-hyphen evasion characters
    $s = (string) preg_replace('/[\x{200B}-\x{200D}\x{FEFF}\x{00AD}]/u', '', $s);
    // Replace common leetspeak characters inside words
    $s = strtr($s, [
        '@' => 'a',
        '4' => 'a',
        '3' => 'e',
        '1' => 'i',
        '!' => 'i',
        '0' => 'o',
        '$' => 's',
        '5' => 's',
        '7' => 't',
    ]);
    // Collapse 3+ repeated letters (e.g. "fuuuuck" -> "fuuck") while keeping legitimate double letters
    $s = (string) preg_replace('/([a-z])\1{2,}/', '$1$1', $s);
    return $s;
}

/**
 * Default list of explicit/NSFW/profane whole-word patterns blocked in non-18+ clubs.
 * Uses strict word boundaries (\b) to avoid Scunthorpe false positives.
 */
function getDefaultNonAdultWordPatterns(): array {
    return [
        // Strong profanity
        '/\bf+u+c+k+(?:ing|ed|er|ers|s|head|wit|off)?\b/i',
        '/\bmotherf+u+c+k+(?:er|ers|ing)?\b/i',
        '/\bs+h+i+t+(?:ty|ting|ted|head|s)?\b/i',
        '/\bb+u+l+l+s+h+i+t+\b/i',
        '/\bb+i+t+c+h+(?:es|ing|ed|y)?\b/i',
        '/\bc+u+n+t+s?\b/i',
        '/\ba+s+s+h+o+l+e+s?\b/i',
        '/\bd+i+c+k+h+e+a+d+s?\b/i',
        '/\bc+o+c+k+s+u+c+k+(?:er|ers|ing)?\b/i',
        '/\bw+h+o+r+e+s?\b/i',
        '/\bs+l+u+t+s?\b/i',
        '/\bb+a+s+t+a+r+d+s?\b/i',
        '/\bp+r+i+c+k+s?\b/i',
        '/\bt+w+a+t+s?\b/i',
        '/\bw+a+n+k+(?:er|ers|ing)?\b/i',
        // Explicit / NSFW sexual terms
        '/\bp+o+r+n+(?:o|ography|ographic)?\b/i',
        '/\bh+e+n+t+a+i+\b/i',
        '/\be+r+o+t+i+c+a+\b/i',
        '/\bs+m+u+t+(?:ty)?\b/i',
        '/\bn+s+f+w+\b/i',
        '/\bb+d+s+m+\b/i',
        '/\bb+l+o+w+j+o+b+s?\b/i',
        '/\bh+a+n+d+j+o+b+s?\b/i',
        '/\bm+a+s+t+u+r+b+a+t+(?:e|ing|ion)\b/i',
        '/\bo+r+g+a+s+m+s?\b/i',
        '/\bo+r+g+y\b/i',
        '/\bd+i+l+d+o+s?\b/i',
        '/\bc+u+m+s+h+o+t+s?\b/i',
        '/\bp+u+s+s+y\b/i',
        '/\bb+o+o+b+j+o+b+s?\b/i',
        '/\bt+i+t+t+i+e+s\b/i',
        '/\bo+n+l+y+f+a+n+s\b/i',
        '/\bx+x+x\b/i',
        // Severe slurs (blocked across non-18+ clubs)
        '/\bn+i+g+g+(?:a|as|er|ers)\b/i',
        '/\bf+a+g+g+o+t+s?\b/i',
        '/\br+e+t+a+r+d+(?:ed|s)?\b/i',
        '/\bk+i+k+e+s?\b/i',
        '/\bc+h+i+n+k+s?\b/i',
    ];
}

/**
 * Parse optional club-admin custom blocked words (comma or newline separated).
 */
function parseClubCustomBlockedWords(array $club): array {
    $raw = trim((string) ($club['autoModWords'] ?? ''));
    if ($raw === '') {
        return [];
    }
    $parts = preg_split('/[,\r\n]+/', $raw) ?: [];
    $words = [];
    foreach ($parts as $p) {
        $w = trim(mb_strtolower($p, 'UTF-8'));
        if ($w !== '' && mb_strlen($w, 'UTF-8') >= 2 && mb_strlen($w, 'UTF-8') <= 40) {
            $words[] = $w;
        }
        if (count($words) >= 50) break;
    }
    return array_values(array_unique($words));
}

/**
 * Check free-form text (posts, comments, threads, replies, events, sprints)
 * against auto-moderation rules when the club is NOT 18+.
 */
function checkClubAutoModText(array $club, string $text, string $label = 'message'): array {
    if (isClubAdult($club) || trim($text) === '') {
        return ['allowed' => true, 'reason' => ''];
    }

    $normalized = normalizeAutoModText($text);
    // Also check a version where punctuation between single letters (e.g. "f.u.c.k") is stripped
    $deSpaced = (string) preg_replace('/\b([a-z])(?:[\s.\-_*]+([a-z])){2,}\b/i', '$0', $normalized);

    foreach (getDefaultNonAdultWordPatterns() as $pattern) {
        if (preg_match($pattern, $normalized) || preg_match($pattern, $deSpaced)) {
            return [
                'allowed' => false,
                'reason'  => "Auto-Moderation blocked this {$label}: this is a 13+ general-audiences club, so explicit profanity or mature/NSFW language is not allowed.",
            ];
        }
    }

    // Check optional club-admin custom blocked words
    foreach (parseClubCustomBlockedWords($club) as $cw) {
        $quoted = preg_quote($cw, '/');
        if (preg_match('/\b' . $quoted . '\b/iu', $text) || preg_match('/\b' . $quoted . '\b/iu', $normalized)) {
            return [
                'allowed' => false,
                'reason'  => "Auto-Moderation blocked this {$label} because it contains a word restricted by this club's filters.",
            ];
        }
    }

    return ['allowed' => true, 'reason' => ''];
}

/**
 * Mature / 18+ subject & tag patterns for blocking explicit/erotica books in non-18+ clubs.
 */
function getMatureBookSubjectPatterns(): array {
    return [
        '/\berotic(?:a|\s+fiction|\s+stories|\s+romance|\s+literature)?\b/i',
        '/\bpornograph(?:y|ic)\b/i',
        '/\bsexually\s+explicit\b/i',
        '/\bexplicit\s+(?:content|sexual|erotica|smut)\b/i',
        '/\bsmut(?:ty)?\b/i',
        '/\bhentai\b/i',
        '/\bnsfw\b/i',
        '/\bbdms\b|\bbdsm\b/i',
        '/\badult\s+(?:only|erotica|fiction|comics|manga|content)\b/i',
        '/\b18\+\b|\bnc-?17\b|\bxxx\b/i',
        '/\bkamasutra\b|\bkama\s+sutra\b/i',
        '/\bhardcore\s+erotica\b/i',
        '/\bdark\s+erotica\b/i',
        '/\bmature\s+audiences?\s+only\b/i',
    ];
}

/**
 * Adult-only domains that should never be nominated in non-18+ clubs.
 */
function isBlockedAdultDomain(string $url): bool {
    if ($url === '') return false;
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    if ($host === '') return false;
    $blocked = [
        'literotica.com',
        'nhentai.net',
        'hentai2read.com',
        'e-hentai.org',
        'luscious.net',
        'pornhub.com',
        'xvideos.com',
        'onlyfans.com',
        'nifty.org',
        'sexstories.com',
    ];
    foreach ($blocked as $b) {
        if ($host === $b || str_ends_with($host, '.' . $b)) {
            return true;
        }
    }
    return false;
}

/**
 * Check whether an Open Library / Google Books search candidate is mature/erotica.
 */
function isBookSearchResultMature(array $item): bool {
    if (!empty($item['isMature'])) {
        return true;
    }
    $haystack = trim(
        (string) ($item['title'] ?? '') . ' '
        . (string) ($item['description'] ?? '') . ' '
        . implode(' ', (array) ($item['subjects'] ?? []))
    );
    if ($haystack === '') {
        return false;
    }
    foreach (getMatureBookSubjectPatterns() as $pat) {
        if (preg_match($pat, $haystack)) {
            return true;
        }
    }
    return false;
}

/**
 * Inspect raw HTML from AO3, WEBTOON, Wattpad, Royal Road, etc. for Mature/Explicit/18+ ratings.
 */
function detectOnlineWorkMaturity(string $html, string $url, string $platform): array {
    $prev = libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NOWARNING | LIBXML_NOERROR);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    $xp = new DOMXPath($dom);

    // 1. Archive of Our Own (AO3) rating & warning tags
    if ($platform === 'ao3') {
        $ratingNodes = $xp->query('//dd[contains(@class, "rating")]//a | //span[contains(@class, "rating")]');
        if ($ratingNodes) {
            foreach ($ratingNodes as $rn) {
                $val = strtolower(trim((string) $rn->textContent));
                if (str_contains($val, 'explicit') || str_contains($val, 'mature')) {
                    return [
                        'isMature' => true,
                        'reason'   => 'This AO3 work is rated ' . ucfirst($val) . ' (18+).',
                    ];
                }
            }
        }
        // AO3 Adult Content Gate page (when work requires clicking "Proceed" for adult content)
        if (preg_match('/this work could have adult content/i', $html)) {
            return [
                'isMature' => true,
                'reason'   => 'This AO3 work is flagged for adult content (18+).',
            ];
        }
    }

    // 2. Wattpad / Royal Road / Webtoon / Tapas explicit maturity metadata
    if (preg_match('/"isMature"\s*:\s*true/i', $html) || preg_match('/"mature"\s*:\s*true/i', $html)) {
        return [
            'isMature' => true,
            'reason'   => 'This online work is flagged as Mature (18+) on its host platform.',
        ];
    }
    if (preg_match('/\b(sexual\s+content|explicit\s+content|mature\s+themes|18\+\s*only|age\s+restricted)\b/i', substr($html, 0, 120000))) {
        if ($platform === 'royalroad' || $platform === 'wattpad' || $platform === 'webtoon' || $platform === 'tapas') {
            return [
                'isMature' => true,
                'reason'   => 'This online work carries a Mature / 18+ content warning.',
            ];
        }
    }

    if (isBlockedAdultDomain($url)) {
        return [
            'isMature' => true,
            'reason'   => 'Links from adult-only websites are not allowed in non-18+ clubs.',
        ];
    }

    return ['isMature' => false, 'reason' => ''];
}

/**
 * Full book/work auto-moderation check for non-18+ clubs.
 * Checks domain, maturity flag, title, author, description, and subjects.
 */
function checkClubAutoModBook(array $club, array $book): array {
    if (isClubAdult($club)) {
        return ['allowed' => true, 'reason' => ''];
    }

    $title = trim((string) ($book['bookTitle'] ?? $book['title'] ?? ''));
    $author = trim((string) ($book['bookAuthor'] ?? $book['author'] ?? ''));
    $desc = trim((string) ($book['bookDescription'] ?? $book['description'] ?? ''));
    $url = trim((string) ($book['whereToBuy'] ?? $book['url'] ?? ''));

    if (!empty($book['isMature'])) {
        return [
            'allowed' => false,
            'reason'  => (string) ($book['maturityReason'] ?? 'This title is rated Mature/18+ and cannot be added to a non-18+ club.'),
        ];
    }

    if (isBlockedAdultDomain($url)) {
        return [
            'allowed' => false,
            'reason'  => 'Auto-Moderation blocked this work: adult-only websites cannot be suggested in a non-18+ club.',
        ];
    }

    $combined = $title . ' ' . $desc;
    foreach (getMatureBookSubjectPatterns() as $pat) {
        if (preg_match($pat, $combined)) {
            return [
                'allowed' => false,
                'reason'  => 'Auto-Moderation blocked this book: mature, erotica, or 18+ titles cannot be added to a non-18+ club (enable 18+ mode in Club Admin Settings to allow mature books).',
            ];
        }
    }

    $textChk = checkClubAutoModText($club, trim($title . ' ' . $author . ' ' . $desc), 'book suggestion');
    if (!$textChk['allowed']) {
        return $textChk;
    }

    return ['allowed' => true, 'reason' => ''];
}
