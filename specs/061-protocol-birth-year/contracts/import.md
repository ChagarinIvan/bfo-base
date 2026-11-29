# Контракт обработки протокола

Успешный путь статусов: `parsing` → `identifying` → `fillingBirthYears` → `rebuildingRanks` → `ready`. Новый промежуточный статус возвращается в `processingStatus`. SPA показывает индикатор и продолжает опрос.

При сбое заполнения `processingStatus` равен `fillingBirthYearsError`. SPA останавливает опрос и показывает безопасное сообщение. Поля и маршруты существующего API сохраняются.

`EventIdentified` запускает этап заполнения после commit. На успехе `EventBirthYearsFilled` запускает пересчёт после commit.
