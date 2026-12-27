import { requireNativeModule } from 'expo-modules-core';
import { Platform } from 'react-native';

type NativeCallUi = {
  ensureCallChannel(): boolean;
  showIncomingCall(callId: string, chatId: string, callType: 'audio' | 'video', callerName: string): boolean;
  dismissIncomingCall(callId: string): boolean;
  startRingtone(): boolean;
  stopRingtone(): boolean;
  startRingback(): boolean;
  stopRingback(): boolean;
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
  showIncomingCall(callId: string, chatId: string, callType: 'audio' | 'video', callerName: string): boolean {
    return nativeModule?.showIncomingCall(callId, chatId, callType, callerName) ?? false;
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
  startRingback(): boolean {
    return nativeModule?.startRingback() ?? false;
  },
  stopRingback(): boolean {
    return nativeModule?.stopRingback() ?? false;
  },
  canUseFullScreenIntent(): boolean {
    return nativeModule?.canUseFullScreenIntent() ?? false;
  },
  openFullScreenIntentSettings(): boolean {
    return nativeModule?.openFullScreenIntentSettings() ?? false;
  },
};
