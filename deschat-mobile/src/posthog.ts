import Constants from 'expo-constants';
import PostHog from 'posthog-react-native';

const projectToken = (Constants.expoConfig?.extra?.posthogProjectToken as string | undefined)?.trim();
const host = (Constants.expoConfig?.extra?.posthogHost as string | undefined)?.trim() || 'https://eu.i.posthog.com';

let client: PostHog | null = null;

/** Construct the SDK only after the user has explicitly opted in. */
export async function enablePostHog(): Promise<PostHog | null> {
  if (!projectToken || !host) return null;

  if (!client) {
    client = new PostHog(projectToken, {
      host,
      defaultOptIn: false,
      persistence: 'memory',
      captureAppLifecycleEvents: false,
      enableSessionReplay: false,
      disableRemoteFeatureFlags: true,
      preloadFeatureFlags: false,
      disableSurveys: true,
      disableGeoip: true,
      personProfiles: 'never',
    });
  }

  await client.optIn();
  return client;
}

/** Stop capturing immediately and discard the in-memory client reference. */
export async function disablePostHog(): Promise<void> {
  const current = client;
  client = null;
  if (current) await current.optOut().catch(() => undefined);
}

export function getPostHog(): PostHog | null {
  return client;
}
