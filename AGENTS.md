# AGENTS.md — для ИИ-агентов, разрабатывающих этот репозиторий

## Что это за проект

**prime-core** — навык для ИИ-агентов: поиск материалов ПРАЙМ и чтение статей.

Назначение файлов:

- `SKILL.md` — агенту-пользователю: когда применять, как действовать, что получится.
- `README.md` — человеку: зачем навык нужен, как установить и настроить.
- `AGENTS.md` — агенту-разработчику: архитектура, контракты вывода, правила разработки.
- `CHANGELOG.md` — история улучшений: проблема → решение.
- `references/site.md` — URL, разметка, ограничения; обновлять при изменении сайта.
- `shared/PrimeClient.php` — HTTP, парсеры (чистые функции), CLI.

Навык локальный: не публикуется на GitHub, поля `package` нет. Устанавливается
симлинком в `.agents/skills/` проекта-потребителя.

## Архитектура

```
scripts/                 — search.php, article.php
shared/                  — PrimeClient.php: http(), parseSearch(), parseArticle(), CLI
references/site.md       — карта сайта и разметки
tests/                   — docs/, shared/client.php (парсеры на фикстурах, CLI-отказы); run.php
tests/fixtures/          — search.html, article.html — живой HTML 2026-12-03
.github/workflows/ci.yml — CI: `php -l` + `php tests/run.php`
```

Контракт вывода: результат — JSON в stdout (`ok: true`, `source`, `operation`, `url`,
`fetched_at`); ошибки — в stderr и в JSON (`ok: false`, `error`, `usage`/`hint`); код 0/1.

Контракт парсеров: на вход — HTML строкой, на выход — массив полей; без сети —
тестируются на фикстурах. Разметка изменилась — сначала новый снимок в фикстуры,
затем правка парсера, затем тест.

## Правила разработки

- Браузерный User-Agent и пауза 0,5 с — вшиты; не обходить защиту, при капче —
  отказ с подсказкой `web-research-fallback`.
- PHP 8.4+; composer — только когда без него не решить.
- Офлайн-тесты (`php tests/run.php`) и `php -l` должны проходить до коммита.
- После правки SKILL.md пересчитай `hash` (`php <skill-dir>/scripts/hash.php --write`
  в skill-creator) и обнови `version`, `updated` и верхнюю запись CHANGELOG.
