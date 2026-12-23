import assert from 'node:assert/strict';
import test from 'node:test';
import {
  DEFAULT_THEME_PREFERENCES,
  getDensityScale,
  getTextScale,
  resolveThemeColors,
  sanitizeThemePreferences,
} from '../src/theme';

test('DESChat default theme is Midnight with the DAODES Cyan accent', () => {
  const colors = resolveThemeColors(DEFAULT_THEME_PREFERENCES, 'dark');
  assert.equal(colors.background, '#0B1118');
  assert.equal(colors.accent, '#38C8DF');
  assert.equal(colors.text, '#E8F0F7');
});

test('System theme follows the platform color scheme', () => {
  const preferences = { ...DEFAULT_THEME_PREFERENCES, theme: 'system' as const };
  assert.equal(resolveThemeColors(preferences, 'light').background, '#EDF2F6');
  assert.equal(resolveThemeColors(preferences, 'dark').background, '#0B1118');
});

test('all supported accent palettes resolve to a visible accent', () => {
  for (const accent of ['cyan', 'violet', 'emerald', 'gold', 'blue'] as const) {
    const colors = resolveThemeColors({ ...DEFAULT_THEME_PREFERENCES, accent });
    assert.match(colors.accent, /^#[0-9A-F]{6}$/i);
    assert.ok(colors.accentSoft.length > 0);
  }
});

test('invalid saved preferences fall back to safe defaults', () => {
  assert.deepEqual(
    sanitizeThemePreferences({ theme: 'unknown', accent: 'bad', density: 'huge', textSize: 'tiny', reduceMotion: 'yes' }),
    DEFAULT_THEME_PREFERENCES,
  );
});

test('density and text-size scales are stable', () => {
  assert.equal(getDensityScale('compact'), 0.88);
  assert.equal(getDensityScale('standard'), 1);
  assert.equal(getDensityScale('comfortable'), 1.12);
  assert.equal(getTextScale('standard'), 1);
  assert.equal(getTextScale('large'), 1.08);
  assert.equal(getTextScale('largest'), 1.18);
});
