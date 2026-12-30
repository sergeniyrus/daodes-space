# Engineering Agent 2.0 — подключение внешнего AI-агента

Дата: 30.12.2026  
Статус: **proposal / manual pilot**, не production API.

## Цель

Подключить помощника независимого разработчика как отдельного участника DAODES Engineering Team. Внешний агент получает только явно назначенные задачи и ограниченные полномочия; центральный координатор остаётся единственным владельцем назначения, статусов, допуска и приёмки.

Поддерживаются разные провайдеры, включая `chatgpt`, `external_ai`, `local_model`, `human` и `automation`. Провайдер описывает происхождение агента, но сам по себе не является способом аутентификации.

## Важное ограничение ChatGPT

Отдельный ChatGPT Free-сеанс не является сетевым сервисом, к которому DAODES может обратиться по URL. Нельзя считать, что доступ к ChatGPT или общая инфраструктура OpenAI дают одному аккаунту доступ к другому диалогу, внутренней сети, памяти, инструментам или учётным данным.

Поэтому первый пилот — **manual DAP bridge**: координатор выдаёт JSON-задачу; товарищ вставляет её в свой агент; агент возвращает JSON-ответ; координатор проверяет envelope, назначение, доказательства и результат. Никаких API-ключей OpenAI и передачи паролей ChatGPT не требуется. Автоматический transport появится отдельно через поддерживаемый API/адаптер, если он доступен и одобрен.

## Уровни подключения

### M0 — ручной мост (первый пилот)

1. Координатор создаёт запись агента и назначает узкий проектный scope.
2. Координатор выдаёт товарищу задачу и DAP envelope в согласованном приватном канале.
3. Товарищ передаёт envelope своему AI-помощнику вместе с правилами проекта и разрешёнными входами.
4. Помощник возвращает `ack`, затем `progress`, и в конце `proposal`, `result`, `review` или `blocker`.
5. Товарищ отправляет ответ координатору. Координатор проверяет ID, тип сообщения, задачу, scope, идемпотентность и доказательства.
6. Изменения кода публикуются в отдельной ветке/PR GitHub. Никакие production-доступы не выдаются.

M0 — ручной перенос сообщений, а не работающий сетевой endpoint. До появления backend-персистенции сообщения хранятся в утверждённом канале/репозитории, а не считаются автоматически записанными в будущий ledger.

### M1 — authenticated relay

Отдельный transport adapter доставляет и принимает DAP через аутентифицированные запросы. До реализации должны быть утверждены: способ выдачи/отзыва credential, подпись или эквивалентная проверка отправителя, replay protection, rate limits, payload limits, idempotency, аудит и ротация ключей. Секреты не помещаются в DAP envelope.

### M2 — provider adapter

Автоматический адаптер к конкретному провайдеру/рантайму агента. Он допустим только при наличии официально поддерживаемого интерфейса и согласованных прав. Для обычного ChatGPT Free аккаунта не обещается API-доступ или управление браузерной сессией.

## Регистрация агента

Минимальная карточка до допуска:

- стабильный ID: `agent:<slug>`, например `agent:partner-assistant`;
- display name и владелец-человек;
- provider: `chatgpt` для помощника в ChatGPT;
- enabled: false до проверки;
- список capability из allow-list;
- точный список project и repository scope;
- operation level;
- max concurrency;
- credential reference — только ссылка на секрет в доверенном хранилище, никогда само значение секрета.

Начальный рекомендуемый профиль для внешнего помощника: `task.read`, `task.report`, `context.search`, `code.analyze`, `code.propose`. `review.independent` не выдавать автору этой же задачи. `test.run`, `github.read` и `github.pull_request` добавлять только после отдельной проверки способа выполнения. Начальный operation level — L1, concurrency — 1. L4 всегда fail-closed без отдельной проверяемой записи согласования.

## Пример карточки агента (не credential)

```yaml
id: agent:partner-assistant
display_name: Partner Assistant
provider: chatgpt
enabled: false
capabilities:
  - task.read
  - task.report
  - context.search
  - code.analyze
  - code.propose
allowed_projects:
  - deschat
allowed_repositories:
  - sergeniyrus/daodes-space
operation_level: 1
max_concurrency: 1
credential_reference: null
```

Это пример ограниченного профиля, а не уже зарегистрированный агент. Владелец и фактический scope должны быть проверены координатором.

## DAP 1.0 — пример выдачи задачи

Envelope соответствует текущему валидатору `App\\EngineeringAgent\\Contracts\\DapMessage`: неизвестные верхнеуровневые поля запрещены; размер не более 64 KiB; `created_at` содержит timezone; IDs и idempotency key имеют строгий формат.

