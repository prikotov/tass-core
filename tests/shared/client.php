<?php
/**
 * Офлайн-тесты tass-core: разбор DOM поиска и статьи на фикстурах (headless Chrome,
 * 2026-12-03), CLI-отказы без запуска Chrome. Запуск: php tests/shared/client.php. Код выхода 0/1.
 */
declare(strict_types=1);

require_once __DIR__ . '/../lib.php';
require dirname(__DIR__, 2) . '/shared/TassClient.php';

$skill = dirname(__DIR__, 2);
$h = (string)file_get_contents($skill . '/tests/fixtures/search.html');
$a = (string)file_get_contents($skill . '/tests/fixtures/article.html');
check($h !== '' && $a !== '', 'fixtures прочитаны');

// ruDate / isoZ
check(TassClient::ruDate('30 октября') === date('Y') . '-10-30' && TassClient::ruDate('30 октября 2025') === '2025-10-30' && TassClient::ruDate('мусор') === null, 'ruDate');
check(TassClient::isoZ('2026-12-03') === '2026-12-03T00:00:00.000Z' && TassClient::isoZ('2026-12-03', true) === '2026-12-03T23:59:59.000Z', 'isoZ');
check(TassClient::searchUrl('Сегежа', '2026-10-01', '2026-12-03') === 'https://tass.ru/search?search=' . rawurlencode('Сегежа') . '&from_date=2026-10-01T00:00:00.000Z&to_date=2026-12-03T23:59:59.000Z', 'searchUrl');

// parseSearch: счётчик, карточки, даты, дедупликация
$r = TassClient::parseSearch($h);
check($r['total'] === 304, 'parseSearch: total из FeedCounter');
check(count($r['items']) >= 20, 'parseSearch: ≥ 20 карточек (' . count($r['items']) . ')');
$it = $r['items'][0];
check(str_starts_with((string)$it['url'], 'https://tass.ru/') && ($it['title'] ?? '') !== '' && $it['date'] === '2026-11-20', 'parseSearch: url, title, date');
$urls = array_column($r['items'], 'url');
check(count($urls) === count(array_unique($urls)), 'parseSearch: без дублей');
check(TassClient::parseSearch('<html>заглушка</html>') === ['total' => null, 'items' => []], 'parseSearch: заглушка → пусто');

// parseArticle
$art = TassClient::parseArticle($a, 'x');
check(str_starts_with((string)$art['title'], 'Петербургская биржа') && $art['date'] === '2026-11-20' && ($art['lead'] ?? '') !== '', 'parseArticle: title, date, lead');
check(count($art['paragraphs']) === 4 && mb_strlen($art['text'], 'UTF-8') > 1000 && !str_contains($art['text'], '<'), 'parseArticle: абзацы без тегов');

// parseArticle — разметка 06.12: <p> со <span> вместо <div>, JSON-LD экранирован внутри JS-строки,
// в футере юридические абзацы с тем же классом (tests/fixtures/article-p.html — живая страница 28339405)
$a2 = (string)file_get_contents($skill . '/tests/fixtures/article-p.html');
check($a2 !== '', 'fixture article-p.html прочитан');
$art2 = TassClient::parseArticle($a2, 'x');
check($art2['date'] === '2026-11-20' && str_ends_with((string)$art2['datetime'], '+03:00') && ($art2['lead'] ?? '') !== '', 'parseArticle (06.12): date из экранированного JSON-LD, lead');
check(count($art2['paragraphs']) === 3 && !str_contains($art2['text'], '©') && !str_contains($art2['text'], 'Свидетельство о регистрации') && !str_contains($art2['text'], '<'), 'parseArticle (06.12): <p>-абзацы, без юридических абзацев футера');

// CLI-отказы (до Chrome)
$run = static function (string $script, string $args) use ($skill): array {
    exec('php ' . escapeshellarg($skill . '/scripts/' . $script) . ' ' . $args . ' 2>/dev/null', $o, $rc);
    return [$rc, implode("\n", $o)];
};
foreach ([
    ['search.php', '', '--query', 'search без опций'],
    ['search.php', '--query ""', '--query', 'search пустой запрос'],
    ['search.php', '--query x --from 2026-12-10 --till 2026-12-01', '--from', 'search from > till'],
    ['search.php', '--query x --limit 0', '--limit', 'search limit 0'],
    ['search.php', 'positional --query x', 'позиционных', 'search позиционный'],
    ['article.php', '', '--url', 'article без опций'],
    ['article.php', '--url https://example.com/x', 'tass.ru', 'article чужой URL'],
    ['article.php', '--url https://tass.ru/abc', 'ID', 'article без ID'],
] as [$script, $args, $needle, $label]) {
    [$rc, $out] = $run($script, $args);
    check($rc === 1 && str_contains($out, '"ok": false') && str_contains($out, $needle), $label);
}

testFinish('shared/client');
