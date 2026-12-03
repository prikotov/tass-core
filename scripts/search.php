<?php
/**
 * tass-core / search — поиск материалов ТАСС за период дат через headless Chrome
 * (сайт под JS-челленджем). Заголовок, ссылка, дата карточки, всего материалов.
 *
 * php scripts/search.php --query "Сегежа" [--from YYYY-MM-DD] [--till YYYY-MM-DD] [--limit 50]
 * stdout — JSON, ошибки — stderr + JSON, код выхода 0/1. Один запрос ≈ 15–20 с.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/shared/TassClient.php';

$usage = 'php scripts/search.php --query "Сегежа" [--from YYYY-MM-DD] [--till YYYY-MM-DD] [--limit 50]';
[$pos, $opt] = TassClient::argv($argv);
if ($pos !== []) {
    TassClient::fail('search.php не принимает позиционных аргументов', ['usage' => $usage]);
}
$query = trim(TassClient::optString($opt, 'query') ?? '');
if ($query === '') {
    TassClient::fail('нужна опция --query', ['usage' => $usage]);
}
$from = TassClient::optDate($opt, 'from');
$till = TassClient::optDate($opt, 'till');
if ($from !== null && $till !== null && $from > $till) {
    TassClient::fail("--from ({$from}) позже --till ({$till})");
}
$limit = TassClient::optInt($opt, 'limit', 1, 50, 200);
$url = TassClient::searchUrl($query, $from, $till);
$r = TassClient::parseSearch(TassClient::render($url));
if ($r['total'] === null && $r['items'] === []) {
    TassClient::fail('страница поиска не разобрана — разметка изменилась или челлендж не пройден', ['url' => $url, 'hint' => 'web-research-fallback']);
}
TassClient::emit(TassClient::envelope($url, 'search') + [
    'query' => $query, 'from' => $from, 'till' => $till,
    'total' => $r['total'], 'count' => min(count($r['items']), $limit), 'items' => array_slice($r['items'], 0, $limit),
    'noise_hint' => 'ТАСС — общие новости: много материалов, где компания лишь упомянута. Значимый — компания субъект действия.',
]);