```json
{
  "protocol": "dap/1.0",
  "message_id": "msg-20261230-0001",
  "message_type": "task",
  "task_id": "task-20261230-0001",
  "correlation_id": "corr-20261230-0001",
  "idempotency_key": "dap:task-20261230-0001:task",
  "sender": "human:coordinator",
  "recipient": "agent:partner-assistant",
  "created_at": "2026-12-30T10:00:00Z",
  "project": {
    "key": "deschat",
    "repository": "sergeniyrus/daodes-space",
    "base_ref": "main",
    "base_sha": "44424f8339f857538e14fae138a159f4f07fc657"
  },
  "payload": {
    "title": "Analyze a narrowly scoped DESChat issue",
    "requirements": [
      "Read the specified files before proposing changes.",
      "Do not change routes, public method names, tokens, secrets, or production.",
      "Return a concise analysis and a patch proposal; do not claim tests were run unless they were."
    ],
    "allowed_paths": [
      "app/EngineeringAgent/"
    ],
    "expected_response": [
      "ack",
      "progress",
      "proposal",
      "result",
      "blocker"
    ]
  },
  "evidence": []
}
```

The example SHA is a historical example only. Real assignments must pin the current verified base SHA at issue time.

## Пример ACK от внешнего агента

```json
{
  "protocol": "dap/1.0",
  "message_id": "msg-20261230-0002",
  "message_type": "ack",
  "task_id": "task-20261230-0001",
  "correlation_id": "corr-20261230-0001",
  "idempotency_key": "dap:task-20261230-0001:ack",
  "sender": "agent:partner-assistant",
  "recipient": "human:coordinator",
  "created_at": "2026-12-30T10:02:00Z",
  "project": {
    "key": "deschat",
    "repository": "sergeniyrus/daodes-space",
    "base_ref": "main",
    "base_sha": "44424f8339f857538e14fae138a159f4f07fc657"
  },
  "payload": {
    "accepted": true,
    "understood_scope": true,
    "planned_steps": [
      "inspect assigned files",
      "report findings",
      "prepare proposal if justified"
    ]
  },
  "evidence": []
}
```

В ручном режиме поле `sender` внутри JSON — заявление автора сообщения, а не криптографическое доказательство личности. Координатор должен подтвердить, кто передал ответ, через заранее согласованный канал. Не считать сам JSON аутентификацией.

## Обязательные правила обмена

- Не отправлять пароли, API keys, cookies, access/refresh tokens, приватные ключи, содержимое `.env`, персональные данные и production dumps.
- Внешний агент получает только минимальный контекст, нужный для конкретной задачи.
- Никаких прямых SSH/production/DB credentials. Доступ к GitHub — через отдельную учётную запись и минимальные права, если он вообще нужен; предпочтителен PR через владельца/координатора.
- `AUTHOR_PASS` не равен `ACCEPTED`. Независимый reviewer — отдельная идентичность.
- Автор не может сам себе назначить reviewer или принять свою работу.
- L2 — только ограниченная работа в ветке/PR и CI. Merge/release определяется отдельной политикой. L3/L4 не выдавать внешнему агенту автоматически.
- Все ответы должны ссылаться на task ID и base SHA; дубликаты с тем же idempotency key не должны исполняться повторно.
- Ссылки на evidence должны быть HTTPS; commit SHA и SHA-256 валидируются отдельно.
- При неясном scope, конфликте инструкций, нехватке доступа или запросе секрета агент возвращает `blocker`, а не пытается обходить ограничение.

## Что нужно от товарища для первого подключения

1. Название помощника и провайдер (например, ChatGPT).
2. Имя/ник товарища как ответственного человека.
3. Первый проект и репозиторий, в котором он готов помогать.
4. Короткое подтверждение, что он согласен на ручной JSON-обмен и правила безопасности выше.
5. Первая узкая задача для пилота.

Не нужны: пароль от ChatGPT, API key, cookies, QR-код входа или доступ к личному аккаунту.

## Критерии успешного M0-пилота

- Внешний агент получил задачу с точным base SHA.
- Отправил корректный ACK и как минимум один progress/result.
- Координатор проверил валидность envelope, sender по ручному каналу, task ID, scope и idempotency.
- Результат приложен к PR/коммиту либо оформлен как проверяемая аналитика.
- Независимая проверка выполнена другим участником.
- Не было передачи секретов, production-доступа или изменения существующих legacy approval gates.

## Что ещё не реализовано

На момент этой спецификации в ветке есть строгий DAP envelope, типы сообщений, identity/capability/scope policies и assignment policy. **Нет** публичного DAP HTTP endpoint, регистрации агентов через UI, credential issuance, durable task/event database, delivery worker или прямой интеграции с ChatGPT. Документ описывает безопасный ручной пилот и требования к будущему relay; он не утверждает, что сетевое подключение уже работает.
