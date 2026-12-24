# DESChat mobile design system

Status: product and implementation direction agreed; incremental adoption, not a visual rewrite in the 1.0.9 repair.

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
- React Native Paper is the preferred component foundation (MIT), subject to SDK 57 / React Native 0.86 compatibility checks and a dependency/license review.
- Material 3 is the design reference; React Native Paper is an implementation aid, not the design itself.
- Keep cryptography, key lifecycle, API routes, payload formats, and server behavior independent from presentation components.
- Migrate screen-by-screen. Do not combine a visual-system migration with cryptographic or server protocol changes.

## Shared design tokens

Create one token source and consume it from components rather than hardcoding screen-specific values.

Required token groups:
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
- Authentication screens may keep their own keyboard strategy; do not change them as a side effect of the conversation fix.
- Composer, send button, and final message row must remain visible above the keyboard in portrait and landscape, with gesture/navigation bars and safe areas accounted for.

Current 1.0.9 repair selects native Android resize for the conversation and keeps iOS padding. This is a code-level decision, not proof of device acceptance. Physical-device checks remain mandatory.

## Adoption plan

1. Stabilize 1.0.9 functional flows and verify the keyboard on the Huawei test device.
2. Add and validate safe-area context, centralize insets, and remove duplicate manual inset handling.
3. Introduce the shared Material 3 token layer while preserving existing theme settings.
4. Add React Native Paper and adapt a small pilot set of common components.
5. Migrate navigation, chat list, conversation/composer, community hierarchy, and security/device screens incrementally.
6. Validate visual geometry and interaction on physical Android devices at multiple text scales, densities, orientations, and keyboard states.
7. Reuse the same token/component package in the employee and customer apps where platform requirements allow.

## Acceptance checklist

- [ ] No Telegram/Element source code or restricted assets copied into the product.
- [ ] Dependency licenses and SDK compatibility reviewed.
- [ ] One source of truth for colors, typography, spacing, shape, and elevation.
- [ ] Safe-area insets applied once per edge.
- [ ] Exactly one Android keyboard-resize mechanism on conversation screen.
- [ ] Composer and send control remain visible with keyboard open, including landscape.
- [ ] Security states distinguish encrypted, unverified, blocked, and device/session problems in plain language.
- [ ] Existing API routes, encryption formats, and key handling remain unchanged by UI migration.
