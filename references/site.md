# tass.ru: URL, рендер, разметка, ограничения

Проверено живьём 2026-12-03; повторено 2026-12-06 (Chrome 157.0.8103.38, PHP 8.5).

## Рендер

- curl с любым UA получает заглушку 1,8 КБ (`<noscript><meta http-equiv="refresh">`).
- Headless Chrome: `--headless=new --dump-dom --timeout=10000` под жёстким `timeout 30`,
  полный браузерный UA (`Mozilla/5.0 (X11; Linux x86_64) … Chrome/146.0.0.0 Safari/537.36`).
  С коротким UA — страница `NOINDEX, NOFOLLOW` 16 КБ без карточек.
- Свой `--user-data-dir` на запрос обязателен: второй запуск в одном профиле падает.
- Страница поиска — бесконечная лента (`min-height:5000vh`); без `--virtual-time-budget`
  результат готов за ~3 с, статья за ~1 с.

### `--virtual-time-budget` вешает Chrome (2026-12-06)

До 06.12 клиент запускал Chrome с `--virtual-time-budget=15000 --timeout=30000`. На endless-ленте
поиска виртуальное время не наступает (всегда есть незавершённый запрос), и Chrome **не выходит
сам**: `--timeout` при этом игнорируется. Изоляция флагов, один URL поиска, потолок 40–70 с:

| Флаги | DOM | Время |
|---|---|---|
| без `--user-agent` | 16 КБ, заглушка | 2 с |
| UA, `--timeout` + `--virtual-time-budget` (как было) | 0 байт | ≥40 с, убит |
| UA, `--timeout` + `--virtual-time-budget`, даже 3000/3000 | 0 байт | ≥40 с, убит |
| UA + `--window-size=1920,1080` + budget | 0 байт | ≥50 с, убит |
| UA, только `--timeout=10000` | 554 КБ, 30 карточек | 3 с |

Семейство `--virtual-time-budget` на этом сайте не использовать. Жёсткий потолок обязателен:
`timeout --kill-after=5 30 <chrome>` — иначе зависший Chrome остаётся висеть после смерти PHP.
Убитый `timeout` PHP оставляет сирот Chrome с профилем `/tmp/chrome-tass-*`; чистить по PID
профиля (`pgrep -f "$profile"`), не `pkill -f` по флагам — шаблон в той же команде убивает shell.

## URL

- Поиск: `https://tass.ru/search?search={query}&from_date=YYYY-MM-DDT00:00:00.000Z&to_date=…T23:59:59.000Z`.
- Материал: `https://tass.ru/{раздел}/{ID}`.

## Разметка

- Счётчик: `<span class="FeedCounter_count__…">304</span> материала`.
- Карточка: `<a class="(NonM|M)ediaMaterialCardLayout_link__…" href="/{раздел}/{ID}">` →
  `<div class="…_text__…">Заголовок</div>` → `<span class="Date_text__…">30 октября</span>`.
- Материал: `<h1>`, `datePublished`, `og:description` — лид, абзацы `Paragraph_paragraph__…`.
- Хэши в именах классов меняются при деплое — парсеры матчат по префиксу.

### Дрейф разметки статьи (2026-12-06)

| Что | 03.12 (`tests/fixtures/article.html`) | 06.12 (`tests/fixtures/article-p.html`, материал 28339405) |
|---|---|---|
| Абзац | `<div class="Paragraph_paragraph__2FiCb">…</div>` | `<p class="Paragraph_paragraph__2FiCb"><span>…</span></p>` |
| `datePublished` | сырой JSON-LD `<script type="application/ld+json">` | экранирован внутри JS-строки: `\"datePublished\":\"2026-11-20T13:02:06+03:00\"` |
| Футер | без абзацев `Paragraph_paragraph__` | 5 юридических `<p>` с тем же классом внутри `FooterLayout_…/LegalInfo_wrapper__…` (`© Информационное агентство ТАСС`, свидетельство СМИ, 18+, рекомендательные технологии, шрифт) |

Парсер принимает `p|div` (обратная ссылка на закрывающий тег), `datePublished` — с необязательными
`\"`, тело обрезает до первого `class="…FooterLayout_` и отбрасывает абзацы на `©`.

## Ограничения

| Факт | Следствие |
|------|-----------|
| ~3 с на страницу, потолок 35 с | Не более одного Chrome-запроса за раз; сначала `news-rss-core` |
| Дата в карточке без года для текущего года | `ruDate` подставляет текущий год |
| Часть карточек — медиа без текстового блока | В `items` попадают только текстовые |
| Поиск нечёткий: по «Сегежа» первая карточка — про талловую канифоль (Сегежа — продавец) | Фильтровать по тексту, датам |
