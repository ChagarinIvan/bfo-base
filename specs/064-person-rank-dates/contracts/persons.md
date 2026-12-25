# API V1
GET /api/v1/persons и авторизованный GET /api/v1/persons/export принимают необязательные rankStartedOn, rankFinishedOn, rankActivatedOn в YYYY-MM-DD. Непустые условия объединяются через AND. Невалидная дата даёт 422 с errors[].field. Пример запроса — /api/v1/persons?rankId=6&rankFinishedOn=2027-12-31.

Публичный ViewPersonDto содержит эти же три поля в формате YYYY-MM-DD или null. Группы сериализации служебных данных не меняются. Пагинация списка и четыре колонки CSV сохраняются.
