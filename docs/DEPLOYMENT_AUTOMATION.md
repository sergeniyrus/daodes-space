# DAODES: автоматизация CI, production-деплоя и локальной синхронизации

## Как работает

- Pull Request: существующие GitHub Actions и отдельные проверки выполняются на GitHub-hosted runners.
- Push в любую ветку: workflow `.github/workflows/daodes-deploy.yml` сначала выполняет полный набор проверок.
- Только после успешного `verify` запускаются подходящие задания:
  - `deploy-production` — только для `main`, на self-hosted runner production-сервера;
  - `sync-workstation` — для push владельца репозитория, на self-hosted runner локального ПК; обновляется только совпадающая активная ветка.
- Ветки PR не разворачиваются в production.
- Production-деплой проверяет чистоту checkout, сверяет точный SHA запуска, создаёт и проверяет gzip backup БД, затем fast-forward обновляет `main`, устанавливает зависимости, выполняет миграции и проверяет `/health`.
- Если backup не создан/не прошёл проверку, есть неизвестные локальные изменения или Git расходится — деплой останавливается без сброса файлов.
- `public/.well-known/` и временные `*.bak-*` файлы сохраняются и не удаляются.
- Локальная синхронизация не переключает активную ветку, синхронизирует только ветку, в которую пришёл push, и не перезаписывает незакоммиченные изменения.

## Однократная установка runner

Требуется Linux x86_64, Git, GitHub CLI (`gh`), curl, tar, jq, crontab и авторизация GitHub CLI с правом управления Actions runners в репозитории.

### На локальном ПК

Из корня локального клона DAODES:

```bash
bash scripts/deploy/bootstrap-runner.sh workstation
```

Runner будет иметь метку `daodes-workstation`. Путь к локальному checkout сохраняется в пользовательском конфиге runner. На этом этапе также включается защита `main`: прямые push и force-push запрещаются, слияние PR требует успешных `php-quality`, `messenger-quality`, `mobile-api` и `verify`.

### На production-сервере

Под тем же Unix-пользователем, который владеет checkout приложения, из корня production-клона:

```bash
bash scripts/deploy/bootstrap-runner.sh production
```

По умолчанию путь приложения: `/home/sergeniyrus/www/daodes`. Runner не запускается от root. В crontab добавляется только отдельная строка автозапуска; остальные задания сохраняются.

### Проверка runners

```bash
gh api repos/sergeniyrus/daodes-space/actions/runners --jq '.runners[] | {name,status,labels: [.labels[].name]}'
```

Ожидаются метки `daodes-production` и `daodes-workstation`, статус `online`.

## Настройки GitHub

В репозитории Settings → Environments создай environment `production`. При необходимости добавь required reviewers — тогда production job будет ждать ручного подтверждения.

В Settings → Secrets and variables → Actions → Variables можно задать:
- `DAODES_PRODUCTION_PATH` = `/home/sergeniyrus/www/daodes`
- `DAODES_BACKUP_DIR` = `/home/sergeniyrus/backups/daodes`
- `DAODES_HEALTH_URL` = `https://daodes.space/health`

Все три переменные имеют безопасные значения по умолчанию и не содержат секретов.

## Важные ограничения

- Не выдавай runner root-доступ и не запускай runner от root.
- Не запускай production runner для событий `pull_request`; deploy workflow запускает его только после push в `main` или ручного запуска workflow.
- Не передавай секреты в чат и не сохраняй токены runner в репозитории.
- Не выполнять автоматический rollback БД: после неудачной миграции backup сохраняется для контролируемого восстановления, чтобы не потерять новые заказы.
- Не использовать `systemctl`; автозапуск runner добавляется в пользовательский crontab.
- Если локальный checkout находится на другой ветке или содержит изменения, runner не переключает ветку и не перезаписывает файлы; он только обновляет соответствующий `origin/<ветка>`.
