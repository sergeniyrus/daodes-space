import Constants from 'expo-constants';
import PostHog from 'posthog-react-native';

const projectToken = (Constants.expoConfig?.extra?.posthogProjectToken as string | undefined)?.trim();
const host = (Constants.expoConfig?.extra?.posthogHost as string | undefined)?.trim();

if (__DEV__) {
  for (const [name, value] of [['POSTHOG_PROJECT_TOKEN', projectToken], ['POSTHOG_HOST', host]]) {
    if (!value) {
      console.error(`${name} variable required by PostHog is missing or un-configured, this causes events to be silently missed. This error stops appearing once ${name} is configured`);
    }
  }
}

/** Shared PostHog client, or null when PostHog is not configured. */
export const posthog: PostHog | null = projectToken && host
  ? new PostHog(projectToken, {
      host,
      captureAppLifecycleEvents: true,
      // PostHog Logs: only explicit posthog.logger calls are sent. Never log user data.
      logs: {
        serviceName: 'deschat-mobile',
        serviceVersion: Constants.expoConfig?.version,
        environment: __DEV__ ? 'development' : 'production',
      },
      // Console capture stays off: logged values in an E2EE messenger may contain message content.
      errorTracking: {
        autocapture: {
          uncaughtExceptions: true,
          unhandledRejections: true,
          console: [],
        },
      },
    })
  : null;
