import React, { useEffect, useMemo, useRef, useState } from 'react';
import { ActivityIndicator, PermissionsAndroid, Platform, Text, View } from 'react-native';
import {
  AudioSession,
  LiveKitRoom,
  RNKeyProvider,
  RNE2EEManager,
} from '@livekit/react-native';
import { Room, RoomEvent, Track } from 'livekit-client';
import { encodeBase64 } from '../crypto';
import { localizedError } from '../presentation';
import { createStyles } from '../styles';
import type { ThemeColors, ThemePreferences } from '../theme';
import { NativeCallRoomContent } from './NativeCallRoomContent';

export function NativeGroupCallScreen({
  serverUrl,
  token,
  chatKey,
  onLeave,
  onError,
  themeColors,
  themePreferences,
}: {
  serverUrl: string;
  token: string;
  chatKey: Uint8Array;
  onLeave: () => void;
  onError: (message: string) => void;
  themeColors: ThemeColors;
  themePreferences: ThemePreferences;
}) {
  const colors = themeColors;
  const styles = useMemo(() => createStyles(themeColors, themePreferences), [themeColors, themePreferences]);
  const [room, setRoom] = useState<Room | null>(null);
  const onLeaveRef = useRef(onLeave);
  const onErrorRef = useRef(onError);
  const sharedKey = encodeBase64(chatKey);

  useEffect(() => { onLeaveRef.current = onLeave; }, [onLeave]);
  useEffect(() => { onErrorRef.current = onError; }, [onError]);

  useEffect(() => {
    let active = true;
    let currentRoom: Room | null = null;
    let keyProvider: InstanceType<typeof RNKeyProvider> | null = null;
    const disconnected = () => onLeaveRef.current();

    const connect = async () => {
      try {
        if (Platform.OS === 'android') {
          const permissions = [PermissionsAndroid.PERMISSIONS.RECORD_AUDIO, PermissionsAndroid.PERMISSIONS.CAMERA];
          const granted = await PermissionsAndroid.requestMultiple(permissions);
          const denied = permissions.some(permission => granted[permission] !== PermissionsAndroid.RESULTS.GRANTED);
          if (denied) throw new Error('Для группового звонка разрешите доступ к микрофону и камере в настройках Android.');
        }
        await AudioSession.startAudioSession();
        keyProvider = new RNKeyProvider({
          sharedKey: true,
          ratchetSalt: 'LKFrameEncryptionKey',
          ratchetWindowSize: 0,
          failureTolerance: -1,
          keyringSize: 16,
          keySize: 128,
        });
        await keyProvider.setSharedKey(sharedKey);
        const e2eeManager = new RNE2EEManager(keyProvider, false);
        currentRoom = new Room({
          adaptiveStream: { pixelDensity: 'screen' },
          encryption: { e2eeManager },
        });
        await currentRoom.setE2EEEnabled(true);
        currentRoom.on(RoomEvent.Disconnected, disconnected);
        if (!active) return;
        setRoom(currentRoom);
        await currentRoom.connect(serverUrl, token);
        await currentRoom.localParticipant.setMicrophoneEnabled(true);
        await currentRoom.localParticipant.setCameraEnabled(true);
      } catch (exception) {
        onErrorRef.current(exception instanceof Error ? localizedError(exception.message) : 'Не удалось подключиться к защищённому звонку.');
        onLeaveRef.current();
      }
    };

    void connect();
    return () => {
      active = false;
      currentRoom?.removeAllListeners();
      void currentRoom?.disconnect();
      keyProvider?.dispose();
      void AudioSession.stopAudioSession();
    };
  }, [serverUrl, token, sharedKey]);

  if (!room) {
    return (
      <View style={styles.callScreen}>
        <Text style={styles.callTitle}>Защищённый групповой звонок</Text>
        <Text style={styles.callSubtitle}>Сквозное шифрование · защищённый групповой звонок</Text>
        <View style={styles.callWaiting}>
          <ActivityIndicator color={colors.accent} size="large" />
          <Text style={styles.muted}>Подготавливаем шифрование и подключаемся…</Text>
        </View>
      </View>
    );
  }

  return (
    <View style={styles.callScreen}>
      <Text style={styles.callTitle}>Защищённый групповой звонок</Text>
      <Text style={styles.callSubtitle}>Сквозное шифрование</Text>
      <LiveKitRoom room={room} serverUrl={serverUrl} token={token} connect={false}>
        <NativeCallRoomContent onLeave={onLeave} styles={styles} />
      </LiveKitRoom>
    </View>
  );
}
