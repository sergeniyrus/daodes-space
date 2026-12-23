import React, { useEffect, useMemo, useRef, useState } from 'react';
import {
  ActivityIndicator,
  Alert,
  KeyboardAvoidingView,
  Image,
  Platform,
  Pressable,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  View,
  useColorScheme,
} from 'react-native';
import { CameraView, useCameraPermissions } from 'expo-camera';
import * as DocumentPicker from 'expo-document-picker';
import * as FileSystem from 'expo-file-system/legacy';
import * as Sharing from 'expo-sharing';
import { AudioSession, LiveKitRoom, VideoTrack, isTrackReference, registerGlobals, RNKeyProvider, RNE2EEManager, useRoomContext, useTracks } from '@livekit/react-native';
import { Room, RoomEvent, Track } from 'livekit-client';
import Pusher from 'pusher-js';
import nacl from 'tweetnacl';
import {
  acceptContactRequest,
  approveQrLogin,
  createPersonalConversation,
  createSavedMessages,
  createChatFolder,
  createChatTopic,
  createMeeting,
  createGroupConversation,
  downloadEncryptedAttachment,
  declineContactRequest,
  getContacts,
  getDevicePublicKeys,
  createSeedChallenge,
  createSeedLoginChallenge,
  completeSeedLogin,
  createSeedMigrationChallenge,
  enrollDevice,
  getChatKey,
  getChatKeyRotationContext,
  getConversation,
  getConversations,
  getChatFolders,
  getDevices,
  getDeviceRecoveryStatus,
  getMe,
  getMessages,
  getMeetings,
  getModerationReports,
  getLiveKitMeetingToken,
  getNotifications,
  getRealtimeConfig,
  getPinnedMessages,
  getPollResults,
  getQrLoginDetails,
  getShareableChats,
  getScheduledMessages,
  getStories,
  getChannelStories,
  getChannelStoryRecipientDevices,
  getChannelStoryKey,
  downloadEncryptedChannelStoryMedia,
  markChannelStoryViewed,
  reactToChannelStory,
  uploadEncryptedChannelStory,
  getStoryRecipientDevices,
  getStoryKey,
  downloadEncryptedStoryMedia,
  markStoryViewed,
  reactToStory,
  reportMessage,
  updateModerationReport,
  uploadEncryptedStory,
  login,
  logout,
  markConversationRead,
  markNotificationRead,
  respondToMeeting,
  deleteMeeting,
  migrateSeed,
  recoverDeviceBackup,
  revokeDevice,
  sendContactRequest,
  setChatFavorite,
  moveChatToFolder,
  shareDeviceChatKeys,
  sendEncryptedMessage,
  sendEncryptedPoll,
  pinMessage,
  unpinMessage,
  scheduleEncryptedMessage,
  deleteScheduledMessage,
  updateEncryptedMessage,
  deleteMessage,
  votePoll,
  closePoll,
  toggleMessageReaction,
  uploadEncryptedAttachment,
  rotateChatKey,
  type ContactsResponse,
  type Conversation,
  type ChatFolder,
  type ChatTopic,
  type MessengerContact,
  type EncryptedMessage,
  type MessengerDevice,
  type DeviceRecoveryStatus,
  type MessengerUser,
  type MessengerNotification,
  type MessengerStory,
  type MessengerMeeting,
  type ModerationReport,
  type PollResults,
  type ScheduledMessage,
} from './src/api';
import {
  createChatKey,
  createDeviceKeyPair,
  createDeviceUuid,
  encryptChatKeyForDevice,
  encryptAttachmentBytes,
  decryptAttachmentBytes,
  decryptChatKeyEnvelopes,
  decryptDeviceBackup,
  decryptMessagePayload,
  encryptDeviceBackup,
  encryptMessagePayload,
  encodeBase64,
  decodeBase64,
  openSeedChallenge,
} from './src/crypto';
import { deriveAccountSecret } from './src/seed';
import { generateNewSeed } from './src/seed-generation';
import {
  clearAccessToken,
  loadAccessToken,
  loadDeviceIdentity,
  loadThemePreferences,
  saveAccessToken,
  saveDeviceIdentity,
  saveThemePreferences,
} from './src/storage';
import {
  ACCENT_OPTIONS,
  DEFAULT_THEME_PREFERENCES,
  getDensityScale,
  getTextScale,
  resolveThemeColors,
  THEME_OPTIONS,
  type ThemeColors,
  type ThemePreferences,
} from './src/theme';

type Screen = 'login' | 'seedLogin' | 'setup' | 'unlockSeed' | 'chats' | 'contacts' | 'conversation' | 'scan' | 'confirmQr' | 'devices' | 'notifications' | 'stories' | 'channelStories' | 'moderation' | 'keyRecovery' | 'settings';
type UiMessage = EncryptedMessage & { plaintext: string; pollData?: { question: string; options: Array<{ id: number; text: string }> }; attachmentData?: { file_nonce: string; file_name: string; media_type: string; mime_type: string } };

registerGlobals();

async function cleanupTemporaryPlaintextFiles() {
  const directory = FileSystem.cacheDirectory;
  if (!directory) return;
  try {
    const names = await FileSystem.readDirectoryAsync(directory);
    await Promise.all(
      names
        .filter(name => name.startsWith('deschat-plaintext-'))
        .map(name => FileSystem.deleteAsync(`${directory}${name}`, { idempotent: true })),
    );
  } catch {
    // Cache cleanup is best-effort; the encrypted source files remain untouched.
  }
}

const colors = resolveThemeColors(DEFAULT_THEME_PREFERENCES, 'dark');

function localizedError(message: string): string {
  const value = message.trim();
  if (!value) return 'Не удалось выполнить операцию. Повторите попытку.';
  if (/[А-Яа-яЁё]/.test(value)) return value;
  const normalized = value.toLowerCase();
  if (normalized.includes('network request failed') || normalized.includes('network error')) return 'Нет соединения с сервером. Проверьте интернет и повторите попытку.';
  if (normalized.includes('timeout') || normalized.includes('timed out')) return 'Сервер долго не отвечает. Повторите попытку позже.';
  if (normalized.includes('unauthorized') || normalized.includes('unauthenticated')) return 'Сеанс завершён. Войдите в аккаунт снова.';
  if (normalized.includes('forbidden') || normalized.includes('permission')) return 'Недостаточно прав для выполнения этого действия.';
  if (normalized.includes('not found')) return 'Запрошенные данные не найдены.';
  return 'Не удалось выполнить операцию. Проверьте подключение и повторите попытку.';
}

function translateMediaType(value: string): string {
  const labels: Record<string, string> = { image: 'ФОТО', video: 'ВИДЕО', audio: 'АУДИО', file: 'ФАЙЛ' };
  return labels[value.toLowerCase()] ?? 'ВЛОЖЕНИЕ';
}

function translateReportReason(value: string): string {
  const labels: Record<string, string> = { spam: 'СПАМ', abuse: 'ОСКОРБЛЕНИЯ', harassment: 'ПРИТЕСНЕНИЕ', scam: 'МОШЕННИЧЕСТВО', inappropriate: 'НЕПРИЕМЛЕМОЕ', other: 'ДРУГОЕ' };
  return labels[value.toLowerCase()] ?? 'ДРУГАЯ ПРИЧИНА';
}

function translateReportStatus(value: string): string {
  const labels: Record<string, string> = { new: 'Новая', reviewing: 'На рассмотрении', resolved: 'Решена', rejected: 'Отклонена' };
  return labels[value.toLowerCase()] ?? 'Неизвестный статус';
}

function translateMeetingResponse(value: string): string {
  const labels: Record<string, string> = { accepted: 'Принято', pending: 'Ожидает ответа', maybe: 'Возможно', declined: 'Отклонено' };
  return labels[value.toLowerCase()] ?? 'Нет ответа';
}

function translateScheduledStatus(value: string): string {
  const labels: Record<string, string> = { pending: 'Ожидает отправки', failed: 'Ошибка отправки' };
  return labels[value.toLowerCase()] ?? 'Неизвестный статус';
}

function displayMessageText(plaintext: string, messageType: string): string {
  if (messageType === 'media' || messageType === 'file') {
    try {
      const payload = JSON.parse(plaintext);
      if (payload?.type === 'attachment') return `📎 ${payload.file_name || 'Вложение'}`;
    } catch {
      // Ordinary encrypted text payload.
    }
  }
  return plaintext;
}

function decodeMessageForDisplay(
  message: EncryptedMessage,
  keys: Map<number, Uint8Array>,
): UiMessage {
  let plaintext = '';
  let pollData: UiMessage['pollData'];
  let attachmentData: UiMessage['attachmentData'];
  if (!message.activity_only && message.message) {
    const key = keys.get(Number(message.key_epoch) || 1);
    if (!key) {
      plaintext = 'Ключ этой версии истории недоступен на устройстве.';
    } else {
      try {
        plaintext = decryptMessagePayload(message.message, key);
        if (message.message_type === 'poll') {
          const payload = JSON.parse(plaintext);
          if (payload?.type === 'poll' && Array.isArray(payload.options)) {
            pollData = {
              question: String(payload.question || ''),
              options: payload.options.map((option: any, index: number) => ({
                id: Number(option?.id ?? index),
                text: String(option?.text ?? option),
              })).filter((option: { id: number; text: string }) => option.text.trim()),
            };
            plaintext = pollData.question;
          }
        } else if (message.message_type === 'media' || message.message_type === 'file') {
          const payload = JSON.parse(plaintext);
          if (payload?.type === 'attachment' && payload.file_nonce) {
            attachmentData = {
              file_nonce: String(payload.file_nonce),
              file_name: String(payload.file_name || 'Вложение'),
              media_type: String(payload.media_type || 'file'),
              mime_type: String(payload.mime_type || 'application/octet-stream'),
            };
            plaintext = `📎 ${attachmentData.file_name}`;
          }
        } else {
          plaintext = displayMessageText(plaintext, message.message_type);
        }
      } catch {
        plaintext = 'Не удалось расшифровать сообщение.';
      }
    }
  }
  return { ...message, plaintext, pollData, attachmentData };
}

function NativeGroupCallScreen({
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
        <NativeCallRoomContent onLeave={onLeave} />
      </LiveKitRoom>
    </View>
  );
}

function NativeCallRoomContent({ onLeave }: { onLeave: () => void }) {
  const room = useRoomContext();
  const tracks = useTracks([Track.Source.Camera]);
  const [micEnabled, setMicEnabled] = useState(true);
  const [cameraEnabled, setCameraEnabled] = useState(true);

  const toggleMic = async () => {
    const next = !micEnabled;
    await room.localParticipant.setMicrophoneEnabled(next);
    setMicEnabled(next);
  };

  const toggleCamera = async () => {
    const next = !cameraEnabled;
    await room.localParticipant.setCameraEnabled(next);
    setCameraEnabled(next);
  };

  const leave = async () => {
    await room.disconnect();
    onLeave();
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
        <Pressable style={styles.callHangup} onPress={() => { void leave(); }}>
          <Text style={styles.callHangupText}>Завершить</Text>
        </Pressable>
      </View>
    </View>
  );
}

