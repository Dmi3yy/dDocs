# Гайд розробника

Цей гайд пояснює, як dDocs підключений, як він знаходить документацію і як його
безпечно розширювати.

## Канонічні назви пакетів

Задавай незалежну від мови назву для відображення в `composer.json` пакета:

```json
{"name": "seiger/scommerce-api", "extra": {"ddocs": {"name": "sCommerceApi"}}}
```

`extra.ddocs.name` має пріоритет над перекладом назви модуля, Laravel aliases
і згенерованою назвою. Порожнє значення або значення не рядкового типу зберігає
попередню логіку визначення назви. Технічний `name` Composer залишається в нижньому
регістрі. Після зміни метаданих або додавання документації онови індекс dDocs,
якщо його кешування увімкнене.

Іконку картки й дерева можна задати через `extra.ddocs.icon`, наприклад
`"icon": "tabler-building-store"` для sCommerce. Використовуй назву з установленого
набору Tabler. Вона має пріоритет над іконкою перекладу; порожнє або некоректне
значення залишає попередню логіку. SVG-розмітка та шляхи у `icon` не приймаються.

Tabler залишається типовим варіантом. Для власної іконки пакет може явно задати
`extra.ddocs.icon_svg`: `"icon_svg": "images/scommerce.svg"`. Це шлях від кореня
пакета до SVG (до 64 КіБ), який має пріоритет над `icon`. Вихід за межі пакета,
зовнішні URL та некоректні файли відхиляються із поверненням до Tabler.
Іконка відображається як зображення, не як inline SVG; форма й кольори зберігаються.
Без `icon_svg` поведінка інших пакетів не змінюється.

## Робота модуля

```text
DocsSourceRegistry -> DocsIndexer -> FileIndexCache
                                  -> FileDocumentRepository
ModulePanel        -> raw Markdown payload
Browser viewer     -> dTui/TOAST UI + Prism
LinkResolver       -> link, image, and UML maps
DocumentPath       -> path safety checks
FileSearch         -> title, path, source, and content search
```

Filesystem є source of truth. dDocs не використовує database tables для package
documentation.

## Служби

| Service | Responsibility |
| --- | --- |
| `DocsSourceRegistry` | Знаходить package docs, project docs, configured roots і source metadata. |
| `DocsIndexer` | Будує folder/document nodes зі stable ids, language metadata, timestamps і checksums. |
| `FileIndexCache` | Зберігає і оновлює generated PHP metadata cache. |
| `FileDocumentRepository` | Читає selected Markdown files після safety checks. |
| `LanguageResolver` | Визначає manager language, нормалізує legacy `ua` input до `uk`, застосовує fallback і знаходить neutral docs. |
| `ManagerText` | Завантажує manager UI labels із `lang/<locale>/global.php` із fallback to English labels. |
| `LinkResolver` | Обробляє internal links, local images, safe HTML, code languages і UML image URLs. |
| `FileSearch` | Фільтрує nodes за title, path, package name і Markdown content. |
| `RankedSearch` | Запитує best matches в optional `DocumentRanker` і залишає тільки documents поточного index. |
| `MarkdownExport` | Збирає один downloadable Markdown file з readable documents у поточному file index. |
| `Diagnostics` | Повертає read-only source/cache/language/path-safety state для manager/debug. |

## Пошук під час виконання

Точні lookup-таблиці живуть на reference-сторінках, щоб цей guide не дублював
довідник:

- routes, Markdown features, UML behavior і document node metadata:
  [Reference](reference.md);
- config keys, defaults, value types і safety notes:
  [Configuration](configuration.md);
- frontend payload і viewer-breaking changes:
  [Frontend Guide](frontend-guide.md).

Diagnostics містить filesystem metadata, тому diagnostic routes мають лишатися
за manager/debug guard.

## Як працює пошук

Manager dDocs використовує filesystem live search: live filter поверх file index,
а не окремий search engine, full-text index або indexed search service.

`DocsIndexer` будує navigation metadata nodes. `FileIndexCache` зберігає ці
nodes як generated PHP metadata, щоб дерево відкривалось швидко. Cache містить
title, path, source metadata, language metadata, timestamps і checksums; він не
зберігає normalized document text, tokens, headings, snippets або search posting
list.

`ModulePanel` бере всі nodes із `FileIndexCache` і передає їх у `FileSearch`.
`FileSearch` спочатку match-ить metadata fields: title, relative path, source
name і package name. Якщо node є document і metadata не збіглась, search читає
Markdown через `FileDocumentRepository` і перевіряє raw content.

Content search не обходить safety model. Він читає тільки indexed document
nodes, allowed extensions, safe docs roots і файли нижче `max_file_size_kb`.

Коли document match-иться, `FileSearch` також повертає parent folders. Ці folders
є UI context, а не search matches. Так дерево лишається зрозумілим під час
пошуку.

### Найкращі збіги від пошукової системи

