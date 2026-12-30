# Задачи 065
## Phase 1. Сроки и подтверждения
- [x] T001 [US1] Воспроизвести старую дату в tests/Feature/Rank и исправить опорную дату app/Domain/Person/RankCalculator.php (FR-001–002).
- [x] T002 [US2] Проверить повторы I в tests/Domain/Person и tests/Feature/Rank, реализовать расчёт в RankCalculator (FR-003).
- [x] T003 [US2] Расширить EloquentProtocolLineOperations и tests/Feature/ProtocolLine для идентификации I (FR-004).
## Phase 2. Страница
- [x] T004 [US3] Проверить и разделить группы в resources/spa/pages/persons/PersonRanksPage.vue и локализовать названия в resources/lang/by.json (FR-005).
## Phase 3. Проверка
- [x] T005 Обновить resources/spa/pages/updates/updates.ts, записать результаты проверок в research.md.
- [x] T006 Устранить случайное совпадение первичных ключей в tests/Feature/Api/V1/PersonPrompt/PersonPromptApiTest.php, выявленное полным прогоном.

## Phase 4. Общая дата
- [x] T007 [US4] Проверить первую активацию, перерыв и срок повторов в RankCalculatorTest и RankCalculator (FR-006).
- [x] T008 [US4] Проверить однократное ожидание в DelayedRankActivationTest и расчёте nextActivationOn (FR-007).
- [x] T009 [US4] Добавить rankActivatedOn в API истории и PersonRanksPage, проверить тестами и обновить описание релиза (FR-006).