export default function App() {
  const systemColorScheme = useColorScheme();
  const [themePreferences, setThemePreferences] = useState<ThemePreferences>(DEFAULT_THEME_PREFERENCES);
  const colors = useMemo(() => resolveThemeColors(themePreferences, systemColorScheme), [themePreferences, systemColorScheme]);
  const styles = useMemo(() => createStyles(colors, themePreferences), [colors, themePreferences]);

  useEffect(() => {
    let active = true;
    void loadThemePreferences().then(preferences => {
      if (active) setThemePreferences(preferences);
    });
    return () => { active = false; };
  }, []);

  useEffect(() => { void cleanupTemporaryPlaintextFiles(); }, []);
  const [screen, setScreen] = useState<Screen>('login');
  const [user, setUser] = useState<MessengerUser | null>(null);
  const [token, setToken] = useState<string | null>(null);
  const [deviceId, setDeviceId] = useState<string | null>(null);
  const [devicePrivateKey, setDevicePrivateKey] = useState<Uint8Array | null>(null);
  const [accountSecret, setAccountSecret] = useState<Uint8Array | null>(null);
  const [devices, setDevices] = useState<MessengerDevice[]>([]);
  const [recoveryStatus, setRecoveryStatus] = useState<DeviceRecoveryStatus | null>(null);
  const [selectedDeviceId, setSelectedDeviceId] = useState<string | null>(null);
  const [deviceSeedMnemonic, setDeviceSeedMnemonic] = useState('');
  const [deviceSeedPassphrase, setDeviceSeedPassphrase] = useState('');
  const [conversations, setConversations] = useState<Conversation[]>([]);
  const [folders, setFolders] = useState<ChatFolder[]>([]);
  const [topics, setTopics] = useState<ChatTopic[]>([]);
  const [activeTopicId, setActiveTopicId] = useState<number | null>(null);
  const [topicPanelOpen, setTopicPanelOpen] = useState(false);
  const [topicName, setTopicName] = useState('');
  const [activeFolderId, setActiveFolderId] = useState<number | null>(null);
  const [favoritesOnly, setFavoritesOnly] = useState(false);
  const [folderComposerOpen, setFolderComposerOpen] = useState(false);
  const [folderName, setFolderName] = useState('');
  const [contacts, setContacts] = useState<ContactsResponse | null>(null);
  const [notifications, setNotifications] = useState<MessengerNotification[]>([]);
  const [stories, setStories] = useState<MessengerStory[]>([]);
  const [channelStories, setChannelStories] = useState<MessengerStory[]>([]);
  const [moderationReports, setModerationReports] = useState<ModerationReport[]>([]);
  const [contactQuery, setContactQuery] = useState('');
  const [chatSearch, setChatSearch] = useState('');
  const [groupMode, setGroupMode] = useState(false);
  const [groupName, setGroupName] = useState('');
  const [selectedGroupUserIds, setSelectedGroupUserIds] = useState<number[]>([]);
  const [selectedConversation, setSelectedConversation] = useState<Conversation | null>(null);
  const [messages, setMessages] = useState<UiMessage[]>([]);
  const [pollResults, setPollResults] = useState<Map<number, PollResults>>(new Map());
  const [pinnedMessageIds, setPinnedMessageIds] = useState<Set<number>>(new Set());
  const [canUnpinMessageIds, setCanUnpinMessageIds] = useState<Set<number>>(new Set());
  const [pollComposer, setPollComposer] = useState(false);
  const [pollQuestion, setPollQuestion] = useState('');
  const [pollOptionsText, setPollOptionsText] = useState('');
  const [pollAnonymous, setPollAnonymous] = useState(true);
  const [pollMultiple, setPollMultiple] = useState(false);
  const [schedulePanelOpen, setSchedulePanelOpen] = useState(false);
  const [scheduleDate, setScheduleDate] = useState('');
  const [scheduledMessages, setScheduledMessages] = useState<Array<ScheduledMessage & { plaintext: string }>>([]);
  const [meetings, setMeetings] = useState<Array<MessengerMeeting & { title: string }>>([]);
  const [meetingPanelOpen, setMeetingPanelOpen] = useState(false);
  const [meetingTitle, setMeetingTitle] = useState('');
  const [meetingStartsAt, setMeetingStartsAt] = useState(() => {
    const date = new Date(Date.now() + 60 * 60 * 1000);
    const pad = (value: number) => String(value).padStart(2, '0');
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
  });
  const [meetingDuration, setMeetingDuration] = useState('60');
  const [activeCall, setActiveCall] = useState<{ meetingId: number; serverUrl: string; token: string; chatKey: Uint8Array } | null>(null);
  const [loadingOlder, setLoadingOlder] = useState(false);
  const [chatKeys, setChatKeys] = useState<Map<number, Uint8Array>>(new Map());
  const [currentEpoch, setCurrentEpoch] = useState(1);
  const [rotationRequired, setRotationRequired] = useState(false);
  const [draft, setDraft] = useState('');
  const [replyingTo, setReplyingTo] = useState<UiMessage | null>(null);
  const [editingMessage, setEditingMessage] = useState<UiMessage | null>(null);
  const [username, setUsername] = useState('');
  const [password, setPassword] = useState('');
  const [mnemonic, setMnemonic] = useState('');
  const [passphrase, setPassphrase] = useState('');
  const [unlockMnemonic, setUnlockMnemonic] = useState('');
  const [unlockPassphrase, setUnlockPassphrase] = useState('');
  const [currentPassword, setCurrentPassword] = useState('');
  const [generatedSeed, setGeneratedSeed] = useState(false);
  const [backupConfirmed, setBackupConfirmed] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [pendingChallenge, setPendingChallenge] = useState<string | null>(null);
  const [pendingBrowserName, setPendingBrowserName] = useState('');
  const [pendingExpiresAt, setPendingExpiresAt] = useState('');
  const [busy, setBusy] = useState(true);
  const [pollingInterval, setPollingInterval] = useState(4000);
  const [cameraPermission, requestCameraPermission] = useCameraPermissions();
  const scanLock = useRef(false);

  const isSeedMigration = !user?.public_key || user.seed_version !== 2;

  const updateThemePreferences = async (patch: Partial<ThemePreferences>) => {
    const next = { ...themePreferences, ...patch };
    setThemePreferences(next);
    try {
      await saveThemePreferences(next);
    } catch {
      setNotice('Не удалось сохранить настройки оформления на этом устройстве.');
    }
  };

  const renderMainTabBar = () => (
    <View style={styles.bottomTabBar}>
      {[
        { screen: 'chats' as const, label: 'Чаты', glyph: '◉' },
        { screen: 'contacts' as const, label: 'Контакты', glyph: '◎' },
        { screen: 'stories' as const, label: 'Истории', glyph: '◌' },
        { screen: 'settings' as const, label: 'Настройки', glyph: '⚙' },
      ].map(tab => {
        const active = screen === tab.screen;
        return (
          <Pressable
            key={tab.screen}
            style={[styles.bottomTab, active ? styles.bottomTabActive : null]}
            onPress={() => {
              setError('');
              setNotice('');
              if (tab.screen === 'contacts') openContacts();
              else if (tab.screen === 'stories') openStories();
              else setScreen(tab.screen);
            }}
            accessibilityRole="button"
            accessibilityLabel={tab.label}
            accessibilityState={{ selected: active }}
          >
            <Text style={[styles.bottomTabIcon, active ? styles.bottomTabLabelActive : null]}>{tab.glyph}</Text>
            <Text style={[styles.bottomTabLabel, active ? styles.bottomTabLabelActive : null]}>{tab.label}</Text>
          </Pressable>
        );
      })}
    </View>
  );

  const loadChatList = async (activeToken: string) => {
    const [list, userFolders] = await Promise.all([
      getConversations(activeToken),
      getChatFolders(activeToken),
    ]);
    setConversations(list);
    setFolders(userFolders);
  };

  const activateSession = async (activeToken: string, activeUser: MessengerUser) => {
    setToken(activeToken);
    setUser(activeUser);
    const registeredDevices = await getDevices(activeToken);
    setDevices(registeredDevices);
    const activeDevices = registeredDevices.filter(item => !item.revoked_at);
    setSelectedDeviceId(activeUser.public_key && activeUser.seed_version === 2 ? activeDevices[0]?.device_uuid ?? null : null);

    const savedIdentity = await loadDeviceIdentity();
    if (savedIdentity) {
      const registered = registeredDevices.find(item =>
        item.device_uuid === savedIdentity.deviceId && !item.revoked_at,
      );
      if (registered) {
        const privateKey = decodeBase64(savedIdentity.privateKey);
        const derivedPublicKey = encodeBase64(nacl.scalarMult.base(privateKey));
        if (derivedPublicKey === registered.public_key) {
          setDeviceId(savedIdentity.deviceId);
          setDevicePrivateKey(privateKey);
          await loadChatList(activeToken);
          setScreen('chats');
          return true;
        }
        privateKey.fill(0);
      }
    }

    setDeviceId(null);
    setDevicePrivateKey(null);
    setScreen('setup');
    return false;
  };

  useEffect(() => {
    let active = true;
    (async () => {
      try {
        const savedToken = await loadAccessToken();
        if (!savedToken) return;
        const currentUser = await getMe(savedToken);
        if (!active) return;
        await activateSession(savedToken, currentUser);
      } catch {
        await clearAccessToken();
        if (active) setScreen('login');
      } finally {
        if (active) setBusy(false);
      }
    })();
    return () => {
      active = false;
    };
  }, []);

  const handleLogin = async () => {
    setError('');
    setNotice('');
    setBusy(true);
    try {
      const result = await login(username.trim(), password, 'DAODES DESChat');
      await saveAccessToken(result.access_token);
      setPassword('');
      await activateSession(result.access_token, result.user);
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось войти.');
    } finally {
      setBusy(false);
    }
  };

  const handleSeedLogin = async () => {
    setError('');
    setNotice('');
    setBusy(true);
    let secret: Uint8Array | null = null;
    try {
      secret = deriveAccountSecret(mnemonic, passphrase);
      const publicKey = encodeBase64(nacl.scalarMult.base(secret));
      const challenge = await createSeedLoginChallenge(publicKey);
      const proof = openSeedChallenge(challenge, secret);
      const result = await completeSeedLogin({
        challenge_id: challenge.challenge_id,
        public_key: publicKey,
        challenge_response: encodeBase64(proof),
        device_name: 'DAODES DESChat',
      });
      await saveAccessToken(result.access_token);
      const deviceReady = await activateSession(result.access_token, result.user);
      if (deviceReady) {
        setMnemonic('');
        setPassphrase('');
      }
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось войти по Seed v2.');
    } finally {
      secret?.fill(0);
      setBusy(false);
    }
  };

  const handleLogout = async () => {
    if (!token) return;
    setBusy(true);
    try {
      await logout(token);
    } catch {
      // Local logout still completes when the network is unavailable.
    } finally {
      accountSecret?.fill(0);
      devicePrivateKey?.fill(0);
      chatKeys.forEach(key => key.fill(0));
      activeCall?.chatKey.fill(0);
      setAccountSecret(null);
      setDevicePrivateKey(null);
      setDeviceId(null);
      setChatKeys(new Map());
      setActiveCall(null);
      setScheduledMessages([]);
      setMeetings([]);
      setPollResults(new Map());
      setPinnedMessageIds(new Set());
      setCanUnpinMessageIds(new Set());
      setDraft('');
      setPassword('');
      setMnemonic('');
      setPassphrase('');
      setUnlockMnemonic('');
      setUnlockPassphrase('');
      setDeviceSeedMnemonic('');
      setDeviceSeedPassphrase('');
      setError('');
      setNotice('');
      setToken(null);
      setUser(null);
      setSelectedConversation(null);
      setMessages([]);
      await clearAccessToken();
      setScreen('login');
      setBusy(false);
    }
  };

  const handleUnlockLegacySeed = async () => {
    if (!user || !selectedConversation) return;
    setBusy(true);
    setError('');
    let secret: Uint8Array | null = null;
    try {
      secret = deriveAccountSecret(unlockMnemonic, unlockPassphrase);
      const publicKey = encodeBase64(nacl.scalarMult.base(secret));
      if (publicKey !== user.public_key) {
        throw new Error('Seed v2 не совпадает с публичным ключом аккаунта.');
      }
      setAccountSecret(secret.slice());
      setUnlockMnemonic('');
      setUnlockPassphrase('');
      await openConversation(selectedConversation, secret);
      secret.fill(0);
    } catch (exception) {
      secret?.fill(0);
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось разблокировать старые ключи.');
    } finally {
      setBusy(false);
    }
  };

  const handleGenerateSeed = () => {
    try {
      const generated = generateNewSeed();
      setMnemonic(generated.mnemonic);
      setPassphrase(generated.passphrase);
      setGeneratedSeed(true);
      setBackupConfirmed(false);
      setError('');
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось создать Seed v2.');
    }
  };

  const handleDeviceSetup = async () => {
    if (!token || !user) return;
    setBusy(true);
    setError('');
    setNotice('');
    let secret: Uint8Array | null = null;
    let privateKey: Uint8Array | null = null;
    try {
      secret = deriveAccountSecret(mnemonic, passphrase);
      const accountPublicKey = encodeBase64(nacl.scalarMult.base(secret));

      if (isSeedMigration) {
        if (!generatedSeed || !backupConfirmed) {
          throw new Error('Сначала создайте Seed v2 и подтвердите, что сохранили 24 слова и секретную фразу.');
        }
        if (!currentPassword) throw new Error('Введите текущий пароль аккаунта для первичной настройки Seed v2.');
        const challenge = await createSeedMigrationChallenge(token, accountPublicKey);
        const proof = openSeedChallenge(challenge, secret);
        await migrateSeed(token, {
          challenge_id: challenge.challenge_id,
          public_key: accountPublicKey,
          challenge_response: encodeBase64(proof),
          current_password: currentPassword,
        });
        setUser({ ...user, public_key: accountPublicKey, seed_version: 2 });
      } else if (accountPublicKey !== user.public_key) {
        throw new Error('Seed v2 не совпадает с публичным ключом аккаунта. Проверьте 24 слова и секретную фразу.');
      }

      if (selectedDeviceId) {
        const challenge = await createSeedChallenge(token, accountPublicKey);
        const proof = openSeedChallenge(challenge, secret);
        const backup = await recoverDeviceBackup(token, selectedDeviceId, {
          challenge_id: challenge.challenge_id,
          public_key: accountPublicKey,
          challenge_response: encodeBase64(proof),
        });
        privateKey = decryptDeviceBackup(
          backup.encrypted_private_key,
          backup.nonce,
          secret,
          backup.device_public_key,
        );
        await saveDeviceIdentity(selectedDeviceId, encodeBase64(privateKey));
        setDeviceId(selectedDeviceId);
        setNotice('Прежняя идентичность устройства восстановлена. Ключи чатов будут проверены при открытии.');
      } else {
        const pair = createDeviceKeyPair();
        privateKey = pair.privateKey;
        const newDeviceId = createDeviceUuid();
        const backup = encryptDeviceBackup(privateKey, secret);
        const enrollmentChallenge = await createSeedChallenge(token, accountPublicKey);
        const enrollmentProof = openSeedChallenge(enrollmentChallenge, secret);
        await enrollDevice(token, {
          challenge_id: enrollmentChallenge.challenge_id,
          public_key: accountPublicKey,
          challenge_response: encodeBase64(enrollmentProof),
          device_id: newDeviceId,
          device_name: 'DAODES DESChat · Mobile',
          device_public_key: encodeBase64(pair.publicKey),
          encrypted_private_key: backup.encrypted,
          nonce: backup.nonce,
        });
        setDeviceId(newDeviceId);
        await saveDeviceIdentity(newDeviceId, encodeBase64(privateKey));
      }

      setDevicePrivateKey(privateKey.slice());
      setAccountSecret(secret.slice());
      await loadChatList(token);
      setMnemonic('');
      setPassphrase('');
      setCurrentPassword('');
      setScreen('chats');
    } catch (exception) {
      privateKey?.fill(0);
      secret?.fill(0);
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось настроить защищённое устройство.');
    } finally {
      setBusy(false);
    }
  };

  const refreshMeetings = async (
    chatId: number,
    activeToken: string,
    keys: Map<number, Uint8Array>,
    epoch: number,
  ) => {
    const records = await getMeetings(activeToken, chatId);
    const key = keys.get(epoch);
    setMeetings(records.map(record => {
      let title = 'Зашифрованная встреча';
      if (key) {
        try { title = decryptMessagePayload(`${record.title_nonce}|${record.encrypted_title}`, key); }
        catch { title = 'Не удалось расшифровать название встречи'; }
      }
      return { ...record, title };
    }));
  };

  const refreshScheduledMessages = async (chatId: number, activeToken: string, keys: Map<number, Uint8Array>) => {
    const scheduled = await getScheduledMessages(activeToken, chatId);
    setScheduledMessages(scheduled.map(item => {
      let plaintext = 'Зашифрованное отложенное сообщение';
      const key = keys.get(Number(item.key_epoch) || 1);
      if (key) {
        try { plaintext = decryptMessagePayload(`${item.nonce}|${item.encrypted_message}`, key); }
        catch { plaintext = 'Не удалось расшифровать отложенное сообщение.'; }
      }
      return { ...item, plaintext };
    }));
  };

  const openConversation = async (conversation: Conversation, accountSecretOverride?: Uint8Array) => {
    if (!token || !deviceId || !devicePrivateKey) return;
    setBusy(true);
    setError('');
    try {
      const [details, keyData] = await Promise.all([
        getConversation(token, conversation.id),
        getChatKey(token, conversation.id, deviceId),
      ]);
      const epochs = Array.isArray(keyData.key_epochs) && keyData.key_epochs.length
        ? keyData.key_epochs
        : [{
            key_epoch: keyData.key_epoch,
            encrypted_key: keyData.encrypted_key,
            nonce: keyData.nonce,
            initiator_public_key: keyData.initiator_public_key,
            key_scope: keyData.key_scope,
          }];
      const activeAccountSecret = accountSecretOverride ?? accountSecret ?? undefined;
      const keys = decryptChatKeyEnvelopes(epochs, devicePrivateKey, activeAccountSecret);
      const epoch = Number(details.conversation.current_epoch || keyData.key_epoch || 1);
      const activeKey = keys.get(epoch);
      if (!activeKey) {
        const hasAccountEnvelope = epochs.some(envelope => envelope.key_scope === 'account');
        if (hasAccountEnvelope && !activeAccountSecret) {
          setSelectedConversation(conversation);
          setScreen('unlockSeed');
          setError('Для старых сообщений нужен Seed v2. Введите 24 слова и секретную фразу; они останутся только в памяти устройства.');
          return;
        }
        throw new Error('Для этого устройства нет ключа текущей версии чата. Восстановите прежнее устройство или передайте ключи с работающего устройства. Переписка не удалена.');
      }
      const encryptedMessages = await getMessages(token, conversation.id);
      const decoded = encryptedMessages.map(message => decodeMessageForDisplay(message, keys));
      setChatKeys(keys);
      setCurrentEpoch(epoch);
      setRotationRequired(Boolean(details.conversation.rotation_required));
      setSelectedConversation({ ...conversation, current_role: details.conversation.current_role });
      setTopics(details.conversation.topics || []);
      setActiveTopicId(null);
      setMessages(decoded);
      const pollEntries = await Promise.all(decoded.filter(message => message.pollData).map(async message => {
        try { return [message.id, await getPollResults(token, message.id)] as const; }
        catch { return null; }
      }));
      setPollResults(new Map(pollEntries.filter((entry): entry is NonNullable<typeof entry> => entry !== null)));
      await refreshScheduledMessages(conversation.id, token, keys);
      await refreshMeetings(conversation.id, token, keys, epoch);
      const pinned = await getPinnedMessages(token, conversation.id);
      setPinnedMessageIds(new Set(pinned.map(item => item.message_id)));
      setCanUnpinMessageIds(new Set(pinned.filter(item => item.can_unpin).map(item => item.message_id)));
      const lastMessageId = encryptedMessages.at(-1)?.id;
      if (lastMessageId) await markConversationRead(token, conversation.id, lastMessageId);
      setScreen('conversation');
    } catch (exception) {
      const message = exception instanceof Error ? localizedError(exception.message) : 'Не удалось открыть переписку.';
      const normalized = message.toLowerCase();
      const missingKey = normalized.includes('encrypted key for this device')
        || normalized.includes('нет ключа текущей версии чата');
      if (missingKey) {
        setSelectedConversation(conversation);
        setError('');
        try {
          const status = await getDeviceRecoveryStatus(token, deviceId);
          setRecoveryStatus(status);
          setScreen('keyRecovery');
        } catch {
          setRecoveryStatus(null);
          setError(localizedError(message));
          setScreen('keyRecovery');
        }
      } else {
        setError(localizedError(message));
      }
    } finally {
      setBusy(false);
    }
  };

  const refreshRecoveryStatus = async () => {
    if (!token || !deviceId) return;
    try {
      setRecoveryStatus(await getDeviceRecoveryStatus(token, deviceId));
      setError('');
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось проверить источники восстановления.');
    }
  };

  const refreshMessages = async () => {
    if (!token || !selectedConversation) return;
    try {
      const encryptedMessages = await getMessages(token, selectedConversation.id, undefined, activeTopicId);
      const decoded = encryptedMessages.map(message => decodeMessageForDisplay(message, chatKeys));
      setMessages(decoded);
      const pollEntries = await Promise.all(decoded.filter(message => message.pollData).map(async message => {
        try { return [message.id, await getPollResults(token, message.id)] as const; }
        catch { return null; }
      }));
      setPollResults(previous => {
        const updated = new Map(previous);
        pollEntries.forEach(entry => { if (entry) updated.set(entry[0], entry[1]); });
        return updated;
      });
      const lastMessageId = encryptedMessages.at(-1)?.id;
      if (lastMessageId) await markConversationRead(token, selectedConversation.id, lastMessageId);
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось обновить сообщения.');
    }
  };

  useEffect(() => {
    if (screen !== 'conversation' || !selectedConversation || !token) return;
    const interval = setInterval(() => { void refreshMessages(); }, pollingInterval);
    return () => clearInterval(interval);
  }, [screen, selectedConversation?.id, token, chatKeys, currentEpoch, pollingInterval, activeTopicId]);

  useEffect(() => {
    if (screen !== 'conversation' || !selectedConversation || !token) return;
    let pusher: Pusher | null = null;
    let channel: ReturnType<Pusher['subscribe']> | null = null;
    let cancelled = false;
    const channelName = `presence-chat.${selectedConversation.id}`;

    const connect = async () => {
      try {
        const config = await getRealtimeConfig(token);
        if (cancelled) return;
        if (!config.key || !config.host) {
          setPollingInterval(4000);
          return;
        }
        pusher = new Pusher(config.key, {
          cluster: 'mt1',
          wsHost: config.host,
          wsPort: config.port,
          wssPort: config.port,
          forceTLS: config.scheme === 'https',
          enabledTransports: ['ws', 'wss'],
          channelAuthorization: {
            endpoint: config.auth_endpoint,
            transport: 'ajax',
            headers: {
              Authorization: `Bearer ${token}`,
              Accept: 'application/json',
            },
          },
        });
        channel = pusher.subscribe(channelName);
        channel.bind('pusher:subscription_succeeded', () => {
          if (!cancelled) setPollingInterval(60000);
        });
        channel.bind('pusher:subscription_error', () => {
          if (!cancelled) setPollingInterval(5000);
        });
        channel.bind('chat.message.created', (event: { chat_id: number; topic_id?: number | null }) => {
          if (cancelled || Number(event.chat_id) !== Number(selectedConversation.id)) return;
          if (activeTopicId && Number(event.topic_id || 0) !== Number(activeTopicId)) return;
          void refreshMessages();
        });
        pusher.connection.bind('state_change', (states: { current: string }) => {
          if (cancelled) return;
          if (states.current !== 'connected') setPollingInterval(5000);
        });
      } catch {
        if (!cancelled) setPollingInterval(4000);
      }
    };

    void connect();
    return () => {
      cancelled = true;
      channel?.unbind('chat.message.created');
      channel?.unbind('pusher:subscription_succeeded');
      channel?.unbind('pusher:subscription_error');
      pusher?.connection.unbind('state_change');
      pusher?.unsubscribe(channelName);
      pusher?.disconnect();
      setPollingInterval(4000);
    };
  }, [screen, selectedConversation?.id, token, activeTopicId, chatKeys, currentEpoch]);

  const loadOlderMessages = async () => {
    if (!token || !selectedConversation || !messages.length || loadingOlder) return;
    setLoadingOlder(true);
    setError('');
    try {
      const older = await getMessages(token, selectedConversation.id, messages[0].id, activeTopicId);
      const decoded = older.map(message => decodeMessageForDisplay(message, chatKeys));
      setMessages(previous => [...decoded, ...previous]);
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось загрузить историю.');
    } finally {
      setLoadingOlder(false);
    }
  };

  const handleRotateChatKey = async () => {
    if (!token || !deviceId || !devicePrivateKey || !selectedConversation) return;
    setBusy(true);
    setError('');
    try {
      const context = await getChatKeyRotationContext(token, selectedConversation.id, deviceId);
      if (!context.rotation_required) {
        setRotationRequired(false);
        return;
      }
      const nextChatKey = createChatKey();
      const encryptedDeviceKeys = context.devices.map(device => ({
        device_id: device.id,
        ...encryptChatKeyForDevice(nextChatKey, device.public_key, devicePrivateKey),
      }));
      const result = await rotateChatKey(
        token,
        selectedConversation.id,
        deviceId,
        context.current_epoch,
        encryptedDeviceKeys,
      );
      setChatKeys(previous => {
        const updated = new Map(previous);
        updated.set(result.current_epoch, nextChatKey);
        return updated;
      });
      setCurrentEpoch(result.current_epoch);
      setRotationRequired(false);
      setNotice('Ключ чата обновлён для всех активных устройств.');
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось обновить ключ чата.');
    } finally {
      setBusy(false);
    }
  };

  const handleDownloadAttachment = async (message: UiMessage) => {
    if (!token || !selectedConversation || !message.attachmentData || !message.attachments?.length) return;
    const chatKey = chatKeys.get(Number(message.key_epoch) || 1);
    if (!chatKey) { setError('Ключ версии этого вложения недоступен.'); return; }
    setBusy(true);
    setError('');
    let decrypted: Uint8Array | null = null;
    try {
      const attachment = message.attachments[0];
      const encrypted = await downloadEncryptedAttachment(token, selectedConversation.id, message.id, attachment.id);
      decrypted = decryptAttachmentBytes(encrypted, message.attachmentData.file_nonce, chatKey);
      encrypted.fill(0);
      if (!FileSystem.cacheDirectory) throw new Error('Недоступно временное хранилище файлов.');
      const safeName = message.attachmentData.file_name.replace(/[^a-zA-Z0-9._-]/g, '_').slice(0, 100) || 'attachment';
      const fileUri = `${FileSystem.cacheDirectory}deschat-plaintext-attachment-${Date.now()}-${safeName}`;
      await FileSystem.writeAsStringAsync(fileUri, encodeBase64(decrypted), {
        encoding: FileSystem.EncodingType.Base64,
      });
      decrypted.fill(0);
      decrypted = null;
      if (!(await Sharing.isAvailableAsync())) throw new Error('Системное меню открытия файлов недоступно.');
      await Sharing.shareAsync(fileUri, {
        mimeType: message.attachmentData.mime_type,
        dialogTitle: message.attachmentData.file_name,
      });
    } catch (exception) {
      decrypted?.fill(0);
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось открыть вложение.');
    } finally {
      setBusy(false);
    }
  };

  const handleSelectTopic = async (topicId: number | null) => {
    if (!token || !selectedConversation) return;
    setActiveTopicId(topicId);
    setBusy(true);
    try {
      const encryptedMessages = await getMessages(token, selectedConversation.id, undefined, topicId);
      setMessages(encryptedMessages.map(message => decodeMessageForDisplay(message, chatKeys)));
      setPollResults(new Map());
      const lastMessageId = encryptedMessages.at(-1)?.id;
      if (lastMessageId) await markConversationRead(token, selectedConversation.id, lastMessageId);
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось открыть тему.');
    } finally {
      setBusy(false);
    }
  };

  const handleCreateTopic = async () => {
    if (!token || !selectedConversation || !topicName.trim()) return;
    try {
      const topic = await createChatTopic(token, selectedConversation.id, topicName.trim());
      setTopics(previous => [...previous, topic]);
      setTopicName('');
      setTopicPanelOpen(false);
      await handleSelectTopic(topic.id);
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось создать тему.');
    }
  };

  const handleCreateMeeting = async () => {
    if (!token || !selectedConversation) return;
    const key = chatKeys.get(currentEpoch);
    if (!key) { setError('Ключ чата недоступен.'); return; }
    const start = new Date(meetingStartsAt);
    const duration = Number(meetingDuration);
    if (!meetingTitle.trim() || !Number.isFinite(start.getTime()) || start.getTime() < Date.now() + 60_000 || start.getTime() > Date.now() + 365 * 24 * 60 * 60 * 1000 || !Number.isInteger(duration) || duration < 5 || duration > 480) {
      setError('Проверьте название, время и длительность встречи (5–480 минут).');
      return;
    }
    setBusy(true);
    setError('');
    try {
      const encrypted = encryptMessagePayload(meetingTitle.trim(), key, currentEpoch);
      await createMeeting(token, selectedConversation.id, {
        encrypted_title: encrypted.message,
        title_nonce: encrypted.nonce,
        starts_at: start.toISOString(),
        duration_minutes: duration,
      });
      const invite = encryptMessagePayload(`📅 Создана встреча «${meetingTitle.trim()}». Откройте раздел «Встречи» в чате.`, key, currentEpoch);
      await sendEncryptedMessage(token, selectedConversation.id, invite.message, invite.nonce, invite.keyEpoch);
      setMeetingTitle('');
      await refreshMeetings(selectedConversation.id, token, chatKeys, currentEpoch);
      setNotice('Встреча создана. Участники могут принять приглашение.');
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось создать встречу.');
    } finally {
      setBusy(false);
    }
  };

  const handleMeetingResponse = async (meeting: MessengerMeeting, response: 'accepted' | 'maybe' | 'declined') => {
    if (!token || !selectedConversation) return;
    try {
      await respondToMeeting(token, meeting.id, response);
      await refreshMeetings(selectedConversation.id, token, chatKeys, currentEpoch);
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось обновить ответ на приглашение.');
    }
  };

  const handleDeleteMeeting = async (meetingId: number) => {
    if (!token || !selectedConversation) return;
    try {
      await deleteMeeting(token, meetingId);
      await refreshMeetings(selectedConversation.id, token, chatKeys, currentEpoch);
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось отменить встречу.');
    }
  };

  const handleStartInstantCall = async () => {
    if (!token || !selectedConversation) return;
    const key = chatKeys.get(currentEpoch);
    if (!key) { setError('Ключ чата недоступен. Звонок не запущен.'); return; }
    setBusy(true);
    setError('');
    try {
      const encrypted = encryptMessagePayload('Звонок', key, currentEpoch);
      const startsAt = new Date(Date.now() + 2 * 60_000);
      const created = await createMeeting(token, selectedConversation.id, {
        encrypted_title: encrypted.message,
        title_nonce: encrypted.nonce,
        starts_at: startsAt.toISOString(),
        duration_minutes: 480,
      });
      const invite = encryptMessagePayload('📞 Входящий защищённый звонок. Откройте раздел «Встречи» в чате, чтобы присоединиться.', key, currentEpoch);
      await sendEncryptedMessage(token, selectedConversation.id, invite.message, invite.nonce, invite.keyEpoch);
      const access = await getLiveKitMeetingToken(token, created.meeting_id);
      if (!access.e2ee_required) throw new Error('Сервер не подтвердил обязательное сквозное шифрование. Звонок отменён.');
      setActiveCall({
        meetingId: created.meeting_id,
        serverUrl: access.server_url,
        token: access.token,
        chatKey: key.slice(),
      });
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось начать защищённый звонок.');
    } finally {
      setBusy(false);
    }
  };

  const handleJoinMeeting = async (meetingId: number) => {
    if (!token || !selectedConversation) return;
    const key = chatKeys.get(currentEpoch);
    if (!key) { setError('Ключ чата недоступен. Звонок не запущен.'); return; }
    setBusy(true);
    setError('');
    try {
      const access = await getLiveKitMeetingToken(token, meetingId);
      if (!access.e2ee_required) throw new Error('Сервер не подтвердил обязательное сквозное шифрование. Звонок отменён.');
      setActiveCall({
        meetingId,
        serverUrl: access.server_url,
        token: access.token,
        chatKey: key.slice(),
      });
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось подключиться к встрече.');
    } finally {
      setBusy(false);
    }
  };

  const handleScheduleMessage = async () => {
    if (!token || !selectedConversation || !draft.trim()) return;
    const key = chatKeys.get(currentEpoch);
    if (!key) { setError('Ключ чата недоступен.'); return; }
    const scheduledDate = new Date(scheduleDate);
    if (!Number.isFinite(scheduledDate.getTime()) || scheduledDate.getTime() < Date.now() + 60_000 || scheduledDate.getTime() > Date.now() + 365 * 24 * 60 * 60 * 1000) {
      setError('Укажите дату и время не менее чем через минуту и не более чем через год.');
      return;
    }
    setBusy(true);
    setError('');
    try {
      const encrypted = encryptMessagePayload(draft.trim(), key, currentEpoch);
      await scheduleEncryptedMessage(
        token,
        selectedConversation.id,
        encrypted.message,
        encrypted.nonce,
        currentEpoch,
        scheduledDate.toISOString(),
      );
      setDraft('');
      setScheduleDate('');
      await refreshScheduledMessages(selectedConversation.id, token, chatKeys);
      setNotice('Сообщение добавлено в очередь отправки.');
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось запланировать сообщение.');
    } finally {
      setBusy(false);
    }
  };

  const handleDeleteScheduled = async (id: number) => {
    if (!token || !selectedConversation) return;
    try {
      await deleteScheduledMessage(token, selectedConversation.id, id);
      await refreshScheduledMessages(selectedConversation.id, token, chatKeys);
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось удалить отложенное сообщение.');
    }
  };

  const handleCreatePoll = async () => {
    if (!token || !selectedConversation) return;
    const chatKey = chatKeys.get(currentEpoch);
    const options = pollOptionsText.split(/\r?\n/u).map(value => value.trim()).filter(Boolean);
    if (!chatKey) { setError('Ключ чата недоступен.'); return; }
    if (!pollQuestion.trim() || options.length < 2 || options.length > 10) {
      setError('Укажите вопрос и от 2 до 10 вариантов ответа (каждый с новой строки).');
      return;
    }
    setBusy(true);
    setError('');
    try {
      const payload = JSON.stringify({
        type: 'poll',
        question: pollQuestion.trim(),
        options: options.map((text, id) => ({ id, text })),
      });
      const encrypted = encryptMessagePayload(payload, chatKey, currentEpoch);
      await sendEncryptedPoll(
        token,
        selectedConversation.id,
        encrypted.message,
        encrypted.nonce,
        currentEpoch,
        pollAnonymous,
        pollMultiple,
        options.length,
        activeTopicId,
      );
      setPollComposer(false);
      setPollQuestion('');
      setPollOptionsText('');
      await refreshMessages();
      await loadChatList(token);
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось создать опрос.');
    } finally {
      setBusy(false);
    }
  };

  const handleVotePoll = async (messageId: number, optionId: number) => {
    if (!token) return;
    const current = pollResults.get(messageId);
    if (current?.closed_at) return;
    const nextOptions = current?.allows_multiple
      ? (current.my_option_ids.includes(optionId)
          ? current.my_option_ids.filter(id => id !== optionId)
          : [...current.my_option_ids, optionId])
      : [optionId];
    try {
      const result = await votePoll(token, messageId, nextOptions);
      setPollResults(previous => new Map(previous).set(messageId, result));
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось проголосовать.');
    }
  };

  const handleClosePoll = async (messageId: number) => {
    if (!token) return;
    try {
      const result = await closePoll(token, messageId);
      setPollResults(previous => new Map(previous).set(messageId, result));
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось закрыть опрос.');
    }
  };

  const handleEditMessage = (message: UiMessage) => {
    if (message.key_epoch !== currentEpoch || rotationRequired || !message.message) {
      setError('Редактирование недоступно для этого сообщения или версии ключа.');
      return;
    }
    setReplyingTo(null);
    setEditingMessage(message);
    setDraft(message.plaintext);
  };

  const handleReportMessage = async (message: UiMessage, reason: 'spam' | 'abuse' | 'harassment' | 'scam' | 'inappropriate' | 'other') => {
    if (!token || !selectedConversation) return;
    if (!message.plaintext || message.plaintext.startsWith('Не удалось расшифровать')) {
      setError('Сначала необходимо расшифровать сообщение на устройстве.');
      return;
    }
    try {
      await reportMessage(token, selectedConversation.id, message.id, message.plaintext, reason);
      setNotice('Жалоба отправлена модераторам. Текст сообщения передан для рассмотрения.');
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось отправить жалобу.');
    }
  };

  const handleDeleteMessage = async (message: UiMessage) => {
    if (!token) return;
    try {
      await deleteMessage(token, message.id);
      setMessages(previous => previous.filter(item => item.id !== message.id));
      setPinnedMessageIds(previous => {
        const updated = new Set(previous);
        updated.delete(message.id);
        return updated;
      });
      setCanUnpinMessageIds(previous => {
        const updated = new Set(previous);
        updated.delete(message.id);
        return updated;
      });
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось удалить сообщение.');
    }
  };

  const handleTogglePin = async (messageId: number) => {
    if (!token || !selectedConversation) return;
    const currentlyPinned = pinnedMessageIds.has(messageId);
    try {
      if (currentlyPinned) await unpinMessage(token, messageId);
      else await pinMessage(token, messageId);
      setPinnedMessageIds(previous => {
        const updated = new Set(previous);
        if (currentlyPinned) updated.delete(messageId);
        else updated.add(messageId);
        return updated;
      });
      setCanUnpinMessageIds(previous => {
        const updated = new Set(previous);
        if (currentlyPinned) updated.delete(messageId);
        else updated.add(messageId);
        return updated;
      });
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось изменить закрепление.');
    }
  };

  const handleToggleReaction = async (messageId: number, reaction: string) => {
    if (!token) return;
    try {
      const result = await toggleMessageReaction(token, messageId, reaction);
      setMessages(previous => previous.map(message =>
        message.id === messageId ? { ...message, reactions: result.reactions } : message,
      ));
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось отправить реакцию.');
    }
  };

  const handlePickAttachment = async () => {
    if (!token || !selectedConversation) return;
    const chatKey = chatKeys.get(currentEpoch);
    if (!chatKey) {
      setError('Ключ чата недоступен. Загрузка остановлена.');
      return;
    }
    try {
      const selection = await DocumentPicker.getDocumentAsync({
        type: '*/*',
        copyToCacheDirectory: true,
        multiple: false,
      });
      if (selection.canceled || !selection.assets?.length) return;
      const asset = selection.assets[0];
      if ((asset.size ?? 0) > 250 * 1024 * 1024) {
        throw new Error('Файл превышает допустимый размер 250 МБ.');
      }

      setBusy(true);
      setError('');
      const response = await fetch(asset.uri);
      if (!response.ok) throw new Error('Не удалось прочитать выбранный файл.');
      const originalBytes = new Uint8Array(await response.arrayBuffer());
      const encryptedFile = encryptAttachmentBytes(originalBytes, chatKey);
      originalBytes.fill(0);

      const mimeType = asset.mimeType || 'application/octet-stream';
      const mediaType: 'image' | 'video' | 'audio' | 'file' =
        mimeType.startsWith('image/') ? 'image'
          : mimeType.startsWith('video/') ? 'video'
            : mimeType.startsWith('audio/') ? 'audio' : 'file';

      const uploaded = await uploadEncryptedAttachment(token, selectedConversation.id, {
        encryptedBytes: encryptedFile.encryptedBytes,
        name: asset.name || 'attachment',
        mediaType,
      });
      const payload = JSON.stringify({
        type: 'attachment',
        file_nonce: encryptedFile.fileNonce,
        file_name: asset.name || 'Вложение',
        media_type: mediaType,
        mime_type: mimeType,
      });
      const encryptedMessage = encryptMessagePayload(payload, chatKey, currentEpoch);
      await sendEncryptedMessage(
        token,
        selectedConversation.id,
        encryptedMessage.message,
        encryptedMessage.nonce,
        encryptedMessage.keyEpoch,
        mediaType === 'file' ? 'file' : 'media',
        [uploaded.upload_id],
        undefined,
        activeTopicId,
      );
      await refreshMessages();
      await loadChatList(token);
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось отправить вложение.');
    } finally {
      setBusy(false);
    }
  };

  const handleSend = async () => {
    if (!token || !selectedConversation || !draft.trim() || rotationRequired) return;
    const key = chatKeys.get(currentEpoch);
    if (!key) {
      setError('Ключ чата недоступен. Отправка остановлена.');
      return;
    }
    setBusy(true);
    setError('');
    try {
      const encrypted = encryptMessagePayload(draft.trim(), key, currentEpoch);
      if (editingMessage) {
        if (editingMessage.key_epoch !== currentEpoch) throw new Error('Сообщение зашифровано старой версией ключа. Его нельзя редактировать после ротации.');
        await updateEncryptedMessage(token, editingMessage.id, encrypted.message, encrypted.nonce, currentEpoch);
      } else {
        await sendEncryptedMessage(token, selectedConversation.id, encrypted.message, encrypted.nonce, encrypted.keyEpoch, 'text', undefined, replyingTo?.id, activeTopicId);
      }
      setDraft('');
      setReplyingTo(null);
      setEditingMessage(null);
      await refreshMessages();
      await loadChatList(token);
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось отправить сообщение.');
    } finally {
      setBusy(false);
    }
  };

  const openStories = async () => {
    if (!token || !deviceId) return;
    setBusy(true);
    setError('');
    try {
      setStories(await getStories(token, deviceId));
      setScreen('stories');
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось загрузить истории.');
    } finally {
      setBusy(false);
    }
  };

  const openChannelStories = async () => {
    if (!token || !deviceId || !selectedConversation) return;
    setBusy(true);
    setError('');
    try {
      setChannelStories(await getChannelStories(token, deviceId, selectedConversation.id));
      setScreen('channelStories');
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось загрузить истории канала.');
    } finally {
      setBusy(false);
    }
  };

  const handleOpenChannelStory = async (story: MessengerStory) => {
    if (!token || !deviceId || !devicePrivateKey || !selectedConversation) return;
    setBusy(true);
    setError('');
    let storyKey: Uint8Array | null = null;
    let plaintext: Uint8Array | null = null;
    try {
      const envelope = await getChannelStoryKey(token, deviceId, selectedConversation.id, story.id);
      const openedKey = nacl.box.open(
        decodeBase64(envelope.encrypted_key),
        decodeBase64(envelope.nonce),
        decodeBase64(envelope.sender_public_key),
        devicePrivateKey,
      );
      if (!openedKey) throw new Error('Не удалось расшифровать ключ истории канала.');
      storyKey = openedKey;
      const encryptedMedia = await downloadEncryptedChannelStoryMedia(token, deviceId, selectedConversation.id, story.id);
      plaintext = decryptAttachmentBytes(encryptedMedia, envelope.file_nonce, storyKey);
      encryptedMedia.fill(0);
      if (!FileSystem.cacheDirectory) throw new Error('Недоступно временное хранилище файлов.');
      const extension = envelope.mime_type.split('/')[1]?.replace(/[^a-zA-Z0-9]/g, '') || 'bin';
      const fileUri = `${FileSystem.cacheDirectory}deschat-plaintext-channel-story-${story.id}-${Date.now()}.${extension}`;
      await FileSystem.writeAsStringAsync(fileUri, encodeBase64(plaintext), { encoding: FileSystem.EncodingType.Base64 });
      plaintext.fill(0);
      plaintext = null;
      await markChannelStoryViewed(token, deviceId, selectedConversation.id, story.id);
      setChannelStories(previous => previous.map(item => item.id === story.id ? { ...item, viewed: true } : item));
      if (!(await Sharing.isAvailableAsync())) throw new Error('Системное меню открытия файлов недоступно.');
      await Sharing.shareAsync(fileUri, { mimeType: envelope.mime_type, dialogTitle: `История канала · ${story.publisher_name || story.author_name}` });
    } catch (exception) {
      plaintext?.fill(0);
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось открыть историю канала.');
    } finally {
      storyKey?.fill(0);
      setBusy(false);
    }
  };

  const handleCreateChannelStory = async () => {
    if (!token || !deviceId || !devicePrivateKey || !selectedConversation) return;
    let storyKey: Uint8Array | null = null;
    let originalBytes: Uint8Array | null = null;
    let encryptedStoryBytes: Uint8Array | null = null;
    try {
      const selection = await DocumentPicker.getDocumentAsync({ type: ['image/*', 'video/*'], copyToCacheDirectory: true, multiple: false });
      if (selection.canceled || !selection.assets?.length) return;
      const asset = selection.assets[0];
      if ((asset.size ?? 0) > 50 * 1024 * 1024) throw new Error('История не может превышать 50 МБ.');
      const mimeType = asset.mimeType || 'application/octet-stream';
      const mediaType = mimeType.startsWith('image/') ? 'image' : mimeType.startsWith('video/') ? 'video' : null;
      if (!mediaType) throw new Error('Поддерживаются только изображения и видео.');
      setBusy(true);
      setError('');
      const recipients = await getChannelStoryRecipientDevices(token, deviceId, selectedConversation.id);
      if (!recipients.length) throw new Error('Нет активных Seed v2 устройств участников канала.');
      const response = await fetch(asset.uri);
      if (!response.ok) throw new Error('Не удалось прочитать выбранный файл.');
      originalBytes = new Uint8Array(await response.arrayBuffer());
      storyKey = createChatKey();
      const encryptedMedia = encryptAttachmentBytes(originalBytes, storyKey);
      encryptedStoryBytes = encryptedMedia.encryptedBytes;
      originalBytes.fill(0);
      originalBytes = null;
      const keys = recipients.map(device => ({
        device_id: device.device_id,
        ...encryptChatKeyForDevice(storyKey as Uint8Array, device.public_key, devicePrivateKey),
      }));
      await uploadEncryptedChannelStory(token, deviceId, selectedConversation.id, {
        encryptedBytes: encryptedMedia.encryptedBytes,
        fileName: asset.name || 'channel-story',
        mediaType,
        mimeType,
        fileNonce: encryptedMedia.fileNonce,
        expiresHours: 24,
        keys,
      });
      encryptedStoryBytes.fill(0);
      encryptedStoryBytes = null;
      storyKey.fill(0);
      storyKey = null;
      setNotice('История канала опубликована и зашифрована для всех активных устройств участников.');
      await openChannelStories();
    } catch (exception) {
      originalBytes?.fill(0);
      encryptedStoryBytes?.fill(0);
      storyKey?.fill(0);
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось опубликовать историю канала.');
    } finally {
      setBusy(false);
    }
  };

  const handleChannelStoryReaction = async (story: MessengerStory, reaction: string) => {
    if (!token || !deviceId || !selectedConversation) return;
    try {
      await reactToChannelStory(token, deviceId, selectedConversation.id, story.id, reaction);
      setChannelStories(previous => previous.map(item => item.id === story.id ? { ...item, my_reaction: item.my_reaction === reaction ? null : reaction } : item));
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось отправить реакцию.');
    }
  };

  const handleCreateStory = async () => {
    if (!token || !deviceId || !devicePrivateKey) return;
    let storyKey: Uint8Array | null = null;
    let originalBytes: Uint8Array | null = null;
    let encryptedStoryBytes: Uint8Array | null = null;
    try {
      const selection = await DocumentPicker.getDocumentAsync({
        type: ['image/*', 'video/*'],
        copyToCacheDirectory: true,
        multiple: false,
      });
      if (selection.canceled || !selection.assets?.length) return;
      const asset = selection.assets[0];
      if ((asset.size ?? 0) > 50 * 1024 * 1024) throw new Error('История не может превышать 50 МБ.');
      const mimeType = asset.mimeType || 'application/octet-stream';
      const mediaType = mimeType.startsWith('image/') ? 'image' : mimeType.startsWith('video/') ? 'video' : null;
      if (!mediaType) throw new Error('Поддерживаются только изображения и видео.');
      setBusy(true);
      setError('');
      const recipientDevices = await getStoryRecipientDevices(token, deviceId);
      if (!recipientDevices.length) throw new Error('Нет зарегистрированных Seed v2 устройств для получения истории.');
      const response = await fetch(asset.uri);
      if (!response.ok) throw new Error('Не удалось прочитать выбранный файл.');
      originalBytes = new Uint8Array(await response.arrayBuffer());
      storyKey = createChatKey();
      const encryptedMedia = encryptAttachmentBytes(originalBytes, storyKey);
      encryptedStoryBytes = encryptedMedia.encryptedBytes;
      originalBytes.fill(0);
      originalBytes = null;
      const keys = recipientDevices.map(device => ({
        device_id: device.device_id,
        ...encryptChatKeyForDevice(storyKey as Uint8Array, device.public_key, devicePrivateKey),
      }));
      await uploadEncryptedStory(token, deviceId, {
        encryptedBytes: encryptedMedia.encryptedBytes,
        fileName: asset.name || 'story',
        mediaType,
        mimeType,
        fileNonce: encryptedMedia.fileNonce,
        expiresHours: 24,
        keys,
      });
      encryptedStoryBytes.fill(0);
      encryptedStoryBytes = null;
      storyKey.fill(0);
      storyKey = null;
      setNotice('История опубликована и зашифрована для всех активных устройств контактов.');
      await openStories();
    } catch (exception) {
      originalBytes?.fill(0);
      encryptedStoryBytes?.fill(0);
      storyKey?.fill(0);
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось создать историю.');
    } finally {
      setBusy(false);
    }
  };

  const handleOpenStory = async (story: MessengerStory) => {
    if (!token || !deviceId || !devicePrivateKey) return;
    setBusy(true);
    setError('');
    let storyKey: Uint8Array | null = null;
    let plaintext: Uint8Array | null = null;
    try {
      const envelope = await getStoryKey(token, deviceId, story.id);
      const openedKey = nacl.box.open(
        decodeBase64(envelope.encrypted_key),
        decodeBase64(envelope.nonce),
        decodeBase64(envelope.sender_public_key),
        devicePrivateKey,
      );
      if (!openedKey) throw new Error('Не удалось расшифровать ключ истории для этого устройства.');
      storyKey = openedKey;
      const encryptedMedia = await downloadEncryptedStoryMedia(token, deviceId, story.id);
      plaintext = decryptAttachmentBytes(encryptedMedia, envelope.file_nonce, storyKey);
      encryptedMedia.fill(0);
      if (!FileSystem.cacheDirectory) throw new Error('Недоступно временное хранилище файлов.');
      const extension = envelope.mime_type.split('/')[1]?.replace(/[^a-zA-Z0-9]/g, '') || 'bin';
      const fileUri = `${FileSystem.cacheDirectory}deschat-plaintext-story-${story.id}-${Date.now()}.${extension}`;
      await FileSystem.writeAsStringAsync(fileUri, encodeBase64(plaintext), {
        encoding: FileSystem.EncodingType.Base64,
      });
      plaintext.fill(0);
      plaintext = null;
      await markStoryViewed(token, deviceId, story.id);
      setStories(previous => previous.map(item => item.id === story.id ? { ...item, viewed: true } : item));
      if (!(await Sharing.isAvailableAsync())) throw new Error('Системное меню открытия файлов недоступно.');
      await Sharing.shareAsync(fileUri, { mimeType: envelope.mime_type, dialogTitle: `История · ${story.author_name}` });
    } catch (exception) {
      plaintext?.fill(0);
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось открыть историю.');
    } finally {
      storyKey?.fill(0);
      setBusy(false);
    }
  };

  const handleStoryReaction = async (story: MessengerStory, reaction: string) => {
    if (!token || !deviceId) return;
    try {
      await reactToStory(token, deviceId, story.id, reaction);
      setStories(previous => previous.map(item => item.id === story.id ? { ...item, my_reaction: item.my_reaction === reaction ? null : reaction } : item));
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось отправить реакцию.');
    }
  };

  const openModeration = async () => {
    if (!token || !selectedConversation) return;
    if (!['owner', 'admin', 'moderator'].includes(selectedConversation.current_role || '')) {
      setError('Раздел доступен только модераторам чата.');
      return;
    }
    setBusy(true);
    setError('');
    try {
      setModerationReports(await getModerationReports(token, selectedConversation.id));
      setScreen('moderation');
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось загрузить жалобы.');
    } finally {
      setBusy(false);
    }
  };

  const handleUpdateReport = async (report: ModerationReport, status: 'reviewing' | 'resolved' | 'rejected') => {
    if (!token || !selectedConversation) return;
    try {
      await updateModerationReport(token, selectedConversation.id, report.id, status);
      setModerationReports(previous => previous.map(item => item.id === report.id ? { ...item, status, handler_name: user?.name || item.handler_name } : item));
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось обновить жалобу.');
    }
  };

  const openNotifications = async () => {
    if (!token) return;
    setBusy(true);
    setError('');
    try {
      const result = await getNotifications(token);
      setNotifications(result.notifications);
      setScreen('notifications');
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось загрузить уведомления.');
    } finally {
      setBusy(false);
    }
  };

  const handleOpenNotification = async (notification: MessengerNotification) => {
    if (!token) return;
    try {
      await markNotificationRead(token, notification.id);
      setNotifications(previous => previous.filter(item => item.id !== notification.id));
      if (notification.chat_id) {
        const list = await getConversations(token);
        setConversations(list);
        const conversation = list.find(item => item.id === notification.chat_id);
        if (conversation) await openConversation(conversation);
      }
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось открыть уведомление.');
    }
  };

  const openDevices = async () => {
    if (!token) return;
    setBusy(true);
    setError('');
    try {
      setDevices(await getDevices(token));
      setScreen('devices');
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось загрузить устройства.');
    } finally {
      setBusy(false);
    }
  };

  const handleUnlockDeviceManagement = () => {
    if (!user) return;
    let secret: Uint8Array | null = null;
    try {
      secret = deriveAccountSecret(deviceSeedMnemonic, deviceSeedPassphrase);
      if (encodeBase64(nacl.scalarMult.base(secret)) !== user.public_key) {
        throw new Error('Seed v2 не совпадает с публичным ключом аккаунта.');
      }
      setAccountSecret(secret.slice());
      setDeviceSeedMnemonic('');
      setDeviceSeedPassphrase('');
      secret.fill(0);
    } catch (exception) {
      secret?.fill(0);
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось проверить Seed v2.');
    }
  };

  const handleShareKeysToDevice = async (target: MessengerDevice) => {
    if (!token || !deviceId || !devicePrivateKey) return;
    setBusy(true);
    setError('');
    try {
      const chats = await getShareableChats(token, deviceId);
      const prepared: Array<{ chatId: number; encryptedDeviceKeys: Array<{ key_epoch: number; encrypted_key: string; nonce: string }> }> = [];
      for (const chat of chats) {
        const keyData = await getChatKey(token, chat.id, deviceId);
        const envelopes = keyData.key_epochs?.length ? keyData.key_epochs : [{
          key_epoch: keyData.key_epoch,
          encrypted_key: keyData.encrypted_key,
          nonce: keyData.nonce,
          initiator_public_key: keyData.initiator_public_key,
          key_scope: keyData.key_scope,
        }];
        const keys = decryptChatKeyEnvelopes(envelopes, devicePrivateKey, accountSecret ?? undefined);
        if (keys.size !== envelopes.length) {
          throw new Error(`Не все версии ключей чата «${chat.name}» доступны на этом устройстве. Передача отменена до отправки.`);
        }
        const encryptedDeviceKeys = envelopes.map(envelope => {
          const key = keys.get(Number(envelope.key_epoch) || 1);
          if (!key) throw new Error(`Не найден ключ версии ${envelope.key_epoch} чата «${chat.name}».`);
          return {
            key_epoch: Number(envelope.key_epoch) || 1,
            ...encryptChatKeyForDevice(key, target.public_key, devicePrivateKey),
          };
        });
        prepared.push({ chatId: chat.id, encryptedDeviceKeys });
      }

      let transferred = 0;
      for (const item of prepared) {
        await shareDeviceChatKeys(token, deviceId, target.id, item.chatId, item.encryptedDeviceKeys);
        transferred += 1;
      }
      setNotice(`Ключи переданы для ${transferred} из ${prepared.length} чатов. На целевом устройстве обновите список диалогов.`);
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось передать ключи устройству.');
    } finally {
      setBusy(false);
    }
  };

  const handleRevokeDevice = async (device: MessengerDevice) => {
    if (!token || !accountSecret || !user?.public_key) {
      setError('Сначала подтвердите Seed v2 для управления устройствами.');
      return;
    }
    setBusy(true);
    setError('');
    try {
      const challenge = await createSeedChallenge(token, user.public_key);
      const proof = openSeedChallenge(challenge, accountSecret);
      await revokeDevice(token, device.id, {
        challenge_id: challenge.challenge_id,
        public_key: user.public_key,
        challenge_response: encodeBase64(proof),
      });
      setDevices(await getDevices(token));
      setNotice('Устройство отозвано. В затронутых чатах потребуется обновить ключи.');
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось отозвать устройство.');
    } finally {
      setBusy(false);
    }
  };

  const handleToggleFavorite = async (conversation: Conversation) => {
    if (!token) return;
    const next = !conversation.is_favorite;
    try {
      await setChatFavorite(token, conversation.id, next);
      setConversations(previous => previous.map(item => item.id === conversation.id ? { ...item, is_favorite: next } : item));
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось изменить избранное.');
    }
  };

  const handleMoveChatToFolder = async (conversation: Conversation, folderId: number | null) => {
    if (!token) return;
    try {
      await moveChatToFolder(token, conversation.id, folderId);
      setConversations(previous => previous.map(item => item.id === conversation.id ? { ...item, folder_id: folderId } : item));
      setFolders(await getChatFolders(token));
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось переместить чат.');
    }
  };

  const handleCreateFolder = async () => {
    if (!token || !folderName.trim()) return;
    try {
      const folder = await createChatFolder(token, folderName.trim());
      setFolders(previous => [...previous, folder]);
      setFolderName('');
      setFolderComposerOpen(false);
      setActiveFolderId(folder.id);
      setFavoritesOnly(false);
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось создать папку.');
    }
  };

  const refreshContacts = async (query = contactQuery) => {
    if (!token) return;
    setError('');
    try {
      const result = await getContacts(token, query.trim());
      setContacts(result);
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось загрузить контакты.');
    }
  };

  const openContacts = async () => {
    setScreen('contacts');
    await refreshContacts('');
  };

  const openContactConversation = async (contact: MessengerContact) => {
    if (!token || !user || !deviceId || !devicePrivateKey) return;
    const existing = conversations.find(item =>
      item.type === 'personal' && item.participants.some(participant => participant.id === contact.id),
    );
    if (existing) {
      await openConversation(existing);
      return;
    }

    setBusy(true);
    setError('');
    let chatKey: Uint8Array | null = null;
    try {
      const devicesByUser = await getDevicePublicKeys(token, [user.id, contact.id]);
      const ownDevices = (devicesByUser[String(user.id)] ?? []).filter(item => Boolean(item.public_key));
      const targetDevices = (devicesByUser[String(contact.id)] ?? []).filter(item => Boolean(item.public_key));
      const allDevices = [...ownDevices, ...targetDevices];
      const currentDevice = ownDevices.find(item => item.device_uuid === deviceId);
      if (!currentDevice) throw new Error('Текущее устройство не найдено в реестре ключей. Восстановите регистрацию устройства.');
      if (targetDevices.length === 0) throw new Error('У собеседника ещё нет зарегистрированного устройства DESChat.');

      chatKey = createChatKey();
      const encryptedDeviceKeys = allDevices.map(device => ({
        device_id: device.id,
        ...encryptChatKeyForDevice(chatKey as Uint8Array, device.public_key, devicePrivateKey),
      }));
      const chatId = await createPersonalConversation(token, contact.id, deviceId, encryptedDeviceKeys);
      chatKey.fill(0);
      chatKey = null;

      const updatedList = await getConversations(token);
      setConversations(updatedList);
      const created = updatedList.find(item => item.id === chatId);
      if (!created) throw new Error('Чат создан, но не появился в списке. Обновите диалоги.');
      await openConversation(created);
    } catch (exception) {
      chatKey?.fill(0);
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось создать защищённый чат.');
    } finally {
      setBusy(false);
    }
  };

  const handleOpenSavedMessages = async () => {
    if (!token || !user || !deviceId || !devicePrivateKey) return;
    setBusy(true);
    setError('');
    let savedKey: Uint8Array | null = null;
    try {
      const devicesByUser = await getDevicePublicKeys(token, [user.id]);
      const ownDevices = (devicesByUser[String(user.id)] ?? []).filter(item => Boolean(item.public_key));
      if (!ownDevices.length) throw new Error('Нет активных устройств для создания «Сохранённых сообщений».');
      savedKey = createChatKey();
      const encryptedDeviceKeys = ownDevices.map(device => ({
        device_id: device.id,
        ...encryptChatKeyForDevice(savedKey as Uint8Array, device.public_key, devicePrivateKey),
      }));
      await createSavedMessages(token, deviceId, encryptedDeviceKeys);
      savedKey.fill(0);
      savedKey = null;
      await loadChatList(token);
      const list = await getConversations(token);
      const saved = list.find(item => item.type === 'saved');
      if (!saved) throw new Error('Сохранённые сообщения созданы, но не появились в списке.');
      await openConversation(saved);
    } catch (exception) {
      savedKey?.fill(0);
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось открыть сохранённые сообщения.');
    } finally {
      setBusy(false);
    }
  };

  const handleCreateGroup = async () => {
    if (!token || !user || !deviceId || !devicePrivateKey) return;
    if (!groupName.trim() || selectedGroupUserIds.length < 1) {
      setError('Укажите название группы и выберите хотя бы одного участника.');
      return;
    }
    setBusy(true);
    setError('');
    let chatKey: Uint8Array | null = null;
    try {
      const participantIds = [user.id, ...selectedGroupUserIds];
      const devicesByUser = await getDevicePublicKeys(token, participantIds);
      const allDevices = participantIds.flatMap(id => (devicesByUser[String(id)] ?? []).filter(item => Boolean(item.public_key)));
      const ownDevice = (devicesByUser[String(user.id)] ?? []).find(item => item.device_uuid === deviceId && Boolean(item.public_key));
      if (!ownDevice) throw new Error('Текущее устройство не найдено в реестре ключей.');
      for (const id of selectedGroupUserIds) {
        if (!(devicesByUser[String(id)] ?? []).some(item => Boolean(item.public_key))) {
          throw new Error('У одного из выбранных участников нет зарегистрированного устройства DESChat.');
        }
      }
      chatKey = createChatKey();
      const encryptedDeviceKeys = allDevices.map(device => ({
        device_id: device.id,
        ...encryptChatKeyForDevice(chatKey as Uint8Array, device.public_key, devicePrivateKey),
      }));
      const chatId = await createGroupConversation(
        token,
        groupName.trim(),
        selectedGroupUserIds,
        deviceId,
        encryptedDeviceKeys,
      );
      chatKey.fill(0);
      chatKey = null;
      const updatedList = await getConversations(token);
      setConversations(updatedList);
      const created = updatedList.find(item => item.id === chatId);
      if (!created) throw new Error('Группа создана, но не появилась в списке.');
      setGroupMode(false);
      setGroupName('');
      setSelectedGroupUserIds([]);
      setScreen('chats');
      await openConversation(created);
    } catch (exception) {
      chatKey?.fill(0);
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось создать группу.');
    } finally {
      setBusy(false);
    }
  };

  const toggleGroupUser = (userId: number) => {
    setSelectedGroupUserIds(previous =>
      previous.includes(userId) ? previous.filter(id => id !== userId) : [...previous, userId],
    );
  };

  const handleSendContactRequest = async (contact: MessengerContact) => {
    if (!token) return;
    setBusy(true);
    setError('');
    try {
      await sendContactRequest(token, contact.id);
      await refreshContacts(contactQuery);
      setNotice('Заявка отправлена.');
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось отправить заявку.');
    } finally {
      setBusy(false);
    }
  };

  const handleAcceptContactRequest = async (requestId: number) => {
    if (!token) return;
    setBusy(true);
    setError('');
    try {
      await acceptContactRequest(token, requestId);
      await refreshContacts(contactQuery);
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось принять заявку.');
    } finally {
      setBusy(false);
    }
  };

  const handleBarcode = async ({ data }: { data: string }) => {
    if (scanLock.current || !token) return;
    const match = data.match(/^https:\/\/daodes\.space\/login\/qr\/([0-9a-f-]{36})\/?$/i);
    if (!match) {
      setError('Это не QR-код входа DAODES. Наведите камеру на код с экрана компьютера.');
      return;
    }
    scanLock.current = true;
    setBusy(true);
    setError('');
    try {
      const details = await getQrLoginDetails(match[1], token);
      setPendingChallenge(match[1]);
      setPendingBrowserName(details.browser_name);
      setPendingExpiresAt(details.expires_at);
      setScreen('confirmQr');
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'QR-запрос недоступен.');
    } finally {
      setBusy(false);
      scanLock.current = false;
    }
  };

  const handleApproveQr = async () => {
    if (!token || !pendingChallenge) return;
    setBusy(true);
    setError('');
    try {
      await approveQrLogin(pendingChallenge, token);
      setNotice('Вход на компьютере подтверждён.');
      setPendingChallenge(null);
      setScreen('chats');
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось подтвердить вход.');
    } finally {
      setBusy(false);
    }
  };

  if (activeCall) {
    return (
      <NativeGroupCallScreen
        serverUrl={activeCall.serverUrl}
        token={activeCall.token}
        chatKey={activeCall.chatKey}
        themeColors={colors}
        themePreferences={themePreferences}
        onLeave={() => {
          activeCall.chatKey.fill(0);
          setActiveCall(null);
        }}
        onError={message => setError(localizedError(message))}
      />
    );
  }

  if (busy && !user && screen === 'login') {
    return <View style={styles.center}><ActivityIndicator color={colors.accent} size="large" /><Text style={styles.muted}>Подготавливаем защищённое подключение…</Text></View>;
  }

  if (screen === 'confirmQr') {
    return (
      <View style={styles.scanScreen}>
        <Pressable onPress={() => { setPendingChallenge(null); setScreen('chats'); }} style={styles.backButton}><Text style={styles.backText}>‹ Отмена</Text></Pressable>
        <View style={styles.card}>
          <Text style={styles.eyebrow}>ЗАПРОС НА ВХОД</Text>
          <Text style={styles.heading}>Подтвердить вход?</Text>
          <Text style={styles.bodyText}>Компьютер запрашивает вход в ваш аккаунт DAODES.</Text>
          <View style={styles.metaRow}><Text style={styles.metaLabel}>Устройство</Text><Text style={styles.metaValue}>{pendingBrowserName}</Text></View>
          <View style={styles.metaRow}><Text style={styles.metaLabel}>Срок действия</Text><Text style={styles.metaValue}>{pendingExpiresAt ? new Date(pendingExpiresAt.replace(' ', 'T') + 'Z').toLocaleTimeString('ru-RU') : 'Ограничен'}</Text></View>
          <Text style={styles.muted}>Подтверждайте только если вы сами начали вход на этом компьютере.</Text>
          {error ? <Text style={styles.error}>{error}</Text> : null}
          <Pressable style={styles.primaryButton} onPress={handleApproveQr} disabled={busy}><Text style={styles.primaryButtonText}>{busy ? 'Подтверждаем…' : 'Подтвердить вход на компьютере'}</Text></Pressable>
        </View>
      </View>
    );
  }

  if (screen === 'scan') {
    return (
      <View style={styles.scanScreen}>
        <Pressable onPress={() => setScreen('chats')} style={styles.backButton}><Text style={styles.backText}>‹ Назад</Text></Pressable>
        <Text style={styles.heading}>Подтверждение входа</Text>
        <Text style={styles.muted}>Наведите камеру на QR-код на компьютере.</Text>
        {cameraPermission?.granted ? (
          <View style={styles.cameraFrame}>
            <CameraView style={StyleSheet.absoluteFill} facing="back" barcodeScannerSettings={{ barcodeTypes: ['qr'] }} onBarcodeScanned={handleBarcode} />
            <View pointerEvents="none" style={styles.scanCorners} />
          </View>
        ) : (
          <View style={styles.card}>
            <Text style={styles.bodyText}>Для подтверждения входа нужен доступ к камере.</Text>
            <Pressable style={styles.primaryButton} onPress={requestCameraPermission}><Text style={styles.primaryButtonText}>Разрешить камеру</Text></Pressable>
          </View>
        )}
        {busy ? <ActivityIndicator color={colors.accent} /> : null}
        {error ? <Text style={styles.error}>{error}</Text> : null}
      </View>
    );
  }

  if (screen === 'seedLogin') {
    return (
      <KeyboardAvoidingView style={styles.container} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
          <Pressable onPress={() => { setError(''); setMnemonic(''); setPassphrase(''); setScreen('login'); }}>
            <Text style={styles.backText}>‹ Способы входа</Text>
          </Pressable>
          <View style={styles.authBrand}>
            <Image source={require('./assets/daodes-logo.jpg')} style={styles.authLogo} resizeMode="contain" />
            <Text style={styles.authBrandProduct}>DESChat</Text>
          </View>
          <View style={styles.card}>
            <Text style={styles.eyebrow}>КРИПТОГРАФИЧЕСКАЯ АВТОРИЗАЦИЯ</Text>
            <Text style={styles.heading}>Вход по Seed v2</Text>
            <Text style={styles.bodyText}>Введите 24 слова восстановления и секретную фразу. Они обрабатываются только на этом устройстве. Сервер получает только публичный ключ и одноразовое доказательство владения.</Text>
            <Text style={styles.fieldLabel}>24 слова восстановления (BIP-39)</Text>
            <TextInput
              value={mnemonic}
              onChangeText={setMnemonic}
              placeholder="Введите 24 слова через пробел"
              placeholderTextColor={colors.muted}
              multiline
              autoCapitalize="none"
              autoCorrect={false}
              style={[styles.input, styles.multiline]}
              editable={!busy}
              textContentType="none"
            />
            <Text style={styles.fieldLabel}>Секретная фраза</Text>
            <TextInput
              value={passphrase}
              onChangeText={setPassphrase}
              placeholder="Ваша секретная фраза"
              placeholderTextColor={colors.muted}
              secureTextEntry
              autoCapitalize="none"
              autoCorrect={false}
              style={styles.input}
              editable={!busy}
              textContentType="none"
              onSubmitEditing={handleSeedLogin}
            />
            <Text style={styles.warning}>Не вводите Seed на чужом устройстве. Сотрудники DAODES никогда не запрашивают ваши слова или секретную фразу.</Text>
            {error ? <Text style={styles.error}>{error}</Text> : null}
            <Pressable
              style={[styles.primaryButton, busy || !mnemonic.trim() || !passphrase.trim() ? styles.disabledButton : null]}
              onPress={handleSeedLogin}
              disabled={busy || !mnemonic.trim() || !passphrase.trim()}
            >
              {busy ? <ActivityIndicator color={colors.background} /> : <Text style={styles.primaryButtonText}>Проверить Seed и войти</Text>}
            </Pressable>
          </View>
        </ScrollView>
      </KeyboardAvoidingView>
    );
  }

  if (screen === 'unlockSeed' && user && selectedConversation) {
    return (
      <KeyboardAvoidingView style={styles.container} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
          <Pressable onPress={() => { setError(''); setScreen('chats'); }}><Text style={styles.backText}>‹ Диалоги</Text></Pressable>
          <Text style={styles.heading}>Разблокировать историю</Text>
          <Text style={styles.bodyText}>Некоторые старые версии ключа чата были зашифрованы непосредственно с помощью Seed v2. Чтобы прочитать эти сообщения, введите свой секрет восстановления.</Text>
          <TextInput value={unlockMnemonic} onChangeText={setUnlockMnemonic} placeholder="24 слова Seed v2" placeholderTextColor={colors.muted} multiline autoCapitalize="none" autoCorrect={false} style={[styles.input, styles.multiline]} />
          <TextInput value={unlockPassphrase} onChangeText={setUnlockPassphrase} placeholder="Секретная фраза восстановления" placeholderTextColor={colors.muted} secureTextEntry autoCapitalize="none" autoCorrect={false} style={styles.input} />
          {error ? <Text style={styles.error}>{error}</Text> : null}
          <Pressable style={styles.primaryButton} onPress={handleUnlockLegacySeed} disabled={busy || !unlockMnemonic.trim() || !unlockPassphrase.trim()}>
            {busy ? <ActivityIndicator color={colors.background} /> : <Text style={styles.primaryButtonText}>Разблокировать переписку</Text>}
          </Pressable>
        </ScrollView>
      </KeyboardAvoidingView>
    );
  }

  if (screen === 'setup' && user) {
    return (
      <KeyboardAvoidingView style={styles.container} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
          <Text style={styles.brand}>DESChat</Text>
          <Text style={styles.heading}>Защищённое устройство</Text>
          <Text style={styles.bodyText}>
            {isSeedMigration
              ? 'Для этого аккаунта ещё не настроен Seed v2. Создайте резервную фразу и сохраните её отдельно.'
              : 'Введите существующие 24 слова Seed v2 и секретную фразу. Они нужны только для восстановления ключа устройства и не отправляются на сервер.'}
          </Text>
          {isSeedMigration ? (
            <>
              <Pressable style={styles.secondaryButton} onPress={handleGenerateSeed}><Text style={styles.secondaryButtonText}>{generatedSeed ? 'Создать другую фразу' : 'Создать Seed v2'}</Text></Pressable>
              {generatedSeed ? (
                <View style={styles.card}>
                  <Text style={styles.eyebrow}>24 СЛОВА ДЛЯ ВОССТАНОВЛЕНИЯ</Text>
                  <Text selectable style={styles.seedText}>{mnemonic}</Text>
                  <Text style={styles.eyebrow}>СЕКРЕТНАЯ ФРАЗА</Text>
                  <Text selectable style={styles.seedText}>{passphrase}</Text>
                  <Text style={styles.warning}>Сохраните оба секрета офлайн. Потеря любого из них лишит возможности восстановить ключи. Не отправляйте их никому.</Text>
                  <Pressable style={styles.checkRow} onPress={() => setBackupConfirmed(!backupConfirmed)}>
                    <Text style={styles.checkMark}>{backupConfirmed ? '☑' : '□'}</Text>
                    <Text style={styles.bodyText}>Я сохранил 24 слова и секретную фразу отдельно.</Text>
                  </Pressable>
                </View>
              ) : null}
              <TextInput value={currentPassword} onChangeText={setCurrentPassword} placeholder="Текущий пароль DAODES" placeholderTextColor={colors.muted} secureTextEntry style={styles.input} />
            </>
          ) : (
            <>
              <TextInput value={mnemonic} onChangeText={setMnemonic} placeholder="24 слова восстановления (BIP-39)" placeholderTextColor={colors.muted} multiline autoCapitalize="none" autoCorrect={false} style={[styles.input, styles.multiline]} />
              <TextInput value={passphrase} onChangeText={setPassphrase} placeholder="Секретная фраза" placeholderTextColor={colors.muted} autoCapitalize="none" autoCorrect={false} secureTextEntry style={styles.input} />
            </>
          )}
          {!isSeedMigration && devices.filter(item => !item.revoked_at).length > 0 ? (
            <View style={styles.card}>
              <Text style={styles.eyebrow}>ВОССТАНОВИТЬ ПРЕЖНЮЮ ИДЕНТИЧНОСТЬ</Text>
              <Text style={styles.muted}>Выберите устройство, ключи которого нужно восстановить. Для восстановления истории используйте запись именно этого браузера или устройства.</Text>
              {devices.filter(item => !item.revoked_at).map(item => (
                <Pressable key={item.device_uuid} style={[styles.deviceChoice, selectedDeviceId === item.device_uuid ? styles.deviceChoiceActive : null]} onPress={() => setSelectedDeviceId(item.device_uuid)}>
                  <Text style={styles.deviceName}>{item.device_name || 'Браузер DAODES'}</Text>
                  <Text style={styles.muted}>{item.last_seen_at ? new Date(item.last_seen_at).toLocaleString('ru-RU') : 'Дата активности неизвестна'}</Text>
                  <Text style={styles.muted}>ID: {item.device_uuid.slice(0, 8)}…</Text>
                </Pressable>
              ))}
              <Pressable style={[styles.deviceChoice, selectedDeviceId === null ? styles.deviceChoiceActive : null]} onPress={() => setSelectedDeviceId(null)}>
                <Text style={styles.deviceName}>Зарегистрировать новое устройство</Text>
                <Text style={styles.muted}>Используйте только если хотите начать с новой идентичности и можете передать ей ключи с другого устройства.</Text>
              </Pressable>
            </View>
          ) : null}
          {error ? <Text style={styles.error}>{error}</Text> : null}
          <Pressable style={styles.primaryButton} onPress={handleDeviceSetup} disabled={busy || (isSeedMigration && (!generatedSeed || !backupConfirmed || !currentPassword))}>
            {busy ? <ActivityIndicator color={colors.background} /> : <Text style={styles.primaryButtonText}>{selectedDeviceId ? 'Восстановить прежнее устройство' : 'Настроить защищённое устройство'}</Text>}
          </Pressable>
          <Pressable style={styles.secondaryButton} onPress={handleLogout}><Text style={styles.secondaryButtonText}>Выйти из аккаунта</Text></Pressable>
        </ScrollView>
      </KeyboardAvoidingView>
    );
  }

  if (screen === 'moderation' && selectedConversation) {
    return (
      <View style={styles.container}>
        <View style={styles.chatHeader}>
          <Pressable onPress={() => setScreen('conversation')}><Text style={styles.backText}>‹ {selectedConversation.name}</Text></Pressable>
          <Text style={styles.chatTitle}>Модерация</Text>
          <Pressable onPress={openModeration}><Text style={styles.backText}>Обновить</Text></Pressable>
        </View>
        {error ? <Text style={styles.error}>{error}</Text> : null}
        <ScrollView style={styles.chatList}>
          {moderationReports.map(report => (
            <View key={report.id} style={styles.meetingRow}>
              <Text style={styles.conversationName}>{translateReportReason(report.reason)} · {translateReportStatus(report.status)}</Text>
              <Text style={styles.muted}>Сообщение от {report.message_author_name} · пожаловался {report.reporter_name}</Text>
              <Text style={styles.messageText}>{report.message_text}</Text>
              <View style={styles.meetingActions}>
                <Pressable onPress={() => handleUpdateReport(report, 'reviewing')}><Text style={styles.backText}>В работу</Text></Pressable>
                <Pressable onPress={() => handleUpdateReport(report, 'resolved')}><Text style={styles.backText}>Решено</Text></Pressable>
                <Pressable onPress={() => handleUpdateReport(report, 'rejected')}><Text style={styles.dangerButtonText}>Отклонить</Text></Pressable>
              </View>
            </View>
          ))}
          {!moderationReports.length ? <Text style={styles.muted}>Новых жалоб нет.</Text> : null}
        </ScrollView>
      </View>
    );
  }

  if (screen === 'channelStories' && selectedConversation) {
    return (
      <View style={styles.container}>
        <View style={styles.chatHeader}>
          <Pressable onPress={() => setScreen('conversation')}><Text style={styles.backText}>‹ {selectedConversation.name}</Text></Pressable>
          <Text style={styles.chatTitle}>Истории канала</Text>
          <View style={styles.headerActions}>
            <Pressable onPress={handleCreateChannelStory}><Text style={styles.backText}>＋ История</Text></Pressable>
            <Pressable onPress={openChannelStories}><Text style={styles.backText}>Обновить</Text></Pressable>
          </View>
        </View>
        {error ? <Text style={styles.error}>{error}</Text> : null}
        <ScrollView style={styles.chatList}>
          {channelStories.map(story => (
            <View key={story.id} style={styles.storyRow}>
              <View style={styles.avatar}><Text style={styles.avatarText}>{(story.publisher_name || story.author_name).slice(0, 1).toUpperCase()}</Text></View>
              <View style={styles.conversationCopy}>
                <Text style={styles.conversationName}>{story.publisher_name || story.author_name}</Text>
                <Text style={styles.muted}>{translateMediaType(story.media_type)} · {story.viewed ? 'Просмотрено' : 'Новое'} · до {new Date(story.expires_at).toLocaleString('ru-RU')}</Text>
              </View>
              <Pressable style={styles.smallAction} onPress={() => handleOpenChannelStory(story)} disabled={busy}><Text style={styles.smallActionText}>Открыть</Text></Pressable>
              <Pressable style={styles.smallActionMuted} onPress={() => handleChannelStoryReaction(story, '❤️')}><Text style={styles.smallActionText}>{story.my_reaction === '❤️' ? '♥' : '♡'}</Text></Pressable>
            </View>
          ))}
          {!channelStories.length ? <Text style={styles.muted}>Историй канала пока нет.</Text> : null}
        </ScrollView>
      </View>
    );
  }

  if (screen === 'stories') {
    return (
      <View style={styles.container}>
        <View style={styles.chatHeader}>
          <Pressable onPress={() => setScreen('chats')}><Text style={styles.backText}>‹ Диалоги</Text></Pressable>
          <Text style={styles.chatTitle}>Истории</Text>
          <View style={styles.headerActions}>
            <Pressable onPress={handleCreateStory}><Text style={styles.backText}>＋ История</Text></Pressable>
            <Pressable onPress={openStories}><Text style={styles.backText}>Обновить</Text></Pressable>
          </View>
        </View>
        {error ? <Text style={styles.error}>{error}</Text> : null}
        <ScrollView style={styles.chatList}>
          {stories.map(story => (
            <View key={story.id} style={styles.storyRow}>
              <View style={styles.avatar}><Text style={styles.avatarText}>{story.author_name.slice(0, 1).toUpperCase()}</Text></View>
              <View style={styles.conversationCopy}>
                <Text style={styles.conversationName}>{story.author_name}{story.is_own ? ' · Вы' : ''}</Text>
                <Text style={styles.muted}>{translateMediaType(story.media_type)} · {story.viewed ? 'Просмотрено' : 'Новое'} · до {new Date(story.expires_at).toLocaleString('ru-RU')}</Text>
              </View>
              <Pressable style={styles.smallAction} onPress={() => handleOpenStory(story)} disabled={busy}><Text style={styles.smallActionText}>Открыть</Text></Pressable>
              {!story.is_own ? (
                <Pressable style={styles.smallActionMuted} onPress={() => handleStoryReaction(story, '❤️')}><Text style={styles.smallActionText}>{story.my_reaction === '❤️' ? '♥' : '♡'}</Text></Pressable>
              ) : null}
            </View>
          ))}
          {!stories.length ? <Text style={styles.muted}>Активных историй пока нет.</Text> : null}
        </ScrollView>
        {renderMainTabBar()}
      </View>
    );
  }

  if (screen === 'notifications') {
    return (
      <View style={styles.container}>
        <View style={styles.chatHeader}>
          <Pressable onPress={() => setScreen('chats')}><Text style={styles.backText}>‹ Диалоги</Text></Pressable>
          <Text style={styles.chatTitle}>Уведомления</Text>
          <Pressable onPress={openNotifications}><Text style={styles.backText}>Обновить</Text></Pressable>
        </View>
        {error ? <Text style={styles.error}>{error}</Text> : null}
        <ScrollView style={styles.chatList}>
          {notifications.map(notification => (
            <Pressable key={notification.id} style={styles.contactRow} onPress={() => handleOpenNotification(notification)}>
              <View style={styles.avatar}><Text style={styles.avatarText}>●</Text></View>
              <View style={styles.conversationCopy}>
                <Text style={styles.conversationName}>{notification.sender_name || 'Новое сообщение'}</Text>
                <Text style={styles.muted}>{notification.chat_name || 'Чат'} · {new Date(notification.created_at).toLocaleString('ru-RU')}</Text>
              </View>
              <Text style={styles.backText}>Открыть ›</Text>
            </Pressable>
          ))}
          {!notifications.length ? <Text style={styles.muted}>Новых уведомлений нет.</Text> : null}
        </ScrollView>
        {renderMainTabBar()}
      </View>
    );
  }

  if (screen === 'keyRecovery' && selectedConversation) {
    const chatRecovery = recoveryStatus?.chats.find(item => item.chat_id === selectedConversation.id);
    return (
      <View style={styles.container}>
        <View style={styles.chatHeader}>
          <Pressable onPress={() => setScreen('chats')}><Text style={styles.backText}>‹ Диалоги</Text></Pressable>
          <Text style={styles.chatTitle}>Восстановление ключа</Text>
          <Pressable onPress={refreshRecoveryStatus}><Text style={styles.backText}>Проверить</Text></Pressable>
        </View>
        <View style={styles.recoveryCard}>
          <Text style={styles.eyebrow}>ЗАЩИТА ПЕРЕПИСКИ</Text>
          {error ? <Text style={styles.error}>{error}</Text> : null}
          <Text style={styles.welcome}>Ключ чата не найден на этом устройстве</Text>
          <Text style={styles.bodyText}>Это не означает, что сообщения удалены. Сервер не может создать новый ключ вместо старого: сначала нужно найти сохранённый ключ или исходное доверенное устройство.</Text>
          <View style={styles.metaRow}>
            <Text style={styles.metaLabel}>Устройство зарегистрировано</Text>
            <Text style={styles.metaValue}>{recoveryStatus?.current_device_registered ? 'Да' : 'Нет'}</Text>
          </View>
          <View style={styles.metaRow}>
            <Text style={styles.metaLabel}>Активных устройств</Text>
            <Text style={styles.metaValue}>{recoveryStatus?.active_device_count ?? '—'}</Text>
          </View>
          <View style={styles.metaRow}>
            <Text style={styles.metaLabel}>Чатов с источником ключа</Text>
            <Text style={styles.metaValue}>{recoveryStatus?.recoverable_chat_count ?? '—'} / {recoveryStatus?.chat_count ?? '—'}</Text>
          </View>
          {chatRecovery ? (
            <View style={styles.recoveryDetail}>
              <Text style={styles.nextTitle}>{chatRecovery.chat_name || selectedConversation.name}</Text>
              <Text style={styles.muted}>Эпоха ключа: {chatRecovery.current_epoch}</Text>
              <Text style={styles.muted}>Ключ на этом устройстве: {chatRecovery.current_device_has_key ? 'Есть' : 'Нет'}</Text>
              <Text style={styles.muted}>Активных устройств с ключом: {chatRecovery.active_devices_with_current_key}</Text>
              <Text style={styles.muted}>Резервный ключ аккаунта: {chatRecovery.legacy_account_key_available ? 'Есть' : 'Не найден'}</Text>
              <Text style={styles.muted}>Требуется ротация: {chatRecovery.rotation_required ? 'Да' : 'Нет'}</Text>
            </View>
          ) : null}
          {chatRecovery?.recoverable_from_registered_device ? (
            <Text style={styles.notice}>Для этого чата есть ключ на другом активном устройстве. После доступа к нему можно передать ключ на это устройство.</Text>
          ) : null}
          {chatRecovery && !chatRecovery.recoverable_from_registered_device && !chatRecovery.recoverable_from_legacy_key ? (
            <Text style={styles.error}>Сервер не обнаружил резервного источника ключа для этого чата. Не отзывайте устройства и не сбрасывайте Seed. Без исходного приватного ключа или его резервной копии расшифровать старый ciphertext невозможно.</Text>
          ) : null}
          <Pressable style={styles.primaryButton} onPress={() => openConversation(selectedConversation)} disabled={busy}>
            <Text style={styles.primaryButtonText}>Повторить открытие чата</Text>
          </Pressable>
          <Pressable style={styles.secondaryButton} onPress={openDevices}>
            <Text style={styles.secondaryButtonText}>Открыть управление устройствами</Text>
          </Pressable>
        </View>
      </View>
    );
  }

  if (screen === 'settings' && user) {
    return (
      <View style={styles.container}>
        <View style={styles.chatHeader}>
          <Pressable onPress={() => setScreen('chats')}><Text style={styles.backText}>‹ Диалоги</Text></Pressable>
          <Text style={styles.chatTitle}>Настройки</Text>
          <View style={{ width: 56 }} />
        </View>
        <ScrollView style={styles.chatList} contentContainerStyle={{ paddingBottom: 20 }}>
          <View style={styles.settingsSection}>
            <Text style={styles.eyebrow}>ВНЕШНИЙ ВИД</Text>
            <Text style={styles.settingsHeading}>Тема приложения</Text>
            {THEME_OPTIONS.map(option => (
              <Pressable key={option.value} style={[styles.settingsOption, themePreferences.theme === option.value ? styles.settingsOptionActive : null]} onPress={() => { void updateThemePreferences({ theme: option.value }); }}>
                <View style={styles.settingsOptionCopy}>
                  <Text style={styles.settingsOptionText}>{option.label}</Text>
                  <Text style={styles.settingsOptionDescription}>{option.description}</Text>
                </View>
                <Text style={styles.settingsOptionCheck}>{themePreferences.theme === option.value ? '✓' : ''}</Text>
              </Pressable>
            ))}
            <View style={styles.settingsControlRow}>
              <Text style={styles.settingsControlLabel}>Акцентный цвет</Text>
              <View style={styles.settingsControlChoices}>
                {ACCENT_OPTIONS.map(option => {
                  const active = themePreferences.accent === option.value;
                  const swatch = resolveThemeColors({ ...themePreferences, accent: option.value }, systemColorScheme).accent;
                  return (
                    <Pressable key={option.value} style={[styles.settingsChoice, active ? styles.settingsChoiceActive : null]} onPress={() => { void updateThemePreferences({ accent: option.value }); }} accessibilityRole="button" accessibilityLabel={option.label} accessibilityState={{ selected: active }}>
                      <View style={{ flexDirection: 'row', alignItems: 'center' }}>
                        <View style={[styles.settingsSwatch, { backgroundColor: swatch }]} />
                        <Text style={[styles.settingsChoiceText, active ? styles.settingsChoiceTextActive : null]}>{option.label}</Text>
                      </View>
                    </Pressable>
                  );
                })}
              </View>
            </View>
            <View style={styles.settingsControlRow}>
              <Text style={styles.settingsControlLabel}>Плотность интерфейса</Text>
              <View style={styles.settingsControlChoices}>
                {[
                  { value: 'compact' as const, label: 'Компактная' },
                  { value: 'standard' as const, label: 'Обычная' },
                  { value: 'comfortable' as const, label: 'Свободная' },
                ].map(option => {
                  const active = themePreferences.density === option.value;
                  return <Pressable key={option.value} style={[styles.settingsChoice, active ? styles.settingsChoiceActive : null]} onPress={() => { void updateThemePreferences({ density: option.value }); }}><Text style={[styles.settingsChoiceText, active ? styles.settingsChoiceTextActive : null]}>{option.label}</Text></Pressable>;
                })}
              </View>
            </View>
            <View style={styles.settingsControlRow}>
              <Text style={styles.settingsControlLabel}>Размер текста</Text>
              <View style={styles.settingsControlChoices}>
                {[
                  { value: 'standard' as const, label: 'Стандартный' },
                  { value: 'large' as const, label: 'Крупный' },
                  { value: 'largest' as const, label: 'Очень крупный' },
                ].map(option => {
                  const active = themePreferences.textSize === option.value;
                  return <Pressable key={option.value} style={[styles.settingsChoice, active ? styles.settingsChoiceActive : null]} onPress={() => { void updateThemePreferences({ textSize: option.value }); }}><Text style={[styles.settingsChoiceText, active ? styles.settingsChoiceTextActive : null]}>{option.label}</Text></Pressable>;
                })}
              </View>
            </View>
            <View style={styles.settingsControlRow}>
              <Text style={styles.settingsControlLabel}>Анимация интерфейса</Text>
              <Pressable style={[styles.settingsOption, themePreferences.reduceMotion ? styles.settingsOptionActive : null]} onPress={() => { void updateThemePreferences({ reduceMotion: !themePreferences.reduceMotion }); }}>
                <Text style={styles.settingsOptionText}>{themePreferences.reduceMotion ? 'Уменьшенная анимация включена' : 'Обычная анимация'}</Text>
                <Text style={styles.settingsOptionCheck}>{themePreferences.reduceMotion ? '✓' : '○'}</Text>
              </Pressable>
            </View>
          </View>
          <View style={styles.settingsSection}>
            <Text style={styles.eyebrow}>АККАУНТ И БЕЗОПАСНОСТЬ</Text>
            <Pressable style={styles.settingsAction} onPress={openDevices}><Text style={styles.settingsActionText}>Управление устройствами и ключами ›</Text></Pressable>
            <Pressable style={styles.settingsAction} onPress={openNotifications}><Text style={styles.settingsActionText}>Центр уведомлений ›</Text></Pressable>
            <Pressable style={styles.settingsAction} onPress={openStories}><Text style={styles.settingsActionText}>Мои истории ›</Text></Pressable>
            <Pressable style={styles.settingsAction} onPress={handleLogout}><Text style={[styles.settingsActionText, { color: colors.danger }]}>Выйти из аккаунта</Text></Pressable>
          </View>
        </ScrollView>
        {renderMainTabBar()}
      </View>
    );
  }

  if (screen === 'devices' && user) {
    return (
      <View style={styles.container}>
        <View style={styles.chatHeader}>
          <Pressable onPress={() => setScreen('chats')}><Text style={styles.backText}>‹ Диалоги</Text></Pressable>
          <Text style={styles.chatTitle}>Устройства</Text>
          <Pressable onPress={openDevices}><Text style={styles.backText}>Обновить</Text></Pressable>
        </View>
        <Text style={styles.bodyText}>Отзыв устройства удаляет его ключевые конверты из чатов и требует ротации ключей. Старые сообщения не удаляются.</Text>
        {!accountSecret ? (
          <View style={styles.card}>
            <Text style={styles.eyebrow}>ПОДТВЕРЖДЕНИЕ SEED V2</Text>
            <TextInput value={deviceSeedMnemonic} onChangeText={setDeviceSeedMnemonic} placeholder="24 слова Seed v2" placeholderTextColor={colors.muted} multiline autoCapitalize="none" autoCorrect={false} style={[styles.input, styles.multiline]} />
            <TextInput value={deviceSeedPassphrase} onChangeText={setDeviceSeedPassphrase} placeholder="Секретная фраза восстановления" placeholderTextColor={colors.muted} secureTextEntry autoCapitalize="none" autoCorrect={false} style={styles.input} />
            <Pressable style={styles.primaryButton} onPress={handleUnlockDeviceManagement} disabled={!deviceSeedMnemonic.trim() || !deviceSeedPassphrase.trim()}>
              <Text style={styles.primaryButtonText}>Подтвердить Seed v2</Text>
            </Pressable>
          </View>
        ) : null}
        {error ? <Text style={styles.error}>{error}</Text> : null}
        {notice ? <Text style={styles.notice}>{notice}</Text> : null}
        <ScrollView style={styles.chatList}>
          {devices.map(device => (
            <View key={device.id} style={styles.deviceChoice}>
              <Text style={styles.deviceName}>{device.device_name || 'Устройство DESChat'}</Text>
              <Text style={styles.muted}>ID: {device.device_uuid}</Text>
              <Text style={styles.muted}>Последняя активность: {device.last_seen_at ? new Date(device.last_seen_at).toLocaleString('ru-RU') : 'Неизвестно'}</Text>
              <Text style={styles.muted}>{device.revoked_at ? 'Отозвано' : device.device_uuid === deviceId ? 'Текущее устройство' : 'Активно'}</Text>
              {!device.revoked_at && device.device_uuid !== deviceId ? (
                <>
                  <Pressable style={styles.secondaryButton} disabled={busy} onPress={() => Alert.alert('Передать ключи?', 'Все доступные версии ключей чатов на этом телефоне будут зашифрованы для выбранного устройства.', [
                    { text: 'Отмена', style: 'cancel' },
                    { text: 'Передать', onPress: () => { void handleShareKeysToDevice(device); } },
                  ])}>
                    <Text style={styles.secondaryButtonText}>Передать ключи чатов на это устройство</Text>
                  </Pressable>
                  <Pressable style={styles.dangerButton} disabled={busy || !accountSecret} onPress={() => Alert.alert('Отозвать устройство?', 'Его ключи будут удалены из чатов, после чего потребуется ротация ключей.', [
                    { text: 'Отмена', style: 'cancel' },
                    { text: 'Отозвать', style: 'destructive', onPress: () => { void handleRevokeDevice(device); } },
                  ])}>
                    <Text style={styles.dangerButtonText}>Отозвать устройство</Text>
                  </Pressable>
                </>
              ) : null}
            </View>
          ))}
          {!devices.length ? <Text style={styles.muted}>Зарегистрированных устройств нет.</Text> : null}
        </ScrollView>
      </View>
    );
  }

  if (screen === 'contacts') {
    return (
      <View style={styles.container}>
        <View style={styles.chatHeader}>
          <Pressable onPress={() => setScreen('chats')}><Text style={styles.backText}>‹ Диалоги</Text></Pressable>
          <Text style={styles.chatTitle}>Контакты</Text>
          <Pressable onPress={() => refreshContacts(contactQuery)}><Text style={styles.backText}>Обновить</Text></Pressable>
        </View>
        <View style={styles.groupToolbar}>
          <Pressable onPress={() => { setGroupMode(!groupMode); setSelectedGroupUserIds([]); setError(''); }}><Text style={styles.backText}>{groupMode ? 'Отмена группы' : '＋ Новая группа'}</Text></Pressable>
          {groupMode ? <Text style={styles.muted}>Выбрано: {selectedGroupUserIds.length}</Text> : null}
        </View>
        {groupMode ? (
          <View style={styles.groupComposer}>
            <TextInput value={groupName} onChangeText={setGroupName} placeholder="Название группы" placeholderTextColor={colors.muted} style={styles.searchInput} />
            <Pressable style={styles.primaryButton} onPress={handleCreateGroup} disabled={busy || selectedGroupUserIds.length < 1 || !groupName.trim()}>
              <Text style={styles.primaryButtonText}>Создать защищённую группу</Text>
            </Pressable>
          </View>
        ) : null}
        <View style={styles.searchRow}>
          <TextInput value={contactQuery} onChangeText={setContactQuery} placeholder="Поиск пользователей" placeholderTextColor={colors.muted} style={styles.searchInput} autoCapitalize="none" autoCorrect={false} />
          <Pressable style={styles.searchButton} onPress={() => refreshContacts(contactQuery)}><Text style={styles.sendButtonText}>⌕</Text></Pressable>
        </View>
        {error ? <Text style={styles.error}>{error}</Text> : null}
        {notice ? <Text style={styles.notice}>{notice}</Text> : null}
        <ScrollView style={styles.chatList}>
          {contacts?.incoming_requests.length ? <Text style={styles.sectionLabel}>ВХОДЯЩИЕ ЗАЯВКИ</Text> : null}
          {contacts?.incoming_requests.map(item => (
            <View key={item.id} style={styles.contactRow}>
              <View style={styles.conversationCopy}>
                <Text style={styles.conversationName}>{item.name}</Text>
                <Text style={styles.muted}>{item.nickname ? '@' + item.nickname : 'Запрос на добавление в контакты'}</Text>
              </View>
              <Pressable style={styles.smallAction} onPress={() => handleAcceptContactRequest(item.id)}><Text style={styles.smallActionText}>Принять</Text></Pressable>
              <Pressable style={styles.smallActionMuted} onPress={async () => { if (token) { await declineContactRequest(token, item.id); await refreshContacts(contactQuery); } }}><Text style={styles.smallActionText}>×</Text></Pressable>
            </View>
          ))}
          {contacts?.contacts.length ? <Text style={styles.sectionLabel}>МОИ КОНТАКТЫ</Text> : null}
          {contacts?.contacts.map(contact => (
            <Pressable key={contact.id} style={styles.contactRow} onPress={() => groupMode ? toggleGroupUser(contact.id) : openContactConversation(contact)}>
              <View style={styles.avatar}><Text style={styles.avatarText}>{contact.name.slice(0, 1).toUpperCase()}</Text></View>
              <View style={styles.conversationCopy}>
                <Text style={styles.conversationName}>{contact.name}</Text>
                <Text style={styles.muted}>{contact.nickname ? '@' + contact.nickname : 'Открыть защищённый чат'}</Text>
              </View>
              <Text style={styles.backText}>{groupMode ? (selectedGroupUserIds.includes(contact.id) ? '☑' : '□') : 'Чат ›'}</Text>
            </Pressable>
          ))}
          {contacts?.search_results.length ? <Text style={styles.sectionLabel}>НАЙДЕНЫ</Text> : null}
          {contacts?.search_results.map(contact => (
            <View key={contact.id} style={styles.contactRow}>
              <View style={styles.avatar}><Text style={styles.avatarText}>{contact.name.slice(0, 1).toUpperCase()}</Text></View>
              <View style={styles.conversationCopy}>
                <Text style={styles.conversationName}>{contact.name}</Text>
                <Text style={styles.muted}>{contact.nickname ? '@' + contact.nickname : 'Пользователь DAODES'}</Text>
              </View>
              <Pressable style={styles.smallAction} onPress={() => handleSendContactRequest(contact)}><Text style={styles.smallActionText}>Добавить</Text></Pressable>
            </View>
          ))}
          {contacts && !contacts.contacts.length && !contacts.incoming_requests.length && !contacts.search_results.length ? <Text style={styles.muted}>Контактов пока нет. Найдите пользователя по логину.</Text> : null}
        </ScrollView>
        {renderMainTabBar()}
      </View>
    );
  }

  if (screen === 'conversation' && selectedConversation) {
    return (
      <KeyboardAvoidingView style={styles.container} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        <View style={styles.chatHeader}>
          <Pressable onPress={() => { setScreen('chats'); setSelectedConversation(null); }}><Text style={styles.backText}>‹ Диалоги</Text></Pressable>
          <Text style={styles.chatTitle}>{selectedConversation.name}</Text>
          <View style={styles.headerActions}>
            {selectedConversation.type === 'channel' ? (
              <Pressable onPress={openChannelStories}><Text style={styles.backText}>Истории канала</Text></Pressable>
            ) : null}
            {selectedConversation.type === 'group' ? (
              <Pressable onPress={() => setTopicPanelOpen(!topicPanelOpen)}><Text style={styles.backText}>Темы</Text></Pressable>
            ) : null}
            <Pressable onPress={handleStartInstantCall} disabled={busy}><Text style={styles.backText}>Звонок</Text></Pressable>
            {['owner', 'admin', 'moderator'].includes(selectedConversation.current_role || '') ? (
              <Pressable onPress={openModeration}><Text style={styles.backText}>Жалобы</Text></Pressable>
            ) : null}
            <Pressable onPress={async () => {
              const next = !meetingPanelOpen;
              setMeetingPanelOpen(next);
              if (next && token) await refreshMeetings(selectedConversation.id, token, chatKeys, currentEpoch);
            }}><Text style={styles.backText}>Встречи</Text></Pressable>
            <Pressable onPress={refreshMessages}><Text style={styles.backText}>Обновить</Text></Pressable>
          </View>
        </View>
        {topicPanelOpen && selectedConversation.type === 'group' ? (
          <View style={styles.topicPanel}>
            <View style={styles.topicChips}>
              <Pressable style={[styles.folderChip, activeTopicId === null ? styles.folderChipActive : null]} onPress={() => handleSelectTopic(null)}>
                <Text style={styles.folderChipText}>Все сообщения</Text>
              </Pressable>
              {topics.map(topic => (
                <Pressable key={topic.id} style={[styles.folderChip, activeTopicId === topic.id ? styles.folderChipActive : null]} onPress={() => handleSelectTopic(topic.id)}>
                  <Text style={styles.folderChipText}>{topic.name}</Text>
                </Pressable>
              ))}
            </View>
            {['owner', 'admin', 'moderator'].includes(selectedConversation.current_role || '') ? (
              <View style={styles.topicCreateRow}>
                <TextInput value={topicName} onChangeText={setTopicName} placeholder="Новая тема" placeholderTextColor={colors.muted} style={styles.input} />
                <Pressable onPress={handleCreateTopic} disabled={!topicName.trim()}><Text style={styles.backText}>Создать</Text></Pressable>
              </View>
            ) : null}
          </View>
        ) : null}
        {meetingPanelOpen ? (
          <View style={styles.meetingPanel}>
            <Text style={styles.eyebrow}>ЗАЩИЩЁННЫЕ ВСТРЕЧИ</Text>
            <TextInput value={meetingTitle} onChangeText={setMeetingTitle} placeholder="Название встречи" placeholderTextColor={colors.muted} style={styles.input} />
            <TextInput value={meetingStartsAt} onChangeText={setMeetingStartsAt} placeholder="ГГГГ-ММ-ДДTЧЧ:ММ" placeholderTextColor={colors.muted} style={styles.input} />
            <TextInput value={meetingDuration} onChangeText={setMeetingDuration} placeholder="Длительность, минут" placeholderTextColor={colors.muted} keyboardType="number-pad" style={styles.input} />
            <Pressable style={styles.primaryButton} onPress={handleCreateMeeting} disabled={busy || !meetingTitle.trim()}>
              <Text style={styles.primaryButtonText}>{busy ? 'Создаём…' : 'Создать встречу'}</Text>
            </Pressable>
            {meetings.map(meeting => {
              const starts = new Date(meeting.starts_at).getTime();
              const ends = starts + meeting.duration_minutes * 60_000;
              const canJoin = meeting.status === 'scheduled' && meeting.response === 'accepted' && starts <= Date.now() + 10 * 60_000 && ends > Date.now();
              return (
                <View key={meeting.id} style={styles.meetingRow}>
                  <Text style={styles.conversationName}>{meeting.title}</Text>
                  <Text style={styles.muted}>{new Date(meeting.starts_at).toLocaleString('ru-RU')} · {meeting.duration_minutes} мин.</Text>
                  <Text style={styles.muted}>Ваш ответ: {translateMeetingResponse(meeting.response)} · Приняли: {meeting.response_counts.accepted}</Text>
                  {meeting.response === 'pending' ? (
                    <View style={styles.meetingActions}>
                      <Pressable onPress={() => handleMeetingResponse(meeting, 'accepted')}><Text style={styles.backText}>Принять</Text></Pressable>
                      <Pressable onPress={() => handleMeetingResponse(meeting, 'maybe')}><Text style={styles.backText}>Возможно</Text></Pressable>
                      <Pressable onPress={() => handleMeetingResponse(meeting, 'declined')}><Text style={styles.dangerButtonText}>Отказаться</Text></Pressable>
                    </View>
                  ) : null}
                  {canJoin ? (
                    <Pressable style={styles.primaryButton} onPress={() => handleJoinMeeting(meeting.id)} disabled={busy}>
                      <Text style={styles.primaryButtonText}>Войти в защищённый звонок</Text>
                    </Pressable>
                  ) : null}
                  {meeting.organizer_id === user?.id && meeting.status === 'scheduled' ? (
                    <Pressable onPress={() => handleDeleteMeeting(meeting.id)}><Text style={styles.dangerButtonText}>Отменить встречу</Text></Pressable>
                  ) : null}
                </View>
              );
            })}
            {!meetings.length ? <Text style={styles.muted}>Встреч пока нет.</Text> : null}
          </View>
        ) : null}
        {rotationRequired ? (
          <View style={styles.rotationBanner}>
            <Text style={styles.rotationText}>После изменения списка устройств требуется обновить ключ этого чата. История остаётся зашифрованной и доступной.</Text>
            <Pressable style={styles.primaryButton} onPress={handleRotateChatKey} disabled={busy}>
              <Text style={styles.primaryButtonText}>{busy ? 'Обновляем…' : 'Обновить ключи чата'}</Text>
            </Pressable>
          </View>
        ) : null}
        <ScrollView style={styles.messages} contentContainerStyle={styles.messagesContent}>
          {messages.length >= 50 ? (
            <Pressable style={styles.loadOlderButton} onPress={loadOlderMessages} disabled={loadingOlder}>
              <Text style={styles.backText}>{loadingOlder ? 'Загружаем…' : 'Загрузить предыдущие сообщения'}</Text>
            </Pressable>
          ) : null}
          {messages.map(message => (
            <Pressable key={message.id} style={[styles.messageBubble, message.sender.id === user?.id ? styles.myMessage : null]} onLongPress={() => {
              const ownMessage = message.sender.id === user?.id;
              const canModerate = ['owner', 'admin', 'moderator'].includes(selectedConversation.current_role || '');
              const actions: Array<{ text: string; style?: 'cancel' | 'destructive'; onPress?: () => void }> = [
                { text: 'Ответить', onPress: () => { setEditingMessage(null); setReplyingTo(message); } },
              ];
              if (ownMessage && message.message) actions.push({ text: 'Редактировать', onPress: () => handleEditMessage(message) });
              if (ownMessage || canModerate) actions.push({ text: 'Удалить', style: 'destructive', onPress: () => { void handleDeleteMessage(message); } });
              if (!ownMessage && ['group', 'channel'].includes(selectedConversation.type)) {
                actions.push({ text: 'Пожаловаться', style: 'destructive', onPress: () => Alert.alert('Отправить жалобу?', 'Расшифрованный текст этого сообщения будет передан модераторам чата.', [
                  { text: 'Спам', onPress: () => { void handleReportMessage(message, 'spam'); } },
                  { text: 'Оскорбления', onPress: () => { void handleReportMessage(message, 'abuse'); } },
                  { text: 'Домогательства', onPress: () => { void handleReportMessage(message, 'harassment'); } },
                  { text: 'Мошенничество', onPress: () => { void handleReportMessage(message, 'scam'); } },
                  { text: 'Неприемлемое', onPress: () => { void handleReportMessage(message, 'inappropriate'); } },
                  { text: 'Другое', onPress: () => { void handleReportMessage(message, 'other'); } },
                  { text: 'Отмена', style: 'cancel' },
                ]) });
              }
              actions.push({ text: 'Отмена', style: 'cancel' });
              Alert.alert('Сообщение', 'Выберите действие', actions);
            }}>
              <Text style={styles.messageSender}>{message.sender.id === user?.id ? 'Вы' : message.sender.name}</Text>
              {message.attachmentData ? (
                <View style={styles.attachmentCard}>
                  <Text style={styles.messageText}>{message.plaintext}</Text>
                  <Text style={styles.muted}>{translateMediaType(message.attachmentData.media_type)} · {Math.round((message.attachments?.[0]?.byte_size ?? 0) / 1024)} КБ</Text>
                  <Pressable onPress={() => handleDownloadAttachment(message)} disabled={busy}><Text style={styles.backText}>Скачать и открыть</Text></Pressable>
                </View>
              ) : message.pollData ? (
                <View style={styles.pollCard}>
                  <Text style={styles.pollQuestion}>{message.pollData.question}</Text>
                  {message.pollData.options.map(option => {
                    const result = pollResults.get(message.id);
                    const count = result?.counts.find(item => item.option_id === option.id)?.count ?? 0;
                    const selected = result?.my_option_ids.includes(option.id) ?? false;
                    return (
                      <Pressable key={option.id} style={[styles.pollOption, selected ? styles.pollOptionSelected : null]} onPress={() => handleVotePoll(message.id, option.id)} disabled={Boolean(result?.closed_at)}>
                        <Text style={styles.pollOptionText}>{option.text}</Text>
                        <Text style={styles.pollCount}>{count}</Text>
                      </Pressable>
                    );
                  })}
                  <Text style={styles.muted}>{pollResults.get(message.id)?.total_voters ?? 0} голосов · {pollResults.get(message.id)?.is_anonymous ? 'Анонимный' : 'Открытый'}{pollResults.get(message.id)?.closed_at ? ' · Закрыт' : ''}</Text>
                  {!pollResults.get(message.id)?.closed_at && message.sender.id === user?.id ? (
                    <Pressable onPress={() => handleClosePoll(message.id)}><Text style={styles.backText}>Закрыть опрос</Text></Pressable>
                  ) : null}
                </View>
              ) : (
                <Text style={styles.messageText}>{message.plaintext || (message.activity_only ? 'Обновление активности' : 'Сообщение недоступно')}</Text>
              )}
              <Text style={styles.messageTime}>{new Date(message.created_at).toLocaleTimeString('ru-RU', { hour: '2-digit', minute: '2-digit' })}</Text>
              <View style={styles.reactionsRow}>
                {(selectedConversation.type === 'personal' || ['owner', 'admin', 'moderator'].includes(selectedConversation.current_role || '') || canUnpinMessageIds.has(message.id)) ? (
                  <Pressable style={styles.reactionQuick} onPress={() => handleTogglePin(message.id)}>
                    <Text style={styles.reactionText}>{pinnedMessageIds.has(message.id) ? '📌' : '＋📌'}</Text>
                  </Pressable>
                ) : null}
                {message.reactions?.map(item => (
                  <Pressable key={item.reaction} style={[styles.reactionChip, item.mine ? styles.reactionMine : null]} onPress={() => handleToggleReaction(message.id, item.reaction)}>
                    <Text style={styles.reactionText}>{item.reaction} {item.count}</Text>
                  </Pressable>
                ))}
                {['👍', '❤️', '😂', '🔥'].filter(emoji => !message.reactions?.some(item => item.reaction === emoji)).map(emoji => (
                  <Pressable key={emoji} style={styles.reactionQuick} onPress={() => handleToggleReaction(message.id, emoji)}>
                    <Text style={styles.reactionText}>{emoji}</Text>
                  </Pressable>
                ))}
              </View>
            </Pressable>
          ))}
          {messages.length === 0 ? <Text style={styles.muted}>Сообщений пока нет.</Text> : null}
        </ScrollView>
        {error ? <Text style={styles.error}>{error}</Text> : null}
        {schedulePanelOpen ? (
          <View style={styles.pollComposer}>
            <Text style={styles.eyebrow}>ОТЛОЖЕННЫЕ СООБЩЕНИЯ</Text>
            <Text style={styles.muted}>Введите локальные дату и время, например 2026-12-20 18:30.</Text>
            <TextInput value={scheduleDate} onChangeText={setScheduleDate} placeholder="ГГГГ-ММ-ДД ЧЧ:ММ" placeholderTextColor={colors.muted} style={styles.input} />
            <Pressable onPress={handleScheduleMessage} disabled={busy || !draft.trim()}><Text style={styles.backText}>Запланировать текущее сообщение</Text></Pressable>
            {scheduledMessages.map(item => (
              <View key={item.id} style={styles.scheduledRow}>
                <View style={styles.conversationCopy}>
                  <Text style={styles.messageText}>{item.plaintext}</Text>
                  <Text style={styles.muted}>{new Date(item.scheduled_for).toLocaleString('ru-RU')} · {translateScheduledStatus(item.status)}</Text>
                </View>
                <Pressable onPress={() => handleDeleteScheduled(item.id)}><Text style={styles.dangerButtonText}>Удалить</Text></Pressable>
              </View>
            ))}
            {!scheduledMessages.length ? <Text style={styles.muted}>Отложенных сообщений нет.</Text> : null}
          </View>
        ) : null}
        {pollComposer ? (
          <View style={styles.pollComposer}>
            <Text style={styles.eyebrow}>НОВЫЙ ОПРОС</Text>
            <TextInput value={pollQuestion} onChangeText={setPollQuestion} placeholder="Вопрос" placeholderTextColor={colors.muted} style={styles.input} />
            <TextInput value={pollOptionsText} onChangeText={setPollOptionsText} placeholder={'Вариант 1\nВариант 2\nВариант 3'} placeholderTextColor={colors.muted} style={[styles.input, styles.multiline]} multiline />
            <View style={styles.pollSettings}>
              <Pressable onPress={() => setPollAnonymous(!pollAnonymous)}><Text style={styles.backText}>{pollAnonymous ? '☑ Анонимный' : '□ Открытый'}</Text></Pressable>
              <Pressable onPress={() => setPollMultiple(!pollMultiple)}><Text style={styles.backText}>{pollMultiple ? '☑ Несколько ответов' : '□ Один ответ'}</Text></Pressable>
            </View>
            <View style={styles.pollSettings}>
              <Pressable onPress={() => setPollComposer(false)}><Text style={styles.muted}>Отмена</Text></Pressable>
              <Pressable onPress={handleCreatePoll} disabled={busy}><Text style={styles.backText}>{busy ? 'Создаём…' : 'Создать опрос'}</Text></Pressable>
            </View>
          </View>
        ) : null}
        {replyingTo || editingMessage ? (
          <View style={styles.replyBar}>
            <View style={styles.conversationCopy}>
              <Text style={styles.eyebrow}>{editingMessage ? 'РЕДАКТИРОВАНИЕ СООБЩЕНИЯ' : `ОТВЕТ ДЛЯ ${replyingTo?.sender.name.toUpperCase()}`}</Text>
              <Text style={styles.muted} numberOfLines={1}>{editingMessage?.plaintext || replyingTo?.plaintext}</Text>
            </View>
            <Pressable onPress={() => { setReplyingTo(null); setEditingMessage(null); setDraft(''); }}><Text style={styles.backText}>×</Text></Pressable>
          </View>
        ) : null}
        <View style={styles.composer}>
          <Pressable style={styles.attachButton} onPress={handlePickAttachment} disabled={busy}><Text style={styles.attachButtonText}>＋</Text></Pressable>
          <Pressable style={styles.attachButton} onPress={() => setSchedulePanelOpen(!schedulePanelOpen)} disabled={busy}><Text style={styles.attachButtonText}>◷</Text></Pressable>
          <Pressable style={styles.attachButton} onPress={() => setPollComposer(!pollComposer)} disabled={busy}><Text style={styles.attachButtonText}>▤</Text></Pressable>
          <TextInput value={draft} onChangeText={setDraft} placeholder="Сообщение…" placeholderTextColor={colors.muted} style={styles.composerInput} multiline />
          <Pressable style={styles.sendButton} onPress={handleSend} disabled={busy || !draft.trim() || rotationRequired}><Text style={styles.sendButtonText}>➤</Text></Pressable>
        </View>
      </KeyboardAvoidingView>
    );
  }

  if (screen === 'chats' && user) {
    return (
      <View style={styles.container}>
        <View style={styles.topBar}>
          <View style={styles.brandMark}><Image source={require('./assets/daodes-logo.jpg')} style={styles.brandMarkImage} resizeMode="contain" /></View>
          <View style={styles.brandCopy}><Text style={styles.brand}>DESChat</Text><Text style={styles.brandSub}>{user.name} · защищённый мессенджер</Text></View>
          <Pressable onPress={() => { setError(''); setScreen('scan'); if (!cameraPermission?.granted) requestCameraPermission(); }}><Text style={styles.backText}>QR</Text></Pressable>
        </View>
        <View style={styles.listHeader}>
          <Text style={styles.heading}>Сообщения</Text>
          <View style={styles.headerActions}>
            <Pressable onPress={handleOpenSavedMessages} disabled={busy}><Text style={styles.backText}>Сохранённое</Text></Pressable>
            <Pressable onPress={openContacts}><Text style={styles.backText}>Контакты</Text></Pressable>
            <Pressable onPress={openStories}><Text style={styles.backText}>Истории</Text></Pressable>
            <Pressable onPress={openNotifications}><Text style={styles.backText}>Уведомления</Text></Pressable>
            <Pressable onPress={openDevices}><Text style={styles.backText}>Устройства</Text></Pressable>
            <Pressable onPress={() => token && loadChatList(token)}><Text style={styles.backText}>Обновить</Text></Pressable>
          </View>
        </View>
        {notice ? <Text style={styles.notice}>{notice}</Text> : null}
        {error ? <Text style={styles.error}>{error}</Text> : null}
        <View style={[styles.searchRow, styles.chatSearch]}>
          <TextInput value={chatSearch} onChangeText={setChatSearch} placeholder="Поиск по диалогам" placeholderTextColor={colors.muted} style={styles.searchInput} autoCapitalize="none" autoCorrect={false} accessibilityLabel="Поиск по диалогам" />
        </View>
        <View style={styles.folderFilters}>
          <Pressable style={styles.folderChip} onPress={() => { setActiveFolderId(null); setFavoritesOnly(false); }}>
            <Text style={styles.folderChipText}>Все</Text>
          </Pressable>
          <Pressable style={[styles.folderChip, favoritesOnly ? styles.folderChipActive : null]} onPress={() => { setActiveFolderId(null); setFavoritesOnly(true); }}>
            <Text style={styles.folderChipText}>★ Избранное</Text>
          </Pressable>
          {folders.map(folder => (
            <Pressable key={folder.id} style={[styles.folderChip, activeFolderId === folder.id ? styles.folderChipActive : null]} onPress={() => { setActiveFolderId(folder.id); setFavoritesOnly(false); }}>
              <Text style={styles.folderChipText}>{folder.name}</Text>
            </Pressable>
          ))}
          <Pressable style={styles.folderChip} onPress={() => setFolderComposerOpen(!folderComposerOpen)}>
            <Text style={styles.folderChipText}>＋</Text>
          </Pressable>
        </View>
        {folderComposerOpen ? (
          <View style={styles.groupComposer}>
            <TextInput value={folderName} onChangeText={setFolderName} placeholder="Название папки" placeholderTextColor={colors.muted} style={styles.searchInput} />
            <Pressable onPress={handleCreateFolder} disabled={!folderName.trim()}><Text style={styles.backText}>Создать папку</Text></Pressable>
          </View>
        ) : null}
        <ScrollView style={styles.chatList}>
          {conversations.filter(conversation => {
            if (favoritesOnly && !conversation.is_favorite) return false;
            if (activeFolderId !== null && conversation.folder_id !== activeFolderId) return false;
            if (chatSearch.trim() && !conversation.name.toLocaleLowerCase().includes(chatSearch.trim().toLocaleLowerCase())) return false;
            return true;
          }).map(conversation => (
            <Pressable key={conversation.id} style={styles.conversationRow} onPress={() => openConversation(conversation)}>
              <View style={styles.avatar}><Text style={styles.avatarText}>{conversation.name.slice(0, 1).toUpperCase()}</Text></View>
              <View style={styles.conversationCopy}>
                <Text style={styles.conversationName}>{conversation.name}</Text>
                <Text style={styles.muted}>{conversation.latest_message ? `${conversation.latest_message.sender_name || 'Сообщение'} · ${new Date(conversation.latest_message.created_at).toLocaleTimeString('ru-RU', { hour: '2-digit', minute: '2-digit' })}` : 'Начните общение'}</Text>
              </View>
              <View style={styles.conversationActions}>
                <Pressable onPress={event => { event.stopPropagation(); void handleToggleFavorite(conversation); }}><Text style={styles.backText}>{conversation.is_favorite ? '★' : '☆'}</Text></Pressable>
                <Pressable onPress={event => {
                  event.stopPropagation();
                  Alert.alert('Папка чата', 'Выберите папку для этого диалога.', [
                    { text: 'Без папки', onPress: () => { void handleMoveChatToFolder(conversation, null); } },
                    ...folders.map(folder => ({ text: folder.name, onPress: () => { void handleMoveChatToFolder(conversation, folder.id); } })),
                    { text: 'Отмена', style: 'cancel' },
                  ]);
                }}><Text style={styles.backText}>▾</Text></Pressable>
              </View>
              {conversation.unread_count > 0 ? <View style={styles.unread}><Text style={styles.unreadText}>{conversation.unread_count}</Text></View> : null}
            </Pressable>
          ))}
          {conversations.length === 0 ? <Text style={styles.muted}>Диалогов пока нет.</Text> : null}
        </ScrollView>
        {renderMainTabBar()}
      </View>
    );
  }

  return (
    <KeyboardAvoidingView style={styles.container} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
      <ScrollView contentContainerStyle={styles.loginContent} keyboardShouldPersistTaps="handled">
        <View style={styles.authBrand}>
          <Image source={require('./assets/daodes-logo.jpg')} style={styles.authLogo} resizeMode="contain" />
          <Text style={styles.authBrandProduct}>DESChat</Text>
        </View>
        <Text style={styles.loginSubtitle}>Защищённые разговоры. Ваши ключи остаются вашими.</Text>
        <View style={styles.card}>
          <Text style={styles.eyebrow}>БЕЗОПАСНЫЙ ВХОД</Text>
          <Pressable style={styles.primaryButton} onPress={() => { setError(''); setScreen('seedLogin'); }} disabled={busy}>
            <Text style={styles.primaryButtonText}>Войти по Seed v2</Text>
          </Pressable>
          <Text style={styles.authHint}>24 слова восстановления и дополнительная секретная фраза</Text>
          <View style={styles.authDivider}><View style={styles.authDividerLine} /><Text style={styles.authDividerText}>ИЛИ ПО ПАРОЛЮ</Text><View style={styles.authDividerLine} /></View>
          <Text style={styles.fieldLabel}>Логин DAODES</Text>
          <TextInput value={username} onChangeText={setUsername} placeholder="Введите логин" placeholderTextColor={colors.muted} autoCapitalize="none" autoCorrect={false} style={styles.input} editable={!busy} />
          <Text style={styles.fieldLabel}>Пароль</Text>
          <TextInput value={password} onChangeText={setPassword} placeholder="Пароль аккаунта" placeholderTextColor={colors.muted} secureTextEntry autoCapitalize="none" style={styles.input} editable={!busy} onSubmitEditing={handleLogin} />
          {error ? <Text style={styles.error}>{error}</Text> : null}
          <Pressable style={[styles.secondaryButton, busy || !username.trim() || !password ? styles.disabledButton : null]} onPress={handleLogin} disabled={busy || !username.trim() || !password}>
            {busy ? <ActivityIndicator color={colors.accent} /> : <Text style={styles.secondaryButtonText}>Войти по логину и паролю</Text>}
          </Pressable>
        </View>
        <Text style={styles.footer}>Ключи устройства и токен хранятся в защищённом хранилище Android.</Text>
      </ScrollView>
    </KeyboardAvoidingView>
  );
}

