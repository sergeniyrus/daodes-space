# DESChat Android layout correction — 2026-12-24

## User acceptance failures in 1.0.6
- The top chat header was too tall and overlapped the Android phone status row.
- On Huawei Android, the message composer and send action were still covered by the software keyboard.

## Changes in 1.0.7
- Use Android's actual status-bar height as the root top inset instead of a fixed 10 dp offset.
- Reduce the conversation header height and avatar/tool dimensions.
- Keep Android `softwareKeyboardLayoutMode: resize`.
- On the conversation screen, do not apply a second KeyboardAvoidingView height adjustment on top of Android's already-resized window. iOS continues to use padding behavior.
- Reduce composer vertical padding while preserving formatting and attachment tool rows and the input/send row.
- Keep other authentication screens' keyboard behavior unchanged.
- Add regression assertions for the Android window-resize configuration, conversation KAV behavior, status-bar inset, and compact header.

## Compatibility
Package remains `space.daodes.chat`. No API routes, message encryption, key storage, session data, or send handlers are changed.

## Release
- Version: 1.0.7
- Android versionCode: 7

## Device acceptance
On Huawei, verify the top header starts below the status row and remains compact. Open the message field in portrait and landscape: the composer input and send button must remain visible above the keyboard, and the message list must shrink and scroll.