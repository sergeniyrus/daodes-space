# DESChat native calls package passport

- Package ID: `DESCHAT-CALLS-2026-12-26-01`
- Owner: Sergey / independent product branch
- Repository: `sergeniyrus/daodes-space`
- Base source pin: `139f11d43ab36b0b68ed342b1e3053798127615b`
- Working branch: `fix/deschat-native-calls-reliability`
- Scope: personal WebRTC audio/video calls, LiveKit group audio/video calls, Android incoming-call discovery, media permissions/audio-session lifecycle, call admission and test evidence.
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
- `app/Http/Controllers/ChatCallController.php`
- `routes/api.php`
- `deschat-mobile/App.tsx`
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
- `.github/workflows/deschat-mobile-quality.yml`
- `.github/workflows/messenger-quality.yml`
- `AGENTS.md`
- `docs/messenger/call-notifications.md`
- `docs/messenger/group-calls.md`
- `docs/messenger/native-calls-verification.md`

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

- Code and tests: in progress on the pinned independent branch.
- CI: not run yet.
- Production deploy: not requested and not performed.
- Local A-PRO Release APK: intentionally not started until source/CI gates pass.
- Physical two-device call acceptance: NOT_RUN until the local Release APK is built and installed.
