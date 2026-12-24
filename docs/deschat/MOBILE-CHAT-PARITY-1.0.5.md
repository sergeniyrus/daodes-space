# DESChat mobile chat parity pass — 2026-12-24

## User-reported gaps after 1.0.4
- Android soft keyboard covered the composer instead of resizing the chat window.
- Message actions were only available through long-press and not discoverable as a visible three-dot control.
- Replies had no in-bubble quoted context, making threaded replies difficult to recognize.
- Mobile did not expose the formatting toolbar or render the formatting syntax used by the web client.

## Changes in 1.0.5
- Android window uses `softwareKeyboardLayoutMode: resize`; the chat's flex message list yields space to the keyboard while the composer stays in the resized window.
- Each message has a visible three-dot action control and native action sheet: reply, edit own text, copy, forward text into another chat, pin/unpin, report, and delete when permitted. Forwarding prepares the destination composer for review; the user confirms the actual send.
- Reply bubbles show a distinct quoted preview with original author and text when the parent message is loaded; otherwise show a clear unavailable-parent label.
- Composer formatting controls insert the exact web syntax: **bold**, *italic*, ~~strike~~, `code`, and `> quote`; normal-text action removes supported markup.
- Message rendering mirrors web parser behavior for bold, italic, strike, inline code, links, mentions, and quote lines.
- Clipboard uses Expo Clipboard. Existing encryption, send handler, reactions, attachment, voice, polls, expiry and view-once flows are preserved.

## Verification gates
- TypeScript, unit/regression tests, Expo Doctor, Android prebuild and release Gradle build.
- Physical-device checks: keyboard visible/hidden, composer remains above keyboard, three-dot menu actions, reply context, formatting rendering, and cross-client rendering in web.
- Do not claim full web parity for unrelated outstanding work (offline outbox, background reconnect/push, channel administration completeness, view-once semantics, video-note capture/playback and iOS screen sharing) until independently tested.

## Release
- Package: `space.daodes.chat`
- Version: `1.0.5`
- Android versionCode: `5`
