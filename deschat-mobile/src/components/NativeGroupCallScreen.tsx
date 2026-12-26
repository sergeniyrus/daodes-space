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
import { captureCallEngineeringEvent } from '../posthog';
import { createStyles } from '../styles';
import type { ThemeColors, ThemePreferences } from '../theme';
import { NativeCallRoomContent } from './NativeCallRoomContent';

function callDurationBucket(durationMs: number): 'lt_5s' | '5_29s' | '30_119s' | '2_9m' | 'gte_10m' {
  if (durationMs < 5000) return 'lt_5s';
  if (durationMs < 30000) return '5_29s';
  if (durationMs < 120000) return '30_119s';
  if (durationMs < 600000) return '2_9m';
  return 'gte_10m';
}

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
    let connectionStage: 'permissions' | 'audio' | 'encryption' | 'connect' | 'microphone' = 'permissions';
    const callStartedAt = Date.now();
    let callConnectedAt = 0;
    let callTerminalSent = false;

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
      if (active) {
        captureCallEngineeringEvent('disconnected', 'livekit', 'group', {
          role: 'participant',
          connectionState: 'disconnected',
          durationBucket: callDurationBucket(Date.now() - (callConnectedAt || callStartedAt)),
        });
        callTerminalSent = true;
        onLeaveRef.current();
      }
    };

    const connect = async () => {
      captureCallEngineeringEvent('attempted', 'livekit', 'group', { role: 'participant' });
      try {
        if (Platform.OS === 'android') {
          const microphonePermission = await PermissionsAndroid.request(PermissionsAndroid.PERMISSIONS.RECORD_AUDIO);
          if (!active) {
            await dispose();
            return;
          }
          if (microphonePermission !== PermissionsAndroid.RESULTS.GRANTED) {
            throw new Error('Для группового звонка разрешите доступ к микрофону в настройках DESChat.');
          }
        }

        connectionStage = 'audio';
        await AudioSession.startAudioSession();
        audioSessionStarted = true;
        if (!active) {
          await dispose();
          return;
        }

        connectionStage = 'encryption';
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

        connectionStage = 'connect';
        roomToConnect.on(RoomEvent.Disconnected, disconnected);
        roomToConnect.on(RoomEvent.Reconnecting, () => {
          if (active) captureCallEngineeringEvent('reconnecting', 'livekit', 'group', { role: 'participant', connectionState: 'reconnecting' });
        });
        roomToConnect.on(RoomEvent.Reconnected, () => {
          if (active) captureCallEngineeringEvent('reconnected', 'livekit', 'group', { role: 'participant', connectionState: 'reconnected' });
        });
        roomToConnect.on(RoomEvent.ConnectionQualityChanged, (_qualityParticipant, quality) => {
          if (!active) return;
          const safeQuality = ['excellent', 'good', 'poor', 'lost'].includes(String(quality))
            ? String(quality) as 'excellent' | 'good' | 'poor' | 'lost'
            : 'unknown';
          captureCallEngineeringEvent('quality_changed', 'livekit', 'group', {
            role: 'participant',
            connectionQuality: safeQuality,
          });
        });
        setRoom(roomToConnect);
        await roomToConnect.connect(serverUrl, token);
        callConnectedAt = Date.now();
        captureCallEngineeringEvent('connected', 'livekit', 'group', { role: 'participant', connectionState: 'connected' });
        if (!active) {
          await dispose();
          return;
        }

        connectionStage = 'microphone';
        await roomToConnect.localParticipant.setMicrophoneEnabled(true);
        if (!active) {
          await dispose();
          return;
        }

      } catch (exception) {
        if (!callTerminalSent) {
          callTerminalSent = true;
          captureCallEngineeringEvent('failed', 'livekit', 'group', {
            role: 'participant',
            reason: connectionStage === 'permissions' ? 'permission_denied'
              : connectionStage === 'connect' ? 'server_error'
                : connectionStage === 'microphone' || connectionStage === 'audio' ? 'media_device_error'
                  : 'encryption_setup_failed',
            connectionState: 'failed',
            durationBucket: callDurationBucket(Date.now() - callStartedAt),
          });
        }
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
        <NativeCallRoomContent onLeave={() => onLeaveRef.current()} styles={styles} />
      </LiveKitRoom>
    </View>
  );
}
