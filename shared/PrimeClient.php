<?php
/**
 * Общий клиент prime-core: HTTP, разбор страницы поиска и статьи, CLI-помощники.
 * PHP 8.4+, ext-curl, ext-mbstring. Без composer. Парсеры — чистые функции на HTML.
 */
declare(strict_types=1);

final class PrimeClient
{
    public const UA = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';
    public const HOST = 'https://1prime.ru';
    public const PAUSE_US = 500000;

    public static function baseUrl(): string
    {
        $v = getenv('PRIME_CORE_BASE_URL');
        return rtrim(is_string($v) && $v !== '' ? $v : self::HOST, '/');
    }

    public static function timeout(): int
    {
        $v = getenv('PRIME_CORE_TIMEOUT');
        return is_string($v) && preg_match('~^\d+$~', $v) === 1 ? (int)$v : 30;
    }

    public static function nowUtc(): string
    {
        return gmdate('Y-m-d H:i:s') . ' UTC';
    }

    /** GET через curl → ['status', 'body']; пауза после запроса. */
    public static function http(string $url): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => self::timeout(),
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_ENCODING => '',
            CURLOPT_USERAGENT => self::UA,
            CURLOPT_HTTPHEADER => ['Accept: text/html,application/xhtml+xml', 'Accept-Language: ru-RU,ru;q=0.9'],
        ]);
        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        unset($ch);
        usleep(self::PAUSE_US);
        return ['body' => is_string($body) ? $body : $err, 'status' => $status];
    }

    // ------------------------------------------------------------------
    // Разбор (чистые функции)
    // ------------------------------------------------------------------

    /** Текст узла: entity → символы, пробелы схлопнуты, теги убраны. */
    public static function text(string $s): string
    {
        $s = html_entity_decode(preg_replace('~<[^>]+>~u', '', $s) ?? $s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace('~\s+~u', ' ', $s) ?? $s);
    }

    /** 'DD.MM.YYYY' ↔ 'YYYY-MM-DD'. */
    public static function toRu(string $iso): string
    {
        return DateTime::createFromFormat('!Y-m-d', $iso)->format('d.m.Y');
    }

    /** '26 ноября 2024, 13:00' / '14 октября, 15:17' → 'YYYY-MM-DD' (без года — текущий). */
    public static function ruDate(string $s): ?string
    {
        $m = ['января' => 1, 'февраля' => 2, 'марта' => 3, 'апреля' => 4, 'мая' => 5, 'июня' => 6, 'июля' => 7, 'августа' => 8, 'сентября' => 9, 'октября' => 10, 'ноября' => 11, 'декабря' => 12];
        if (preg_match('~^(\d{1,2})\s+([а-я]+)(?:\s+(\d{4}))?,\s+\d{1,2}:\d{2}~u', trim($s), $mm) !== 1 || !isset($m[$mm[2]])) {
            return null;
        }
        $y = $mm[3] ?? date('Y');
        return sprintf('%04d-%02d-%02d', (int)$y, $m[$mm[2]], (int)$mm[1]);
    }

    /** getmore → ['total' => data-count, 'items' => [[title, url, datetime, date]]]; разметка list-item общая с ria. */
    public static function parseSearch(string $html): array
    {
        $total = null;
        if (preg_match('~data-count="(\d+)"~', $html, $m) === 1) {
            $total = (int)$m[1];
        }
        $items = [];
        $seen = [];
        foreach (explode('<div class="list-item"', $html) as $chunk) {
            if (preg_match('~href="((?:https?://(?:www\.)?1prime\.ru)?/\d{8}/[^"]+\.html)"~', $chunk, $u) !== 1) {
                continue;
            }
            $url = str_starts_with($u[1], 'http') ? $u[1] : self::baseUrl() . $u[1];
            if (isset($seen[$url])) {
                continue;
            }
            $seen[$url] = true;
            $title = null;
            if (preg_match('~<a[^>]*class="[^"]*list-item__title[^"]*"[^>]*>(.*?)</a>~s', $chunk, $t) === 1) {
                $title = self::text($t[1]);
            }
            if ($title === null || $title === '') {
                if (preg_match('~(.*)(?:<div class="list-item__info")~s', $chunk, $pre) === 1 && preg_match_all('~<a[^>]*>([^<]{15,})</a>~', $pre[1], $aa) > 0) {
                    $title = self::text(end($aa[1]));
                }
            }
            if ($title === null || $title === '') {
                continue;
            }
            $dt = preg_match('~data-type="date">([^<]+)<~', $chunk, $d) === 1 ? trim($d[1]) : null;
            $date = $dt !== null ? self::ruDate($dt) : (preg_match('~/(\d{4})(\d{2})(\d{2})/~', $url, $y) === 1 ? "{$y[1]}-{$y[2]}-{$y[3]}" : null);
            $items[] = ['title' => $title, 'url' => $url, 'datetime' => $dt, 'date' => $date];
        }
        return ['total' => $total, 'items' => $items];
    }

    public static function searchUrl(string $query, string $from, string $till, int $limit): string
    {
        return self::baseUrl() . '/services/search/getmore/?tags_limit=' . $limit . '&date_from=' . $from . '&date_to=' . $till . '&query=' . rawurlencode($query);
    }

    /** Статья: h1.article__second-title, дата «14 октября, 15:17», блоки article__block data-type="text"; разметка общая с ria. */
    public static function parseArticle(string $html, string $url): array
    {
        $title = null;
        if (preg_match('~<h1[^>]*class="[^"]*article__second-title[^"]*"[^>]*>(.*?)</h1>~s', $html, $m) === 1) {
            $title = self::text($m[1]);
        }
        $dt = preg_match('~(\d{1,2}\s+[а-я]+(?:\s+\d{4})?,\s+\d{1,2}:\d{2})~u', $html, $m) === 1 ? $m[1] : null;
        $date = $dt !== null ? self::ruDate($dt) : (preg_match('~/(\d{4})(\d{2})(\d{2})/~', $url, $y) === 1 ? "{$y[1]}-{$y[2]}-{$y[3]}" : null);
        $lead = preg_match('~<meta property="og:description" content="([^"]*)"~', $html, $m) === 1 ? html_entity_decode($m[1], ENT_QUOTES, 'UTF-8') : null;
        $paras = [];
        if (preg_match_all('~<div class="article__block"[^>]*data-type="text"[^>]*>\s*<div class="article__text[^"]*"[^>]*>(.*?)</div>~s', $html, $mm) !== false) {
            foreach ($mm[1] as $p) {
                $t = self::text($p);
                if ($t !== '') {
                    $paras[] = $t;
                }
            }
        }
        return ['title' => $title, 'datetime' => $dt, 'date' => $date, 'lead' => $lead, 'paragraphs' => $paras, 'text' => implode("\n\n", $paras)];
    }

    // ------------------------------------------------------------------
    // CLI
    // ------------------------------------------------------------------

    public static function argv(array $argv, array $flags = []): array
    {
        $opt = [];
        $pos = [];
        $n = count($argv);
        for ($i = 1; $i < $n; $i++) {
            $a = $argv[$i];
            if (str_starts_with($a, '--')) {
                $k = substr($a, 2);
                if (in_array($k, $flags, true)) {
                    $opt[$k] = true;
                    continue;
                }
                if (str_contains($k, '=')) {
                    [$k, $v] = explode('=', $k, 2);
                    $opt[$k] = $v;
                    continue;
                }
                $next = $argv[$i + 1] ?? '';
                $opt[$k] = str_starts_with((string)$next, '--') ? '' : $next;
                if ($opt[$k] !== '') {
                    $i++;
                }
            } else {
                $pos[] = $a;
            }
        }
        return [$pos, $opt];
    }

    public static function optString(array $opt, string $key): ?string
    {
        $v = $opt[$key] ?? null;
        return is_string($v) && $v !== '' ? $v : null;
    }

    public static function optFlag(array $opt, string $key): bool
    {
        return ($opt[$key] ?? false) === true;
    }

    public static function optInt(array $opt, string $key, int $min, ?int $default = null, ?int $max = null): ?int
    {
        $v = self::optString($opt, $key);
        if ($v === null) {
            return $default;
        }
        $range = $max === null ? "целое ≥ {$min}" : "целое {$min}…{$max}";
        if (preg_match('~^-?\d+$~', $v) !== 1 || (int)$v < $min || ($max !== null && (int)$v > $max)) {
            self::fail("--{$key}: ожидалось {$range}, получено «{$v}»");
        }
        return (int)$v;
    }

    public static function optDate(array $opt, string $key, ?string $default = null): ?string
    {
        $v = self::optString($opt, $key);
        if ($v === null) {
            return $default;
        }
        $d = DateTime::createFromFormat('!Y-m-d', $v);
        if ($d === false || $d->format('Y-m-d') !== $v) {
            self::fail("--{$key}: ожидалась дата YYYY-MM-DD, получено «{$v}»");
        }
        return $v;
    }

    public static function requireOpt(array $opt, string $key, string $usage): string
    {
        $v = self::optString($opt, $key);
        if ($v === null) {
            self::fail("нужна опция --{$key}", ['usage' => $usage]);
        }
        return $v;
    }

    public static function emit(array $json, int $exit = 0): never
    {
        echo json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE), "\n";
        exit($exit);
    }

    public static function fail(string $error, array $extra = [], int $exit = 1): never
    {
        fwrite(STDERR, 'error: ' . $error . "\n");
        self::emit(['ok' => false, 'error' => $error] + $extra, $exit);
    }

    /** HTTP-запрос с отказом при статусе ≠ 200 и protection-страницах. */
    public static function get(string $url): string
    {
        $r = self::http($url);
        if ($r['status'] !== 200) {
            self::fail("HTTP {$r['status']} — {$url}", ['url' => $url, 'hint' => 'страница не открывается — web-research-fallback']);
        }
        if ($r['body'] === '' || stripos($r['body'], 'captcha') !== false && strlen($r['body']) < 5000) {
            self::fail('пустой ответ или защита от ботов', ['url' => $url, 'hint' => 'web-research-fallback']);
        }
        return $r['body'];
    }

    public static function envelope(string $url, string $operation): array
    {
        return ['ok' => true, 'source' => 'prime-core', 'operation' => $operation, 'url' => $url, 'fetched_at' => self::nowUtc()];
    }
}
