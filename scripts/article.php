<?php
/**
 * tass-core / article — материал ТАСС по URL: заголовок, дата публикации, лид, абзацы.
 *
 * php scripts/article.php --url https://tass.ru/ekonomika/28339405
 * stdout — JSON, ошибки — stderr + JSON, код выхода 0/1. Один запрос ≈ 15–20 с.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/shared/TassClient.php';

$usage = 'php scripts/article.php --url https://tass.ru/ekonomika/28339405';
[$pos, $opt] = TassClient::argv($argv);
if ($pos !== []) {
    TassClient::fail('article.php не принимает позиционных аргументов', ['usage' => $usage]);
}
$url = TassClient::optString($opt, 'url');
$id = TassClient::optString($opt, 'id');
if ($url === null && $id !== null && preg_match('~^\d+$~', $id) === 1) {
    $url = TassClient::baseUrl() . '/ekonomika/' . $id;
}
if ($url === null) {
    TassClient::fail('нужен --url', ['usage' => $usage]);
}
if (!str_starts_with($url, TassClient::baseUrl() . '/') || preg_match('~/\d{5,}(/|$)~', $url) !== 1) {
    TassClient::fail('--url: ожидался URL материала вида https://tass.ru/{раздел}/{ID}', ['usage' => $usage]);
}
$a = TassClient::parseArticle(TassClient::render($url), $url);
if (($a['title'] ?? null) === null) {
    TassClient::fail('материал не разобран: нет заголовка', ['url' => $url]);
}
TassClient::emit(TassClient::envelope($url, 'article') + $a);
