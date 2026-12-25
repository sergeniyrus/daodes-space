# DESChat mobile composer fix — 2026-12-24

## User-visible defect
On narrow Android screens, the chat message input and send button were missing/off-screen.

## Root cause
The conversation composer placed seven fixed-width tool buttons, the flexible TextInput, and the fixed-width send button in one horizontal row. The fixed controls consumed the available screen width, leaving the message input squeezed out and potentially pushing the send action beyond the viewport.

## Change in 1.0.4
- Put optional composer tools in their own horizontal, touch-scrollable row.
- Put the message TextInput and send action together in a dedicated full-width row.
- Prevent the input from forcing the send button out of the layout (minWidth: 0, flexShrink: 0).
- Use Android keyboard-avoiding height behavior so the composer remains reachable when the soft keyboard opens.
- Add a regression test for the composer hierarchy and Android keyboard behavior.
- Preserve the existing message send handler, encryption, attachments, voice, polls, expiry, view-once and video-note actions.

## Existing DESChat issues already addressed by merged PR #186
- Browser-to-mobile QR approval/retry and camera permission recovery.
- Group/channel names and metadata after create/open.
- Outgoing contact request recipient/date and cancellation.
- Story history preservation and secure story-key transfer to another account device.
- Voice messages, personal WebRTC calls, Android screen sharing in calls, group LiveKit calls.

## Remaining documented parity work
The 2026-12-23 rebuild plan still lists durable offline outbox/retry, background reconnect/push delivery, channel administration completeness, view-once attachment semantics, accessibility, and full two-device cross-client acceptance as release-gate work. PR #186 also records mobile video-note recording/in-app video playback and iOS screen sharing as remaining web parity gaps. These are not silently claimed as completed by this composer fix.

## Release
- Package: space.daodes.chat
- Version: 1.0.4
- Android versionCode: 4
