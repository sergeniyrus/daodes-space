import * as SecureStore from 'expo-secure-store';
import {
  DEFAULT_THEME_PREFERENCES,
  sanitizeThemePreferences,
  type ThemePreferences,
} from './theme';

const ACCESS_TOKEN_KEY = 'deschat.access-token.v1';

export async function loadAccessToken(): Promise<string | null> {
  return SecureStore.getItemAsync(ACCESS_TOKEN_KEY);
}

export async function saveAccessToken(token: string): Promise<void> {
  await SecureStore.setItemAsync(ACCESS_TOKEN_KEY, token, {
    keychainAccessible: SecureStore.AFTER_FIRST_UNLOCK_THIS_DEVICE_ONLY,
  });
}

export async function clearAccessToken(): Promise<void> {
  await SecureStore.deleteItemAsync(ACCESS_TOKEN_KEY);
}

const DEVICE_ID_KEY = 'deschat.device-id.v1';
const DEVICE_PRIVATE_KEY = 'deschat.device-private-key.v1';

export async function loadDeviceIdentity(): Promise<{ deviceId: string; privateKey: string } | null> {
  const [deviceId, privateKey] = await Promise.all([
    SecureStore.getItemAsync(DEVICE_ID_KEY),
    SecureStore.getItemAsync(DEVICE_PRIVATE_KEY),
  ]);
  return deviceId && privateKey ? { deviceId, privateKey } : null;
}

export async function saveDeviceIdentity(deviceId: string, privateKey: string): Promise<void> {
  await Promise.all([
    SecureStore.setItemAsync(DEVICE_ID_KEY, deviceId, {
      keychainAccessible: SecureStore.AFTER_FIRST_UNLOCK_THIS_DEVICE_ONLY,
    }),
    SecureStore.setItemAsync(DEVICE_PRIVATE_KEY, privateKey, {
      keychainAccessible: SecureStore.AFTER_FIRST_UNLOCK_THIS_DEVICE_ONLY,
    }),
  ]);
}

export async function clearDeviceIdentity(): Promise<void> {
  await Promise.all([
    SecureStore.deleteItemAsync(DEVICE_ID_KEY),
    SecureStore.deleteItemAsync(DEVICE_PRIVATE_KEY),
  ]);
}

const THEME_PREFERENCES_KEY = 'deschat.ui-preferences.v1';

export async function loadThemePreferences(): Promise<ThemePreferences> {
  try {
    const stored = await SecureStore.getItemAsync(THEME_PREFERENCES_KEY);
    if (!stored) return DEFAULT_THEME_PREFERENCES;
    return sanitizeThemePreferences(JSON.parse(stored));
  } catch {
    return DEFAULT_THEME_PREFERENCES;
  }
}

export async function saveThemePreferences(preferences: ThemePreferences): Promise<void> {
  await SecureStore.setItemAsync(THEME_PREFERENCES_KEY, JSON.stringify(preferences), {
    keychainAccessible: SecureStore.AFTER_FIRST_UNLOCK_THIS_DEVICE_ONLY,
  });
}

const SYNC_CURSOR_PREFIX = 'deschat.sync-cursor.v1';

function syncCursorKey(userId: number, deviceId: string, chatId: number): string {
  return `${SYNC_CURSOR_PREFIX}.${userId}.${deviceId}.${chatId}`;
}

export async function loadConversationSyncCursor(
  userId: number,
  deviceId: string,
  chatId: number,
): Promise<{ initialized: boolean; cursor: string | null }> {
  const stored = await SecureStore.getItemAsync(syncCursorKey(userId, deviceId, chatId));
  if (!stored) return { initialized: false, cursor: null };

  try {
    const parsed = JSON.parse(stored);
    if (parsed && parsed.initialized === true
      && (parsed.cursor === null || typeof parsed.cursor === 'string')) {
      return { initialized: true, cursor: parsed.cursor };
    }
  } catch {
    // Migrate a cursor written by an earlier client build.
  }

  return { initialized: true, cursor: stored };
}

export async function saveConversationSyncCursor(
  userId: number,
  deviceId: string,
  chatId: number,
  cursor: string | null,
): Promise<void> {
  await SecureStore.setItemAsync(
    syncCursorKey(userId, deviceId, chatId),
    JSON.stringify({ initialized: true, cursor }),
    { keychainAccessible: SecureStore.AFTER_FIRST_UNLOCK_THIS_DEVICE_ONLY },
  );
}

export async function clearConversationSyncCursor(
  userId: number,
  deviceId: string,
  chatId: number,
): Promise<void> {
  await SecureStore.deleteItemAsync(syncCursorKey(userId, deviceId, chatId));
}


const ANALYTICS_CONSENT_KEY = 'deschat.analytics-consent.v1';

export async function loadAnalyticsConsent(): Promise<boolean> {
  try {
    return (await SecureStore.getItemAsync(ANALYTICS_CONSENT_KEY)) === 'accepted';
  } catch {
    return false;
  }
}

export async function saveAnalyticsConsent(enabled: boolean): Promise<void> {
  if (enabled) {
    await SecureStore.setItemAsync(ANALYTICS_CONSENT_KEY, 'accepted', {
      keychainAccessible: SecureStore.AFTER_FIRST_UNLOCK_THIS_DEVICE_ONLY,
    });
    return;
  }
  await SecureStore.deleteItemAsync(ANALYTICS_CONSENT_KEY);
}
