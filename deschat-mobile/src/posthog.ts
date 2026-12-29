import Constants from 'expo-constants';
import PostHog from 'posthog-react-native';

const token = (Constants.expoConfig?.extra?.posthogProjectToken as string | undefined)?.trim();
const host = (Constants.expoConfig?.extra?.posthogHost as string | undefined)?.trim();

if (__DEV__) {
  for (const [name, value] of [['POSTHOG_PROJECT_TOKEN', token], ['POSTHOG_HOST', host]]) {
    if (!value) {
      console.error(`${name} variable required by PostHog is missing or un-configured, this causes events to be silently missed. This error stops appearing once ${name} is configured`);
    }
  }
}

// null when PostHog is not configured, so the app runs the same without it.
export const posthog: PostHog | null = token && host
  ? new PostHog(token, {
      host,
      // Console capture stays off: log messages in an encrypted messenger can carry user data.
      errorTracking: { autocapture: { uncaughtExceptions: true, unhandledRejections: true } },
      // PostHog Logs: only explicit posthog.logger calls are sent. Keep them free of user data and error text.
      logs: {
        serviceName: 'deschat-mobile',
        serviceVersion: Constants.expoConfig?.version,
        environment: __DEV__ ? 'development' : 'production',
      },
    })
  : null;
