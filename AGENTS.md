# AGENTS.md — для ИИ-агентов, разрабатывающих этот репозиторий

## Что это за проект

**tass-core** — навык для ИИ-агентов: поиск материалов ТАСС и чтение статей через headless Chrome.

Назначение файлов:

- `SKILL.md` — агенту-пользователю: когда применять, как действовать, что получится.
- `README.md` — человеку: зачем навык нужен, как установить и настроить.
- `AGENTS.md` — агенту-разработчику: архитектура, контракты вывода, правила разработки.
- `CHANGELOG.md` — история улучшений: проблема → решение.
- `references/site.md` — рендер, разметка, ограничения; обновлять при изменении сайта.
- `shared/TassClient.php` — Chrome, парсеры, CLI.

Навык локальный: не публикуется на GitHub, поля `package` нет. Устанавливается
симлинком в `.agents/skills/` проекта-потребителя.

## Архитектура

```
scripts/                 — search.php, article.php
shared/                  — TassClient.php: render() (Chrome), parseSearch(), parseArticle(), CLI
references/site.md       — рендер и разметка
tests/                   — docs/, shared/client.php; run.php; Chrome не запускается
tests/fixtures/          — search.html (сетка карточек), article.html (h1 + JSON-LD + абзацы)
.github/workflows/ci.yml — CI: `php -l` + `php tests/run.php`
```

Контракт вывода: результат — JSON в stdout (`ok: true`, `source: tass`, `operation`,
`url`, `fetched_at`, `render: headless-chrome`); ошибки — в stderr и в JSON
(`ok: false`, `error`, `usage`/`hint`); код 0/1.

Контракт рендера: свой `--user-data-dir` на запрос, полный UA, `--timeout=30000`;
заглушка без карточек → отказ «разметка изменилась или челлендж не пройден».

## Правила разработки

- Read-only: никаких POST, голосований, комментариев на сайт.
- Один Chrome-запрос за раз; не менять UA и флаги без живой проверки.
- PHP 8.4+; composer — только когда без него не решить.
- Офлайн-тесты (`php tests/run.php`) и `php -l` должны проходить до коммита.
- После правки SKILL.md пересчитай `hash` (`php <skill-dir>/scripts/hash.php --write`
  в skill-creator) и обнови `version`, `updated` и верхнюю запись CHANGELOG.
