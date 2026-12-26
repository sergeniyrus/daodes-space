import React, { useCallback, useEffect, useRef, useState } from 'react';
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
import { captureCallEngineeringEvent, type CallEngineeringType } from '../posthog';

type Props = {
  token: string;
  chatId: number;
  peerName: string;
  chatKey: Uint8Array;
  visible: boolean;
  onClose: () => void;
};

type SignalPayload = Record<string, unknown>;

function callDurationBucket(durationMs: number): 'lt_5s' | '5_29s' | '30_119s' | '2_9m' | 'gte_10m' {
  if (durationMs < 5000) return 'lt_5s';
  if (durationMs < 30000) return '5_29s';
  if (durationMs < 120000) return '30_119s';
  if (durationMs < 600000) return '2_9m';
  return 'gte_10m';
}

const styles = {
  overlay: { flex: 1, backgroundColor: '#080d18', padding: 20, justifyContent: 'center' as const },
  panel: { backgroundColor: '#111b2d', borderRadius: 22, padding: 20, gap: 14 },
  title: { color: '#ffffff', fontSize: 21, fontWeight: '700' as const },
  status: { color: '#b8c5d9', fontSize: 14 },
  video: { width: '100%' as const, height: 250, backgroundColor: '#05080e', borderRadius: 14 },
  localVideo: { width: 104, height: 142, position: 'absolute' as const, right: 12, top: 12, zIndex: 2, backgroundColor: '#05080e', borderRadius: 12 },
  row: { flexDirection: 'row' as const, flexWrap: 'wrap' as const, gap: 10 },
  button: { backgroundColor: '#2456a6', borderRadius: 12, paddingVertical: 13, paddingHorizontal: 15, alignItems: 'center' as const, flexGrow: 1 },
  mutedButton: { backgroundColor: '#263247', borderRadius: 12, paddingVertical: 13, paddingHorizontal: 15, alignItems: 'center' as const, flexGrow: 1 },
  dangerButton: { backgroundColor: '#7c2935', borderRadius: 12, paddingVertical: 13, paddingHorizontal: 15, alignItems: 'center' as const, flexGrow: 1 },
  buttonText: { color: '#ffffff', fontWeight: '700' as const },
  hint: { color: '#7f91ac', fontSize: 12, textAlign: 'center' as const },
};

