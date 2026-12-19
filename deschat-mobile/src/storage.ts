import * as SecureStore from 'expo-secure-store';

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
