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
      captureAppLifecycleEvents: false,
      enableSessionReplay: false,
      disableRemoteFeatureFlags: true,
      personProfiles: 'never',
    });
  }

  await client.optIn();
  return client;
}

/** Stop capturing immediately and discard the in-memory client reference. */
export function disablePostHog(): void {
  if (!client) return;
  void client.optOut();
  client = null;
}

export function getPostHog(): PostHog | null {
  return client;
}
