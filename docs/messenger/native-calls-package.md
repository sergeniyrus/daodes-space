# DESChat native calls package passport

- Package ID: `DESCHAT-CALLS-2026-12-26-02`
- Owner: Sergey / independent product branch
- Repository: `sergeniyrus/daodes-space`
- Base source pin: `ae67f730381b3c755a313674ab301b2e7adb31f3` + native-call implementation `ea4887055cf07e47af175cbfdd6e6ec97cf4afc2`
- Working branch: `feat/deschat-call-history-incoming-v1`
- Scope: personal WebRTC audio/video calls, LiveKit group calls, global incoming-call discovery in Web and Android foreground, call lifecycle states (ringing/accepted/rejected/cancelled/missed/ended), accepted-call duration, per-user call history, Web navigation and Android Calls tab.
- Out of scope: unrelated messenger UI, E2EE journal, key recovery, unrelated product branches, server deployment, iOS implementation, Android background/force-stopped call service.
- No production secrets, push tokens, SDP, ICE credentials, chat keys, or LiveKit secrets belong in this package.

## DES DevKit usage

The current DES DevKit v0.1 references in team issue #52 describe laboratory prototypes, not a checked-in executable or a connected CLI available to this workspace. This package therefore applies the documented InputKit passport, BlockerKit HOLD discipline, and TestKit/CommitKit evidence gates in-repository; it does not claim that the DevKit CLI itself was executed or that its synthetic 75/75 result applies to this product. No unavailable tool, test, or acceptance is fabricated.

## Pinned toolchain and dependencies

- Backend: Laravel 11, PHP 8.2+ project constraint (production runtime currently PHP 8.4).
- Mobile: Expo SDK 57, React Native 0.86.3, TypeScript 6.0.3.
- Media: `@livekit/react-native@3.0.0`, `@livekit/react-native-webrtc@144.2.0`, `livekit-client@^2.26.3`.
- Notifications: `expo-notifications@~57.0.26`, `expo-task-manager@~57.0.24`.
- Android release profile only; local physical APK is built on A-PRO with the real Firebase config. CI placeholder-Firebase artifacts are never installed/distributed.
- Production Release must include the embedded JS bundle and must not require Metro.

## Changed paths

- `app/Jobs/SendMessengerCallPush.php`
- `app/Services/FirebaseMessagingService.php`
- `app/Http/Controllers/ChatCallController.php`
- `routes/api.php`
- `deschat-mobile/App.tsx`
- `deschat-mobile/app.json`
- `deschat-mobile/src/api.ts`
- `deschat-mobile/src/call-signaling.ts`
- `deschat-mobile/src/push.ts`
- `deschat-mobile/src/components/NativeDirectCallScreen.tsx`
- `deschat-mobile/src/components/NativeGroupCallScreen.tsx`
- `deschat-mobile/src/components/NativeCallRoomContent.tsx`
- `deschat-mobile/tests/livekit-e2ee-compat.test.ts`
- `deschat-mobile/tests/call-signaling.test.ts`
- `tests/Feature/MessengerCallsTest.php`
- `tests/Feature/MessengerCallPushNotificationsTest.php`
- `tests/Unit/FirebaseMessagingServiceTest.php`
- `.github/workflows/deschat-mobile-quality.yml`
- `.github/workflows/messenger-quality.yml`
- `AGENTS.md`
- `docs/messenger/call-notifications.md`
- `docs/messenger/group-calls.md`
- `docs/messenger/native-calls-verification.md`
- `docs/messenger/native-calls-package.md`
- `database/migrations/2026_12_26_000001_add_accepted_at_to_chat_calls_table.php`
- `resources/views/chats/calls.blade.php`
- `resources/js/chat/incoming-call-monitor.js`
- `resources/js/chat/calls-history.js`
- `resources/js/deschat-command-palette.js`
- `resources/views/template.blade.php`
- `resources/views/chats/partials/standalone-nav.blade.php`

## Portability index

- Android native calls: scoped implementation is in this package; runtime and physical acceptance remain NOT_RUN.
- Web: existing personal WebRTC and group LiveKit clients are the interoperability reference; only the shared-key contract was inspected, not changed.
- iOS: INDEXED/HOLD — shared wire/E2EE contract can be reused, but PushKit/CallKit, iOS audio routing, permissions, and physical acceptance are not in this Android package.
- Windows/macOS/Linux: HOLD — no target runtime or native call adapter is in scope. Do not treat web or Node tests as desktop acceptance.

## Acceptance gates

1. PHP feature tests prove global incoming-call discovery, membership checks, stale-call reconciliation, one active call per user, and Android push delivery to active/non-revoked devices only.
2. FCM data-only payload contains only call/chat IDs and call type; it never includes SDP, ICE, keys, or message content.
3. Android foreground polling surfaces incoming calls when push services are unavailable; background delivery remains provider-dependent.
4. Direct calls manage the native audio session and end server ringing if local setup fails.
5. Group calls request Android microphone/camera permissions, use the same LiveKit shared-key/PBKDF2 E2EE contract as web, and dispose room/provider/audio session on all exit paths.
6. TypeScript, mobile crypto/contract tests, Expo diagnostics, PHP tests, and CI Release APK verification pass.
7. Release APK includes `assets/index.android.bundle`, excludes development launchers, and contains no Metro development-server URL.
8. Physical acceptance remains separate: Android↔Web and Android↔Android audio/video, TURN relay over restrictive NAT, permission-denial behavior, and no Metro dependency on the installed Release APK.

## Current status

- Existing native-call implementation was integrated with the production route-isolated throttle fix on a new feature branch. The branch is based on main commit `ae67f730381b3c755a313674ab301b2e7adb31f3` and preserves native-call commit `ea4887055cf07e47af175cbfdd6e6ec97cf4afc2` as a merge parent.
- Call history API, accepted-call timestamp, caller-cancelled state, Web incoming-call monitor, Web call-history page, Android Calls tab, repeat-call action, and feature tests are authored on `feat/deschat-call-history-incoming-v1`.
- Automated PHP and TypeScript tests are authored but NOT_RUN in this environment.
- CI is NOT_RUN: the current team workflow prohibits paid CI without separate owner authorization.
- Git branch copy exists; independent source-only archive in Library is NOT_CONFIRMED. Per Workflow v1.3 this remains HOLD for local build and physical acceptance.
- Production migration/deployment: NOT_RUN. No production files or database have been changed by this package.
- Local A-PRO Release APK: NOT_STARTED. Physical Web ↔ Android audio/video acceptance: NOT_RUN.
- Huawei devices without Google Play Services: foreground polling is supported; background ringing remains provider-dependent and is not accepted as guaranteed.
- Do not interpret source review or authored tests as PASS.