Пакет може ранжувати documents, якщо зареєструє
`Dmi3yy\dDocs\Contracts\DocumentRanker` у container. `rank()` отримує query (три
символи або більше) і document nodes, а повертає ids знайдених documents,
починаючи з найкращого, або `null`, якщо не може відповісти. Результат
показується над деревом; documents, які знаходить тільки `FileSearch`,
лишаються в дереві нижче. Без ranker або в разі його помилки пошук працює, як
описано вище.

`ModulePanel` звертається до ranker, коли змінюється текст пошуку або documents,
а не під час кожного render. Виклик виконується всередині manager request, тому
ranker має сам обмежувати свій час.

## Artisan для агентів

Виконуйте команди з каталогу `core` встановленого Evolution CMS.

```sh
php artisan ddocs components --language=uk --json
php artisan ddocs search "scheduler heartbeat" --component=seiger/stask --limit=5 --json
php artisan ddocs search "component" --kind=skill --language=uk --json
php artisan ddocs show DOCUMENT_ID --language=uk
php artisan ddocs index --language=uk --json
```

Для `show` передайте ID з результатів і ту саму запитану мову. Команда повертає
оригінальний Markdown. У JSON також є компонент, шлях, тип і фактична мова файла.
У списку компонентів видно пакети без читабельного Markdown. dDocs шукає локальні
скіли в `SKILL.md`, `skills/`, `.agents/skills/`, `.codex/skills/` і
`.claude/skills/` у коренях встановлених або налаштованих пакетів. Якщо
`SKILL.md` лежить у документації пакета, його видно через той самий каталог.
Для символів, сигнатур і реалізації використовуйте `ast:search`.

Artisan шукає всі слова запиту в актуальному каталозі Markdown. Збіги в заголовку,
шляху й назві компонента мають вищу вагу. `ddocs index` будує необов'язковий JSON-кеш
токенів для вибраної мови поруч із навігаційним кешем. Пошук звіряє checksum
файла. Новий або змінений документ читається з диска під час наступного пошуку.
Кеш можна перебудувати після значного оновлення документації. У Manager далі
працює наявний живий фільтр `FileSearch`.

## Правила виявлення джерел

dDocs знаходить docs із:

- самого package dDocs;
- installed Composer packages, які схожі на Evolution packages;
- package roots із `docs/`, legacy `Docs/`, `README.md` або `index.md`;
- Project Documentation у `ProjectDocs/`;
- configured safe roots і extra docs roots.

Нові пакети мають використовувати lowercase `docs/`. Legacy `Docs/` лишається
тільки для compatibility.

## Правила вибору мови

dDocs вибирає одне effective language tree:

1. `default_language`, якщо заданий.
2. Evolution manager language.
3. Legacy manager value `ua` нормалізується до documentation locale `uk`.
4. `language_fallback`, зазвичай `en`.
5. Neutral docs: `docs/pages`, `docs/README.md` або `index.md`.

Tree не має показувати всі локалі одночасно. Documentation locale folders мають
використовувати `uk` для українського контенту. Legacy `docs/ua` може читатись
тільки як migration alias і в індексі показується як `uk`.

## Точки розширення

| Surface | Status | Rule |
| --- | --- | --- |
| Source discovery | Internal service | Додавайте package roots через `DocsSourceRegistry`, не обходячи safe roots. |
| Renderer post-processing | Internal frontend runtime | Зберігайте viewer payload shape, link maps, image maps, UML maps і code-copy behavior. |
| Safe roots | Project configuration | Додавайте trusted roots через settings, не через package defaults. |
| Manager labels | Internal helper | Використовуйте `ManagerText` для module labels і settings labels. |
| Diagnostics | Guarded manager/debug route | Не відкривайте filesystem metadata без diagnostics guard. |
| Search indexing | Internal service | Не прибирайте file-size limits і safe reads. |
| Search ranking | `DocumentRanker` contract | Зареєструйте реалізацію в container; повертайте ids тільки переданих documents. |

## Безпека шляхів

Усі reads/writes мають проходити через normalized paths і safe-root checks. Raw
path із request не можна trust.

Writable actions обмежені Project Documentation. Vendor docs індексуються і
рендеряться, але manager UI їх не записує.

## Поведінка кешу

Коли `cache_index` enabled, dDocs пише generated PHP file тільки з metadata:
source nodes, folder nodes, document paths, language metadata, timestamps і
checksums. Canonical Markdown лишається у source files.

Оновлюйте індекс після ручних змін package docs, змін root configuration або
language structure.

## Відповідальність клієнтської частини

dDocs має реальний frontend surface: Blade shell, Livewire DOM, dTui/TOAST UI
viewer, Prism і browser post-processing. Documentation-specific tree/viewer
behavior тримаємо локально в dDocs, поки ще один package не потребує такого
primitive. Shared primitive треба переносити через evo-ui.

## Команди перевірки

```bash
find . -path './vendor' -prune -o -name '*.php' -print0 | xargs -0 -n1 php -l
composer validate --no-check-publish
php docs/checks/docs-check.php
```