export default function NativeDirectCallScreen({ token, chatId, peerName, chatKey, visible, onClose }: Props) {
  const [call, setCall] = useState<ChatCall | null>(null);
  const [status, setStatus] = useState('Готово к защищённому звонку');
  const [localStream, setLocalStream] = useState<MediaStream | null>(null);
  const [remoteStream, setRemoteStream] = useState<MediaStream | null>(null);
  const [videoCall, setVideoCall] = useState(false);
  const [microphoneEnabled, setMicrophoneEnabled] = useState(true);
  const [cameraEnabled, setCameraEnabled] = useState(true);
  const [screenSharing, setScreenSharing] = useState(false);
  const [screenStream, setScreenStream] = useState<MediaStream | null>(null);
  const [working, setWorking] = useState(false);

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
  const onCloseRef = useRef(onClose);
  const callStartedAt = useRef(0);
  const callConnectedAt = useRef(0);
  const callTypeForTelemetry = useRef<CallEngineeringType>('audio');
  const callRoleForTelemetry = useRef<'caller' | 'callee'>('caller');
  const terminalEventSent = useRef(false);
  const lastConnectionState = useRef<string>('new');

  useEffect(() => { onCloseRef.current = onClose; }, [onClose]);

  const encodeSignal = useCallback((value: SignalPayload): string => {
    return encryptCallSignal(value, chatKey);
  }, [chatKey]);

  const decodeSignal = useCallback((value: string): SignalPayload => {
    return decryptCallSignal(value, chatKey) as SignalPayload;
  }, [chatKey]);

  const closeMedia = useCallback(() => {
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
    if (connectionRecoveryTimer.current) clearTimeout(connectionRecoveryTimer.current);
    connectionRecoveryTimer.current = null;
    pendingLocalCandidates.current = [];
    pendingRemoteCandidates.current = [];
    answering.current = false;
  }, []);

  const finish = useCallback((message: string, terminal: 'ended' | 'failed' | 'rejected' = 'ended', reason: 'permission_denied' | 'media_device_error' | 'ice_failed' | 'connection_lost' | 'signaling_error' | 'server_error' | 'encryption_setup_failed' | 'user_action' | 'remote_action' | 'unknown' = 'user_action') => {
    if (!terminalEventSent.current) {
      terminalEventSent.current = true;
      const elapsed = Date.now() - (callConnectedAt.current || callStartedAt.current || Date.now());
      captureCallEngineeringEvent(terminal, 'webrtc', callTypeForTelemetry.current, {
        role: callRoleForTelemetry.current,
        reason,
        ...(callStartedAt.current ? { durationBucket: callDurationBucket(elapsed) } : {}),
      });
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
      if (denied) {
        captureCallEngineeringEvent('failed', 'webrtc', withVideo ? 'video' : 'audio', {
          role: callRoleForTelemetry.current,
          reason: 'permission_denied',
        });
        terminalEventSent.current = true;
        throw new Error('Разрешите доступ к микрофону' + (withVideo ? ' и камере.' : '.'));
      }
    }

    await AudioSession.startAudioSession();
    audioSessionStarted.current = true;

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
      if (lastConnectionState.current !== state) {
        lastConnectionState.current = state;
        if (state === 'connecting') {
          captureCallEngineeringEvent('connecting', 'webrtc', callTypeForTelemetry.current, { role: callRoleForTelemetry.current, connectionState: 'connecting' });
        } else if (state === 'connected') {
          callConnectedAt.current = Date.now();
          void (async () => {
            let iceRoute: 'host' | 'srflx' | 'relay' | 'unknown' = 'unknown';
            let rttBucket: 'lt_100ms' | '100_299ms' | '300_999ms' | 'gte_1s' | 'unknown' = 'unknown';
            try {
              const stats = await peer.getStats();
              let selectedPair: any = null;
              stats.forEach((report: any) => {
                if (report.type === 'candidate-pair' && (report as any).state === 'succeeded' && ((report as any).selected || (report as any).nominated)) {
                  selectedPair = report as any;
                }
              });
              if (selectedPair) {
                const rttSeconds = Number(selectedPair.currentRoundTripTime);
                if (Number.isFinite(rttSeconds) && rttSeconds >= 0) {
                  const rttMs = rttSeconds * 1000;
                  rttBucket = rttMs < 100 ? 'lt_100ms' : rttMs < 300 ? '100_299ms' : rttMs < 1000 ? '300_999ms' : 'gte_1s';
                }
                const localCandidate = selectedPair.localCandidateId ? stats.get(selectedPair.localCandidateId) as any : null;
                if (['host', 'srflx', 'relay'].includes(localCandidate?.candidateType)) iceRoute = localCandidate.candidateType;
              }
            } catch {
              // Candidate diagnostics are optional; never interrupt a call.
            }
            captureCallEngineeringEvent('connected', 'webrtc', callTypeForTelemetry.current, {
              role: callRoleForTelemetry.current,
              connectionState: 'connected',
              durationBucket: callDurationBucket(Date.now() - (callStartedAt.current || Date.now())),
              iceRoute,
              rttBucket,
            });
          })();
        } else if (state === 'disconnected') {
          captureCallEngineeringEvent('disconnected', 'webrtc', callTypeForTelemetry.current, { role: callRoleForTelemetry.current, connectionState: 'disconnected' });
        } else if (state === 'failed') {
          captureCallEngineeringEvent('failed', 'webrtc', callTypeForTelemetry.current, { role: callRoleForTelemetry.current, reason: 'ice_failed', connectionState: 'failed' });
          terminalEventSent.current = true;
        }
      }
      if (state === 'connected') {
        if (connectionRecoveryTimer.current) clearTimeout(connectionRecoveryTimer.current);
        connectionRecoveryTimer.current = null;
        setStatus('Защищённое соединение установлено');
      } else if (state === 'connecting') {
        setStatus('Устанавливаем соединение…');
      } else if (state === 'failed') {
        setStatus('Не удалось установить соединение. Проверяем сеть и TURN/STUN…');
        void sendSignal('end').catch(() => undefined).finally(() => finish('Не удалось установить соединение', 'failed', 'ice_failed'));
      } else if (state === 'disconnected') {
        setStatus('Связь прервана. Пытаемся восстановить…');
        if (connectionRecoveryTimer.current) clearTimeout(connectionRecoveryTimer.current);
        connectionRecoveryTimer.current = setTimeout(() => {
          if (peerRef.current === peer && peer.connectionState !== 'connected') {
            captureCallEngineeringEvent('failed', 'webrtc', callTypeForTelemetry.current, {
              role: callRoleForTelemetry.current,
              reason: 'connection_lost',
              connectionState: 'failed',
              durationBucket: callDurationBucket(Date.now() - (callStartedAt.current || Date.now())),
            });
            terminalEventSent.current = true;
            void sendSignal('end').catch(() => undefined).finally(() => finish('Соединение потеряно', 'failed', 'connection_lost'));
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
          finish(
            signal.signal_type === 'reject' ? 'Звонок отклонён' : 'Звонок завершён',
            signal.signal_type === 'reject' ? 'rejected' : 'ended',
            'remote_action',
          );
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
      if (['ended', 'rejected', 'missed'].includes(response.status)) finish('Звонок завершён');
    } catch (error) {
      setStatus(error instanceof Error ? error.message : 'Ошибка обработки сигнала звонка.');
    } finally {
      processingSignals.current = false;
    }
  }, [decodeSignal, finish, flushLocalCandidates, sendSignal, token]);

  const start = useCallback(async (type: 'audio' | 'video') => {
    if (callRef.current || working) return;
    callStartedAt.current = Date.now();
    callConnectedAt.current = 0;
    callTypeForTelemetry.current = type;
    callRoleForTelemetry.current = 'caller';
    terminalEventSent.current = false;
    lastConnectionState.current = 'new';
    captureCallEngineeringEvent('attempted', 'webrtc', type, { role: 'caller' });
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
      setStatus('Вызываем собеседника…');
      await flushLocalCandidates();
    } catch (error) {
      if (callRef.current) {
        await sendSignal('end').catch(() => undefined);
        callRef.current = null;
        setCall(null);
        lastSignalId.current = 0;
      }
      closeMedia();
      if (!terminalEventSent.current) {
        captureCallEngineeringEvent('failed', 'webrtc', type, { role: 'caller', reason: 'media_device_error' });
        terminalEventSent.current = true;
      }
      setStatus(error instanceof Error ? error.message : 'Не удалось начать звонок.');
      Alert.alert('DESChat', error instanceof Error ? error.message : 'Не удалось начать звонок.');
    } finally {
      setWorking(false);
    }
  }, [chatId, closeMedia, createPeer, encodeSignal, flushLocalCandidates, sendSignal, token, working]);

  const accept = useCallback(async () => {
    const active = callRef.current;
    if (!active || active.is_caller || working) return;
    setWorking(true);
    try {
      callStartedAt.current = callStartedAt.current || Date.now();
      callConnectedAt.current = 0;
      callTypeForTelemetry.current = active.call_type;
      callRoleForTelemetry.current = 'callee';
      terminalEventSent.current = false;
      lastConnectionState.current = 'new';
      captureCallEngineeringEvent('connecting', 'webrtc', active.call_type, { role: 'callee' });
      await createPeer(active.call_type === 'video');
      setStatus('Принимаем защищённый звонок…');
      await processSignals();
    } catch (error) {
      if (!terminalEventSent.current) {
        captureCallEngineeringEvent('failed', 'webrtc', active.call_type, { role: 'callee', reason: 'media_device_error' });
        terminalEventSent.current = true;
      }
      setStatus(error instanceof Error ? error.message : 'Не удалось принять звонок.');
      await sendSignal('reject').catch(() => undefined);
      finish('Не удалось принять звонок', 'failed', 'media_device_error');
    } finally {
      setWorking(false);
    }
  }, [createPeer, finish, processSignals, sendSignal, working]);

  const end = useCallback(async (reject = false) => {
    if (callRef.current) await sendSignal(reject ? 'reject' : 'end').catch(() => undefined);
    finish(reject ? 'Вызов отклонён' : 'Звонок завершён', reject ? 'rejected' : 'ended', 'user_action');
  }, [finish, sendSignal]);

  useEffect(() => {
    let active = true;
    const poll = async () => {
      if (!active) return;
      try {
        const response = await getActiveChatCall(token, chatId);
        if (response.call && !callRef.current) {
          if (!response.call.is_caller && response.call.status === 'ringing') {
            callRef.current = response.call;
            callStartedAt.current = Date.now();
            callConnectedAt.current = 0;
            callTypeForTelemetry.current = response.call.call_type;
            callRoleForTelemetry.current = 'callee';
            terminalEventSent.current = false;
            lastConnectionState.current = 'new';
            captureCallEngineeringEvent('incoming', 'webrtc', response.call.call_type, { role: 'callee' });
            setCall(response.call);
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
      captureCallEngineeringEvent('media_disabled', 'webrtc', callTypeForTelemetry.current, { role: callRoleForTelemetry.current, media: 'screen_share', enabled: false });
      return;
    }
    try {
      await startScreenShare();
      captureCallEngineeringEvent('media_enabled', 'webrtc', callTypeForTelemetry.current, { role: callRoleForTelemetry.current, media: 'screen_share', enabled: true });
    } catch (exception) {
      captureCallEngineeringEvent('media_failed', 'webrtc', callTypeForTelemetry.current, { role: callRoleForTelemetry.current, media: 'screen_share', reason: 'media_device_error' });
      setStatus(exception instanceof Error ? exception.message : 'Не удалось начать демонстрацию экрана.');
      Alert.alert('Демонстрация экрана', exception instanceof Error ? exception.message : 'Не удалось начать демонстрацию экрана.');
    }
  };

  const toggleMicrophone = () => {
    const tracks = localRef.current?.getAudioTracks() || [];
    if (!tracks.length) return;
    const enabled = !tracks[0].enabled;
    tracks.forEach(track => { track.enabled = enabled; });
    captureCallEngineeringEvent(enabled ? 'media_enabled' : 'media_disabled', 'webrtc', callTypeForTelemetry.current, { role: callRoleForTelemetry.current, media: 'microphone', enabled });
    setMicrophoneEnabled(enabled);
  };

  const toggleCamera = () => {
    const tracks = localRef.current?.getVideoTracks() || [];
    if (!tracks.length) return;
    const enabled = !tracks[0].enabled;
    tracks.forEach(track => { track.enabled = enabled; });
    captureCallEngineeringEvent(enabled ? 'media_enabled' : 'media_disabled', 'webrtc', callTypeForTelemetry.current, { role: callRoleForTelemetry.current, media: 'camera', enabled });
    setCameraEnabled(enabled);
  };

  const incoming = Boolean(call && !call.is_caller);
  const modalVisible = visible || Boolean(call);

  return (
    <Modal visible={modalVisible} animationType="slide" onRequestClose={() => { void end(false); }}>
      <SafeAreaView style={styles.overlay}>
        <View style={styles.panel}>
          <Text style={styles.title}>{incoming ? (videoCall ? 'Входящий видеозвонок' : 'Входящий аудиозвонок') : videoCall ? 'Видеозвонок' : 'Аудиозвонок'}</Text>
          <Text style={styles.status}>{peerName} · {status}</Text>
          {remoteStream && videoCall ? <RTCView streamURL={remoteStream.toURL()} style={styles.video} objectFit="cover" /> : null}
          {screenStream ? <RTCView streamURL={screenStream.toURL()} style={styles.localVideo} objectFit="cover" /> : localStream && videoCall ? <RTCView streamURL={localStream.toURL()} style={styles.localVideo} objectFit="cover" mirror /> : null}
          {working ? <ActivityIndicator color="#8db7ff" /> : null}
          {!call ? (
            <View style={styles.row}>
              <Pressable style={styles.button} onPress={() => { void start('audio'); }} disabled={working}><Text style={styles.buttonText}>Аудиозвонок</Text></Pressable>
              <Pressable style={styles.button} onPress={() => { void start('video'); }} disabled={working}><Text style={styles.buttonText}>Видеозвонок</Text></Pressable>
              <Pressable style={styles.mutedButton} onPress={onClose}><Text style={styles.buttonText}>Закрыть</Text></Pressable>
            </View>
          ) : incoming && !peerRef.current ? (
            <View style={styles.row}>
              <Pressable style={styles.button} onPress={() => { void accept(); }} disabled={working}><Text style={styles.buttonText}>Принять</Text></Pressable>
              <Pressable style={styles.dangerButton} onPress={() => { void end(true); }} disabled={working}><Text style={styles.buttonText}>Отклонить</Text></Pressable>
            </View>
          ) : (
            <View style={styles.row}>
              <Pressable style={styles.mutedButton} onPress={toggleMicrophone}><Text style={styles.buttonText}>{microphoneEnabled ? 'Выключить микрофон' : 'Включить микрофон'}</Text></Pressable>
              {videoCall ? <Pressable style={styles.mutedButton} onPress={toggleCamera}><Text style={styles.buttonText}>{cameraEnabled ? 'Выключить камеру' : 'Включить камеру'}</Text></Pressable> : null}
              {Platform.OS === 'android' && videoCall ? <Pressable style={styles.mutedButton} onPress={() => { void toggleScreenShare(); }}><Text style={styles.buttonText}>{screenSharing ? 'Остановить экран' : 'Поделиться экраном'}</Text></Pressable> : null}
              <Pressable style={styles.dangerButton} onPress={() => { void end(false); }}><Text style={styles.buttonText}>Завершить звонок</Text></Pressable>
            </View>
          )}
          <Text style={styles.hint}>Сигналы звонка защищены ключом текущего диалога. Seed и приватные ключи не отправляются.</Text>
        </View>
      </SafeAreaView>
    </Modal>
  );
}
