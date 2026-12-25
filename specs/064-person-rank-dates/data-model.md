# Модель
Person.current_rank_started_on, current_rank_finished_on и current_rank_activated_on — существующие nullable DATE. В PersonRank им соответствуют startedOn, finishedOn и activatedOn. Пустое значение исключается только при фильтрации по этому полю. Миграция не нужна.
