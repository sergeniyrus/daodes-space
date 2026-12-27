import { requireNativeModule } from 'expo-modules-core';
import { Platform } from 'react-native';

type NativeCallUi = {
  ensureCallChannel(): boolean;
  showIncomingCall(callId: string, chatId: string, callType: 'audio' | 'video'): boolean;
  dismissIncomingCall(callId: string): boolean;
  startRingtone(): boolean;
  stopRingtone(): boolean;
  canUseFullScreenIntent(): boolean;
  openFullScreenIntentSettings(): boolean;
};

const nativeModule = Platform.OS === 'android'
  ? requireNativeModule<NativeCallUi>('DaodesCallUi')
  : null;

export const DaodesCallUi = {
  ensureCallChannel(): boolean {
    return nativeModule?.ensureCallChannel() ?? false;
  },
  showIncomingCall(callId: string, chatId: string, callType: 'audio' | 'video'): boolean {
    return nativeModule?.showIncomingCall(callId, chatId, callType) ?? false;
  },
  dismissIncomingCall(callId: string): boolean {
    return nativeModule?.dismissIncomingCall(callId) ?? false;
  },
  startRingtone(): boolean {
    return nativeModule?.startRingtone() ?? false;
  },
  stopRingtone(): boolean {
    return nativeModule?.stopRingtone() ?? false;
  },
  canUseFullScreenIntent(): boolean {
    return nativeModule?.canUseFullScreenIntent() ?? false;
  },
  openFullScreenIntentSettings(): boolean {
    return nativeModule?.openFullScreenIntentSettings() ?? false;
  },
};
