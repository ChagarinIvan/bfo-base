# План
1. Расширить ViewPersonDto и PersonAssembler данными Person::currentRank(). Использовать существующие поля DATE и общедоступный формат истории разряда.
2. Добавить в SearchPersonDto правила и заполнение дат. ListPersons и ExportPersonRanks уже передают Criteria в общий EloquentPersonRepository::searchQuery. Применить whereBetween к каждой полной паре From/To до Slice и lazy-экспорта.
3. На /app/persons добавить DateRangeFilter с PrimeVue DatePicker в режиме range, общий набор параметров списка и выгрузки и колонки PersonTable. Сохранить настройки видимости и прежний набор фильтров в карточке клуба.
4. Проверить API, SPA, ограничения доступа, отсутствие N+1 и полный CI. Добавить запись в историю обновлений.

## Архитектурная проверка
PHP 8.5, Laravel 13, MySQL, Vue и PrimeVue. Чтение агрегата Person через существующие commands, services и порт. Связи не подгружаются. Нет изменений состояния, блокировок, транзакций, Impression, событий, очереди, кэшей и удаления. Ограничение active и порядок выдачи сохраняются.
