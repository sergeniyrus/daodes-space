import * as Notifications from 'expo-notifications';
import * as TaskManager from 'expo-task-manager';
import { AppState, Platform } from 'react-native';
import { DaodesCallUi } from '../modules/daodes-call-ui/src';

const BACKGROUND_MESSAGE_TASK = 'daodes-deschat-message-push-v1';
const MESSAGE_CHANNEL = 'messages';
const CALL_FALLBACK_CHANNEL = 'calls_fallback_v1';

type MessengerPushData = {
  event?: string;
  chat_id?: string;
  message_id?: string;
  sender_id?: string;
  call_id?: string;
  call_type?: 'audio' | 'video';
  caller_name?: string;
};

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

TaskManager.defineTask<Notifications.NotificationTaskPayload>(
  BACKGROUND_MESSAGE_TASK,
  async ({ data, error }) => {
    if (error || !data || typeof data !== 'object') return;

    const payload = readMessengerPushData(data);
    if (!payload || !payload.chat_id) return;

    if ((payload.event === 'call.answered' || payload.event === 'call.ended') && payload.call_id) {
      DaodesCallUi.stopRingtone();
      DaodesCallUi.stopRingback();
      DaodesCallUi.dismissIncomingCall(payload.call_id);
      return;
    }

    if (payload.event === 'call.incoming' && payload.call_id && (payload.call_type === 'audio' || payload.call_type === 'video')) {
      if (AppState.currentState === 'active') return;
      const video = payload.call_type === 'video';
      try {
        DaodesCallUi.ensureCallChannel();
        const shown = DaodesCallUi.showIncomingCall(
          payload.call_id,
          payload.chat_id,
          payload.call_type,
          payload.caller_name || 'Контакт DESChat',
        );
        if (shown) return;
      } catch {
        // Fall back to an ordinary notification if native call UI is unavailable.
      }
      await Notifications.scheduleNotificationAsync({
        content: {
          title: video ? 'Входящий видеозвонок' : 'Входящий аудиозвонок',
          body: `${payload.caller_name || 'Контакт DESChat'} звонит вам в DAODES DESChat`,
          data: {
            event: payload.event,
            chat_id: payload.chat_id,
            call_id: payload.call_id,
            call_type: payload.call_type,
          },
          sound: 'default',
          priority: Notifications.AndroidNotificationPriority.MAX,
        },
        trigger: { channelId: CALL_FALLBACK_CHANNEL },
      });
      return;
    }

    if (payload.event !== 'message.created' || !payload.message_id) return;

    await Notifications.scheduleNotificationAsync({
      content: {
        title: 'DAODES DESChat',
        body: 'Новое зашифрованное сообщение',
        data: {
          event: payload.event,
          chat_id: payload.chat_id,
          message_id: payload.message_id,
        },
        sound: true,
      },
      trigger: null,
    });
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

  DaodesCallUi.ensureCallChannel();
  await Notifications.setNotificationChannelAsync(CALL_FALLBACK_CHANNEL, {
    name: 'Звонки DESChat · резервный звук',
    importance: Notifications.AndroidImportance.MAX,
    vibrationPattern: [0, 300, 150, 300, 150, 500],
    sound: 'default',
  });

  const existing = await Notifications.getPermissionsAsync();
  const permission = existing.granted
    ? existing
    : await Notifications.requestPermissionsAsync();
  if (!permission.granted) return null;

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
