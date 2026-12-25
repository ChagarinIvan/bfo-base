# API V1
GET /api/v1/persons и авторизованный GET /api/v1/persons/export принимают до трёх независимых пар в формате YYYY-MM-DD.

| Дата | С | По |
| --- | --- | --- |
| Начало | rankStartedOnFrom | rankStartedOnTo |
| Окончание | rankFinishedOnFrom | rankFinishedOnTo |
| Активация | rankActivatedOnFrom | rankActivatedOnTo |

Обе границы включены. Пустая пара не ограничивает выборку. Неполная пара, несуществующая дата или начало позже конца дают 422 с errors[].field. Равные границы выбирают один день. Пары и остальные фильтры объединяются через AND. Пример — /api/v1/persons?rankId=6&rankFinishedOnFrom=2027-12-01&rankFinishedOnTo=2027-12-31.

Поля ответа rankStartedOn, rankFinishedOn и rankActivatedOn сохраняют формат YYYY-MM-DD или null. Группы сериализации, пагинация и четыре колонки CSV сохраняются.
