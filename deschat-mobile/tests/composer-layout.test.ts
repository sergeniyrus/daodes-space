import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

const app = readFileSync(new URL('../App.tsx', import.meta.url), 'utf8');
const styles = readFileSync(new URL('../src/styles.ts', import.meta.url), 'utf8');
const config = readFileSync(new URL('../app.json', import.meta.url), 'utf8');

test('mobile chat composer keeps tools separate from the message input row', () => {
  assert.match(app, /<ScrollView\s+horizontal[\s\S]*?style=\{styles\.composerTools\}[\s\S]*?contentContainerStyle=\{styles\.composerToolsContent\}/);
  assert.match(app, /<View style=\{styles\.composerInputRow\}>[\s\S]*?accessibilityLabel="Открыть панель эмодзи"[\s\S]*?<TextInput[\s\S]*?placeholder="Сообщение…"[\s\S]*?\/>\s*<Pressable style=\{styles\.sendButton\}/);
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
  assert.match(styles, /StatusBar\.currentHeight \?\? 24/);
  assert.match(styles, /chatHeader: \{[^}]*minHeight: 42/);
});

test('Android conversation resizes when the keyboard opens', () => {
  assert.match(app, /behavior=\{Platform\.OS === 'ios' \? 'padding' : undefined\}/);
  assert.match(config, /softwareKeyboardLayoutMode.*resize/);
  assert.match(styles, /messages: \{[^}]*flex: 1, minHeight: 0/);
  assert.match(styles, /composer: \{[^}]*flexShrink: 0/);
});
