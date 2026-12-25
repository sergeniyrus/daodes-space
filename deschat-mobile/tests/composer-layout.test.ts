import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

const app = readFileSync(new URL('../App.tsx', import.meta.url), 'utf8');
const styles = readFileSync(new URL('../src/styles.ts', import.meta.url), 'utf8');
const config = readFileSync(new URL('../app.json', import.meta.url), 'utf8');
const api = readFileSync(new URL('../src/api.ts', import.meta.url), 'utf8');
const theme = readFileSync(new URL('../src/theme.ts', import.meta.url), 'utf8');
const paperTheme = readFileSync(new URL('../src/paper-theme.ts', import.meta.url), 'utf8');
const storyViewer = readFileSync(new URL('../src/components/StoryViewer.tsx', import.meta.url), 'utf8');
const mediaMessage = readFileSync(new URL('../src/components/NativeMediaMessage.tsx', import.meta.url), 'utf8');
const voiceMessage = readFileSync(new URL('../src/components/NativeVoiceMessage.tsx', import.meta.url), 'utf8');

test('mobile chat composer keeps attachment actions in the paperclip menu', () => {
  assert.match(app, /style=\{styles\.formatToolbar\}[\s\S]*?setAttachmentMenuOpen\(true\)[\s\S]*?📎/);
  assert.match(app, /visible=\{attachmentMenuOpen\}/);
  assert.match(app, /Фото, видео и файлы/);
  assert.match(app, /Записать голосовое сообщение/);
  assert.match(app, /Записать видеосообщение/);
  assert.match(app, /Отложенная отправка/);
  assert.match(app, /Создать опрос/);
  assert.match(app, /Однократный просмотр/);
  assert.doesNotMatch(app, /styles\.composerTools/);
  assert.match(app, /<View style=\{styles\.composerInputRow\}>[\s\S]*?<IconButton[\s\S]*?accessibilityLabel="Открыть панель эмодзи"[\s\S]*?<TextInput[\s\S]*?placeholder="Сообщение…"[\s\S]*?\/>[\s\S]*?<IconButton[\s\S]*?style=\{styles\.sendButton\}/);
  assert.match(styles, /composer:\s*\{\s*flexDirection:\s*'column'/);
  assert.match(styles, /composerInputRow:\s*\{\s*flexDirection:\s*'row'/);
  assert.match(styles, /sendButton:\s*\{[^}]*flexShrink:\s*0/);
  assert.match(app, /messageMenuButton/);
  assert.match(app, /messageReplyPreview/);
  assert.match(app, /FormattedMessage/);
  assert.match(app, /style=\{styles\.formatToolbar\}/);
  assert.match(app, /applyDraftFormat\('bold'\)/);
  assert.match(app, /Clipboard\.setStringAsync/);
  assert.match(app, /<Modal transparent animationType="fade" visible=\{Boolean\(messageMenuFor\)\}/);
  assert.match(config, /softwareKeyboardLayoutMode.*resize/);
  assert.match(app, /<SafeAreaProvider>[\s\S]*?<PaperProvider theme=\{paperTheme\}>[\s\S]*?<SafeAreaView[\s\S]*?edges=\{\['top', 'right', 'bottom', 'left'\]\}/);
  assert.match(theme, /compactAppBar:\s*44/);
});

test('Android conversation resizes when the keyboard opens', () => {
  assert.match(app, /<KeyboardProvider>/);
  assert.match(app, /<KeyboardChatScrollView[\s\S]*?keyboardLiftBehavior="whenAtEnd"/);
  assert.match(app, /<KeyboardStickyView offset=\{\{ opened: Math\.max\(0, insets\.bottom - 4\) \}\}>/);
  assert.match(app, /composerExtraContentPadding\.value = withTiming\(Math\.max\(event\.nativeEvent\.layout\.height - 46, 0\)/);
  assert.match(config, /softwareKeyboardLayoutMode.*resize/);
  assert.doesNotMatch(app, /keyboardVisible|Keyboard\.addListener\(/);
  assert.match(app, /style=\{styles\.formatToolbar\}[\s\S]*?setAttachmentMenuOpen\(true\)/);
  assert.doesNotMatch(app, /const focusTimer = setTimeout\(\(\) => composerInputRef\.current\?\.focus\(\)/);
  assert.match(app, /scrollToLatestAfterUpdate\.current = true;[\s\S]*?setMessages\(decoded\)/);
  assert.match(app, /messagesScrollRef\.current\?\.scrollToEnd\(\{ animated: true \}\)/);
  assert.match(app, /onFocus=\{\(\) => setEmojiPickerOpen\(false\)\}/);
  assert.match(app, /accessibilityLabel="Завершить и отправить голосовое сообщение"/);
  assert.match(app, /onPress=\{\(\) => \{ void handleVoiceRecording\(\); \}\}/);
  assert.match(app, /<SafeAreaView[\s\S]*?edges=\{\['top', 'right', 'bottom', 'left'\]\}/);
  assert.match(styles, /messages: \{[^}]*flex: 1, minHeight: 0/);
  assert.match(styles, /composer: \{[^}]*flexShrink: 0/);
  assert.doesNotMatch(styles, /StatusBar\.currentHeight/);
});

test('editing preserves scroll, emoji and pinned-message navigation', () => {
  assert.match(app, /pendingScrollRestore\.current = scrollOffset\.current/);
  assert.match(app, /pendingScrollRestore\.current !== null/);
  assert.match(app, /pendingEmojiScrollRestore\.current === null/);
  assert.match(app, /setTimeout\(\(\) => \{[\s\S]*?pendingEmojiScrollRestore\.current = null;[\s\S]*?scrollTo\(\{ y: offset, animated: false \}\)/);
  assert.match(app, /\}, 350\)/);
  assert.match(app, /const insertComposerEmoji = \(emoji: string\) => \{[\s\S]*?pendingEmojiScrollRestore\.current/);
  assert.match(app, /onPress=\{\(\) => \{[\s\S]*?pendingEmojiScrollRestore\.current = scrollOffset\.current;[\s\S]*?setEmojiPickerOpen\(true\)/);
  assert.match(app, /disabled=\{busy\}\s+accessibilityLabel="Открыть панель эмодзи"/);
  assert.match(app, /pinnedMessages\.map\(item =>/);
  assert.match(app, /Перейти к закреплённому сообщению/);
  assert.match(app, /Открепить сообщение/);
  assert.match(app, /activeTopicId !== pinned\.topic_id/);
  assert.match(app, /pendingPinnedJumpId\.current = pinned\.message_id/);
});

test('unread counters follow read-through receipts per topic', () => {
  assert.match(app, /const markMessagesReadThrough = async/);
  assert.match(app, /markConversationRead\(activeToken, chatId, messageId, topicId \?\? undefined\)/);
  assert.match(api, /topicId\?: number/);
  assert.match(api, /topic_id: topicId/);
});


test('native encrypted uploads avoid React Native Blob/FormData file transport', () => {
  assert.match(api, /new ExpoFile\(Paths\.cache/);
  assert.match(api, /temporaryFile\.write\(encryptedBytes\)/);
  assert.match(api, /temporaryFile\.upload\(url,\s*\{/);
  assert.match(api, /uploadType:\s*UploadType\.MULTIPART/);
  assert.doesNotMatch(api, /new Blob\(\[file\.encryptedBytes/);
  assert.doesNotMatch(api, /new FormData\(/);
  assert.match(api, /keys\[\$\{index\}\]\[encrypted_key\]/);
  assert.equal((api.match(/await uploadEncryptedMultipart\(/g) || []).length, 3);
});

test('camera capture waits for a ready preview and explicitly includes Android audio permission', () => {
  assert.match(app, /onCameraReady=\{\(\) => setStoryCameraReady\(true\)\}/);
  assert.match(app, /onCameraReady=\{\(\) => setVideoNoteCameraReady\(true\)\}/);
  assert.match(app, /!storyCameraReady/);
  assert.match(app, /!videoNoteCameraReady/);
  assert.equal((app.match(/<SafeAreaView edges=\{\['bottom', 'left', 'right'\]\}/g) || []).length, 2);
  assert.match(config, /recordAudioAndroid/);
  assert.match(config, /microphonePermission/);
  assert.match(app, /AudioModule\.requestRecordingPermissionsAsync\(\)/);
  assert.match(app, /audioRecorder\.prepareToRecordAsync\(\)/);
  assert.match(app, /audioRecorder\.record\(\)/);
  assert.match(app, /await audioRecorder\.stop\(\)/);
});

test('Material 3 theme maps all DES color themes through one shared provider', () => {
  assert.match(app, /createDESPaperTheme\(colors, isDark\)/);
  assert.match(paperTheme, /MD3DarkTheme/);
  assert.match(paperTheme, /MD3LightTheme/);
  assert.match(paperTheme, /from 'react-native-paper'/);
  assert.doesNotMatch(theme, /react-native-paper|MD3DarkTheme|MD3LightTheme/);
  assert.match(theme, /DES_SPACING/);
  assert.match(theme, /DES_RADIUS/);
  assert.match(theme, /DES_LAYOUT/);
  assert.match(theme, /DES_TYPE/);
  assert.match(theme, /DES_ELEVATION/);
  assert.match(theme, /DES_MOTION/);
  assert.match(storyViewer, /useSafeAreaInsets\(\)/);
  assert.match(storyViewer, /top: insets\.top \+ 12/);
  assert.match(storyViewer, /bottom: insets\.bottom \+ 16/);
});


test('stories are grouped by author and viewer navigation stays inside the selected author queue', () => {
  assert.match(app, /const storyGroups = useMemo\(\(\) =>/);
  assert.match(app, /groups\.get\(story\.user_id\)/);
  assert.match(app, /handleOpenStory\(nextStory, group\.stories\)/);
  assert.match(app, /const list = storyViewerQueue\.length \? storyViewerQueue/);
  assert.match(storyViewer, /progressSegments/);
  assert.match(storyViewer, /onShowViews/);
  assert.match(storyViewer, /onDelete/);
  assert.match(storyViewer, /\['❤️', '🔥', '😂', '😮', '👏', '😢'\]/);
  assert.match(app, /getStoryViews\(token, story\.id\)/);
  assert.match(app, /deleteStory\(token, story\.id\)/);
});

test('video notes use a clip-capable Android surface and have an explicit playback action', () => {
  assert.match(mediaMessage, /surfaceType=\{Platform\.OS === 'android' && videoNote \? 'textureView' : 'surfaceView'\}/);
  assert.match(mediaMessage, /videoNotePlayback/);
  assert.match(mediaMessage, /player\.play\(\)/);
  assert.match(mediaMessage, /borderRadius: 16/);
  assert.doesNotMatch(mediaMessage, /borderRadius: 110/);
  assert.match(app, /facing=\{videoNoteCameraFacing\}/);
  assert.match(app, /setVideoNoteCameraFacing/);
});

test('voice transcription stays inline with playback', () => {
  assert.match(app, /audioRecorder\.prepareToRecordAsync\(\)/);
  assert.match(app, /audioRecorder\.record\(\)/);
  assert.match(app, /await audioRecorder\.stop\(\)/);
  assert.match(api, /export async function transcribeVoiceMessage/);
  assert.match(api, /fieldName: 'audio'/);
  assert.match(voiceMessage, /transcribeVoiceMessage\(token, messageId/);
  assert.match(voiceMessage, /flexDirection: 'row', alignItems: 'center', gap: 8/);
  assert.match(voiceMessage, /width: 42, height: 40/);
  assert.doesNotMatch(voiceMessage, /flexWrap: 'wrap'/);
});
