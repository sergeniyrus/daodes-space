# DESChat Android keyboard fix — 2026-12-24

## User acceptance failure in 1.0.5
On Huawei Android, the soft keyboard still covered the message input and send button.

## Root cause
The conversation screen's KeyboardAvoidingView explicitly used an undefined behavior on Android. The regression test only searched for any KeyboardAvoidingView using "height", so it accidentally matched the seed-login screen and did not verify the conversation screen.

## Fix in 1.0.6
- Conversation screen now uses KeyboardAvoidingView behavior="height" on Android and "padding" on iOS.
- Keep Android softwareKeyboardLayoutMode="resize" so the native window can resize; KeyboardAvoidingView provides an additional layout-level fallback when the device/IME does not resize the React Native root as expected.
- Regression test scopes its assertion to the conversation screen itself, preventing the previous false positive.
- Bump Android versionCode to 6 to ensure the replacement APK is installed as an update.

## Acceptance gate
Physically test on Huawei with the keyboard opened: composer input and send button must remain visible above the keyboard; message list must shrink and remain scrollable. Verify both portrait and landscape if supported.

## Release
- Package: space.daodes.chat
- Version: 1.0.6
- Android versionCode: 6
