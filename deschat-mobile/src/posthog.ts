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

// PostHog is optional: missing configuration must never prevent DESChat from starting.
export const posthog: PostHog | null = token && host
  ? new PostHog(token, {
      host,
      // No mobile analytics are sent until the user explicitly opts in from Settings.
      defaultOptIn: false,
      // Never send raw server/user error text from an end-to-end encrypted messenger.
      // Keep exception type and stack frames for diagnosis, but redact messages.
      before_send: (event) => {
        if (event.event !== '$exception') return event;

        const properties = { ...(event.properties ?? {}) };
        const exceptionList = properties['$exception_list'];

        if (Array.isArray(exceptionList)) {
          const sanitizedList = exceptionList.map((item) => {
            if (!item || typeof item !== 'object' || Array.isArray(item)) return item;
            const exception = { ...(item as Record<string, unknown>) };
            if ('value' in exception) exception.value = '[redacted]';
            if ('message' in exception) exception.message = '[redacted]';
            return exception;
          });
          properties['$exception_list'] = sanitizedList as typeof properties['$exception_list'];
        }

        if (typeof properties['$exception_message'] === 'string') {
          properties['$exception_message'] = '[redacted]';
        }
        if (typeof properties['message'] === 'string') {
          properties['message'] = '[redacted]';
        }

        return { ...event, properties };
      },
      // Console capture stays off: logs in an encrypted messenger can carry user data.
      errorTracking: { autocapture: { uncaughtExceptions: true, unhandledRejections: true } },
      // Only fixed, explicitly-authored log messages are sent.
      logs: {
        serviceName: 'deschat-mobile',
        serviceVersion: Constants.expoConfig?.version,
        environment: __DEV__ ? 'development' : 'production',
      },
    })
  : null;
