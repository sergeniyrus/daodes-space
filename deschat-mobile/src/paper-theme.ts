import { MD3DarkTheme, MD3LightTheme } from 'react-native-paper';
import type { ThemeColors } from './theme';

export function createDESPaperTheme(colors: ThemeColors, dark: boolean) {
  const base = dark ? MD3DarkTheme : MD3LightTheme;
  return {
    ...base,
    colors: {
      ...base.colors,
      primary: colors.accent,
      onPrimary: colors.accentForeground,
      primaryContainer: colors.accentSoft,
      onPrimaryContainer: colors.text,
      secondary: colors.gold,
      onSecondary: colors.background,
      secondaryContainer: colors.surfaceElevated,
      onSecondaryContainer: colors.text,
      tertiary: colors.success,
      onTertiary: colors.background,
      tertiaryContainer: colors.surfaceRaised,
      onTertiaryContainer: colors.text,
      background: colors.background,
      onBackground: colors.text,
      surface: colors.surface,
      onSurface: colors.text,
      surfaceVariant: colors.surfaceRaised,
      onSurfaceVariant: colors.muted,
      surfaceTint: colors.accent,
      outline: colors.borderStrong,
      outlineVariant: colors.border,
      error: colors.danger,
      onError: '#FFFFFF',
      errorContainer: colors.surfaceElevated,
      onErrorContainer: colors.danger,
      inverseSurface: colors.text,
      inverseOnSurface: colors.background,
      inversePrimary: colors.accentStrong,
      shadow: '#000000',
      scrim: colors.overlay,
      backdrop: colors.overlay,
      elevation: {
        level0: colors.background,
        level1: colors.surface,
        level2: colors.surfaceRaised,
        level3: colors.surfaceRaised,
        level4: colors.surfaceElevated,
        level5: colors.surfaceElevated,
      },
    },
  };
}
