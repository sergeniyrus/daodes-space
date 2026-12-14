# DAODES Employee Android

Отдельное Android-приложение сотрудников. Не использует customer token и customer API.

## Требования

- Node.js 22.13+ (на рабочей станции DAODES ранее был установлен Node 24.x).
- Android Studio и Android SDK.
- JDK 17 для Android Gradle build.
- API backend с Employee API v1.

## Разработка

```bash
cd employee-mobile
npm install
npx expo install --fix
npm run typecheck
npm run start
```

## Android project / APK

```bash
npx expo prebuild --platform android
npx expo run:android
```

Для release APK откройте каталог `employee-mobile/android` в Android Studio и соберите release variant. Package ID: `space.daodes.employee`.

API base URL по умолчанию: `https://daodes.space/api/employee/v1`. Для тестового сервера задайте `EXPO_PUBLIC_API_URL` в `.env`.

Токен хранится в Android Keystore через Expo SecureStore. Кэш заказов сохраняется локально; при отсутствии сети показывается последний кэш. Изменение заказов в офлайне намеренно не ставится в очередь, пока backend не поддерживает серверную идемпотентность для этих операций.
