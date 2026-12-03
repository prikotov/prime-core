<?php
/**
 * prime-core / search — поиск материалов по запросу за период дат.
 *
 * php scripts/search.php --query "Сегежа" [--from YYYY-MM-DD] [--till YYYY-MM-DD] [--limit 50]
 * stdout — JSON, ошибки — stderr + JSON, код выхода 0/1.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/shared/PrimeClient.php';

$usage = 'php scripts/search.php --query "Сегежа" [--from YYYY-MM-DD] [--till YYYY-MM-DD] [--limit 50]';
[$pos, $opt] = PrimeClient::argv($argv);
if ($pos !== []) {
    PrimeClient::fail('search.php не принимает позиционных аргументов', ['usage' => $usage]);
}
$query = trim(PrimeClient::requireOpt($opt, 'query', $usage));
if ($query === '') {
    PrimeClient::fail('--query: пустая строка', ['usage' => $usage]);
}
$from = PrimeClient::optDate($opt, 'from', date('Y-m-d', strtotime('-30 days')));
$till = PrimeClient::optDate($opt, 'till', date('Y-m-d'));
if ($from > $till) {
    PrimeClient::fail("--from ({$from}) позже --till ({$till})");
}
$limit = PrimeClient::optInt($opt, 'limit', 1, 50, 200);
$url = PrimeClient::searchUrl($query, $from, $till, $limit);
$r = PrimeClient::parseSearch(PrimeClient::get($url));
PrimeClient::emit(PrimeClient::envelope($url, 'search') + [
    'query' => $query, 'from' => $from, 'till' => $till,
    'total' => $r['total'], 'count' => count($r['items']), 'items' => $r['items'],
    'noise_hint' => 'Почти только рыночные сводки; для компании 2-го эшелона — мало прямых новостей.',
]);
