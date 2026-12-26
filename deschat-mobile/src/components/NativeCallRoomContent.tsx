import React, { useState } from 'react';
import { Alert, PermissionsAndroid, Platform, Pressable, ScrollView, Text, View } from 'react-native';
import { VideoTrack, isTrackReference, useRoomContext, useTracks } from '@livekit/react-native';
import { Track } from 'livekit-client';
import { captureCallEngineeringEvent } from '../posthog';

type NativeCallStyles = Record<string, any>;

export function NativeCallRoomContent({
  onLeave,
  styles,
}: {
  onLeave: () => void;
  styles: NativeCallStyles;
}) {
  const room = useRoomContext();
  const tracks = useTracks([Track.Source.Camera, Track.Source.ScreenShare]);
  const [micEnabled, setMicEnabled] = useState(true);
  const [cameraEnabled, setCameraEnabled] = useState(false);
  const [screenShareEnabled, setScreenShareEnabled] = useState(false);

  const toggleMic = async () => {
    const next = !micEnabled;
    try {
      await room.localParticipant.setMicrophoneEnabled(next);
      captureCallEngineeringEvent(next ? 'media_enabled' : 'media_disabled', 'livekit', 'group', { role: 'participant', media: 'microphone', enabled: next });
      setMicEnabled(next);
    } catch (exception) {
      captureCallEngineeringEvent('media_failed', 'livekit', 'group', { role: 'participant', media: 'microphone', reason: 'media_device_error' });
      Alert.alert('Микрофон', exception instanceof Error ? exception.message : 'Не удалось изменить состояние микрофона.');
    }
  };

  const toggleCamera = async () => {
    const next = !cameraEnabled;
    try {
      if (next && Platform.OS === 'android') {
        const permission = await PermissionsAndroid.request(PermissionsAndroid.PERMISSIONS.CAMERA);
        if (permission !== PermissionsAndroid.RESULTS.GRANTED) {
          captureCallEngineeringEvent('media_failed', 'livekit', 'group', { role: 'participant', media: 'camera', reason: 'permission_denied' });
          Alert.alert('Камера', 'Разрешите доступ к камере в настройках DESChat, чтобы включить видео.');
          return;
        }
      }
      await room.localParticipant.setCameraEnabled(next);
      captureCallEngineeringEvent(next ? 'media_enabled' : 'media_disabled', 'livekit', 'group', { role: 'participant', media: 'camera', enabled: next });
      setCameraEnabled(next);
    } catch (exception) {
      captureCallEngineeringEvent('media_failed', 'livekit', 'group', { role: 'participant', media: 'camera', reason: 'media_device_error' });
      Alert.alert('Камера', exception instanceof Error ? exception.message : 'Не удалось изменить состояние камеры.');
    }
  };

  const toggleScreenShare = async () => {
    if (Platform.OS !== 'android') return;
    try {
      const next = !screenShareEnabled;
      await room.localParticipant.setScreenShareEnabled(next);
      captureCallEngineeringEvent(next ? 'media_enabled' : 'media_disabled', 'livekit', 'group', { role: 'participant', media: 'screen_share', enabled: next });
      setScreenShareEnabled(next);
    } catch (exception) {
      captureCallEngineeringEvent('media_failed', 'livekit', 'group', { role: 'participant', media: 'screen_share', reason: 'media_device_error' });
      Alert.alert('Демонстрация экрана', exception instanceof Error ? exception.message : 'Не удалось включить демонстрацию экрана.');
    }
  };

  const leave = async () => {
    try {
      await room.disconnect();
    } finally {
      onLeave();
    }
  };

  return (
    <View style={styles.callContent}>
      <ScrollView contentContainerStyle={styles.callTracks}>
        {tracks.map((track, index) => isTrackReference(track) ? (
          <VideoTrack key={track.participant.sid + '-' + index} trackRef={track} style={styles.callVideo} />
        ) : (
          <View key={'placeholder-' + index} style={styles.callPlaceholder}>
            <Text style={styles.muted}>Ожидаем видео участников…</Text>
          </View>
        ))}
        {!tracks.length ? <Text style={styles.muted}>Вы подключены. Ожидаем участников…</Text> : null}
      </ScrollView>
      <View style={styles.callControls}>
        <Pressable style={styles.callControl} onPress={() => { void toggleMic(); }}>
          <Text style={styles.callControlText}>{micEnabled ? 'Микрофон выкл.' : 'Микрофон вкл.'}</Text>
        </Pressable>
        <Pressable style={styles.callControl} onPress={() => { void toggleCamera(); }}>
          <Text style={styles.callControlText}>{cameraEnabled ? 'Камера выкл.' : 'Камера вкл.'}</Text>
        </Pressable>
        {Platform.OS === 'android' ? (
          <Pressable style={styles.callControl} onPress={() => { void toggleScreenShare(); }}>
            <Text style={styles.callControlText}>{screenShareEnabled ? 'Остановить экран' : 'Поделиться экраном'}</Text>
          </Pressable>
        ) : null}
        <Pressable style={styles.callHangup} onPress={() => { void leave(); }}>
          <Text style={styles.callHangupText}>Завершить</Text>
        </Pressable>
      </View>
    </View>
  );
}
