import React, { useCallback, useEffect, useRef, useState } from 'react';
import Svg, { Path } from 'react-native-svg';
import { useAudioPlayer } from 'expo-audio';
import {
  ActivityIndicator,
  Alert,
  Modal,
  PermissionsAndroid,
  Platform,
  Pressable,
  SafeAreaView,
  Text,
  View,
} from 'react-native';
import { AudioSession } from '@livekit/react-native';
import {
  RTCPeerConnection,
  RTCIceCandidate,
  RTCSessionDescription,
  RTCView,
  mediaDevices,
  type MediaStream,
} from '@livekit/react-native-webrtc';
import {
  getActiveChatCall,
  getChatCallIceServers,
  getChatCallSignals,
  sendChatCallSignal,
  startChatCall,
  type ChatCall,
} from '../api';
import { decryptCallSignal, encryptCallSignal } from '../call-signaling';
import { posthog } from '../posthog';
import { DaodesCallUi } from '../../modules/daodes-call-ui/src';

type Props = {
  token: string;
  chatId: number;
  peerName: string;
  chatKey: Uint8Array;
  visible: boolean;
  onClose: () => void;
  incomingCallAction?: { callId: number; action: 'answer' | 'reject' } | null;
  onIncomingCallActionHandled?: () => void;
};

type SignalPayload = Record<string, unknown>;

type CallIconName = 'phone' | 'phone-off' | 'mic' | 'mic-off' | 'speaker' | 'phone-device' | 'bluetooth' | 'headset' | 'camera' | 'camera-off' | 'flip-camera' | 'screen-share' | 'hangup';

const CALL_ICON_PATHS: Record<CallIconName, string[]> = {
  phone: ['M6.62 10.79a15.05 15.05 0 006.59 6.59l2.2-2.2a1 1 0 011.01-.24c1.12.37 2.33.56 3.58.56.55 0 1 .45 1 1V20c0 .55-.45 1-1 1C10.61 21 3 13.39 3 4c0-.55.45-1 1-1h3.5c.55 0 1 .45 1 1 0 1.25.2 2.46.56 3.58.11.35.03.74-.25 1.01l-2.19 2.2z'],
  'phone-off': ['M6.62 10.79a15.05 15.05 0 006.59 6.59l2.2-2.2a1 1 0 011.01-.24c1.12.37 2.33.56 3.58.56.55 0 1 .45 1 1V20c0 .55-.45 1-1 1C10.61 21 3 13.39 3 4c0-.55.45-1 1-1h3.5c.55 0 1 .45 1 1 0 1.25.2 2.46.56 3.58.11.35.03.74-.25 1.01l-2.19 2.2z', 'M4 4l16 16'],
  mic: ['M12 2a3 3 0 00-3 3v6a3 3 0 006 0V5a3 3 0 00-3-3z', 'M19 10v1a7 7 0 01-14 0v-1', 'M12 18v4', 'M8 22h8'],
  'mic-off': ['M9 9v2a3 3 0 005.12 2.12', 'M15 9V5a3 3 0 00-5.83-1', 'M19 10v1a7 7 0 01-11.95 5.05', 'M12 18v4', 'M8 22h8', 'M3 3l18 18'],
  speaker: ['M3 9v6h4l5 4V5L7 9H3z', 'M16 9a5 5 0 010 6', 'M18.5 5.5a9 9 0 010 13'],
  'phone-device': ['M7 2h10a2 2 0 012 2v16a2 2 0 01-2 2H7a2 2 0 01-2-2V4a2 2 0 012-2z', 'M10 18h4'],
  bluetooth: ['M7 7l10 10-5 5V2l5 5L7 17'],
  headset: ['M3 14v-3a9 9 0 0118 0v3', 'M3 14h4v7H5a2 2 0 01-2-2v-5z', 'M17 14h4v5a2 2 0 01-2 2h-2z'],
  camera: ['M3 7h3l2-2h8l2 2h3v12H3z', 'M12 10a3.5 3.5 0 100 7 3.5 3.5 0 000-7z'],
  'camera-off': ['M3 7h3l2-2h8l2 2h3v12H3z', 'M12 10a3.5 3.5 0 100 7 3.5 3.5 0 000-7z', 'M3 3l18 18'],
  'flip-camera': ['M4 7h3l2-2h6l2 2h3v10h-3l-2 2H9l-2-2H4z', 'M7 3L4 6l3 3', 'M17 21l3-3-3-3'],
  'screen-share': ['M3 4h18v13H3z', 'M12 21v-9', 'M8.5 15.5L12 12l3.5 3.5'],
  hangup: ['M12 9c-1.6 0-3.15.25-4.6.72v3.1c0 .39-.23.74-.56.9-.98.49-1.87 1.12-2.66 1.85-.18.18-.43.28-.7.28-.27 0-.52-.11-.71-.29L.29 11.46A.996.996 0 010 10.75c0-.27.11-.52.29-.71C3.33 7.23 7.45 5.5 12 5.5s8.67 1.73 11.71 4.54c.18.18.29.43.29.71 0 .27-.11.52-.29.71l-2.71 2.71c-.19.19-.44.29-.71.29-.27 0-.52-.1-.7-.28-.79-.73-1.68-1.36-2.66-1.85a1 1 0 01-.56-.9v-3.1C15.15 9.25 13.6 9 12 9z'],
};

