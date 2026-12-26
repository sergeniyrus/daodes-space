import Constants from 'expo-constants';
import PostHog from 'posthog-react-native';

// Values come from app.config.js extras (see .env.example).
const projectToken = (Constants.expoConfig?.extra?.posthogProjectToken as string | undefined)?.trim();
const host = (Constants.expoConfig?.extra?.posthogHost as string | undefined)?.trim();

if (__DEV__) {
  const missing = [
    !projectToken && 'POSTHOG_PROJECT_TOKEN',
    !host && 'POSTHOG_HOST',
  ].filter(Boolean);
  for (const name of missing) {
    console.error(
      `${name} variable required by PostHog is missing or un-configured, this causes events to be silently missed. This error stops appearing once ${name} is configured`,
    );
  }
}

// null when PostHog is not configured, so call sites use `posthog?.`.
export const posthog: PostHog | null = projectToken && host
  ? new PostHog(projectToken, {
      host,
      captureAppLifecycleEvents: true,
      // PostHog Logs: only explicit posthog.logger calls are exported, not console output.
      logs: {
        serviceName: 'deschat-mobile',
        serviceVersion: Constants.expoConfig?.version,
        environment: __DEV__ ? 'development' : 'production',
      },
      errorTracking: {
        autocapture: {
          uncaughtExceptions: true,
          unhandledRejections: true,
          // Off: console output could carry decrypted content, and render errors
          // caught by PostHogErrorBoundary would be captured twice.
          console: [],
        },
      },
    })
  : null;
