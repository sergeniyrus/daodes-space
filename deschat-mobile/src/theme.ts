import { MD3DarkTheme, MD3LightTheme } from 'react-native-paper';

export type ThemeName = 'midnight' | 'amoled' | 'pearl' | 'nebula' | 'system';
export type AccentName = 'cyan' | 'violet' | 'emerald' | 'gold' | 'blue';
export type DensityName = 'compact' | 'standard' | 'comfortable';
export type TextSizeName = 'standard' | 'large' | 'largest';

export interface ThemePreferences {
  theme: ThemeName;
  accent: AccentName;
  density: DensityName;
  textSize: TextSizeName;
  reduceMotion: boolean;
}

export interface ThemeColors {
  background: string;
  surface: string;
  surfaceRaised: string;
  surfaceElevated: string;
  border: string;
  borderStrong: string;
  text: string;
  muted: string;
  accent: string;
  accentStrong: string;
  accentSoft: string;
  accentForeground: string;
  gold: string;
  danger: string;
  success: string;
  warning: string;
  overlay: string;
}

export const DES_SPACING = {
  xxs: 2,
  xs: 4,
  sm: 8,
  md: 12,
  lg: 16,
  xl: 24,
  xxl: 32,
} as const;

export const DES_RADIUS = {
  xs: 8,
  sm: 12,
  md: 16,
  lg: 20,
  xl: 28,
  pill: 999,
} as const;

export const DES_LAYOUT = {
  compactAppBar: 44,
  appBar: 56,
  navigationBar: 64,
  composerControl: 46,
  composerMaxHeight: 112,
} as const;

export const DES_TYPE = {
  labelSmall: 10,
  bodySmall: 12,
  body: 14,
  titleSmall: 16,
  title: 20,
  headline: 24,
} as const;

export const DES_ELEVATION = {
  flat: 0,
  card: 2,
  floating: 6,
  modal: 10,
} as const;

export const DES_MOTION = {
  fast: 120,
  standard: 200,
  slow: 320,
} as const;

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

export const DEFAULT_THEME_PREFERENCES: ThemePreferences = {
  theme: 'midnight',
  accent: 'cyan',
  density: 'standard',
  textSize: 'standard',
  reduceMotion: false,
};

export const THEME_OPTIONS: Array<{ value: ThemeName; label: string; description: string }> = [
  { value: 'midnight', label: 'Midnight', description: 'Графитовая тема DAODES' },
  { value: 'amoled', label: 'AMOLED', description: 'Глубокий чёрный для OLED-экранов' },
  { value: 'pearl', label: 'Pearl', description: 'Светлая тема' },
  { value: 'nebula', label: 'Nebula', description: 'Тёмная фиолетовая тема' },
  { value: 'system', label: 'System', description: 'Как в настройках устройства' },
];

export const ACCENT_OPTIONS: Array<{ value: AccentName; label: string }> = [
  { value: 'cyan', label: 'DAODES Cyan' },
  { value: 'violet', label: 'Violet' },
  { value: 'emerald', label: 'Emerald' },
  { value: 'gold', label: 'Gold' },
  { value: 'blue', label: 'Ocean Blue' },
];

const ACCENTS: Record<AccentName, { main: string; strong: string; soft: string; foreground: string }> = {
  cyan: { main: '#38C8DF', strong: '#17B6D2', soft: 'rgba(56, 200, 223, 0.14)', foreground: '#07131B' },
  violet: { main: '#B69AFF', strong: '#9B79F5', soft: 'rgba(182, 154, 255, 0.16)', foreground: '#171124' },
  emerald: { main: '#50D6A0', strong: '#2BB982', soft: 'rgba(80, 214, 160, 0.15)', foreground: '#071910' },
  gold: { main: '#D7B76B', strong: '#BD9846', soft: 'rgba(215, 183, 107, 0.16)', foreground: '#191307' },
  blue: { main: '#6DA9FF', strong: '#4289EF', soft: 'rgba(109, 169, 255, 0.16)', foreground: '#081426' },
};

