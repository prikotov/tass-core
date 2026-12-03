# tass.ru: URL, рендер, разметка, ограничения

Проверено живьём 2026-12-03.

## Рендер

- curl с любым UA получает заглушку 1,8 КБ (`<noscript><meta http-equiv="refresh">`).
- Headless Chrome: `--headless=new --dump-dom --virtual-time-budget=15000 --timeout=30000`,
  полный браузерный UA (`Mozilla/5.0 (X11; Linux x86_64) … Chrome/146.0.0.0 Safari/537.36`).
  С коротким UA — страница `NOINDEX, NOFOLLOW` 16 КБ без карточек.
- Свой `--user-data-dir` на запрос обязателен: второй запуск в одном профиле падает.
- Страница поиска — бесконечная лента (`min-height:5000vh`), Chrome ждёт весь `--timeout`: ≈30 с.

## URL

- Поиск: `https://tass.ru/search?search={query}&from_date=YYYY-MM-DDT00:00:00.000Z&to_date=…T23:59:59.000Z`.
- Материал: `https://tass.ru/{раздел}/{ID}`.

## Разметка

- Счётчик: `<span class="FeedCounter_count__…">304</span> материала`.
- Карточка: `<a class="(NonM|M)ediaMaterialCardLayout_link__…" href="/{раздел}/{ID}">` →
  `<div class="…_text__…">Заголовок</div>` → `<span class="Date_text__…">30 октября</span>`.
- Материал: `<h1>`, `<script type="application/ld+json" id="NewsArticle_microdata">` с `datePublished`,
  `og:description` — лид, абзацы `<div class="Paragraph_paragraph__…">`.
- Хэши в именах классов меняются при деплое — парсеры матчат по префиксу.

## Ограничения

| Факт | Следствие |
|------|-----------|
| 30 с на страницу | Не более одного Chrome-запроса за раз; сначала `news-rss-core` |
| Дата в карточке без года для текущего года | `ruDate` подставляет текущий год |
| Часть карточек — медиа без текстового блока | В `items` попадают только текстовые |
