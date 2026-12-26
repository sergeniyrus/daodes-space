import Constants from 'expo-constants';
import PostHog from 'posthog-react-native';

const projectToken = (Constants.expoConfig?.extra?.posthogProjectToken as string | undefined)?.trim();
const host = (Constants.expoConfig?.extra?.posthogHost as string | undefined)?.trim() || 'https://eu.i.posthog.com';
const release = Constants.expoConfig?.version || 'unknown';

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

function safeErrorName(error: unknown): string {
  if (error instanceof Error && /^[A-Za-z][A-Za-z0-9_]{0,63}$/.test(error.name)) {
    return error.name;
  }
  return 'ApplicationError';
}

function safeStack(stack: string | undefined): string | undefined {
  if (!stack) return undefined;
  return stack
    .split('\n')
    .slice(0, 20)
    .map((line) => line
      .replace(/\b[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\b/gi, '<id>')
      .replace(/\/[0-9]{5,}(?=\/|:|$)/g, '/<id>')
      .replace(/[?#][^\s)]*/g, ''))
    .join('\n');
}

/**
 * Send only a normalized exception type and sanitized stack.
 * The original message, request data, tokens, account identifiers and payloads
 * are deliberately never forwarded.
 */
export function captureEngineeringException(error: unknown, component: 'app' | 'react_native' | 'api' = 'app'): void {
  if (!client) return;

  const safeError = new Error('Unhandled application exception');
  safeError.name = safeErrorName(error);
  if (error instanceof Error) {
    const stack = safeStack(error.stack);
    if (stack) safeError.stack = stack;
  }

  try {
    client.captureException(safeError, {
      daodes_service: 'deschat',
      daodes_component: component,
      daodes_release: `deschat@${release}`,
      daodes_platform: 'android',
    });
  } catch {
    // Telemetry must never interfere with messenger operation.
  }
}

export type ApiFailureKind = 'network' | 'http';

export function captureApiRequestFailure(
  apiArea: string,
  apiOperation: string,
  method: string,
  kind: ApiFailureKind,
  status: number | null,
  durationBucket: string,
): void {
  if (!client) return;
  try {
    client.capture('daodes_api_request_failed', {
      daodes_service: 'deschat',
      daodes_component: 'api',
      daodes_release: `deschat@${release}`,
      daodes_platform: 'android',
      api_area: apiArea,
      api_operation: apiOperation,
      http_method: method,
      failure_kind: kind,
      ...(status === null ? {} : { http_status: status }),
      duration_bucket: durationBucket,
    });
  } catch {
    // Telemetry must never interfere with messenger operation.
  }
}

export function captureApiRequestSlow(apiArea: string, apiOperation: string, method: string, durationBucket: string): void {
  if (!client) return;
  try {
    client.capture('daodes_api_request_slow', {
      daodes_service: 'deschat',
      daodes_component: 'api',
      daodes_release: `deschat@${release}`,
      daodes_platform: 'android',
      api_area: apiArea,
      api_operation: apiOperation,
      http_method: method,
      duration_bucket: durationBucket,
    });
  } catch {
    // Telemetry must never interfere with messenger operation.
  }
}

export type CallEngineeringEvent =
  | 'attempted' | 'incoming' | 'connecting' | 'connected'
  | 'reconnecting' | 'reconnected' | 'disconnected'
  | 'failed' | 'ended' | 'rejected' | 'quality_changed'
  | 'media_enabled' | 'media_disabled' | 'media_failed';

export type CallEngineeringTransport = 'webrtc' | 'livekit';
export type CallEngineeringType = 'audio' | 'video' | 'group';
export type CallEngineeringReason =
  | 'permission_denied' | 'media_device_error' | 'ice_failed'
  | 'connection_lost' | 'signaling_error' | 'server_error'
  | 'encryption_setup_failed' | 'user_action' | 'remote_action'
  | 'unknown';

export function captureCallEngineeringEvent(
  event: CallEngineeringEvent,
  transport: CallEngineeringTransport,
  callType: CallEngineeringType,
  details: {
    role?: 'caller' | 'callee' | 'participant';
    reason?: CallEngineeringReason;
    connectionState?: 'new' | 'connecting' | 'connected' | 'disconnected' | 'failed' | 'closed' | 'reconnecting' | 'reconnected';
    media?: 'microphone' | 'camera' | 'screen_share';
    enabled?: boolean;
    durationBucket?: 'lt_5s' | '5_29s' | '30_119s' | '2_9m' | 'gte_10m';
    iceRoute?: 'host' | 'srflx' | 'relay' | 'unknown';
    rttBucket?: 'lt_100ms' | '100_299ms' | '300_999ms' | 'gte_1s' | 'unknown';
    connectionQuality?: 'excellent' | 'good' | 'poor' | 'lost' | 'unknown';
  } = {},
): void {
  if (!client) return;
  try {
    client.capture('daodes_call_engineering', {
      daodes_service: 'deschat',
      daodes_component: 'calls',
      daodes_release: `deschat@${release}`,
      daodes_platform: 'android',
      call_event: event,
      call_transport: transport,
      call_type: callType,
      ...details,
    });
  } catch {
    // Telemetry must never interfere with messenger operation.
  }
}