function CallIcon({ name, size = 24, color = '#ffffff' }: { name: CallIconName; size?: number; color?: string }) {
  const filled = name === 'phone' || name === 'hangup';
  return (
    <Svg width={size} height={size} viewBox="0 0 24 24">
      {CALL_ICON_PATHS[name].map((path, index) => (
        <Path key={index} d={path} fill={filled && index === 0 ? color : 'none'} stroke={filled && index === 0 ? 'none' : color} strokeWidth={2} strokeLinecap="round" strokeLinejoin="round" />
      ))}
    </Svg>
  );
}

const styles = {
  overlay: { flex: 1, backgroundColor: '#080d18' },
  panel: { flex: 1, backgroundColor: '#080d18', paddingHorizontal: 22, paddingTop: 22, paddingBottom: 18, justifyContent: 'space-between' as const },
  brand: { color: '#8198b8', fontSize: 12, letterSpacing: 2, textAlign: 'center' as const, fontWeight: '700' as const },
  title: { color: '#ffffff', fontSize: 25, fontWeight: '700' as const, textAlign: 'center' as const, marginTop: 24 },
  status: { color: '#b8c5d9', fontSize: 14, textAlign: 'center' as const, marginTop: 8 },
  media: { flex: 1, minHeight: 180, justifyContent: 'center' as const, marginVertical: 18, position: 'relative' as const },
  video: { width: '100%' as const, height: '100%' as const, minHeight: 220, backgroundColor: '#05080e', borderRadius: 24 },
  localVideo: { width: 94, height: 132, position: 'absolute' as const, right: 10, top: 10, zIndex: 2, backgroundColor: '#05080e', borderRadius: 14, borderWidth: 1, borderColor: '#64748b' },
  avatar: { width: 148, height: 148, borderRadius: 74, alignSelf: 'center' as const, alignItems: 'center' as const, justifyContent: 'center' as const, backgroundColor: '#1d4778', borderWidth: 4, borderColor: '#315f91' },
  avatarText: { color: '#ffffff', fontSize: 58, fontWeight: '600' as const },
  row: { flexDirection: 'row' as const, flexWrap: 'wrap' as const, justifyContent: 'center' as const, gap: 12 },
  button: { backgroundColor: '#2456a6', borderRadius: 18, paddingVertical: 16, paddingHorizontal: 20, alignItems: 'center' as const, flexGrow: 1 },
  mutedButton: { backgroundColor: '#263247', borderRadius: 18, paddingVertical: 16, paddingHorizontal: 20, alignItems: 'center' as const, flexGrow: 1 },
  dangerButton: { backgroundColor: '#c43d4d', borderRadius: 18, paddingVertical: 16, paddingHorizontal: 20, alignItems: 'center' as const, flexGrow: 1 },
  buttonText: { color: '#ffffff', fontWeight: '700' as const, fontSize: 15 },
  controls: { gap: 18, paddingTop: 10 },
  controlRow: { flexDirection: 'row' as const, flexWrap: 'wrap' as const, justifyContent: 'center' as const, alignItems: 'center' as const, gap: 14 },
  controlItem: { width: 66, alignItems: 'center' as const, gap: 7 },
  controlButton: { width: 54, height: 54, borderRadius: 27, backgroundColor: '#263247', alignItems: 'center' as const, justifyContent: 'center' as const, borderWidth: 1, borderColor: '#3b4b63' },
  controlButtonActive: { backgroundColor: '#315b91', borderColor: '#5e8ecb' },
  controlIcon: { color: '#ffffff', fontSize: 22, fontWeight: '600' as const },
  callActionContent: { alignItems: 'center' as const, justifyContent: 'center' as const, gap: 8 },
  callActionText: { color: '#ffffff', fontWeight: '700' as const, fontSize: 14 },
  controlLabel: { color: '#b8c5d9', fontSize: 10, textAlign: 'center' as const },
  endButton: { alignSelf: 'center' as const, width: 64, height: 64, borderRadius: 32, backgroundColor: '#c43d4d', alignItems: 'center' as const, justifyContent: 'center' as const },
  endButtonText: { color: '#ffffff', fontSize: 27, fontWeight: '700' as const },
  hint: { color: '#7185a2', fontSize: 11, textAlign: 'center' as const, marginTop: 14 },
};

