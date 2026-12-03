<?php
/**
 * prime-core / article — статья по URL: заголовок, дата, лид, абзацы.
 *
 * php scripts/article.php --url https://1prime.ru/20261014/mosbirzha-874232570.html
 * stdout — JSON, ошибки — stderr + JSON, код выхода 0/1.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/shared/PrimeClient.php';

$usage = 'php scripts/article.php --url https://1prime.ru/20261014/mosbirzha-874232570.html';
[$pos, $opt] = PrimeClient::argv($argv);
if ($pos !== []) {
    PrimeClient::fail('article.php не принимает позиционных аргументов', ['usage' => $usage]);
}
$url = PrimeClient::optString($opt, 'url') ?? PrimeClient::optString($opt, 'id');
if ($url === null) {
    PrimeClient::fail('нужен --url', ['usage' => $usage]);
}
if (preg_match('~^\d+$~', $url) === 1) {
    $url = PrimeClient::baseUrl() . '//' . $url;
}
if (!str_starts_with($url, PrimeClient::baseUrl() . '/')) {
    PrimeClient::fail('--url: ожидался URL на https://1prime.ru', ['usage' => $usage]);
}
$a = PrimeClient::parseArticle(PrimeClient::get($url), $url);
if (($a['title'] ?? null) === null) {
    PrimeClient::fail('статья не разобрана: нет заголовка', ['url' => $url]);
}
PrimeClient::emit(PrimeClient::envelope($url, 'article') + $a);
