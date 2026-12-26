import * as SecureStore from 'expo-secure-store';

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
