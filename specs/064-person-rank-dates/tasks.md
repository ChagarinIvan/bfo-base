# Задачи 064
## Phase 1. US1
- [x] T001 [US1] Проверить даты и пустые значения в tests/Feature/Api/V1/Person/ListPersonsActionTest.php, расширить app/Application/Dto/Person (FR-001–002).
- [x] T002 [US1] Добавить поля resources/spa/api/types.ts, колонки и тесты resources/spa/components/PersonTable.vue (FR-001).
## Phase 2. US2
- [x] T003 [US2] Проверить отбор и CSV в tests/Feature/Api/V1/Person, расширить SearchPersonDto и EloquentPersonRepository (FR-003–004).
- [x] T004 [US2] Добавить DateFilter и тесты изменения, сброса и экспорта в resources/spa/pages/persons (FR-003–004).
## Phase 3. Выпуск
- [x] T005 Обновить resources/spa/pages/updates/updates.ts, выполнить проверки и записать результаты в research.md.

## Phase 4. Периоды разряда
- [x] T006 [US2] Заменить точные даты поиска парами From/To в SearchPersonDto и EloquentPersonRepository, проверить список и CSV (FR-004).
- [x] T007 [US2] В PersonsPage использовать DateRangeFilter, проверить выбор, отмену, очистку и экспорт, обновить историю (FR-003).
