# DESChat mobile design system

Status: initial Material 3 and safe-area foundations are implemented in DESChat 1.0.10; shared component migration continues incrementally.

## Product principles

DESChat uses one DAODES visual language across the customer, employee, and messenger mobile applications. The design system is an original DES implementation based on Material 3 principles, not a clone of another messenger.

Reference products are used only for interaction patterns:
- Telegram: compact conversation density, clear navigation, fast message actions.
- Discord: hierarchy for communities, channels, and topics.
- Element X: understandable encryption, session, and device-security states.
- Material 3: design tokens, color roles, typography, component states, accessibility, and adaptive layouts.

Do not copy source code, assets, icons, or distinctive branded UI from Telegram or Element. Their GPL/AGPL licensing (and any commercial licensing terms) must not be introduced into DESChat. Prefer original implementation and permissively licensed dependencies. Review every dependency license before adoption.

## Technology direction

- React Native remains the application platform.
- React Native Paper 5.15.5 (MIT) is integrated as the Material 3 component foundation for Expo SDK 57 / React Native 0.86.
- `react-native-safe-area-context` is integrated as the single safe-area source.
- Material 3 is the design reference; React Native Paper is an implementation aid, not the design itself.
- Keep cryptography, key lifecycle, API routes, payload formats, and server behavior independent from presentation components.
- Migrate screen-by-screen. Do not combine a visual-system migration with cryptographic or server protocol changes.

## Shared design tokens

The shared token source lives in `deschat-mobile/src/theme.ts` and is consumed by styles and the Material 3 theme adapter rather than hardcoding screen-specific values.

Implemented token groups include named spacing, shape, compact layout dimensions, typography roles, elevation levels, and motion durations; color roles are resolved from the existing DES theme preferences. Broader adoption of typography and motion tokens continues as shared components are migrated.
- Color roles: background, surface/container levels, primary/accent, on-colors, outline, muted text, success, warning, error, and scrim.
- Typography: display, headline, title, body, and label roles with defined size, weight, and line-height.
- Shape: small, medium, large, and full rounding.
- Spacing: a 4 dp base scale with named increments.
- Elevation: a small shared scale.
- Motion: standard durations and reduced-motion behavior.
- Density: compact, standard, and comfortable modes must resolve through tokens.

Preserve DES identity: midnight/AMOLED/pearl/nebula themes and selectable DAODES accents can map into Material 3 color roles. Do not remove existing theme preferences during migration.

## Component and layout rules

Build shared primitives before replacing individual screens:
- AppScaffold / screen safe-area container.
- TopAppBar and compact conversation header.
- NavigationBar / navigation rail where appropriate.
- ConversationListItem, MessageBubble, Composer, AttachmentAction, StoryRing.
- SecurityStatus, DeviceSessionRow, EncryptionInfoPanel.
- CommunityRow, ChannelRow, TopicRow.

All components must define normal, pressed, focused, disabled, loading, and error states where applicable. Text scaling, screen readers, contrast, touch targets, and RTL readiness are part of acceptance.

## Insets and keyboard ownership

- Use `react-native-safe-area-context` as the shared source of safe-area insets; avoid mixing manual status-bar padding with SafeAreaView padding on the same edge.
- Android conversation screen: `android.softwareKeyboardLayoutMode = "resize"` is the sole keyboard-resize mechanism. Do not also apply Android `KeyboardAvoidingView` height/padding to the conversation root.
- iOS may use `KeyboardAvoidingView` with padding, with safe-area offsets accounted for exactly once.
- Do not add a second keyboard-height listener or manual bottom translation to compensate for an already resized window.
- All Android `KeyboardAvoidingView` instances leave `behavior` undefined and rely on the same native `adjustResize` strategy; iOS retains padding.
- Composer, send button, and final message row must remain visible above the keyboard in portrait and landscape, with gesture/navigation bars and safe areas accounted for.
- Full-screen camera and emoji modals must apply their own safe-area insets because native modals are outside the root screen view.

DESChat 1.0.10 uses one root `SafeAreaProvider` / `SafeAreaView` and removes the hardcoded status-bar top inset from the shared container. Android uses the native `adjustResize` mechanism only; iOS retains `KeyboardAvoidingView` padding. This is a code-level decision, not proof of device acceptance. Physical-device checks remain mandatory.

## Adoption plan

1. **Functional reliability (1.0.10):** replace React Native FormData + Blob uploads with Expo File's native multipart upload for encrypted attachments, personal stories, and channel stories. Preserve client-side encryption and existing API contracts. Verify Saved Messages, voice notes, video notes, and story publish/feed flows.
2. **Safe layout (1.0.10):** use one root safe-area provider, remove manual status-bar padding, keep Android `adjustResize` as the only keyboard-resize mechanism, and retain iOS padding behavior.
3. **Material 3 foundation (1.0.10):** add React Native Paper 5.15.5, map each existing DES theme/accent into Material 3 color roles, and centralize spacing, shape, and compact layout dimensions.
4. **Shared components:** migrate app bars, navigation, conversation rows, message bubbles, composer, story rings, security/device states, and community/channel/topic hierarchy to shared DES components.
5. **Cross-app reuse:** extract stable tokens and components for the employee and customer apps without changing their routes, server contracts, or business logic.
6. **Physical acceptance:** validate on Huawei FOA-LX9 and a second Android size, at standard/large text scale, portrait/landscape, keyboard open/closed, camera permissions, and upload failures/retries.
## Acceptance checklist

- [ ] No Telegram/Element source code or restricted assets copied into the product.
- [x] React Native Paper MIT license and SDK 57 / React Native 0.86 compatibility reviewed.
- [ ] Remaining dependency licenses and complete device compatibility reviewed.
- [ ] One source of truth for colors, typography, spacing, shape, and elevation.
- [x] Root safe-area insets applied once per edge; camera controls and emoji panel use modal-specific insets.
- [x] Exactly one Android keyboard-resize mechanism across Android screens.
- [ ] Composer and send control remain visible with keyboard open, including landscape.
- [ ] Security states distinguish encrypted, unverified, blocked, and device/session problems in plain language.
- [x] Existing API routes, encryption formats, and key handling remain unchanged by UI migration.
