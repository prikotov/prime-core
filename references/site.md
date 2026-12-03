# ПРАЙМ: URL, разметка, ограничения

Проверено живьём 2026-12-03.

## Поиск

`https://1prime.ru/services/search/getmore/?tags_limit={limit}&date_from={from}&date_to={till}&query={query}  (даты YYYY-MM-DD)`

date_from/date_to — YYYY-MM-DD; дата материала — в URL (YYYYMMDD) и в карточке.

data-count — всего совпадений; data-next-url — следующая страница (offset).

## Статья

``/{YYYYMMDD}/{slug}.html`: разметка общая с ria — h1.article__second-title, дата в карточке без года («14 октября, 15:17»), блоки `article__block[data-type=text]`.`

## Разметка

Поиск (getmore): как у ria, ссылки относительные `/{YYYYMMDD}/….html`; `data-count`, `data-next-url`.

## Шум

Почти только рыночные сводки; для компании 2-го эшелона — мало прямых новостей.
