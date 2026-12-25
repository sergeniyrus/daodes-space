import * as Notifications from 'expo-notifications';
import * as TaskManager from 'expo-task-manager';
import { Platform } from 'react-native';

const BACKGROUND_MESSAGE_TASK = 'daodes-deschat-message-push-v1';
const MESSAGE_CHANNEL = 'messages';
const LOCAL_NOTIFICATION_MARKER = '_deschat_local_notification';

type MessengerPushData = {
  event?: string;
  chat_id?: string;
  message_id?: string;
  sender_id?: string;
  [LOCAL_NOTIFICATION_MARKER]?: boolean;
};

let foregroundMessageSubscription: ReturnType<typeof Notifications.addNotificationReceivedListener> | null = null;

Notifications.setNotificationHandler({
  handleNotification: async () => ({
    shouldShowBanner: true,
    shouldShowList: true,
    shouldPlaySound: true,
    shouldSetBadge: false,
  }),
});

// Must be defined at module scope: Expo loads this module in its headless runtime.
function readMessengerPushData(input: unknown): MessengerPushData | null {
  if (!input || typeof input !== 'object') return null;

  const envelope = input as Record<string, unknown>;
  const nested = envelope.data;
  if (nested && typeof nested === 'object') {
    const nestedData = nested as Record<string, unknown>;
    if (typeof nestedData.dataString === 'string') {
      try {
        return JSON.parse(nestedData.dataString) as MessengerPushData;
      } catch {
        return null;
      }
    }
    return nestedData as MessengerPushData;
  }

  return envelope as MessengerPushData;
}

function isMessengerMessagePush(payload: MessengerPushData | null): payload is MessengerPushData {
  return Boolean(
    payload
    && payload.event === 'message.created'
    && payload.chat_id
    && payload.message_id
    && payload[LOCAL_NOTIFICATION_MARKER] !== true,
  );
}

async function showMessengerMessageNotification(payload: MessengerPushData): Promise<void> {
  await Notifications.scheduleNotificationAsync({
    content: {
      title: 'DAODES DESChat',
      body: 'Новое зашифрованное сообщение',
      data: {
        event: payload.event,
        chat_id: payload.chat_id,
        message_id: payload.message_id,
        [LOCAL_NOTIFICATION_MARKER]: true,
      },
      sound: true,
    },
    trigger: null,
  });
}

function registerForegroundMessageListener(): void {
  if (foregroundMessageSubscription) return;

  // FCM messages are data-only to preserve E2EE. Android does not render them
  // as system notifications while the app is active, so create a local one.
  foregroundMessageSubscription = Notifications.addNotificationReceivedListener(notification => {
    const payload = readMessengerPushData(notification.request.content.data);
    if (!isMessengerMessagePush(payload)) return;

    void showMessengerMessageNotification(payload).catch(error => {
      console.warn(
        'DESChat foreground notification failed:',
        error instanceof Error ? error.message : 'unknown error',
      );
    });
  });
}

TaskManager.defineTask<Notifications.NotificationTaskPayload>(
  BACKGROUND_MESSAGE_TASK,
  async ({ data, error }) => {
    if (error || !data || typeof data !== 'object') return;

    const payload = readMessengerPushData(data);
    if (!isMessengerMessagePush(payload)) return;

    await showMessengerMessageNotification(payload);
  },
);

export async function registerBackgroundMessageTask(): Promise<void> {
  if (Platform.OS !== 'android' && Platform.OS !== 'ios') return;
  const registered = await TaskManager.isTaskRegisteredAsync(BACKGROUND_MESSAGE_TASK);
  if (!registered) await Notifications.registerTaskAsync(BACKGROUND_MESSAGE_TASK);
}

export async function getMessengerDevicePushToken(): Promise<string | null> {
  if (Platform.OS !== 'android') return null;

  await Notifications.setNotificationChannelAsync(MESSAGE_CHANNEL, {
    name: 'Сообщения',
    importance: Notifications.AndroidImportance.HIGH,
    vibrationPattern: [0, 180, 120, 180],
    sound: 'default',
  });

  const existing = await Notifications.getPermissionsAsync();
  const permission = existing.granted
    ? existing
    : await Notifications.requestPermissionsAsync();
  if (!permission.granted) return null;

  registerForegroundMessageListener();
  await registerBackgroundMessageTask();
  const token = await Notifications.getDevicePushTokenAsync();
  return typeof token.data === 'string' ? token.data : null;
}

export function addMessengerPushTokenListener(
  listener: (token: string) => void,
): { remove: () => void } {
  return Notifications.addPushTokenListener(token => {
    if (typeof token.data === 'string' && Platform.OS === 'android') listener(token.data);
  });
}
