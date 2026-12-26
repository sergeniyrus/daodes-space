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
  const [cameraInitiallyEnabled, setCameraInitiallyEnabled] = useState(true);
  const onLeaveRef = useRef(onLeave);
  const onErrorRef = useRef(onError);
  const sharedKey = encodeBase64(chatKey);

  useEffect(() => {
    onLeaveRef.current = onLeave;
    onErrorRef.current = onError;
  }, [onLeave, onError]);

  useEffect(() => {
    let active = true;
    let currentRoom: Room | null = null;
    let keyProvider: InstanceType<typeof RNKeyProvider> | null = null;
    let audioSessionStarted = false;
    let disposed = false;

    const dispose = async () => {
      if (disposed && !currentRoom && !keyProvider && !audioSessionStarted) return;
      disposed = true;

      const roomToClose = currentRoom;
      currentRoom = null;
      if (roomToClose) {
        roomToClose.removeAllListeners();
        await roomToClose.disconnect().catch(() => undefined);
      }

      const providerToDispose = keyProvider;
      keyProvider = null;
      providerToDispose?.dispose();

      if (audioSessionStarted) {
        audioSessionStarted = false;
        await AudioSession.stopAudioSession().catch(() => undefined);
      }
    };

    const disconnected = () => {
      if (active) onLeaveRef.current();
    };

    const connect = async () => {
      try {
        let cameraGranted = true;
        if (Platform.OS === 'android') {
          const permissions = [
            PermissionsAndroid.PERMISSIONS.RECORD_AUDIO,
            PermissionsAndroid.PERMISSIONS.CAMERA,
          ];
          const result = await PermissionsAndroid.requestMultiple(permissions);
          if (!active) {
            await dispose();
            return;
          }

          const microphoneGranted = result[PermissionsAndroid.PERMISSIONS.RECORD_AUDIO] === PermissionsAndroid.RESULTS.GRANTED;
          cameraGranted = result[PermissionsAndroid.PERMISSIONS.CAMERA] === PermissionsAndroid.RESULTS.GRANTED;
          setCameraInitiallyEnabled(cameraGranted);
          if (!microphoneGranted) {
            throw new Error('Для группового звонка разрешите доступ к микрофону в настройках DESChat.');
          }
        }

        await AudioSession.startAudioSession();
        audioSessionStarted = true;
        if (!active) {
          await dispose();
          return;
        }

        const provider = new RNKeyProvider({
          sharedKey: true,
          ratchetSalt: 'LKFrameEncryptionKey',
          ratchetWindowSize: 0,
          failureTolerance: -1,
          keyringSize: 16,
          keySize: 128,
        });
        keyProvider = provider;
        await provider.setSharedKey(sharedKey);
        if (!active) {
          await dispose();
          return;
        }

        const e2eeManager = new RNE2EEManager(provider, false);
        const roomToConnect = new Room({
          adaptiveStream: { pixelDensity: 'screen' },
          encryption: { e2eeManager },
        });
        currentRoom = roomToConnect;
        await roomToConnect.setE2EEEnabled(true);
        if (!active) {
          await dispose();
          return;
        }

        roomToConnect.on(RoomEvent.Disconnected, disconnected);
        setRoom(roomToConnect);
        await roomToConnect.connect(serverUrl, token);
        if (!active) {
          await dispose();
          return;
        }

        await roomToConnect.localParticipant.setMicrophoneEnabled(true);
        if (!active) {
          await dispose();
          return;
        }

        if (cameraGranted) {
          await roomToConnect.localParticipant.setCameraEnabled(true);
          if (!active) {
            await dispose();
            return;
          }
        }
      } catch (exception) {
        await dispose();
        if (active) {
          onErrorRef.current(exception instanceof Error ? localizedError(exception.message) : 'Не удалось подключиться к защищённому звонку.');
          onLeaveRef.current();
        }
      }
    };

    void connect();
    return () => {
      active = false;
      void dispose();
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
        <NativeCallRoomContent onLeave={() => onLeaveRef.current()} styles={styles} initialCameraEnabled={cameraInitiallyEnabled} />
      </LiveKitRoom>
    </View>
  );
}