const SURFACES: Record<Exclude<ThemeName, 'system'>, Omit<ThemeColors, 'accent' | 'accentStrong' | 'accentSoft' | 'accentForeground'>> = {
  midnight: {
    background: '#0B1118',
    surface: '#111B26',
    surfaceRaised: '#172432',
    surfaceElevated: '#1D2C3B',
    border: 'rgba(166, 190, 211, 0.14)',
    borderStrong: 'rgba(166, 190, 211, 0.24)',
    text: '#E8F0F7',
    muted: '#91A3B5',
    gold: '#D7B76B',
    danger: '#F07178',
    success: '#55C99A',
    warning: '#FFD18A',
    overlay: 'rgba(0, 0, 0, 0.62)',
  },
  amoled: {
    background: '#000000',
    surface: '#050505',
    surfaceRaised: '#0B0B0B',
    surfaceElevated: '#141414',
    border: 'rgba(255, 255, 255, 0.10)',
    borderStrong: 'rgba(255, 255, 255, 0.18)',
    text: '#F4F4F5',
    muted: '#A1A1AA',
    gold: '#D7B76B',
    danger: '#FB7185',
    success: '#4ADE80',
    warning: '#FCD34D',
    overlay: 'rgba(0, 0, 0, 0.78)',
  },
  pearl: {
    background: '#EDF2F6',
    surface: '#F8FAFC',
    surfaceRaised: '#FFFFFF',
    surfaceElevated: '#E8EEF4',
    border: 'rgba(39, 61, 82, 0.13)',
    borderStrong: 'rgba(39, 61, 82, 0.22)',
    text: '#172535',
    muted: '#637487',
    gold: '#9A702C',
    danger: '#C2414D',
    success: '#16845B',
    warning: '#8A5A12',
    overlay: 'rgba(23, 37, 53, 0.34)',
  },
  nebula: {
    background: '#100E1D',
    surface: '#19162A',
    surfaceRaised: '#211D37',
    surfaceElevated: '#2C2647',
    border: 'rgba(181, 157, 255, 0.16)',
    borderStrong: 'rgba(181, 157, 255, 0.26)',
    text: '#F0ECFF',
    muted: '#A69BBF',
    gold: '#D7B76B',
    danger: '#F07191',
    success: '#5AD6A2',
    warning: '#F5CE8B',
    overlay: 'rgba(5, 3, 14, 0.72)',
  },
};

export function sanitizeThemePreferences(value: unknown): ThemePreferences {
  const candidate = value && typeof value === 'object' ? value as Record<string, unknown> : {};
  const theme = ['midnight', 'amoled', 'pearl', 'nebula', 'system'].includes(String(candidate.theme))
    ? candidate.theme as ThemeName
    : DEFAULT_THEME_PREFERENCES.theme;
  const accent = ['cyan', 'violet', 'emerald', 'gold', 'blue'].includes(String(candidate.accent))
    ? candidate.accent as AccentName
    : DEFAULT_THEME_PREFERENCES.accent;
  const density = ['compact', 'standard', 'comfortable'].includes(String(candidate.density))
    ? candidate.density as DensityName
    : DEFAULT_THEME_PREFERENCES.density;
  const textSize = ['standard', 'large', 'largest'].includes(String(candidate.textSize))
    ? candidate.textSize as TextSizeName
    : DEFAULT_THEME_PREFERENCES.textSize;

  return {
    theme,
    accent,
    density,
    textSize,
    reduceMotion: candidate.reduceMotion === true,
  };
}

export function resolveThemeColors(
  preferences: ThemePreferences,
  systemScheme: 'light' | 'dark' | 'unspecified' | null = 'dark',
): ThemeColors {
  const theme: Exclude<ThemeName, 'system'> = preferences.theme === 'system'
    ? (systemScheme === 'light' ? 'pearl' : 'midnight')
    : preferences.theme;
  const accent = ACCENTS[preferences.accent] ?? ACCENTS.cyan;

  return {
    ...SURFACES[theme],
    accent: accent.main,
    accentStrong: accent.strong,
    accentSoft: accent.soft,
    accentForeground: accent.foreground,
  };
}

export function getDensityScale(density: DensityName): number {
  return density === 'compact' ? 0.88 : density === 'comfortable' ? 1.12 : 1;
}

export function getTextScale(textSize: TextSizeName): number {
  return textSize === 'large' ? 1.08 : textSize === 'largest' ? 1.18 : 1;
}
