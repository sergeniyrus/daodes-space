# DAODES: CI, локальная синхронизация и production-деплой

## Архитектура

- Pull Request и push в `main` проверяются GitHub-hosted Actions: frontend build, PHP, Composer, маршруты, Blade, shell syntax и PHPUnit.
- GitHub Actions **не подключается к домашнему компьютеру** и не запускает код на self-hosted runner.
- Домашний компьютер раз в 3 минуты проверяет GitHub Actions API и получает SHA только успешного push-run для `main`.
- Деплой допускается, только если SHA успешного CI совпадает с текущим `origin/main`. Если CI последнего коммита ещё выполняется или завершился ошибкой, деплой не запускается.
- Локальный watcher извлекает deployment script именно из проверенного коммита и запускает его на production checkout.
- `deploy-production.sh` сохраняет защитные проверки: чистое дерево, корректный origin, ancestry, проверенный backup БД до миграций, fast-forward only, Composer/NPM, миграции и health-check.
- Отдельная локальная рабочая копия синхронизируется с удалённой активной веткой только при чистом рабочем дереве. Незакоммиченные файлы не перезаписываются.
- Входящий SSH, SSH-ключи GitHub Actions, проброс портов и self-hosted runner не используются.

## Важное требование: две независимые копии

Каталог разработки и production checkout должны быть разными каталогами. Один Git checkout нельзя одновременно автоматически держать на feature-ветке для разработки и переключать на `main` для production-деплоя.

Структура на домашнем ПК:
- рабочая копия: `/home/sergeniyrus/www/src/daodes-space`
- production checkout: `/home/sergeniyrus/www/daodes`

Обе копии находятся внутри `www`, но являются независимыми Git-каталогами. Production checkout остаётся в каталоге, который уже использует веб-сервер. Не переносить и не переименовывать его.

## Однократная установка

1. Создать отдельную рабочую копию репозитория (если её ещё нет):
   ```bash
   mkdir -p "$HOME/www/src"
   git clone https://github.com/sergeniyrus/daodes-space.git "$HOME/www/src/daodes-space"
   ```
   Если каталог уже существует, не клонировать поверх него; проверить его состояние и origin.
2. Перейти в отдельную рабочую копию:
   ```bash
   cd "$HOME/www/src/daodes-space"
   ```
   Обновить `main` после слияния этого PR, предварительно убедившись, что в рабочем дереве нет незакоммиченных изменений.
3. Авторизовать GitHub CLI от обычного пользователя:
   ```bash
   gh auth login
   ```
4. Запустить:
   ```bash
   bash scripts/deploy/setup-automation.sh
   ```

Установщик проверяет, что рабочая копия и production checkout различаются, проверяет оба Git origin, устанавливает два локальных cron задания (синхронизация и deploy watcher) и логи в `~/.local/state/daodes/`. Путь production по умолчанию: `/home/sergeniyrus/www/daodes`; при необходимости его можно задать переменной `DAODES_PRODUCTION_PATH`.

Cron запускает команды с ограниченным системным `PATH`, поэтому установщик явно задаёт системные каталоги и при наличии загружает пользовательский NVM (`~/.nvm/nvm.sh`, alias `default`). Для production-деплоя требуется Node.js `>=24.12.0`; если NVM отсутствует, эта версия должна быть доступна системно. Это предотвращает ситуацию, когда Node доступен в интерактивном терминале, но не находится при запуске cron.

## Ручная проверка

```bash
~/.local/bin/daodes-workstation-sync
~/.local/bin/daodes-production-watch
tail -n 100 ~/.local/state/daodes/workstation-sync.log
tail -n 100 ~/.local/state/daodes/production-watch.log
crontab -l
```

## Ограничения и безопасность

- GitHub Actions проверяет код, но не имеет доступа к домашнему ПК.
- Локальный watcher доверяет только успешному workflow run для push в `main` и дополнительно сравнивает его SHA с текущим публичным `origin/main`.
- Не запускается деплой старого успешного коммита, если `main` уже продвинулся.
- Если production checkout содержит локальные изменения или неизвестные файлы, deployment script остановится; ничего не удалять автоматически.
- Backup БД сохраняется до миграций. Автоматический rollback БД не выполняется, чтобы не потерять новые заказы.
- Не использовать `systemctl`; cron проверяется/запускается через `service`.
- Не применять массовые `chmod`/`chown` к production-файлам.
- Не хранить токены или приватные ключи в репозитории и не отправлять их в чат.
