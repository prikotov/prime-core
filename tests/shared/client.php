<?php
/**
 * Офлайн-тесты prime-core: разбор страницы поиска и статьи на фикстурах (живой HTML
 * 2026-12-03), CLI-отказы. Сеть не трогают. Запуск: php tests/shared/client.php. Код выхода 0/1.
 */
declare(strict_types=1);

require_once __DIR__ . '/../lib.php';
require dirname(__DIR__, 2) . '/shared/PrimeClient.php';

$skill = dirname(__DIR__, 2);
$html = (string)file_get_contents($skill . '/tests/fixtures/search.html');
check($html !== '', 'fixture search прочитана');
$art = (string)file_get_contents($skill . '/tests/fixtures/article.html');
check($art !== '', 'fixture article прочитана');

$r = PrimeClient::parseSearch($html);
check(count($r['items']) >= 5, 'parseSearch: ≥ 5 item\'ов (' . count($r['items']) . ')');
$it = $r['items'][0];
check(($it['title'] ?? '') !== '' && str_starts_with((string)($it['url'] ?? ''), 'https://1prime.ru/'), 'parseSearch: title и url');
check(($r['total'] ?? 0) >= 50, 'parseSearch: data-count');
check($it['date'] !== null && preg_match('~^\d{4}-\d{2}-\d{2}$~', (string)$it['date']) === 1, 'parseSearch: date');
// дедупликация
$urls = array_column($r['items'], 'url');
check(count($urls) === count(array_unique($urls)), 'parseSearch: без дублей');

$a = PrimeClient::parseArticle($art, 'https://1prime.ru/20261014/mosbirzha-874232570.html');
check(str_starts_with((string)($a['title'] ?? ''), 'Российский рынок акций продолжает'), 'parseArticle: title');
check(($a['date'] ?? null) === '2026-10-14', 'parseArticle: date');
check(($a['lead'] ?? '') !== '', 'parseArticle: lead');
check(count($a['paragraphs']) >= 2 && mb_strlen($a['text'], 'UTF-8') > 200, 'parseArticle: абзацы и текст (' . count($a['paragraphs']) . ')');
check(!str_contains($a['text'], '<'), 'parseArticle: без тегов в тексте');

// ruDate
check(PrimeClient::ruDate('26 ноября 2024, 13:00') === '2024-11-26' && PrimeClient::ruDate('14 октября, 15:17') === date('Y') . '-10-14', 'ruDate');
check(PrimeClient::ruDate('garbage') === null, 'ruDate: мусор → null');
// nowUtc: регрессия «U» в формате date()
check(preg_match('~^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2} UTC$~', PrimeClient::nowUtc()) === 1, 'nowUtc');

// CLI-отказы без сети
$run = static function (string $script, string $args) use ($skill): array {
    exec('php ' . escapeshellarg($skill . '/scripts/' . $script) . ' ' . $args . ' 2>/dev/null', $o, $rc);
    return [$rc, implode("\n", $o)];
};
foreach ([
    ['search.php', '', '--query', 'search без опций'],
    ['search.php', '--query ""', '--query', 'search пустый запрос'],
    ['search.php', 'positional --query x', 'позиционных', 'search позиционный'],
    ['search.php', '--query x --limit 0', '--limit', 'search limit 0'],
    ['search.php', '--query x --from 2026-12-10 --till 2026-12-01', '--from', 'search from > till'],
    ['article.php', '', '--url', 'article без опций'],
    ['article.php', '--url https://example.com/x', 'https://1prime.ru', 'article чужой URL'],
] as [$script, $args, $needle, $label]) {
    [$rc, $out] = $run($script, $args);
    check($rc === 1 && str_contains($out, '"ok": false') && str_contains($out, $needle), $label);
}

testFinish('shared/client');