const createStyles = (colors: ThemeColors, preferences: ThemePreferences) => {
  const densityScale = getDensityScale(preferences.density);
  const textScale = getTextScale(preferences.textSize);
  return StyleSheet.create({
  recoveryCard: { backgroundColor: colors.surface, borderColor: colors.border, borderWidth: 1, borderRadius: 22, padding: 20 * densityScale, marginTop: 18 * densityScale },
  recoveryDetail: { backgroundColor: colors.surfaceRaised, borderRadius: 14, padding: 14, marginTop: 16 },
  welcome: { color: colors.text, fontSize: 22 * textScale, lineHeight: 28 * textScale, fontWeight: '800', marginBottom: 10 },
  nextTitle: { color: colors.text, fontSize: 15 * textScale, fontWeight: '800', marginBottom: 8 },
  folderFilters: { flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', gap: 8, marginBottom: 12 },
  folderChip: { borderWidth: 1, borderColor: colors.borderStrong, borderRadius: 18, paddingHorizontal: 14 * densityScale, paddingVertical: 9 * densityScale, backgroundColor: colors.surface },
  folderChipActive: { borderColor: colors.accent, backgroundColor: colors.accentSoft },
  folderChipText: { color: colors.text, fontSize: 11 * textScale, fontWeight: '700' },
  conversationActions: { flexDirection: 'row', alignItems: 'center', gap: 12, marginLeft: 8 },
  callScreen: { flex: 1, backgroundColor: colors.background, paddingTop: 54, paddingHorizontal: 18 },
  callTitle: { color: colors.text, fontSize: 23 * textScale, fontWeight: '800', textAlign: 'center' },
  callSubtitle: { color: colors.accent, fontSize: 12 * textScale, textAlign: 'center', marginTop: 6, marginBottom: 16 },
  callWaiting: { flex: 1, alignItems: 'center', justifyContent: 'center', gap: 14 },
  callContent: { flex: 1 },
  callTracks: { flexGrow: 1, gap: 10, paddingVertical: 10 },
  callVideo: { width: '100%', height: 260, borderRadius: 16, overflow: 'hidden', backgroundColor: colors.surface },
  callPlaceholder: { minHeight: 180, borderRadius: 16, backgroundColor: colors.surface, alignItems: 'center', justifyContent: 'center' },
  callControls: { flexDirection: 'row', flexWrap: 'wrap', justifyContent: 'center', gap: 8, paddingVertical: 18 },
  callControl: { backgroundColor: colors.surfaceRaised, borderRadius: 12, padding: 12 },
  callControlText: { color: colors.text, fontSize: 12 * textScale, fontWeight: '700' },
  callHangup: { backgroundColor: colors.danger, borderRadius: 12, padding: 12 },
  callHangupText: { color: colors.background, fontSize: 12 * textScale, fontWeight: '900' },
  container: { flex: 1, backgroundColor: colors.background, paddingHorizontal: 18, paddingTop: Platform.OS === 'android' ? 48 : 54 },
  center: { flex: 1, backgroundColor: colors.background, alignItems: 'center', justifyContent: 'center', gap: 14 },
  loginContent: { flexGrow: 1, justifyContent: 'center', paddingHorizontal: 4, paddingVertical: 34 },
  content: { paddingBottom: 40 },
  authBrand: { alignItems: 'center', justifyContent: 'center', marginBottom: 18, paddingVertical: 12 },
  authLogo: { width: 248, height: 166 },
  authBrandProduct: { color: colors.gold, fontSize: 17 * textScale, fontWeight: '900', letterSpacing: 4, marginTop: 3 },
  authHint: { color: colors.muted, fontSize: 11 * textScale, textAlign: 'center', marginTop: 10 },
  authDivider: { flexDirection: 'row', alignItems: 'center', gap: 10, marginTop: 24 },
  authDividerLine: { flex: 1, height: 1, backgroundColor: colors.border },
  authDividerText: { color: colors.muted, fontSize: 9 * textScale, fontWeight: '800', letterSpacing: 1 },
  loginTitle: { color: colors.text, fontSize: 34 * textScale, fontWeight: '800', textAlign: 'center', letterSpacing: 1 },
  loginSubtitle: { color: colors.muted, fontSize: 14 * textScale, lineHeight: 21 * textScale, textAlign: 'center', marginTop: 10, marginBottom: 26, paddingHorizontal: 18 },
  card: { backgroundColor: colors.surface, borderColor: colors.borderStrong, borderWidth: 1, borderRadius: 26, padding: 22 * densityScale, marginTop: 16 * densityScale, shadowColor: '#000000', shadowOffset: { width: 0, height: 10 }, shadowOpacity: 0.28, shadowRadius: 22, elevation: 10 },

  eyebrow: { color: colors.gold, fontSize: 10 * textScale, fontWeight: '900', letterSpacing: 2, marginBottom: 16 },
  heading: { color: colors.text, fontSize: 27 * textScale, lineHeight: 33 * textScale, fontWeight: '900', marginBottom: 12, letterSpacing: -0.5 },
  fieldLabel: { color: colors.text, fontSize: 12 * textScale, fontWeight: '800', letterSpacing: 0.3, marginBottom: 2, marginTop: 16 },
  input: { color: colors.text, backgroundColor: colors.background, borderColor: colors.borderStrong, borderWidth: 1, borderRadius: 15, paddingHorizontal: 16, paddingVertical: 15, fontSize: 15 * textScale, marginTop: 8 },
  multiline: { minHeight: 110, textAlignVertical: 'top' },
  primaryButton: { backgroundColor: colors.accent, borderRadius: 15, paddingHorizontal: 18, paddingVertical: 16, alignItems: 'center', justifyContent: 'center', marginTop: 18, minHeight: 54, shadowColor: colors.accent, shadowOffset: { width: 0, height: 5 }, shadowOpacity: 0.18, shadowRadius: 10, elevation: 4 },
  primaryButtonText: { color: colors.background, fontWeight: '800', fontSize: 14 * textScale, textAlign: 'center' },
  disabledButton: { opacity: 0.45 },
  secondaryButton: { borderWidth: 1, borderColor: colors.borderStrong, backgroundColor: colors.surfaceRaised, borderRadius: 15, padding: 15, alignItems: 'center', justifyContent: 'center', marginTop: 12, minHeight: 50 },
  secondaryButtonText: { color: colors.text, fontSize: 13 * textScale, fontWeight: '700' },
  footer: { color: colors.muted, fontSize: 11 * textScale, lineHeight: 17 * textScale, textAlign: 'center', marginTop: 22, paddingHorizontal: 14 },
  topBar: { flexDirection: 'row', alignItems: 'center', marginBottom: 22, paddingBottom: 15, borderBottomWidth: 1, borderBottomColor: colors.border },
  brandMark: { width: 58, height: 42, borderRadius: 12, backgroundColor: 'transparent', alignItems: 'center', justifyContent: 'center' },
  brandMarkImage: { width: 58, height: 42 },

  brandMarkText: { color: colors.background, fontSize: 25 * textScale, fontWeight: '900' },
  brandCopy: { marginLeft: 12, flex: 1 },
  brand: { color: colors.text, fontSize: 19 * textScale, fontWeight: '800' },
  brandSub: { color: colors.muted, fontSize: 10 * textScale, marginTop: 2 },
  listHeader: { flexDirection: 'column', alignItems: 'flex-start', justifyContent: 'center', marginBottom: 14, gap: 10 },
  headerActions: { flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', gap: 12 },
  groupToolbar: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginVertical: 8 },
  groupComposer: { backgroundColor: colors.surface, borderRadius: 14, padding: 12, marginBottom: 8 },
  searchRow: { flexDirection: 'row', gap: 8, marginVertical: 12 },
  searchInput: { flex: 1, color: colors.text, backgroundColor: colors.surfaceRaised, borderRadius: 12, paddingHorizontal: 14, paddingVertical: 12 },
  searchButton: { width: 46, borderRadius: 12, backgroundColor: colors.accent, alignItems: 'center', justifyContent: 'center' },
  sectionLabel: { color: colors.accent, fontSize: 10 * textScale, fontWeight: '900', letterSpacing: 1.4, marginTop: 18, marginBottom: 7 },
  storyRow: { flexDirection: 'row', alignItems: 'center', paddingVertical: 12, borderBottomWidth: 1, borderBottomColor: colors.border, gap: 8 },
  contactRow: { flexDirection: 'row', alignItems: 'center', paddingVertical: 12, borderBottomWidth: 1, borderBottomColor: colors.border, gap: 10 },
  smallAction: { backgroundColor: colors.accent, borderRadius: 10, paddingHorizontal: 12, paddingVertical: 8 },
  smallActionMuted: { borderWidth: 1, borderColor: colors.border, borderRadius: 10, paddingHorizontal: 12, paddingVertical: 8 },
  smallActionText: { color: colors.background, fontSize: 11 * textScale, fontWeight: '800' },
  chatList: { flex: 1 },
  conversationRow: { flexDirection: 'row', alignItems: 'center', paddingHorizontal: 12 * densityScale, paddingVertical: 13 * densityScale, marginBottom: 8 * densityScale, borderWidth: 1, borderColor: colors.border, borderRadius: 18, backgroundColor: colors.surface, gap: 12 },
  avatar: { width: 50, height: 50, borderRadius: 17, backgroundColor: colors.surfaceRaised, borderWidth: 1, borderColor: colors.borderStrong, alignItems: 'center', justifyContent: 'center' },
  avatarText: { color: colors.accent, fontSize: 20 * textScale, fontWeight: '800' },
  conversationCopy: { flex: 1 },
  conversationName: { color: colors.text, fontSize: 15 * textScale, fontWeight: '800', marginBottom: 5 },
  unread: { backgroundColor: colors.accent, borderRadius: 12, minWidth: 23, height: 23, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 6 },
  unreadText: { color: colors.background, fontSize: 11 * textScale, fontWeight: '900' },
  bottomActions: { paddingVertical: 10 },
  chatHeader: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingBottom: 17, borderBottomColor: colors.border, borderBottomWidth: 1 },
  chatTitle: { color: colors.text, fontSize: 17 * textScale, fontWeight: '800', flex: 1, textAlign: 'center' },
  messages: { flex: 1, marginTop: 12 },
  messagesContent: { paddingVertical: 12, gap: 10 },
  loadOlderButton: { alignSelf: 'center', padding: 10, marginBottom: 8 },
  topicPanel: { backgroundColor: colors.surfaceRaised, borderRadius: 14, padding: 10, marginTop: 8, gap: 8 },
  topicChips: { flexDirection: 'row', flexWrap: 'wrap', gap: 7 },
  topicCreateRow: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  meetingPanel: { backgroundColor: colors.surface, borderColor: colors.border, borderWidth: 1, borderRadius: 16, padding: 12, marginTop: 10, maxHeight: 300 },
  meetingRow: { borderTopWidth: 1, borderTopColor: colors.border, paddingVertical: 10, gap: 5 },
  meetingActions: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginTop: 6 },
  rotationBanner: { backgroundColor: colors.surfaceRaised, borderColor: colors.gold, borderWidth: 1, borderRadius: 14, padding: 12, marginTop: 12 },
  rotationText: { color: colors.warning, fontSize: 12 * textScale, lineHeight: 18 * textScale },
  messageBubble: { alignSelf: 'flex-start', maxWidth: '88%', backgroundColor: colors.surface, borderColor: colors.borderStrong, borderWidth: 1, borderRadius: 18, borderTopLeftRadius: 6, paddingHorizontal: 14, paddingVertical: 11 },
  myMessage: { alignSelf: 'flex-end', backgroundColor: colors.accentSoft, borderColor: colors.accentStrong, borderTopLeftRadius: 18, borderTopRightRadius: 6 },
  messageSender: { color: colors.accent, fontSize: 11 * textScale, fontWeight: '800', marginBottom: 5 },
  messageText: { color: colors.text, fontSize: 14 * textScale, lineHeight: 20 * textScale },
  messageTime: { color: colors.muted, fontSize: 10 * textScale, textAlign: 'right', marginTop: 6 },
  attachmentCard: { backgroundColor: colors.surfaceRaised, borderRadius: 12, padding: 10, gap: 5 },
  scheduledRow: { flexDirection: 'row', alignItems: 'center', borderTopWidth: 1, borderTopColor: colors.border, paddingVertical: 8, gap: 8 },
  pollComposer: { backgroundColor: colors.surface, borderColor: colors.border, borderWidth: 1, borderRadius: 16, padding: 14, marginBottom: 10 },
  pollSettings: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginTop: 10 },
  pollCard: { marginTop: 4, gap: 7 },
  pollQuestion: { color: colors.text, fontSize: 15 * textScale, fontWeight: '800', marginBottom: 5 },
  pollOption: { flexDirection: 'row', justifyContent: 'space-between', borderWidth: 1, borderColor: colors.border, borderRadius: 10, padding: 9 },
  pollOptionSelected: { borderColor: colors.accent, backgroundColor: colors.accentSoft },
  pollOptionText: { color: colors.text, fontSize: 12 * textScale, flex: 1 },
  pollCount: { color: colors.accent, fontSize: 12 * textScale, fontWeight: '800' },
  reactionsRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 5, marginTop: 8 },
  reactionChip: { borderWidth: 1, borderColor: colors.border, borderRadius: 10, paddingHorizontal: 7, paddingVertical: 3 },
  reactionMine: { borderColor: colors.accent, backgroundColor: colors.accentSoft },
  reactionQuick: { borderWidth: 1, borderColor: colors.border, borderRadius: 10, paddingHorizontal: 6, paddingVertical: 3, opacity: 0.8 },
  reactionText: { color: colors.text, fontSize: 10 * textScale },
  replyBar: { flexDirection: 'row', alignItems: 'center', backgroundColor: colors.surfaceRaised, borderRadius: 12, padding: 10, marginBottom: 8, gap: 8 },
  composer: { flexDirection: 'row', alignItems: 'flex-end', gap: 7, paddingTop: 12, paddingBottom: 8, borderTopColor: colors.border, borderTopWidth: 1 },
  attachButton: { width: 42, height: 46, borderRadius: 14, borderWidth: 1, borderColor: colors.border, alignItems: 'center', justifyContent: 'center' },
  attachButtonText: { color: colors.accent, fontSize: 24 * textScale, fontWeight: '700' },
  composerInput: { flex: 1, color: colors.text, backgroundColor: colors.surfaceRaised, borderWidth: 1, borderColor: colors.borderStrong, borderRadius: 16, paddingHorizontal: 14, paddingVertical: 12, maxHeight: 110 },
  sendButton: { backgroundColor: colors.accent, width: 46, height: 46, borderRadius: 15, alignItems: 'center', justifyContent: 'center' },
  sendButtonText: { color: colors.background, fontSize: 21 * textScale, fontWeight: '900' },
  scanScreen: { flex: 1, backgroundColor: colors.background, padding: 22, paddingTop: 58 },
  backButton: { alignSelf: 'flex-start', marginBottom: 18 },
  backText: { color: colors.accent, fontSize: 14 * textScale, fontWeight: '700' },
  cameraFrame: { flex: 1, maxHeight: 430, borderRadius: 22, overflow: 'hidden', borderWidth: 1, borderColor: colors.border, marginVertical: 20 },
  scanCorners: { position: 'absolute', top: '18%', left: '12%', right: '12%', bottom: '18%', borderWidth: 3, borderColor: colors.accent, borderRadius: 18 },
  bodyText: { color: colors.muted, fontSize: 13 * textScale, lineHeight: 20 * textScale },
  muted: { color: colors.muted, fontSize: 12 * textScale, lineHeight: 18 * textScale },
  metaRow: { flexDirection: 'row', justifyContent: 'space-between', paddingTop: 13, marginTop: 13, borderTopColor: colors.border, borderTopWidth: 1 },
  metaLabel: { color: colors.muted, fontSize: 12 * textScale },
  metaValue: { color: colors.text, fontSize: 12 * textScale, fontWeight: '700' },
  deviceChoice: { borderWidth: 1, borderColor: colors.border, borderRadius: 12, padding: 13, marginTop: 10 },
  deviceChoiceActive: { borderColor: colors.accent, backgroundColor: colors.accentSoft },
  dangerButton: { borderWidth: 1, borderColor: colors.danger, borderRadius: 10, padding: 10, alignSelf: 'flex-start', marginTop: 10 },
  dangerButtonText: { color: colors.danger, fontSize: 12 * textScale, fontWeight: '800' },
  deviceName: { color: colors.text, fontSize: 13 * textScale, fontWeight: '800', marginBottom: 4 },
  seedText: { color: colors.text, fontSize: 14 * textScale, lineHeight: 24 * textScale, marginBottom: 14 },
  warning: { color: colors.warning, fontSize: 12 * textScale, lineHeight: 18 * textScale, marginVertical: 8 },
  checkRow: { flexDirection: 'row', alignItems: 'center', gap: 10, marginTop: 12 },
  checkMark: { color: colors.accent, fontSize: 22 * textScale },
  error: { color: colors.danger, fontSize: 13 * textScale, lineHeight: 19 * textScale, marginTop: 12 },
  notice: { color: colors.accent, fontSize: 12 * textScale, marginBottom: 10 },
    bottomTabBar: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-around', paddingTop: 8, paddingBottom: 10, marginTop: 8, borderTopWidth: 1, borderTopColor: colors.border, backgroundColor: colors.surface },
    bottomTab: { flex: 1, minHeight: 52, alignItems: 'center', justifyContent: 'center', gap: 3, borderRadius: 13, marginHorizontal: 3 },
    bottomTabActive: { backgroundColor: colors.accentSoft },
    bottomTabIcon: { color: colors.muted, fontSize: 19 * textScale, fontWeight: '700' },
    bottomTabLabel: { color: colors.muted, fontSize: 10 * textScale, fontWeight: '700' },
    bottomTabLabelActive: { color: colors.accent, fontWeight: '900' },
    settingsSection: { backgroundColor: colors.surface, borderColor: colors.border, borderWidth: 1, borderRadius: 18, padding: 16 * densityScale, marginTop: 14 },
    settingsHeading: { color: colors.text, fontSize: 17 * textScale, fontWeight: '800', marginBottom: 8 },
    settingsOption: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingVertical: 11 * densityScale, paddingHorizontal: 12, borderWidth: 1, borderColor: colors.border, borderRadius: 12, marginTop: 7, backgroundColor: colors.surfaceRaised },
    settingsOptionActive: { borderColor: colors.accent, backgroundColor: colors.accentSoft },
    settingsOptionCopy: { flex: 1, paddingRight: 10 },
    settingsOptionText: { color: colors.text, fontSize: 13 * textScale, fontWeight: '800' },
    settingsOptionDescription: { color: colors.muted, fontSize: 11 * textScale, marginTop: 3 },
    settingsOptionCheck: { color: colors.accent, fontSize: 17 * textScale, fontWeight: '900' },
    settingsSwatch: { width: 18, height: 18, borderRadius: 9, borderWidth: 1, borderColor: colors.borderStrong, marginRight: 10 },
    settingsControlRow: { marginTop: 15 },
    settingsControlLabel: { color: colors.text, fontSize: 13 * textScale, fontWeight: '800', marginBottom: 8 },
    settingsControlChoices: { flexDirection: 'row', flexWrap: 'wrap', gap: 7 },
    settingsChoice: { borderWidth: 1, borderColor: colors.border, borderRadius: 11, paddingHorizontal: 12, paddingVertical: 9, backgroundColor: colors.surfaceRaised },
    settingsChoiceActive: { borderColor: colors.accent, backgroundColor: colors.accentSoft },
    settingsChoiceText: { color: colors.muted, fontSize: 11 * textScale, fontWeight: '700' },
    settingsChoiceTextActive: { color: colors.accent, fontWeight: '900' },
    settingsAction: { paddingVertical: 14, borderTopWidth: 1, borderTopColor: colors.border },
    settingsActionText: { color: colors.text, fontSize: 13 * textScale, fontWeight: '700' },
    chatSearch: { marginBottom: 10 },

  });
};

const styles = createStyles(colors, DEFAULT_THEME_PREFERENCES);
