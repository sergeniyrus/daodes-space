# DAODES: автоматизация CI, production-деплоя и локальной синхронизации

## Как работает

- Pull Request в `main`: GitHub-hosted Actions запускает сборку, PHP-проверки, маршруты, Blade и PHPUnit.
- Push в `main`: тот же `verify` выполняется до деплоя.
- Только после успешного `verify` GitHub-hosted runner подключается к production по SSH и отправляет команду `deploy <SHA>`.
- Production SSH-ключ ограничен forced-command: он не открывает shell, forwarding или TTY. Он может только развернуть точный текущий SHA ветки `main`.
- На production удалённый entrypoint сам сверяет SHA с `origin/main`, извлекает deployment script из этого коммита и запускает его.
- Deployment script проверяет чистоту Git checkout, создаёт и проверяет gzip backup БД, затем fast-forward обновляет `main`, устанавливает Composer/NPM dependencies, выполняет миграции и проверяет `/health`.
- Если backup не создан/не прошёл проверку, есть неизвестные локальные изменения, Git расходится или не хватает системных команд — деплой останавливается.
- `public/.well-known/` и известные `*.bak-*` файлы сохраняются.
- На локальном ПК пользовательский cron раз в 3 минуты проверяет активную Git-ветку и fast-forward синхронизирует её с соответствующей `origin/<ветка>`, только если рабочее дерево чистое. При выключенном ПК синхронизация произойдёт после включения.
- Локальная синхронизация не запускает автоматически Composer/NPM scripts и не перезаписывает незакоммиченные файлы.

## Однократная установка

Запускается **одна команда на локальном ПК**, из корня локального клона DAODES:

```bash
bash scripts/deploy/setup-automation.sh
```

Установщик:
1. Проверяет GitHub CLI и SSH-доступ к серверу.
2. Просит ввести SSH target в формате `user@host` (или использует `DAODES_SSH_TARGET`).
3. Создаёт отдельный Ed25519 deploy key.
4. Устанавливает на production публичный ключ с forced-command ограничением; произвольный SSH shell не предоставляется.
5. Сохраняет приватный ключ и pinned host key в GitHub Secrets — приватный ключ не выводится в терминал и не передаётся в чат.
6. Включает защиту `main`: merge только через PR, обязательные проверки `php-quality`, `messenger-quality`, `mobile-api`, `verify`; force-push и удаление ветки запрещены.
7. Добавляет cron для локальной синхронизации и запускает первичный workflow.

Перед запуском должны быть доступны:
- GitHub CLI `gh`, авторизация `gh auth login` с правами администратора репозитория;
- SSH-доступ с локального ПК к production-пользователю;
- `ssh-keygen`, `ssh`, `base64`, `crontab`;
- на production: PHP, Composer, Node.js `>=24.12.0`, NPM, Git, mysqldump или mariadb-dump, gzip, curl, tar, stat, flock. Если установлен NVM, установщик обновит Node в пользовательском NVM без изменения системного Node.

При первом SSH-подключении проверь fingerprint сервера и подтверди его только если он соответствует твоему серверу.

## GitHub Secrets

Установщик создаёт:
- `PRODUCTION_SSH_KEY`
- `PRODUCTION_KNOWN_HOSTS`
- `PRODUCTION_HOST`
- `PRODUCTION_USER`
- `PRODUCTION_PORT`

Также создаётся Actions variable `PRODUCTION_DEPLOY_ENABLED=true`; без неё deploy job остаётся выключенным. Никакие приватные ключи или пароли не хранятся в Git.

## Безопасность и ограничения

- Self-hosted runners не используются: репозиторий публичный, поэтому постоянный runner на сервере/ПК создавал бы лишний риск выполнения недоверенного кода из PR.
- Production deploy запускается только после успешных проверок и только для `main`.
- SSH deploy key ограничен одной командой и одним точным SHA текущего `origin/main`.
- Автоматический rollback БД не выполняется: backup сохраняется для контролируемого восстановления, чтобы не потерять новые заказы.
- Не использовать `systemctl`; cron запускается через `service cron`.
- Не менять права production-файлов массово. Deployment script восстанавливает обычный umask после создания приватного backup.
- Если локальный checkout содержит незакоммиченные изменения, cron ничего не перезаписывает; он повторит попытку позже.
