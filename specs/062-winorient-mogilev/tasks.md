# Задачи

- [x] T001 [US1] Сверить заголовки и строки в research.md, проверить требования и план.
- [x] T002 [US1] Воспроизвести сбой через WinOrientParserTest.php на исходной фикстуре.
- [x] T003 [US1] Исправить WinOrientHtmlParser.php и проверить критерии FR-001–FR-003.
- [x] T004 Обновить resources/spa/pages/updates/updates.ts и пройти проверки выпуска из plan.md.

## Проверки

- Набор парсеров: 71 тест, 2045 проверок.
- PHPUnit на bfo_base_test: 761 тест, 5935 проверок, 15 уведомлений, код выхода 0.
- PHPStan, CS и Rector dry-run прошли.
- Frontend CI на Node 22: 306 тестов, сборка прошла с предупреждением Vite о размере JS.
- Локальный GET /api/v1/groups вернул HTTP 200. Разбор не выполняет запросов к БД.
