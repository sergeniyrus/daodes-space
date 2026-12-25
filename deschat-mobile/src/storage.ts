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
): Promise<string | null> {
  return SecureStore.getItemAsync(syncCursorKey(userId, deviceId, chatId));
}

export async function saveConversationSyncCursor(
  userId: number,
  deviceId: string,
  chatId: number,
  cursor: string | null,
): Promise<void> {
  const key = syncCursorKey(userId, deviceId, chatId);
  if (!cursor) {
    await SecureStore.deleteItemAsync(key);
    return;
  }
  await SecureStore.setItemAsync(key, cursor, {
    keychainAccessible: SecureStore.AFTER_FIRST_UNLOCK_THIS_DEVICE_ONLY,
  });
}
