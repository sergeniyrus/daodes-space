# DESChat native audio/video call verification

## Scope

- Personal one-to-one calls use WebRTC peer connections with encrypted signaling, DTLS-SRTP media, and short-lived ICE/TURN credentials.
- Group calls use the self-hosted LiveKit SFU with the current chat key and frame-level E2EE.
- Android incoming calls are discovered by FCM data-only push when available and by authenticated foreground polling when the app is active.
- This checklist does not claim background ringing on devices without a working push provider or while the app is force-stopped.

## Static and automated acceptance

- [ ] `GET /calls/active` returns only the authenticated user's active call metadata.
- [ ] Caller/callee user-row locks prevent overlapping active calls across different chats.
- [ ] Stale ringing calls become missed; stale accepted calls become ended.
- [ ] Android push job rechecks ringing state, device revocation, and token validity.
- [ ] FCM payload contains only opaque call/chat identifiers and call type.
- [ ] Android push task schedules a dedicated high-priority call notification.
- [ ] Foreground poll discovers incoming calls without depending on FCM.
- [ ] Direct call starts/stops the native audio session and ends server-side ringing if local setup fails.
- [ ] Group call checks runtime media permissions, starts the communication audio session, enables E2EE before connecting, and disposes resources on every exit path.
- [ ] Microphone/camera toggle failures are visible and do not leave stale UI state.
- [ ] Release APK includes `assets/index.android.bundle`, excludes development launchers, and does not require Metro.

## Physical two-device matrix

Use one Android device and one browser/desktop initially; then repeat Android-to-Android. Use different networks for TURN verification.

| Scenario | Expected result |
|---|---|
| Personal audio: Android → Web | Incoming screen, two-way audio, hang-up ends both sides |
| Personal audio: Web → Android | Android foreground poll/push surfaces the call; two-way audio |
| Personal video: Android ↔ Web | Camera preview and remote video both render; mic remains two-way |
| Personal audio/video over restrictive NAT | ICE selects TURN relay and media remains two-way |
| Group audio/video: Android + Web | Both join the same room, publish/subscribe media, E2EE decrypts both directions |
| Microphone denied | Visible permission error; no false connected state |
| Camera denied | Audio-only fallback or visible error; no crash or leaked room |
| Caller cancels before answer | Callee stops ringing and call status ends |
| Callee rejects | Caller receives rejection and releases media resources |
| App returns from background | Foreground poll reconciles current call; no duplicate call modal |
| No Google Play services / no FCM | Foreground call discovery still works while app is active; background ringing is explicitly not guaranteed |

## Required evidence

For each physical run record: APK SHA-256/version/signer, Android model and OS version, network type, call direction/type, ICE candidate type (host/srflx/relay without exposing credentials), connection state, audio/video direction, and sanitized logcat excerpt. Never record chat keys, SDP, ICE credentials, FCM tokens, TURN secrets, or LiveKit API secrets.

## Stop conditions

- Any E2EE decryption failure, one-way audio/video, TURN relay failure on restrictive NAT, permission crash, stale call that blocks new calls, or Metro/dev-server dependency blocks acceptance.
- A successful CI APK build is not physical call acceptance. Physical device-to-device verification is still required before declaring audio/video calls production-ready.

## Call history and cross-surface incoming-call extension

| Scenario | Expected result |
|---|---|
| Web user on chats list receives incoming call | Global monitor opens the matching personal chat and existing incoming-call modal offers Accept/Reject |
| Web user on Contacts, Stories, Devices or Calls receives incoming call | Global monitor routes to the call's chat; no dependency on the chat being open beforehand |
| Android app foreground on any main tab receives incoming call | Authenticated global poll opens the matching conversation and NativeDirectCallScreen shows Accept/Reject |
| Caller cancels while ringing | Server records `cancelled`; callee modal closes and caller sees the cancelled state |
| Callee rejects while ringing | Server records `rejected`; caller modal closes |
| Accepted call ends | Server records `accepted_at` and `ended_at`; history duration is calculated from accepted time, not ringing time |
| User opens Calls tab/page | Only calls involving the authenticated user are returned; incoming/outgoing, type, status, timestamp and duration are visible |
| User repeats a call on Android | Existing personal conversation is opened, chat key is loaded, and the direct-call panel opens |
| User repeats a call on Web | History opens the corresponding chat; user starts audio/video from the existing call controls |

Additional automated coverage is authored for caller cancellation, per-user history isolation, peer direction and accepted-call duration. These tests remain NOT_RUN until the local test gate is executed.