export default function NativeDirectCallScreen({ token, chatId, peerName, chatKey, visible, onClose, incomingCallAction, onIncomingCallActionHandled }: Props) {
  const [call, setCall] = useState<ChatCall | null>(null);
  const [status, setStatus] = useState('Готово к защищённому звонку');
  const [localStream, setLocalStream] = useState<MediaStream | null>(null);
  const [remoteStream, setRemoteStream] = useState<MediaStream | null>(null);
  const [videoCall, setVideoCall] = useState(false);
  const [microphoneEnabled, setMicrophoneEnabled] = useState(true);
  const [cameraEnabled, setCameraEnabled] = useState(true);
  const [screenSharing, setScreenSharing] = useState(false);
  const [screenStream, setScreenStream] = useState<MediaStream | null>(null);
  const [audioOutputs, setAudioOutputs] = useState<string[]>([]);
  const [audioOutput, setAudioOutput] = useState('earpiece');
  const [working, setWorking] = useState(false);
  const [ringing, setRinging] = useState(false);
  const ringtonePlayer = useAudioPlayer('https://daodes.space/sounds/notification.mp3');
  const pauseRingtone = useCallback(() => {
    // Android uses the native DAODES call UI; Expo's player is not active there.
    // The shared player may already be released while React unmounts the call screen.
    if (Platform.OS === 'android') return;
    try {
      ringtonePlayer.pause();
    } catch {
      // Ignore teardown races after Expo Audio has released the shared player.
    }
  }, [ringtonePlayer]);

  const callRef = useRef<ChatCall | null>(null);
  const peerRef = useRef<RTCPeerConnection | null>(null);
  const localRef = useRef<MediaStream | null>(null);
  const screenStreamRef = useRef<MediaStream | null>(null);
  const screenSenderRef = useRef<any>(null);
  const audioSessionStarted = useRef(false);
  const cameraTrackRef = useRef<any>(null);
  const lastSignalId = useRef(0);
  const pollTimer = useRef<ReturnType<typeof setTimeout> | null>(null);
  const connectionRecoveryTimer = useRef<ReturnType<typeof setTimeout> | null>(null);
  const pendingLocalCandidates = useRef<SignalPayload[]>([]);
  const pendingRemoteCandidates = useRef<SignalPayload[]>([]);
  const processingSignals = useRef(false);
  const answering = useRef(false);
  const handledIncomingCallActionId = useRef<number | null>(null);
  const onCloseRef = useRef(onClose);

  useEffect(() => { onCloseRef.current = onClose; }, [onClose]);

  useEffect(() => {
    if (!ringing) {
      DaodesCallUi.stopRingtone();
      DaodesCallUi.stopRingback();
      pauseRingtone();
      return;
    }
    if (Platform.OS === 'android') {
      if (call?.is_caller) {
        DaodesCallUi.startRingback();
      } else {
        DaodesCallUi.startRingtone();
      }
    } else {
      ringtonePlayer.loop = true;
      ringtonePlayer.volume = 0.8;
      ringtonePlayer.play();
    }
    return () => {
      DaodesCallUi.stopRingtone();
      DaodesCallUi.stopRingback();
      pauseRingtone();
    };
  }, [ringing, pauseRingtone, call?.is_caller]);

  const encodeSignal = useCallback((value: SignalPayload): string => {
    return encryptCallSignal(value, chatKey);
  }, [chatKey]);

  const decodeSignal = useCallback((value: string): SignalPayload => {
    return decryptCallSignal(value, chatKey) as SignalPayload;
  }, [chatKey]);

  const closeMedia = useCallback(() => {
    setRinging(false);
    DaodesCallUi.stopRingtone();
    DaodesCallUi.stopRingback();
    pauseRingtone();
    const peer = peerRef.current;
    if (peer) {
      peer.onicecandidate = null;
      peer.ontrack = null;
      peer.onconnectionstatechange = null;
      peer.close();
      peerRef.current = null;
    }
    const screen = screenStreamRef.current;
    if (screen) {
      screen.getTracks().forEach(track => { track.onended = null; track.stop(); });
      screenStreamRef.current = null;
    }
    screenSenderRef.current = null;
    cameraTrackRef.current = null;
    setScreenStream(null);
    setScreenSharing(false);
    const stream = localRef.current;
    if (stream) {
      stream.getTracks().forEach(track => track.stop());
      localRef.current = null;
    }
    setLocalStream(null);
    setRemoteStream(null);
    if (audioSessionStarted.current) {
      audioSessionStarted.current = false;
      void AudioSession.stopAudioSession().catch(() => undefined);
    }
    setAudioOutputs([]);
    setAudioOutput('earpiece');
    if (connectionRecoveryTimer.current) clearTimeout(connectionRecoveryTimer.current);
    connectionRecoveryTimer.current = null;
    pendingLocalCandidates.current = [];
    pendingRemoteCandidates.current = [];
    answering.current = false;
  }, [pauseRingtone]);

  const finish = useCallback((message: string) => {
    setRinging(false);
    if (callRef.current && !callRef.current.is_caller) {
      DaodesCallUi.dismissIncomingCall(String(callRef.current.id));
    }
    closeMedia();
    callRef.current = null;
    setCall(null);
    lastSignalId.current = 0;
    setStatus(message);
    setWorking(false);
    onCloseRef.current();
  }, [closeMedia]);

  const sendSignal = useCallback(async (type: 'answer' | 'ice' | 'reject' | 'end', payload?: SignalPayload) => {
    const active = callRef.current;
    if (!active) return;
    await sendChatCallSignal(token, active.id, type, payload ? encodeSignal(payload) : undefined);
  }, [encodeSignal, token]);

  const flushLocalCandidates = useCallback(async () => {
    const pending = pendingLocalCandidates.current.splice(0);
    for (const candidate of pending) await sendSignal('ice', candidate);
  }, [sendSignal]);

  const createPeer = useCallback(async (withVideo: boolean) => {
    if (Platform.OS === 'android') {
      const permissions = [PermissionsAndroid.PERMISSIONS.RECORD_AUDIO];
      if (withVideo) permissions.push(PermissionsAndroid.PERMISSIONS.CAMERA);
      const result = await PermissionsAndroid.requestMultiple(permissions);
      const denied = permissions.some(permission => result[permission] !== PermissionsAndroid.RESULTS.GRANTED);
      if (denied) throw new Error('Разрешите доступ к микрофону' + (withVideo ? ' и камере.' : '.'));
    }

    await AudioSession.startAudioSession();
    audioSessionStarted.current = true;
    const outputs = (await AudioSession.getAudioOutputs().catch(() => [])) as string[];
    setAudioOutputs(outputs);
    const preferredOutput = outputs.includes('earpiece')
      ? 'earpiece'
      : outputs.includes('headset')
        ? 'headset'
        : outputs.includes('bluetooth')
          ? 'bluetooth'
          : outputs[0] || 'speaker';
    try {
      await AudioSession.selectAudioOutput(preferredOutput);
      setAudioOutput(preferredOutput);
    } catch {
      setAudioOutput('speaker');
    }

    const stream = await mediaDevices.getUserMedia({
      audio: true,
      video: withVideo ? { facingMode: 'user', width: 1280, height: 720, frameRate: 24 } : false,
    });
    localRef.current = stream;
    setLocalStream(stream);
    setVideoCall(withVideo);
    setMicrophoneEnabled(true);
    setCameraEnabled(true);

    let iceServers: RTCIceServer[] = [{ urls: 'stun:stun.l.google.com:19302' }];
    try {
      const configured = await getChatCallIceServers(token, chatId);
      if (configured.ice_servers?.length) iceServers = configured.ice_servers as RTCIceServer[];
    } catch {
      // Public STUN remains a fallback when the configured TURN endpoint is temporarily unavailable.
    }

    const peer = new RTCPeerConnection({ iceServers });
    peerRef.current = peer;
    stream.getTracks().forEach(track => peer.addTrack(track, stream));
    peer.ontrack = event => {
      const trackEvent = event as unknown as { streams?: MediaStream[] };
      const remote = trackEvent.streams?.[0];
      if (remote) setRemoteStream(remote);
    };
    peer.onicecandidate = event => {
      const iceEvent = event as unknown as { candidate?: { toJSON: () => Record<string, unknown> } | null };
      if (!iceEvent.candidate) return;
      const candidate = iceEvent.candidate.toJSON();
      if (!callRef.current) pendingLocalCandidates.current.push(candidate as SignalPayload);
      else void sendSignal('ice', candidate as SignalPayload).catch(error => setStatus(error instanceof Error ? error.message : 'Ошибка ICE.'));
    };
    peer.onconnectionstatechange = () => {
      if (peerRef.current !== peer || !callRef.current) return;
      const state = peer.connectionState;
      if (state === 'connected') {
        setRinging(false);
        if (connectionRecoveryTimer.current) clearTimeout(connectionRecoveryTimer.current);
        connectionRecoveryTimer.current = null;
        setStatus('Защищённое соединение установлено');
      } else if (state === 'connecting') {
        setStatus('Устанавливаем соединение…');
      } else if (state === 'failed') {
        setStatus('Не удалось установить соединение. Проверяем сеть и TURN/STUN…');
        void sendSignal('end').catch(() => undefined).finally(() => finish('Не удалось установить соединение'));
      } else if (state === 'disconnected') {
        setStatus('Связь прервана. Пытаемся восстановить…');
        if (connectionRecoveryTimer.current) clearTimeout(connectionRecoveryTimer.current);
        connectionRecoveryTimer.current = setTimeout(() => {
          if (peerRef.current === peer && peer.connectionState !== 'connected') {
            void sendSignal('end').catch(() => undefined).finally(() => finish('Соединение потеряно'));
          }
        }, 10000);
      }
    };
    return peer;
  }, [chatId, finish, sendSignal, token]);

  const processSignals = useCallback(async () => {
    const active = callRef.current;
    const peer = peerRef.current;
    if (!active || !peer || processingSignals.current) return;
    processingSignals.current = true;
    try {
      const response = await getChatCallSignals(token, active.id, lastSignalId.current);
      for (const signal of response.signals || []) {
        lastSignalId.current = Math.max(lastSignalId.current, Number(signal.id));
        if (signal.signal_type === 'end' || signal.signal_type === 'reject') {
          finish(signal.signal_type === 'reject' ? 'Звонок отклонён' : 'Звонок завершён');
          return;
        }
        if (!signal.encrypted_payload) continue;
        const payload = decodeSignal(signal.encrypted_payload);
        if (signal.signal_type === 'offer') {
          await peer.setRemoteDescription(new RTCSessionDescription(payload as never));
          for (const candidate of pendingRemoteCandidates.current.splice(0)) {
            await peer.addIceCandidate(new RTCIceCandidate(candidate as never));
          }
          if (!answering.current) {
            answering.current = true;
            const answer = await peer.createAnswer();
            await peer.setLocalDescription(answer);
            if (peer.localDescription) await sendSignal('answer', peer.localDescription.toJSON() as unknown as SignalPayload);
            await flushLocalCandidates();
            setStatus('Соединение устанавливается…');
          }
        } else if (signal.signal_type === 'answer') {
          setRinging(false);
          await peer.setRemoteDescription(new RTCSessionDescription(payload as never));
          for (const candidate of pendingRemoteCandidates.current.splice(0)) {
            await peer.addIceCandidate(new RTCIceCandidate(candidate as never));
          }
          await flushLocalCandidates();
          setStatus('Соединение установлено');
        } else if (signal.signal_type === 'ice') {
          const candidate = payload as SignalPayload;
          if (!peer.remoteDescription) pendingRemoteCandidates.current.push(candidate as SignalPayload);
          else {
            try { await peer.addIceCandidate(new RTCIceCandidate(candidate as never)); } catch { /* stale ICE candidate */ }
          }
        }
      }
      if (['ended', 'rejected', 'missed', 'cancelled'].includes(response.status)) finish('Звонок завершён');
    } catch (error) {
      setStatus(error instanceof Error ? error.message : 'Ошибка обработки сигнала звонка.');
    } finally {
      processingSignals.current = false;
    }
  }, [decodeSignal, finish, flushLocalCandidates, sendSignal, token]);

  const start = useCallback(async (type: 'audio' | 'video') => {
    if (callRef.current || working) return;
    setWorking(true);
    setStatus('Запрашиваем доступ к микрофону и камере…');
    try {
      const peer = await createPeer(type === 'video');
      const offer = await peer.createOffer();
      await peer.setLocalDescription(offer);
      if (!peer.localDescription) throw new Error('Не удалось создать offer звонка.');
      const result = await startChatCall(token, chatId, type, encodeSignal(peer.localDescription.toJSON() as unknown as SignalPayload));
      const active = { ...result.call, is_caller: true };
      callRef.current = active;
      setCall(active);
      posthog?.capture('call_started', { call_kind: 'direct', call_type: type });
      setRinging(true);
      setStatus('Вызываем собеседника…');
      await flushLocalCandidates();
    } catch (error) {
      setRinging(false);
      if (callRef.current) {
        await sendSignal('end').catch(() => undefined);
        callRef.current = null;
        setCall(null);
        lastSignalId.current = 0;
      }
      closeMedia();
      setStatus(error instanceof Error ? error.message : 'Не удалось начать звонок.');
      Alert.alert('DESChat', error instanceof Error ? error.message : 'Не удалось начать звонок.');
    } finally {
      setWorking(false);
    }
  }, [chatId, closeMedia, createPeer, encodeSignal, flushLocalCandidates, sendSignal, token, working]);

  const accept = useCallback(async () => {
    const active = callRef.current;
    if (!active || active.is_caller || working) return;
    setRinging(false);
    DaodesCallUi.dismissIncomingCall(String(active.id));
    setWorking(true);
    try {
      await createPeer(active.call_type === 'video');
      posthog?.capture('call_joined', { call_kind: 'direct', call_type: active.call_type });
      setStatus('Принимаем защищённый звонок…');
      await processSignals();
    } catch (error) {
      setStatus(error instanceof Error ? error.message : 'Не удалось принять звонок.');
      await sendSignal('reject').catch(() => undefined);
      finish('Не удалось принять звонок');
    } finally {
      setWorking(false);
    }
  }, [createPeer, finish, processSignals, sendSignal, working]);

  const end = useCallback(async (reject = false) => {
    if (callRef.current) await sendSignal(reject ? 'reject' : 'end').catch(() => undefined);
    finish(reject ? 'Вызов отклонён' : 'Звонок завершён');
  }, [finish, sendSignal]);

  useEffect(() => {
    if (!incomingCallAction || !call || call.id !== incomingCallAction.callId) return;
    if (handledIncomingCallActionId.current === call.id) return;
    handledIncomingCallActionId.current = call.id;
    onIncomingCallActionHandled?.();
    if (incomingCallAction.action === 'answer') void accept();
    else void end(true);
  }, [incomingCallAction, call, accept, end, onIncomingCallActionHandled]);

  useEffect(() => {
    let active = true;
    const poll = async () => {
      if (!active) return;
      try {
        const response = await getActiveChatCall(token, chatId);
        if (response.call && !callRef.current) {
          if (!response.call.is_caller && response.call.status === 'ringing') {
            callRef.current = response.call;
            setCall(response.call);
            setRinging(true);
            setVideoCall(response.call.call_type === 'video');
            setStatus(response.call.call_type === 'video' ? 'Входящий видеозвонок' : 'Входящий аудиозвонок');
          }
        }
        if (callRef.current && !callRef.current.is_caller && !peerRef.current && response.call?.status === 'accepted') {
          finish('Звонок принят на другом устройстве');
        } else if (callRef.current && peerRef.current) {
          await processSignals();
        } else if (!response.call && callRef.current && !peerRef.current) {
          finish('Звонок не состоялся');
        } else if (!response.call && callRef.current && peerRef.current) {
          await processSignals();
        }
      } catch {
        // Retry on the next polling tick; transient network errors must not terminate the call.
      }
      if (active) pollTimer.current = setTimeout(poll, 2500);
    };
    void poll();
    return () => {
      active = false;
      if (pollTimer.current) clearTimeout(pollTimer.current);
      const activeCall = callRef.current;
      if (activeCall && (activeCall.is_caller || peerRef.current)) {
        void sendChatCallSignal(token, activeCall.id, 'end').catch(() => undefined);
      }
      closeMedia();
      callRef.current = null;
    };
  }, [chatId, closeMedia, finish, processSignals, token]);

  const stopScreenShare = useCallback(async () => {
    const sender = screenSenderRef.current;
    const cameraTrack = cameraTrackRef.current;
    if (sender && cameraTrack) {
      try { await sender.replaceTrack(cameraTrack); } catch { /* call may already be closing */ }
    }
    const stream = screenStreamRef.current;
    if (stream) {
      stream.getTracks().forEach(track => { track.onended = null; track.stop(); });
    }
    screenStreamRef.current = null;
    screenSenderRef.current = null;
    cameraTrackRef.current = null;
    setScreenStream(null);
    setScreenSharing(false);
  }, []);

  const startScreenShare = useCallback(async () => {
    if (Platform.OS !== 'android' || !videoCall) return;
    const peer = peerRef.current;
    if (!peer) throw new Error('Сначала установите видеосоединение.');
    const sender = peer.getSenders().find(item => item.track?.kind === 'video');
    if (!sender?.track) throw new Error('Для демонстрации экрана начните видеозвонок с включённой камерой.');
    const stream = await mediaDevices.getDisplayMedia();
    const track = stream.getVideoTracks()[0];
    if (!track) {
      stream.getTracks().forEach(item => item.stop());
      throw new Error('Система не предоставила видеопоток экрана.');
    }
    cameraTrackRef.current = sender.track;
    screenSenderRef.current = sender;
    screenStreamRef.current = stream;
    try {
      await sender.replaceTrack(track);
    } catch (error) {
      screenStreamRef.current = null;
      screenSenderRef.current = null;
      cameraTrackRef.current = null;
      stream.getTracks().forEach(item => { item.onended = null; item.stop(); });
      throw error;
    }
    setScreenStream(stream);
    setScreenSharing(true);
    track.onended = () => { void stopScreenShare(); };
  }, [stopScreenShare, videoCall]);

  const toggleScreenShare = async () => {
    if (screenSharing) {
      await stopScreenShare();
      return;
    }
    try {
      await startScreenShare();
    } catch (exception) {
      setStatus(exception instanceof Error ? exception.message : 'Не удалось начать демонстрацию экрана.');
      Alert.alert('Демонстрация экрана', exception instanceof Error ? exception.message : 'Не удалось начать демонстрацию экрана.');
    }
  };

  const toggleMicrophone = () => {
    const tracks = localRef.current?.getAudioTracks() || [];
    if (!tracks.length) return;
    const enabled = !tracks[0].enabled;
    tracks.forEach(track => { track.enabled = enabled; });
    setMicrophoneEnabled(enabled);
  };

  const toggleCamera = () => {
    const tracks = localRef.current?.getVideoTracks() || [];
    if (!tracks.length) return;
    const enabled = !tracks[0].enabled;
    tracks.forEach(track => { track.enabled = enabled; });
    setCameraEnabled(enabled);
  };

  const cycleAudioOutput = useCallback(async () => {
    if (Platform.OS === 'ios') {
      try {
        await AudioSession.showAudioRoutePicker();
      } catch {
        setStatus('Не удалось открыть выбор аудиоустройства.');
      }
      return;
    }
    const outputs = (await AudioSession.getAudioOutputs().catch(() => audioOutputs)) as string[];
    setAudioOutputs(outputs);
    const order = ['earpiece', 'speaker', 'bluetooth', 'headset'];
    const available = order.filter(output => outputs.includes(output));
    if (available.length < 2) {
      setStatus('Другие аудиоустройства не обнаружены.');
      return;
    }
    const currentIndex = available.indexOf(audioOutput);
    const next = available[(currentIndex + 1) % available.length];
    try {
      await AudioSession.selectAudioOutput(next);
      setAudioOutput(next);
    } catch {
      setStatus('Не удалось переключить аудиоустройство.');
    }
  }, [audioOutput, audioOutputs]);

  const flipCamera = () => {
    const track = localRef.current?.getVideoTracks()[0] as unknown as { _switchCamera?: () => void } | undefined;
    if (track?._switchCamera) track._switchCamera();
    else setStatus('Переключение камеры недоступно на этом устройстве.');
  };

  const incoming = Boolean(call && !call.is_caller);
  const modalVisible = visible || Boolean(call);
  const routeLabel = audioOutput === 'speaker'
    ? 'Динамик'
    : audioOutput === 'bluetooth'
      ? 'Bluetooth'
      : audioOutput === 'headset'
        ? 'Гарнитура'
        : 'Телефон';

  return (
    <Modal visible={modalVisible} animationType="fade" onRequestClose={() => { void end(false); }}>
      <SafeAreaView style={styles.overlay}>
        <View style={styles.panel}>
          <View>
            <Text style={styles.brand}>DAODES  ·  DESCHAT</Text>
            <Text style={styles.title}>
              {incoming
                ? (videoCall ? 'Входящий видеозвонок' : 'Входящий аудиозвонок')
                : videoCall ? 'Видеозвонок' : 'Аудиозвонок'}
            </Text>
            <Text style={styles.status}>{peerName} · {status}</Text>
          </View>

          <View style={styles.media}>
            {remoteStream && videoCall
              ? <RTCView streamURL={remoteStream.toURL()} style={styles.video} objectFit="cover" />
              : !screenStream
                ? <View style={styles.avatar}><Text style={styles.avatarText}>{peerName.trim().charAt(0).toUpperCase() || 'D'}</Text></View>
                : null}
            {screenStream
              ? <RTCView streamURL={screenStream.toURL()} style={styles.localVideo} objectFit="contain" />
              : localStream && videoCall
                ? <RTCView streamURL={localStream.toURL()} style={styles.localVideo} objectFit="cover" mirror />
                : null}
          </View>

          {working ? <ActivityIndicator color="#8db7ff" size="large" /> : null}

          {!call ? (
            <View style={styles.row}>
              <Pressable style={styles.button} onPress={() => { void start('audio'); }} disabled={working}>
                <Text style={styles.buttonText}>Аудиозвонок</Text>
              </Pressable>
              <Pressable style={styles.button} onPress={() => { void start('video'); }} disabled={working}>
                <Text style={styles.buttonText}>Видеозвонок</Text>
              </Pressable>
              <Pressable style={styles.mutedButton} onPress={onClose}>
                <Text style={styles.buttonText}>Закрыть</Text>
              </Pressable>
            </View>
          ) : incoming && !peerRef.current ? (
            <View style={styles.row}>
              <Pressable style={[styles.dangerButton, { flexGrow: 1 }]} onPress={() => { void end(true); }} disabled={working}>
                <View style={styles.callActionContent}><CallIcon name="phone-off" size={28} /><Text style={styles.callActionText}>Отклонить</Text></View>
              </Pressable>
              <Pressable style={[styles.button, { flexGrow: 1, backgroundColor: '#229d69' }]} onPress={() => { void accept(); }} disabled={working}>
                <View style={styles.callActionContent}><CallIcon name="phone" size={28} /><Text style={styles.callActionText}>Ответить</Text></View>
              </Pressable>
            </View>
          ) : (
            <View style={styles.controls}>
              <View style={styles.controlRow}>
                <View style={styles.controlItem}>
                  <Pressable style={[styles.controlButton, !microphoneEnabled ? styles.controlButtonActive : null]} onPress={toggleMicrophone}>
                    <CallIcon name={microphoneEnabled ? 'mic' : 'mic-off'} />
                  </Pressable>
                  <Text style={styles.controlLabel}>{microphoneEnabled ? 'Микрофон' : 'Без звука'}</Text>
                </View>
                <View style={styles.controlItem}>
                  <Pressable style={[styles.controlButton, audioOutput === 'speaker' ? styles.controlButtonActive : null]} onPress={() => { void cycleAudioOutput(); }}>
                    <CallIcon name={audioOutput === 'speaker' ? 'speaker' : audioOutput === 'bluetooth' ? 'bluetooth' : audioOutput === 'headset' ? 'headset' : 'phone-device'} />
                  </Pressable>
                  <Text style={styles.controlLabel}>{routeLabel}</Text>
                </View>
                {videoCall ? (
                  <View style={styles.controlItem}>
                    <Pressable style={[styles.controlButton, !cameraEnabled ? styles.controlButtonActive : null]} onPress={toggleCamera}>
                      <CallIcon name={cameraEnabled ? 'camera' : 'camera-off'} />
                    </Pressable>
                    <Text style={styles.controlLabel}>{cameraEnabled ? 'Камера' : 'Камера выкл.'}</Text>
                  </View>
                ) : null}
                {videoCall ? (
                  <View style={styles.controlItem}>
                    <Pressable style={styles.controlButton} onPress={flipCamera}>
                      <CallIcon name="flip-camera" />
                    </Pressable>
                    <Text style={styles.controlLabel}>Переключить камеру</Text>
                  </View>
                ) : null}
                {Platform.OS === 'android' && videoCall ? (
                  <View style={styles.controlItem}>
                    <Pressable style={[styles.controlButton, screenSharing ? styles.controlButtonActive : null]} onPress={() => { void toggleScreenShare(); }}>
                      <CallIcon name="screen-share" />
                    </Pressable>
                    <Text style={styles.controlLabel}>{screenSharing ? 'Экран вкл.' : 'Экран'}</Text>
                  </View>
                ) : null}
              </View>
              <Pressable style={styles.endButton} onPress={() => { void end(false); }}>
                <CallIcon name="hangup" size={30} />
              </Pressable>
            </View>
          )}
          <Text style={styles.hint}>Сигналы звонка защищены ключом текущего диалога.</Text>
        </View>
      </SafeAreaView>
    </Modal>
  );
}
