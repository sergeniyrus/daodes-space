import React, { useEffect, useMemo, useRef, useState } from 'react';
import {
  ActivityIndicator,
  Alert,
  BackHandler,
  Dimensions,
  PanResponder,
  AppState,
  KeyboardAvoidingView,
  Linking,
  Modal,
  Image,
  Platform,
  Pressable,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  View,
  useColorScheme,
  type LayoutChangeEvent,
} from 'react-native';
import { CameraView, useCameraPermissions, useMicrophonePermissions } from 'expo-camera';
import * as Notifications from 'expo-notifications';
import { AudioModule, RecordingPresets, setAudioModeAsync, useAudioRecorder, useAudioRecorderState } from 'expo-audio';
import * as DocumentPicker from 'expo-document-picker';
import * as Clipboard from 'expo-clipboard';
import FormattedMessage from './src/components/FormattedMessage';
import * as FileSystem from 'expo-file-system/legacy';
import { File as ExpoFile, Paths } from 'expo-file-system';
import * as Sharing from 'expo-sharing';
import * as SecureStore from 'expo-secure-store';
import { registerGlobals } from '@livekit/react-native';
import { PostHogProvider } from 'posthog-react-native';
import { posthog } from './src/posthog';
import { IconButton, PaperProvider } from 'react-native-paper';
import { SafeAreaProvider, SafeAreaView, useSafeAreaInsets } from 'react-native-safe-area-context';
import { KeyboardChatScrollView, KeyboardProvider, KeyboardStickyView } from 'react-native-keyboard-controller';
import { useSharedValue, withTiming } from 'react-native-reanimated';
import Pusher from 'pusher-js';
import nacl from 'tweetnacl';
import QRCode from 'react-native-qrcode-svg';
import {
  acceptContactRequest,
  approveQrLogin,
  createPersonalConversation,
  createSavedMessages,
  createChatFolder,
  createChatTopic,
  createMeeting,
  createGroupConversation,
  createChannelConversation,
  addChatParticipant,
  removeChatParticipant,
  updateChatParticipantRole,
  updateChatMute,
  updateChatModerationSettings,
  updateChannelSettings,
  blockContact,
  downloadEncryptedAttachment,
  downloadEncryptedAttachmentToFile,
  declineContactRequest,
  cancelContactRequest,
  getContacts,
  getDevicePublicKeys,
  createSeedChallenge,
  createSeedLoginChallenge,
  createMobileQrChallenge,
  completeMobileQrChallenge,
  completeSeedLogin,
  createSeedMigrationChallenge,
  enrollDevice,
  getChatKey,
  getChatKeyRotationContext,
  getConversation,
  getConversationSync,
  getChatMentionUsers,
  getConversations,
  getActiveMessengerCall,
  getCallHistory,
  getChatFolders,
  getDevices,
  getDeviceRecoveryStatus,
  getMe,
  registerMessengerPushDevice,
  unregisterMessengerPushDevice,
  getMessages,
  getMeetings,
  getModerationReports,
  getLiveKitMeetingToken,
  getNotifications,
  getRealtimeConfig,
  getPinnedMessages,
  getPollResults,
  getQrLoginDetails,
  joinDevicePairing,
  getDevicePairingStatus,
  requestDevicePairingSeedChallenge,
  completeDevicePairing,
  getShareableChats,
  getScheduledMessages,
  getStories,
  getStoryViews,
  deleteStory,
  getChannelStoryViews,
  deleteChannelStory,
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
  registerAccount,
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
  shareStoryKeyToDevice,
  shareChannelStoryKeyToDevice,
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
  type ConversationSyncEvent,
  type ChatFolder,
  type ChatTopic,
  type MessengerContact,
  type ChatMentionUser,
  type EncryptedMessage,
  type MessengerDevice,
  type DeviceRecoveryStatus,
  type MessengerUser,
  type MobileQrChallenge,
  type DevicePairingState,
  type MessengerNotification,
  type MessengerCallHistoryItem,
  type MessengerStory,
  type MessengerMeeting,
  type ModerationReport,
  type PollResults,
  type PinnedMessage,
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
import { localizedError, translateMediaType, translateReportReason, translateReportStatus, translateMeetingResponse, translateScheduledStatus, decodeMessageForDisplay, mergeMessagesPreservingHistory, type UiMessage } from './src/presentation';
import { generateNewSeed } from './src/seed-generation';
import { addMessengerPushTokenListener, getMessengerDevicePushToken } from './src/push';
import { calculateDevicePairingSafetyCode, parseBrowserLoginQr, parseDevicePairingQr, type DevicePairingQr } from './src/qr';
import { MainTabBar } from './src/components/MainTabBar';
import StoryViewer from './src/components/StoryViewer';
import { NativeGroupCallScreen } from './src/components/NativeGroupCallScreen';
import NativeDirectCallScreen from './src/components/NativeDirectCallScreen';
import NativeVoiceMessage from './src/components/NativeVoiceMessage';
import NativeMediaMessage from './src/components/NativeMediaMessage';
import { createStyles } from './src/styles';
import {
  clearAccessToken,
  clearAccountSecret,
  clearDeviceIdentity,
  loadAccessToken,
  loadAccountSecret,
  loadDeviceIdentity,
  loadConversationSyncCursor,
  loadThemePreferences,
  saveAccessToken,
  saveAccountSecret,
  saveDeviceIdentity,
  saveConversationSyncCursor,
  clearConversationSyncCursor,
  saveThemePreferences,
} from './src/storage';
import {
  ACCENT_OPTIONS,
  DEFAULT_THEME_PREFERENCES,
  resolveThemeColors,
  THEME_OPTIONS,
  type ThemePreferences,
} from './src/theme';

import { createDESPaperTheme } from './src/paper-theme';

type PendingDevicePairing = {
  challengeId: string;
  deviceId: string;
  devicePublicKey: string;
  state: DevicePairingState;
  safetyCode: string;
};

type AppContentProps = {
  themePreferences: ThemePreferences;
  setThemePreferences: React.Dispatch<React.SetStateAction<ThemePreferences>>;
  systemColorScheme: 'light' | 'dark' | null;
  backHandlerRef: React.MutableRefObject<() => boolean>;
};

type Screen = 'login' | 'register' | 'seedLogin' | 'qrLogin' | 'devicePairing' | 'setup' | 'unlockSeed' | 'chats' | 'calls' | 'contacts' | 'conversation' | 'scan' | 'confirmQr' | 'devices' | 'notifications' | 'stories' | 'channelStories' | 'moderation' | 'keyRecovery' | 'settings';

const CHAT_EMOJI_GROUPS: Array<{ label: string; emojis: string[] }> = [
  { label: 'Часто', emojis: ['😀','😃','😄','😁','😆','😅','😂','🤣','😊','🙂','🙃','😉','😍','🥰','😘','😎','🤔','🤗','😭','😡','🥳','🤝','🙏','👏','👍','👎','❤️','🧡','💛','💚','💙','💜','🔥','✨','🎉','💯'] },
  { label: 'Люди', emojis: ['👋','🤚','🖐️','✋','🖖','👌','🤌','🤏','✌️','🤞','🫰','🤟','🤘','🤙','👈','👉','👆','👇','☝️','✊','👊','🤛','🤜','👏','🙌','👐','🤲','🙏','💪','🦾','🫶','💅','👀','🧠','🫂'] },
  { label: 'Животные', emojis: ['🐶','🐱','🐭','🐹','🐰','🦊','🐻','🐼','🐨','🐯','🦁','🐮','🐷','🐸','🐵','🐔','🐧','🐦','🦄','🐝','🦋','🐢','🐬','🐳','🦈','🦉','🦅','🐺','🦖','🐙'] },
  { label: 'Еда', emojis: ['🍏','🍎','🍐','🍊','🍋','🍌','🍉','🍇','🍓','🫐','🍒','🍑','🥭','🍍','🥥','🥝','🍅','🥑','🥕','🌽','🍞','🧀','🥚','🍔','🍟','🍕','🌭','🌮','🍜','🍣','🍰','🍩','☕','🧋'] },
  { label: 'Предметы', emojis: ['⌚','📱','💻','⌨️','🖥️','📷','🎥','🎧','🎤','📚','✏️','📝','📌','🔑','🔒','💡','🔦','🧲','🧰','⚙️','💎','🎁','🎈','🎀','🏆','⚽','🎮','🚗','✈️','🚀','🏠','🌍','☀️','🌙'] },
];
const inferMimeType = (fileName: string, provided?: string | null) => {
  if (provided && provided !== 'application/octet-stream') return provided;
  const extension = fileName.split('.').pop()?.toLowerCase() || '';
  const known: Record<string, string> = {
    jpg: 'image/jpeg', jpeg: 'image/jpeg', png: 'image/png', gif: 'image/gif', webp: 'image/webp',
    heic: 'image/heic', heif: 'image/heif', avif: 'image/avif',
    mp4: 'video/mp4', m4v: 'video/x-m4v', mov: 'video/quicktime', webm: 'video/webm', mkv: 'video/x-matroska',
    mp3: 'audio/mpeg', m4a: 'audio/mp4', aac: 'audio/aac', wav: 'audio/wav', ogg: 'audio/ogg', opus: 'audio/opus',
    pdf: 'application/pdf', txt: 'text/plain', json: 'application/json', zip: 'application/zip',
  };
  return known[extension] || provided || 'application/octet-stream';
};

async function readLocalFileBytes(uri: string): Promise<Uint8Array> {
  const file = new ExpoFile(uri);
  const bytes = await file.bytes();
  if (!bytes.length) throw new Error('Выбранный файл пуст или недоступен для чтения.');
  return bytes;
}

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

function AppContent({ themePreferences, setThemePreferences, systemColorScheme, backHandlerRef }: AppContentProps) {
  const insets = useSafeAreaInsets();
  const colors = useMemo(() => resolveThemeColors(themePreferences, systemColorScheme), [themePreferences, systemColorScheme]);
  const styles = useMemo(() => createStyles(colors, themePreferences), [colors, themePreferences]);
  const audioRecorder = useAudioRecorder(RecordingPresets.HIGH_QUALITY);
  const recorderState = useAudioRecorderState(audioRecorder);

  useEffect(() => { void cleanupTemporaryPlaintextFiles(); }, []);
  const [screen, setScreen] = useState<Screen>('login');
  const [user, setUser] = useState<MessengerUser | null>(null);
  const [analyticsConsent, setAnalyticsConsent] = useState(false);
  const [analyticsConsentLoaded, setAnalyticsConsentLoaded] = useState(false);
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
  const storyGroups = useMemo(() => {
    const groups = new Map<number, MessengerStory[]>();
    for (const story of stories) {
      const group = groups.get(story.user_id) ?? [];
      group.push(story);
      groups.set(story.user_id, group);
    }
    return Array.from(groups.entries()).map(([userId, items]) => ({ userId, stories: items }));
  }, [stories]);
  const [storyViewerQueue, setStoryViewerQueue] = useState<MessengerStory[]>([]);
  const [storyViewer, setStoryViewer] = useState<{ story: MessengerStory; uri: string; mimeType: string; source: 'personal' | 'channel' } | null>(null);
  const [channelStories, setChannelStories] = useState<MessengerStory[]>([]);
  const [moderationReports, setModerationReports] = useState<ModerationReport[]>([]);
  const [contactQuery, setContactQuery] = useState('');
  const [chatSearch, setChatSearch] = useState('');
  const [groupMode, setGroupMode] = useState(false);
  const [groupType, setGroupType] = useState<'group' | 'channel'>('group');
  const [groupName, setGroupName] = useState('');
  const [selectedGroupUserIds, setSelectedGroupUserIds] = useState<number[]>([]);
  const [selectedConversation, setSelectedConversation] = useState<Conversation | null>(null);
  const [chatInfoOpen, setChatInfoOpen] = useState(false);
  const [directCallOpen, setDirectCallOpen] = useState(false);
  const incomingCallId = useRef<number | null>(null);
  const [callHistory, setCallHistory] = useState<MessengerCallHistoryItem[]>([]);
  const [callHistoryLoading, setCallHistoryLoading] = useState(false);
  const [messageSearch, setMessageSearch] = useState('');
  const [participantQuery, setParticipantQuery] = useState('');
  const [participantCandidates, setParticipantCandidates] = useState<MessengerContact[]>([]);
  const [mutedUntil, setMutedUntil] = useState<string | null>(null);
  const [allowCopyMessages, setAllowCopyMessages] = useState(true);
  const [allowForwardMessages, setAllowForwardMessages] = useState(true);
  const [allowAdminPhoto, setAllowAdminPhoto] = useState(false);
  const [allowModeratorPhoto, setAllowModeratorPhoto] = useState(false);
  const [allowAdminStories, setAllowAdminStories] = useState(false);
  const [allowModeratorStories, setAllowModeratorStories] = useState(false);
  const [messages, setMessages] = useState<UiMessage[]>([]);
  const [showScrollToBottom, setShowScrollToBottom] = useState(false);
  const messagesScrollRef = useRef<React.ElementRef<typeof KeyboardChatScrollView>>(null);
  const scrollOffset = useRef(0);
  const pendingScrollRestore = useRef<number | null>(null);
  const pendingEmojiScrollRestore = useRef<number | null>(null);
  const pendingPinnedJumpId = useRef<number | null>(null);
  const composerExtraContentPadding = useSharedValue(0);
  const scrollToLatestAfterUpdate = useRef(false);
  const messageSyncAt = useRef(new Date().toISOString());
  const messageSyncCursor = useRef<string | null>(null);
  const syncPollInFlight = useRef(false);
  const visibleMessages = useMemo(() => {
    const query = messageSearch.trim().toLocaleLowerCase('ru-RU');
    return query
      ? messages.filter(message => message.plaintext.toLocaleLowerCase('ru-RU').includes(query) || message.sender.name.toLocaleLowerCase('ru-RU').includes(query))
      : messages;
  }, [messages, messageSearch]);
  const [pollResults, setPollResults] = useState<Map<number, PollResults>>(new Map());
  const [pinnedMessageIds, setPinnedMessageIds] = useState<Set<number>>(new Set());
  const [canUnpinMessageIds, setCanUnpinMessageIds] = useState<Set<number>>(new Set());
  const [pinnedMessages, setPinnedMessages] = useState<PinnedMessage[]>([]);
  const messagePositions = useRef<Map<number, number>>(new Map());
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
  const [draftSelection, setDraftSelection] = useState({ start: 0, end: 0 });
  const composerInputRef = useRef<TextInput>(null);
  const [messageMenuFor, setMessageMenuFor] = useState<UiMessage | null>(null);
  const [forwardingMessage, setForwardingMessage] = useState<UiMessage | null>(null);
  const [reportingMessage, setReportingMessage] = useState<UiMessage | null>(null);
  const [mentionUsers, setMentionUsers] = useState<ChatMentionUser[]>([]);
  const [mentionQuery, setMentionQuery] = useState<string | null>(null);
  const [messageExpiry, setMessageExpiry] = useState<0 | 60 | 3600 | 86400 | 604800>(0);
  const [voiceRecordingActive, setVoiceRecordingActive] = useState(false);
  const [viewOnceAttachments, setViewOnceAttachments] = useState(false);
  const [videoNoteMode, setVideoNoteMode] = useState(false);
  const [emojiPickerOpen, setEmojiPickerOpen] = useState(false);
  const [attachmentMenuOpen, setAttachmentMenuOpen] = useState(false);
  const [emojiCategory, setEmojiCategory] = useState('Часто');
  const [videoNoteCameraOpen, setVideoNoteCameraOpen] = useState(false);
  const [videoNoteCameraReady, setVideoNoteCameraReady] = useState(false);
  const [videoNoteRecording, setVideoNoteRecording] = useState(false);
  const cancelVideoNoteRecording = useRef(false);
  const videoNoteCameraRef = useRef<CameraView>(null);
  const [videoNoteCameraFacing, setVideoNoteCameraFacing] = useState<'front' | 'back'>('front');
  const [storyCameraOpen, setStoryCameraOpen] = useState(false);
  const [storyCameraReady, setStoryCameraReady] = useState(false);
  const [storyCameraMode, setStoryCameraMode] = useState<'picture' | 'video'>('picture');
  const [storyCameraRecording, setStoryCameraRecording] = useState(false);
  const cancelStoryCameraRecording = useRef(false);
  const storyCameraRef = useRef<CameraView>(null);
  const [replyingTo, setReplyingTo] = useState<UiMessage | null>(null);
  const [editingMessage, setEditingMessage] = useState<UiMessage | null>(null);
  const [username, setUsername] = useState('');
  const [password, setPassword] = useState('');
  const [registerName, setRegisterName] = useState('');
  const [registerPassword, setRegisterPassword] = useState('');
  const [registerPasswordConfirmation, setRegisterPasswordConfirmation] = useState('');
  const [registerTermsAccepted, setRegisterTermsAccepted] = useState(false);
  const [mnemonic, setMnemonic] = useState('');
  const [passphrase, setPassphrase] = useState('');
  const [unlockMnemonic, setUnlockMnemonic] = useState('');
  const [unlockPassphrase, setUnlockPassphrase] = useState('');
  const [currentPassword, setCurrentPassword] = useState('');
  const [generatedSeed, setGeneratedSeed] = useState(false);
  const [backupConfirmed, setBackupConfirmed] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');

  const updateAnalyticsConsent = async (enabled: boolean) => {
    try {
      if (enabled) await posthog?.optIn();
      else await posthog?.optOut();
      await SecureStore.setItemAsync('analytics_consent', enabled ? 'accepted' : 'rejected');
      setAnalyticsConsent(enabled);
      setNotice(enabled ? 'Аналитика использования включена.' : 'Аналитика использования отключена.');
    } catch {
      setError('Не удалось сохранить настройку аналитики.');
    }
  };
  const [mobileQr, setMobileQr] = useState<MobileQrChallenge | null>(null);
  const [pendingChallenge, setPendingChallenge] = useState<string | null>(null);
  const [pendingBrowserName, setPendingBrowserName] = useState('');
  const [pendingExpiresAt, setPendingExpiresAt] = useState('');
  const [pendingBrowserPublicKey, setPendingBrowserPublicKey] = useState<string | null>(null);
  const [pendingBrowserDeviceId, setPendingBrowserDeviceId] = useState<string | null>(null);
  const [pendingQrApproved, setPendingQrApproved] = useState(false);
  const [devicePairing, setDevicePairing] = useState<PendingDevicePairing | null>(null);
  const [pairingCodeConfirmed, setPairingCodeConfirmed] = useState(false);
  const [pairingSeedReady, setPairingSeedReady] = useState(false);
  const pairingContextRef = useRef<{ challengeId: string; joinCapability: string; deviceId: string; devicePublicKey: string; devicePrivateKey: Uint8Array } | null>(null);
  const pairingSeedMnemonicRef = useRef('');
  const pairingSeedPassphraseRef = useRef('');
  const [busy, setBusy] = useState(true);
  const [pollingInterval, setPollingInterval] = useState(4000);
  const [cameraPermission, requestCameraPermission] = useCameraPermissions();
  const [cameraMicrophonePermission, requestCameraMicrophonePermission] = useMicrophonePermissions();
  const scanLock = useRef(false);
  const voiceRecordingContext = useRef<{ chatId: number; keyEpoch: number; topicId: number | null; chatKey: Uint8Array } | null>(null);

  useEffect(() => {
    let active = true;
    SecureStore.getItemAsync('analytics_consent')
      .then(value => {
        if (!active) return;
        setAnalyticsConsent(value === 'accepted');
        setAnalyticsConsentLoaded(true);
      })
      .catch(() => {
        if (active) setAnalyticsConsentLoaded(true);
      });

    return () => {
      active = false;
    };
  }, []);

  useEffect(() => {
    if (!analyticsConsentLoaded || !posthog) return;

    if (analyticsConsent) {
      void posthog.optIn().then(() => {
        if (user?.id) posthog?.identify(String(user.id));
      }).catch(() => {
        // Analytics must never affect messenger availability.
      });
    } else {
      void posthog.optOut().catch(() => {
        // Analytics must never affect messenger availability.
      });
    }
  }, [analyticsConsent, analyticsConsentLoaded, user?.id]);

  useEffect(() => {
    if (screen !== 'chats' || !token || !deviceId || Platform.OS !== 'android') return;
    let active = true;

    const registerToken = async (pushToken: string) => {
      if (!active) return;
      try {
        await registerMessengerPushDevice(token, deviceId, pushToken, 'DAODES DESChat · Android');
      } catch (exception) {
        posthog?.logger.warn('push registration failed');
        if (active) console.warn('DESChat push registration failed:', exception instanceof Error ? exception.message : 'unknown error');
      }
    };

    void getMessengerDevicePushToken().then(pushToken => {
      if (pushToken) return registerToken(pushToken);
      return undefined;
    }).catch(exception => {
      if (active) console.warn('DESChat push setup failed:', exception instanceof Error ? exception.message : 'unknown error');
    });

    const tokenListener = addMessengerPushTokenListener(pushToken => {
      void registerToken(pushToken);
    });

    return () => {
      active = false;
      tokenListener.remove();
    };
  }, [screen, token, deviceId]);

  useEffect(() => {
    if (screen !== 'chats' || !token || !deviceId) return;
    let active = true;
    void getStories(token, deviceId).then(result => {
      if (active) {
        setStories(result);
        setError('');
      }
    }).catch(exception => {
      if (active) setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось загрузить истории. Проверьте подключение и повторите попытку.');
    });
    return () => { active = false; };
  }, [screen, token, deviceId]);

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



  const loadChatList = async (activeToken: string) => {
    const [list, userFolders] = await Promise.all([
      getConversations(activeToken),
      getChatFolders(activeToken),
    ]);
    setConversations(list);
    setFolders(userFolders);
  };

  const refreshConversationUnreadCount = async (activeToken: string, chatId: number) => {
    const list = await getConversations(activeToken);
    const unreadCount = list.find(item => item.id === chatId)?.unread_count ?? 0;
    setConversations(previous => previous.map(item => item.id === chatId ? { ...item, unread_count: unreadCount } : item));
  };

  const markMessagesReadThrough = async (activeToken: string, chatId: number, encryptedMessages: EncryptedMessage[]) => {
    const readThroughByTopic = new Map<number | null, number>();
    encryptedMessages.filter(message => !message.activity_only).forEach(message => {
      const topicId = message.topic_id ?? null;
      readThroughByTopic.set(topicId, Math.max(readThroughByTopic.get(topicId) ?? 0, message.id));
    });
    await Promise.all([...readThroughByTopic.entries()].map(([topicId, messageId]) =>
      markConversationRead(activeToken, chatId, messageId, topicId ?? undefined),
    ));
    if (readThroughByTopic.size) await refreshConversationUnreadCount(activeToken, chatId);
  };

  const activateSession = async (
    activeToken: string,
    activeUser: MessengerUser,
    signedInWith?: 'password' | 'seed' | 'qr' | 'registration',
  ) => {
    if (user?.id && user.id !== activeUser.id) {
      accountSecret?.fill(0);
      await clearAccountSecret(user.id);
      await clearDeviceIdentity();
    }
    setToken(activeToken);
    setUser(activeUser);
    accountSecret?.fill(0);
    setAccountSecret(null);
    if (activeUser.public_key && activeUser.seed_version === 2) {
      try {
        const cachedSecret = await loadAccountSecret(activeUser.id);
        if (cachedSecret) {
          const restoredSecret = decodeBase64(cachedSecret);
          if (restoredSecret.length !== nacl.secretbox.keyLength) {
            restoredSecret.fill(0);
            await clearAccountSecret(activeUser.id);
          } else {
            const restoredPublicKey = encodeBase64(nacl.scalarMult.base(restoredSecret));
            if (restoredPublicKey === activeUser.public_key) {
              setAccountSecret(restoredSecret);
            } else {
              restoredSecret.fill(0);
              await clearAccountSecret(activeUser.id);
            }
          }
        }
      } catch {
        try {
          await clearAccountSecret(activeUser.id);
        } catch {
          // A corrupt cache must not invalidate an otherwise valid login session.
        }
      }
    }
    const registeredDevices = await getDevices(activeToken);
    setDevices(registeredDevices);
    const activeDevices = registeredDevices.filter(item => !item.revoked_at);
    setSelectedDeviceId(activeUser.public_key && activeUser.seed_version === 2 ? activeDevices[0]?.device_uuid ?? null : null);

    const savedIdentity = await loadDeviceIdentity();
    if (savedIdentity) {
      const savedDeviceRecord = registeredDevices.find(item =>
        item.device_uuid === savedIdentity.deviceId,
      );
      const registered = savedDeviceRecord && !savedDeviceRecord.revoked_at
        ? savedDeviceRecord
        : undefined;
      if (registered) {
        const privateKey = decodeBase64(savedIdentity.privateKey);
        const derivedPublicKey = encodeBase64(nacl.scalarMult.base(privateKey));
        if (derivedPublicKey === registered.public_key) {
          setDeviceId(savedIdentity.deviceId);
          setDevicePrivateKey(privateKey);
          await loadChatList(activeToken);
          setScreen('chats');
          posthog?.identify(String(activeUser.id));
          // Session restore passes no method, so it is not counted as a sign-in.
          if (signedInWith === 'registration') posthog?.capture('signed_up');
          else if (signedInWith) posthog?.capture('logged_in', { method: signedInWith });
          return true;
        }
        privateKey.fill(0);
        await clearDeviceIdentity();
        await clearAccountSecret(activeUser.id);
      } else {
        await clearDeviceIdentity();
        if (savedDeviceRecord?.revoked_at) {
          await clearAccountSecret(activeUser.id);
        }
      }
    }

    setDeviceId(null);
    setDevicePrivateKey(null);
    setScreen('setup');
    // A valid account can sign in before this device is enrolled.
    posthog?.identify(String(activeUser.id));
    if (signedInWith === 'registration') posthog?.capture('signed_up');
    else if (signedInWith) posthog?.capture('logged_in', { method: signedInWith });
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
        posthog?.logger.info('session restored');
      } catch {
        await clearAccessToken();
        posthog?.reset();
        if (analyticsConsent) void posthog?.optIn();
        else void posthog?.optOut();
        posthog?.logger.warn('session restore failed');
        if (active) setScreen('login');
      } finally {
        if (active) setBusy(false);
      }
    })();
    return () => {
      active = false;
    };
  }, []);

  useEffect(() => {
    if (screen !== 'qrLogin' || !mobileQr) return;
    let active = true;
    let checking = false;

    const poll = async () => {
      if (!active || checking) return;
      checking = true;
      try {
        const result = await completeMobileQrChallenge(mobileQr.challenge_id, mobileQr.browser_key);
        if (!active || result.status === 'pending') return;
        if (result.status === 'expired') {
          setMobileQr(null);
          setScreen('login');
          setError('Срок действия QR-кода истёк. Создайте новый запрос.');
          return;
        }

        setBusy(true);
        await saveAccessToken(result.access_token);
        setMobileQr(null);
        await activateSession(result.access_token, result.user, 'qr');
      } catch (exception) {
        if (active) {
          setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось проверить QR-вход.');
        }
      } finally {
        checking = false;
        if (active) setBusy(false);
      }
    };

    void poll();
    const interval = setInterval(() => { void poll(); }, 2500);
    return () => {
      active = false;
      clearInterval(interval);
    };
  }, [screen, mobileQr]);

  const handleStartMobileQrLogin = async () => {
    setError('');
    setNotice('');
    setBusy(true);
    try {
      const challenge = await createMobileQrChallenge();
      setMobileQr(challenge);
      setScreen('qrLogin');
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось создать QR-запрос.');
    } finally {
      setBusy(false);
    }
  };

  const handleLogin = async () => {
    setError('');
    setNotice('');
    setBusy(true);
    let authenticated = false;
    try {
      const result = await login(username.trim(), password, 'DAODES DESChat');
      authenticated = true;
      await saveAccessToken(result.access_token);
      setPassword('');
      await activateSession(result.access_token, result.user, 'password');
    } catch (exception) {
      if (!authenticated) posthog?.capture('login_failed', { method: 'password' });
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось войти.');
    } finally {
      setBusy(false);
    }
  };

  const handleRegister = async () => {
    setError('');
    setNotice('');
    setBusy(true);
    let registered = false;
    try {
      const result = await registerAccount(registerName.trim(), registerPassword, registerPasswordConfirmation);
      registered = true;
      await saveAccessToken(result.access_token);
      setRegisterPassword('');
      setRegisterPasswordConfirmation('');
      await activateSession(result.access_token, result.user, 'registration');
    } catch (exception) {
      if (!registered) posthog?.capture('signup_failed');
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось создать аккаунт.');
    } finally {
      setBusy(false);
    }
  };
  const handleSeedLogin = async () => {
    setError('');
    setNotice('');
    setBusy(true);
    let secret: Uint8Array | null = null;
    let authenticated = false;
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
      authenticated = true;
      await saveAccessToken(result.access_token);
      await saveAccountSecret(result.user.id, encodeBase64(secret));
      const deviceReady = await activateSession(result.access_token, result.user, 'seed');
      if (deviceReady) {
        setAccountSecret(secret.slice());
        setMnemonic('');
        setPassphrase('');
      }
    } catch (exception) {
      if (!authenticated) posthog?.capture('login_failed', { method: 'seed' });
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
      if (deviceId) await unregisterMessengerPushDevice(token, deviceId);
    } catch {
      // The authenticated logout endpoint also deactivates this device's push token.
    }
    try {
      await logout(token, deviceId ?? undefined);
    } catch {
      // Local logout still completes when the network is unavailable.
    } finally {
      accountSecret?.fill(0);
      if (user?.id) {
        try {
          await clearAccountSecret(user.id);
        } catch {
          // Local logout must still clear in-memory secrets and the session token.
        }
      }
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
      setCallHistory([]);
      setCallHistoryLoading(false);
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
      posthog?.capture('logged_out');
      posthog?.reset();
      if (analyticsConsent) void posthog?.optIn();
      else void posthog?.optOut();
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
      await saveAccountSecret(user.id, encodeBase64(secret));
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

      posthog?.capture('device_setup_completed', {
        is_seed_migration: isSeedMigration,
        restored_existing_device: Boolean(selectedDeviceId),
      });
      setDevicePrivateKey(privateKey.slice());
      await saveAccountSecret(user.id, encodeBase64(secret));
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

  const openConversation = async (conversation: Conversation, accountSecretOverride?: Uint8Array): Promise<boolean> => {
    if (!token || !deviceId || !devicePrivateKey || !user) return false;
    setBusy(true);
    setError('');
    try {
      const storedSyncState = await loadConversationSyncCursor(user.id, deviceId, conversation.id);
      let initialSyncCursor = storedSyncState.cursor;
      if (!storedSyncState.initialized) {
        const bootstrap = await getConversationSync(token, conversation.id, deviceId, null, true);
        if (bootstrap.status === 'resync_required') {
          throw new Error('Сервер запросил повторную загрузку снимка чата.');
        }
        initialSyncCursor = bootstrap.next_cursor;
      }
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
          return false;
        }
        throw new Error('Для этого устройства нет ключа текущей версии чата. Восстановите прежнее устройство или передайте ключи с работающего устройства. Переписка не удалена.');
      }
      const encryptedMessages = await getMessages(token, conversation.id);
      const decoded = encryptedMessages.map(message => decodeMessageForDisplay(message, keys, decryptMessagePayload));
      setChatKeys(keys);
      setCurrentEpoch(epoch);
      setRotationRequired(Boolean(details.conversation.rotation_required));
      setSelectedConversation({ ...conversation, ...details.conversation, current_role: details.conversation.current_role });
      setMutedUntil(details.conversation.muted_until ?? null);
      setAllowCopyMessages(details.conversation.allow_copy_messages ?? true);
      setAllowForwardMessages(details.conversation.allow_forward_messages ?? true);
      setAllowAdminPhoto(details.conversation.allow_admin_photo ?? false);
      setAllowModeratorPhoto(details.conversation.allow_moderator_photo ?? false);
      setAllowAdminStories(details.conversation.allow_admin_stories ?? false);
      setAllowModeratorStories(details.conversation.allow_moderator_stories ?? false);
      setChatInfoOpen(false);
      setMessageSearch('');
      setTopics(details.conversation.topics || []);
      setMentionQuery(null);
      setMentionUsers(await getChatMentionUsers(token, conversation.id).catch(() => []));
      setActiveTopicId(null);
      scrollToLatestAfterUpdate.current = true;
      setMessages(decoded);
      messageSyncCursor.current = initialSyncCursor;
      await saveConversationSyncCursor(user.id, deviceId, conversation.id, initialSyncCursor);
      setMessageExpiry(0);
      setViewOnceAttachments(false);
      setVideoNoteMode(false);
      messageSyncAt.current = new Date().toISOString();
      const pollEntries = await Promise.all(decoded.filter(message => message.pollData).map(async message => {
        try { return [message.id, await getPollResults(token, message.id)] as const; }
        catch { return null; }
      }));
      setPollResults(new Map(pollEntries.filter((entry): entry is NonNullable<typeof entry> => entry !== null)));
      await refreshScheduledMessages(conversation.id, token, keys);
      await refreshMeetings(conversation.id, token, keys, epoch);
      const pinned = await getPinnedMessages(token, conversation.id);
      setPinnedMessages(pinned);
      messagePositions.current.clear();
      setPinnedMessageIds(new Set(pinned.map(item => item.message_id)));
      setCanUnpinMessageIds(new Set(pinned.filter(item => item.can_unpin).map(item => item.message_id)));
      await markMessagesReadThrough(token, conversation.id, encryptedMessages);
      setScreen('conversation');
      return true;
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
      return false;
    } finally {
      setBusy(false);
    }
  };

  useEffect(() => {
    if (!token || !deviceId || ['login', 'register', 'seedLogin', 'qrLogin', 'setup'].includes(screen)) return;

    let active = true;
    let inFlight = false;
    let timer: ReturnType<typeof setTimeout> | null = null;

    const pollIncomingCall = async () => {
      if (!active) return;
      if (AppState.currentState !== 'active' || inFlight) {
        timer = setTimeout(pollIncomingCall, 3500);
        return;
      }

      inFlight = true;
      try {
        const response = await getActiveMessengerCall(token);
        if (!active) return;

        const call = response.call;
        if (!call) {
          incomingCallId.current = null;
        } else if (!call.is_caller && incomingCallId.current !== call.id) {
          incomingCallId.current = call.id;

          let conversation = conversations.find(item => item.id === call.chat_id);
          if (!conversation) {
            const latest = await getConversations(token);
            if (!active) return;
            setConversations(latest);
            conversation = latest.find(item => item.id === call.chat_id);
          }

          if (conversation && active && selectedConversation?.id !== call.chat_id) {
            await openConversation(conversation);
          }
        }
      } catch {
        // Polling is a foreground fallback for devices without reliable push services.
      } finally {
        inFlight = false;
        if (active) timer = setTimeout(pollIncomingCall, 3500);
      }
    };

    const appStateListener = AppState.addEventListener('change', state => {
      if (state === 'active' && active) {
        if (timer) clearTimeout(timer);
        void pollIncomingCall();
      }
    });

    void pollIncomingCall();

    return () => {
      active = false;
      if (timer) clearTimeout(timer);
      appStateListener.remove();
    };
  }, [token, deviceId, screen, conversations, selectedConversation?.id]);

  useEffect(() => {
    if (screen !== 'calls' || !token) return;
    let active = true;
    setCallHistoryLoading(true);
    getCallHistory(token)
      .then(result => { if (active) setCallHistory(result.calls); })
      .catch(exception => { if (active) setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось загрузить историю звонков.'); })
      .finally(() => { if (active) setCallHistoryLoading(false); });
    return () => { active = false; };
  }, [screen, token]);

  useEffect(() => {
    if (!token || !['chats', 'conversation'].includes(screen)) return;
    let active = true;

    const openFromNotification = async (response: Notifications.NotificationResponse) => {
      const data = response.notification.request.content.data as { chat_id?: string | number; event?: string; call_id?: string };
      if (data.event === 'call.incoming') return;
      const chatId = Number(data.chat_id);
      if (!Number.isInteger(chatId) || chatId <= 0) return;

      try {
        let conversation = conversations.find(item => item.id === chatId);
        if (!conversation) {
          const latest = await getConversations(token);
          if (!active) return;
          setConversations(latest);
          conversation = latest.find(item => item.id === chatId);
        }
        if (active && conversation && selectedConversation?.id !== chatId) await openConversation(conversation);
      } catch (exception) {
        if (active) setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось открыть чат из уведомления.');
      } finally {
        await Notifications.clearLastNotificationResponseAsync().catch(() => undefined);
      }
    };

    void Notifications.getLastNotificationResponseAsync().then(response => {
      if (active && response) void openFromNotification(response);
    });
    const responseListener = Notifications.addNotificationResponseReceivedListener(response => {
      void openFromNotification(response);
    });

    return () => {
      active = false;
      responseListener.remove();
    };
  }, [screen, token, conversations, selectedConversation?.id]);

  const refreshRecoveryStatus = async () => {
    if (!token || !deviceId) return;
    try {
      setRecoveryStatus(await getDeviceRecoveryStatus(token, deviceId));
      setError('');
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось проверить источники восстановления.');
    }
  };

  const handleSearchEntireHistory = async () => {
    const query = messageSearch.trim().toLocaleLowerCase('ru-RU');
    if (!query || !token || !selectedConversation) return;
    setBusy(true);
    setError('');
    setNotice('Ищем по всей истории чата…');
    try {
      let loaded = messages;
      let beforeId = loaded.length ? loaded.reduce((minimum, message) => Math.min(minimum, message.id), Number.POSITIVE_INFINITY) : undefined;
      let pages = 0;
      while (beforeId) {
        const older = await getMessages(token, selectedConversation.id, beforeId, activeTopicId);
        if (!older.length) break;
        const decoded = older.map(message => decodeMessageForDisplay(message, chatKeys, decryptMessagePayload));
        loaded = mergeMessagesPreservingHistory(loaded, decoded);
        pages += 1;
        const nextBeforeId = Math.min(...older.map(message => message.id));
        if (older.length < 50 || !nextBeforeId || nextBeforeId >= beforeId) break;
        beforeId = nextBeforeId;
        if (pages % 5 === 0) setNotice('Просмотрено страниц истории: ' + pages + '…');
      }
      setMessages(previous => mergeMessagesPreservingHistory(previous, loaded));
      const matches = loaded.filter(message =>
        message.plaintext.toLocaleLowerCase('ru-RU').includes(query)
        || message.sender.name.toLocaleLowerCase('ru-RU').includes(query),
      ).length;
      setNotice('Поиск завершён. Найдено совпадений: ' + matches + '. Загружено страниц: ' + pages + '.');
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось выполнить поиск по истории.');
    } finally {
      setBusy(false);
    }
  };

  const refreshMessages = async () => {
    if (!token || !deviceId || !user || !selectedConversation || syncPollInFlight.current) return;
    syncPollInFlight.current = true;
    try {
      const syncEvents: ConversationSyncEvent[] = [];
      let nextSyncCursor = messageSyncCursor.current;
      let pageCursor = messageSyncCursor.current;
      // Drain a bounded batch before advancing the durable cursor. If more pages
      // remain, the next poll continues from this batch after its changes are applied.
      for (let pageNumber = 0; pageNumber < 50; pageNumber += 1) {
        const page = await getConversationSync(
          token,
          selectedConversation.id,
          deviceId,
          pageCursor,
        );
        if (page.status === 'resync_required') {
          await clearConversationSyncCursor(user.id, deviceId, selectedConversation.id);
          const reopened = await openConversation(selectedConversation);
          if (!reopened) {
            throw new Error('Не удалось восстановить снимок чата после сброса курсора.');
          }
          return;
        }
        syncEvents.push(...page.events);
        if (page.next_cursor) nextSyncCursor = page.next_cursor;
        if (!page.has_more) break;
        if (!page.next_cursor || page.next_cursor === pageCursor) {
          throw new Error('Сервер вернул некорректный курсор синхронизации.');
        }
        pageCursor = page.next_cursor;
      }
      const deletedMessageIds = new Set(
        syncEvents
          .filter(event => event.event_type === 'message.deleted' && event.subject_id !== null)
          .map(event => Number(event.subject_id)),
      );
      if (deletedMessageIds.size) {
        setMessages(previous => previous.filter(message => !deletedMessageIds.has(message.id)));
      }

      if (deletedMessageIds.size || syncEvents.some(event => event.event_type === 'message.pin_changed')) {
        const pinned = await getPinnedMessages(token, selectedConversation.id);
        setPinnedMessages(pinned);
        setPinnedMessageIds(new Set(pinned.map(item => item.message_id)));
        setCanUnpinMessageIds(new Set(pinned.filter(item => item.can_unpin).map(item => item.message_id)));
      }

      if (syncEvents.some(event => event.event_type === 'chat.key_epoch_changed')) {
        const reopened = await openConversation(selectedConversation);
        if (!reopened) return;
        messageSyncCursor.current = nextSyncCursor;
        await saveConversationSyncCursor(user.id, deviceId, selectedConversation.id, nextSyncCursor);
        return;
      }

      if (syncEvents.some(event =>
        event.event_type === 'chat.topic_changed' || event.event_type === 'chat.member_changed',
      )) {
        const latest = await getConversation(token, selectedConversation.id);
        setTopics(latest.conversation.topics || []);
        setSelectedConversation(previous => previous
          ? { ...previous, ...latest.conversation }
          : previous);
      }

      const changedPollIds = [...new Set(syncEvents
        .filter(event => event.event_type === 'poll.changed' && event.subject_id !== null)
        .map(event => Number(event.subject_id))
        .filter(id => Number.isInteger(id) && id > 0))];
      if (changedPollIds.length) {
        const pollEntries = await Promise.all(changedPollIds.map(async messageId => {
          try { return [messageId, await getPollResults(token, messageId)] as const; }
          catch { return null; }
        }));
        setPollResults(previous => {
          const updated = new Map(previous);
          pollEntries.forEach(entry => { if (entry) updated.set(entry[0], entry[1]); });
          return updated;
        });
      }

      const syncSince = messageSyncAt.current;
      const requestStartedAt = new Date().toISOString();
      const lastLoadedId = messages.at(-1)?.id;
      const deltaMessages = await getMessages(
        token,
        selectedConversation.id,
        undefined,
        activeTopicId,
        lastLoadedId,
        syncSince,
        syncSince,
      );

      // Reconcile loaded edits and reactions directly from durable journal subjects.
      const loadedMessageIds = new Set(messages.map(message => message.id));
      const changedMessageIds = [...new Set(syncEvents
        .filter(event =>
          (event.event_type === 'message.edited' || event.event_type === 'message.reaction_changed')
          && event.subject_id !== null,
        )
        .map(event => Number(event.subject_id))
        .filter(id => Number.isInteger(id) && id > 0 && loadedMessageIds.has(id)))];

      const targetedMessages: EncryptedMessage[] = [];
      for (let offset = 0; offset < changedMessageIds.length; offset += 500) {
        const batch = changedMessageIds.slice(offset, offset + 500);
        targetedMessages.push(...await getMessages(
          token,
          selectedConversation.id,
          undefined,
          activeTopicId,
          undefined,
          undefined,
          undefined,
          batch,
        ));
      }

      const refreshedMessagesById = new Map<number, EncryptedMessage>();
      [...deltaMessages, ...targetedMessages].forEach(message => {
        refreshedMessagesById.set(message.id, message);
      });
      const encryptedMessages = [...refreshedMessagesById.values()]
        .sort((left, right) => left.id - right.id);

      if (encryptedMessages.length) {
        const decoded = encryptedMessages.map(message => decodeMessageForDisplay(message, chatKeys, decryptMessagePayload));
        setMessages(previous => mergeMessagesPreservingHistory(previous, decoded));
        const mergedMessages = mergeMessagesPreservingHistory(messages, decoded);
        const pollEntries = await Promise.all(mergedMessages.filter(message => message.pollData).map(async message => {
          try { return [message.id, await getPollResults(token, message.id)] as const; }
          catch { return null; }
        }));
        setPollResults(previous => {
          const updated = new Map(previous);
          pollEntries.forEach(entry => { if (entry) updated.set(entry[0], entry[1]); });
          return updated;
        });
        await markMessagesReadThrough(token, selectedConversation.id, encryptedMessages);
      }

      messageSyncCursor.current = nextSyncCursor;
      await saveConversationSyncCursor(user.id, deviceId, selectedConversation.id, nextSyncCursor);
      messageSyncAt.current = requestStartedAt;
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось обновить сообщения.');
    } finally {
      syncPollInFlight.current = false;
    }
  };

  useEffect(() => {
    if (screen !== 'conversation' || !selectedConversation || !token) return;
    const interval = setInterval(() => { void refreshMessages(); }, pollingInterval);
    return () => clearInterval(interval);
  }, [screen, selectedConversation?.id, token, chatKeys, currentEpoch, pollingInterval, activeTopicId, messages]);

  useEffect(() => {
    if (screen !== 'chats' || !token) return;
    let active = true;
    const refreshUnreadCounts = () => {
      void Promise.all([getConversations(token), getChatFolders(token)])
        .then(([list, userFolders]) => {
          if (!active) return;
          setConversations(list);
          setFolders(userFolders);
        })
        .catch(() => undefined);
    };
    refreshUnreadCounts();
    const interval = setInterval(refreshUnreadCounts, 10000);
    return () => { active = false; clearInterval(interval); };
  }, [screen, token]);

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
          posthog?.logger.warn('realtime subscription failed, falling back to polling');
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
        posthog?.logger.warn('realtime setup failed, falling back to polling');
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
      const decoded = older.map(message => decodeMessageForDisplay(message, chatKeys, decryptMessagePayload));
      setMessages(previous => mergeMessagesPreservingHistory(previous, decoded));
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
    let encryptedFile: ExpoFile | null = null;
    let plaintextFile: ExpoFile | null = null;
    let encrypted: Uint8Array | null = null;
    let decrypted: Uint8Array | null = null;
    try {
      const attachment = message.attachments[0];
      encryptedFile = await downloadEncryptedAttachmentToFile(
        token,
        selectedConversation.id,
        message.id,
        attachment.id,
      );

      // Keep the network transfer on native storage. Only the encrypted bytes
      // required by the existing legacy secretbox format are loaded into JS.
      encrypted = await encryptedFile.bytes();
      decrypted = decryptAttachmentBytes(encrypted, message.attachmentData.file_nonce, chatKey);
      encrypted.fill(0);
      encrypted = null;
      encryptedFile.delete();
      encryptedFile = null;

      const safeName = message.attachmentData.file_name.replace(/[^a-zA-Z0-9._-]/g, '_').slice(0, 100) || 'attachment';
      plaintextFile = new ExpoFile(
        Paths.cache,
        `deschat-plaintext-attachment-${Date.now()}-${safeName}`,
      );
      plaintextFile.create({ intermediates: true, overwrite: true });
      await plaintextFile.write(decrypted);
      if (plaintextFile.size !== decrypted.byteLength) {
        throw new Error('Не удалось полностью сохранить расшифрованный файл.');
      }
      decrypted.fill(0);
      decrypted = null;

      if (!(await Sharing.isAvailableAsync())) throw new Error('Системное меню открытия файлов недоступно.');
      await Sharing.shareAsync(plaintextFile.uri, {
        mimeType: message.attachmentData.mime_type,
        dialogTitle: message.attachmentData.file_name,
      });
    } catch (exception) {
      encrypted?.fill(0);
      decrypted?.fill(0);
      if (plaintextFile?.exists) {
        try { plaintextFile.delete(); } catch { /* Best-effort cleanup of incomplete plaintext output. */ }
      }
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось открыть вложение.');
    } finally {
      if (encryptedFile?.exists) {
        try { encryptedFile.delete(); } catch { /* Best-effort cleanup of encrypted temporary data. */ }
      }
      setBusy(false);
    }
  };

  const handleSelectTopic = async (topicId: number | null, jumpToMessageId?: number) => {
    if (!token || !selectedConversation) return;
    setActiveTopicId(topicId);
    setBusy(true);
    try {
      const encryptedMessages = await getMessages(token, selectedConversation.id, jumpToMessageId ? jumpToMessageId + 1 : undefined, topicId ?? undefined);
      messagePositions.current.clear();
      if (jumpToMessageId) pendingPinnedJumpId.current = jumpToMessageId;
      setMessages(encryptedMessages.map(message => decodeMessageForDisplay(message, chatKeys, decryptMessagePayload)));
      setPollResults(new Map());
      await markMessagesReadThrough(token, selectedConversation.id, encryptedMessages);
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
      posthog?.capture('call_started', { call_kind: 'group', conversation_type: selectedConversation.type });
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
      posthog?.capture('call_joined', { call_kind: 'group', conversation_type: selectedConversation.type });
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
      posthog?.capture('message_sent', { message_type: 'poll', conversation_type: selectedConversation.type });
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
    setDraftSelection({ start: message.plaintext.length, end: message.plaintext.length });
  };

  const handleReportMessage = async (message: UiMessage, reason: 'spam' | 'abuse' | 'harassment' | 'scam' | 'inappropriate' | 'other') => {
    if (!token || !selectedConversation) return;
    if (!message.plaintext || message.plaintext.startsWith('Не удалось расшифровать')) {
      setError('Сначала необходимо расшифровать сообщение на устройстве.');
      return;
    }
    try {
      await reportMessage(token, selectedConversation.id, message.id, message.plaintext, reason);
      posthog?.capture('message_reported', { conversation_type: selectedConversation.type });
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
      setPinnedMessages(previous => previous.filter(item => item.message_id !== message.id));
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
      const pinned = await getPinnedMessages(token, selectedConversation.id);
      setPinnedMessages(pinned);
      setPinnedMessageIds(new Set(pinned.map(item => item.message_id)));
      setCanUnpinMessageIds(new Set(pinned.filter(item => item.can_unpin).map(item => item.message_id)));
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось изменить закрепление.');
    }
  };

  const handleForwardMessage = async (target: Conversation, message: UiMessage | null) => {
    if (!token || !deviceId || !devicePrivateKey || !message || !selectedConversation) return;
    if (message.view_once) {
      setError('Одноразовые сообщения нельзя пересылать.');
      return;
    }

    setBusy(true);
    setError('');
    try {
      const keyData = await getChatKey(token, target.id, deviceId);
      const targetEpoch = Number(keyData.key_epoch || 1);
      const envelopes = Array.isArray(keyData.key_epochs) && keyData.key_epochs.length
        ? keyData.key_epochs
        : [{
            key_epoch: keyData.key_epoch,
            encrypted_key: keyData.encrypted_key,
            nonce: keyData.nonce,
            initiator_public_key: keyData.initiator_public_key,
            key_scope: keyData.key_scope,
          }];
      const targetKeys = decryptChatKeyEnvelopes(envelopes, devicePrivateKey, accountSecret ?? undefined);
      const targetKey = targetKeys.get(targetEpoch);
      if (!targetKey) throw new Error('Не удалось получить ключ целевого чата.');

      if (message.message_type === 'poll') {
        const poll = await getPollResults(token, message.id);
        const encrypted = encryptMessagePayload(message.plaintext, targetKey, targetEpoch);
        await sendEncryptedPoll(
          token,
          target.id,
          encrypted.message,
          encrypted.nonce,
          targetEpoch,
          poll.is_anonymous,
          poll.allows_multiple,
          poll.option_count,
        );
      } else {
        let outgoingPayload = message.plaintext;
        let attachmentUploadIds: number[] | undefined;
        const messageType = message.message_type;

        if (['media', 'file', 'video_note', 'voice'].includes(messageType)) {
          const attachment = message.attachments?.[0];
          const sourceKey = chatKeys.get(Number(message.key_epoch) || 1);
          const sourceNonce = message.voiceData?.audio_nonce ?? message.attachmentData?.file_nonce;
          if (!attachment || !sourceKey || !sourceNonce) {
            throw new Error('Не удалось подготовить вложение для пересылки.');
          }

          const encryptedSource = await downloadEncryptedAttachment(
            token,
            selectedConversation.id,
            message.id,
            attachment.id,
          );
          if (encryptedSource.byteLength > 250 * 1024 * 1024) {
            throw new Error('Размер вложения превышает лимит 250 МБ.');
          }
          const plaintextBytes = decryptAttachmentBytes(encryptedSource, sourceNonce, sourceKey);
          const reencrypted = encryptAttachmentBytes(plaintextBytes, targetKey);
          const isVoice = messageType === 'voice';
          const mediaType = (isVoice ? 'audio' : message.attachmentData?.media_type || attachment.media_type || 'file') as 'image' | 'video' | 'audio' | 'file';
          const fileName = message.voiceData
            ? `voice-${message.id}.webm`
            : message.attachmentData?.file_name || `forwarded-${message.id}`;
          const uploaded = await uploadEncryptedAttachment(token, target.id, {
            encryptedBytes: reencrypted.encryptedBytes,
            name: fileName,
            mediaType,
          });
          attachmentUploadIds = [uploaded.upload_id];

          outgoingPayload = JSON.stringify(isVoice
            ? {
                type: 'voice',
                audio_nonce: reencrypted.fileNonce,
                duration: message.voiceData?.duration ?? 0,
                mime_type: message.voiceData?.mime_type || 'audio/webm',
              }
            : {
                type: 'attachment',
                file_nonce: reencrypted.fileNonce,
                file_name: fileName,
                media_type: mediaType,
                mime_type: message.attachmentData?.mime_type || 'application/octet-stream',
              });
        } else if (messageType !== 'text') {
          throw new Error('Этот тип сообщения пока нельзя переслать из мобильного приложения.');
        }

        const encrypted = encryptMessagePayload(outgoingPayload, targetKey, targetEpoch);
        await sendEncryptedMessage(
          token,
          target.id,
          encrypted.message,
          encrypted.nonce,
          targetEpoch,
          messageType,
          attachmentUploadIds,
        );
      }

      await loadChatList(token);
      setNotice(`Сообщение переслано в «${target.name}».`);
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось переслать сообщение.');
    } finally {
      setBusy(false);
    }
  };

  const handleJumpToPinnedMessage = async (pinned: PinnedMessage) => {
    if (!token || !selectedConversation) return;
    setError('');

    if (activeTopicId !== pinned.topic_id) {
      await handleSelectTopic(pinned.topic_id, pinned.message_id);
      return;
    }

    let waitingForHistoryLayout = false;
    if (!messages.some(message => message.id === pinned.message_id)) {
      setBusy(true);
      try {
        // Load the page ending at the pinned message inside its own topic.
        const aroundPinned = await getMessages(token, selectedConversation.id, pinned.message_id + 1, pinned.topic_id ?? undefined);
        const decoded = aroundPinned.map(message => decodeMessageForDisplay(message, chatKeys, decryptMessagePayload));
        messagePositions.current.clear();
        pendingPinnedJumpId.current = pinned.message_id;
        waitingForHistoryLayout = true;
        setMessages(previous => mergeMessagesPreservingHistory(previous, decoded));
      } catch (exception) {
        setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось открыть закреплённое сообщение.');
        return;
      } finally {
        setBusy(false);
      }
    }

    if (waitingForHistoryLayout) return;

    requestAnimationFrame(() => requestAnimationFrame(() => {
      const offset = messagePositions.current.get(pinned.message_id);
      if (offset !== undefined) {
        messagesScrollRef.current?.scrollTo({ y: Math.max(0, offset - 24), animated: true });
      } else {
        setNotice('Сообщение закреплено, но не удалось определить его позицию в истории.');
      }
    }));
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
    let sourceUri: string | null = null;
    let encryptedBytes: Uint8Array | null = null;
    try {
      const selection = await DocumentPicker.getDocumentAsync({
        type: '*/*',
        copyToCacheDirectory: true,
        multiple: false,
      });
      if (selection.canceled || !selection.assets?.length) return;
      const asset = selection.assets[0];
      sourceUri = asset.uri;
      if ((asset.size ?? 0) > 250 * 1024 * 1024) {
        throw new Error('Файл превышает допустимый размер 250 МБ.');
      }

      setBusy(true);
      setError('');
      const originalBytes = await readLocalFileBytes(asset.uri);
      const encryptedFile = encryptAttachmentBytes(originalBytes, chatKey);
      encryptedBytes = encryptedFile.encryptedBytes;
      originalBytes.fill(0);

      const mimeType = inferMimeType(asset.name || '', asset.mimeType);
      const mediaType: 'image' | 'video' | 'audio' | 'file' =
        mimeType.startsWith('image/') ? 'image'
          : mimeType.startsWith('video/') ? 'video'
            : mimeType.startsWith('audio/') ? 'audio' : 'file';
      if (viewOnceAttachments && (!['image', 'video'].includes(mediaType) || videoNoteMode)) {
        throw new Error('Просмотр один раз доступен только для обычного изображения или видео.');
      }
      if (videoNoteMode && mediaType !== 'video') {
        throw new Error('Для видео-кружка выберите видеофайл.');
      }
      const messageType: 'media' | 'file' | 'video_note' =
        videoNoteMode ? 'video_note' : mediaType === 'file' ? 'file' : 'media';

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
        messageType,
        [uploaded.upload_id],
        undefined,
        activeTopicId,
        messageExpiry || undefined,
        viewOnceAttachments,
      );
      posthog?.capture('message_sent', { message_type: messageType, conversation_type: selectedConversation.type });
      setViewOnceAttachments(false);
      setVideoNoteMode(false);
      await refreshMessages();
      await loadChatList(token);
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось отправить вложение.');
    } finally {
      encryptedBytes?.fill(0);
      if (sourceUri) await FileSystem.deleteAsync(sourceUri, { idempotent: true }).catch(() => {});
      setBusy(false);
    }
  };

  const handleOpenVideoNoteCamera = async () => {
    if (!selectedConversation || !token || rotationRequired) return;
    if (!cameraPermission?.granted) {
      const permission = await requestCameraPermission();
      if (!permission.granted) {
        setError('Для записи видеосообщения разрешите доступ к камере.');
        return;
      }
    }
    if (!cameraMicrophonePermission?.granted) {
      const permission = await requestCameraMicrophonePermission();
      if (!permission.granted) {
        setError('Для видеосообщения нужен доступ к микрофону, чтобы записать звук.');
        return;
      }
    }
    setError('');
    cancelVideoNoteRecording.current = false;
    setVideoNoteCameraReady(false);
    setVideoNoteCameraOpen(true);
  };

  const cancelVideoNoteCapture = () => {
    cancelVideoNoteRecording.current = true;
    if (videoNoteRecording) videoNoteCameraRef.current?.stopRecording();
    else setVideoNoteCameraOpen(false);
  };

  const handleSendVideoNoteFile = async (uri: string) => {
    if (!token || !selectedConversation) return;
    const chatKey = chatKeys.get(currentEpoch);
    if (!chatKey) throw new Error('Ключ чата недоступен. Видеосообщение не отправлен.');
    let originalBytes: Uint8Array | null = null;
    let encryptedBytes: Uint8Array | null = null;
    try {
      originalBytes = await readLocalFileBytes(uri);
      if (originalBytes.byteLength > 50 * 1024 * 1024) throw new Error('Видеосообщение превышает 50 МБ.');
      const encrypted = encryptAttachmentBytes(originalBytes, chatKey);
      encryptedBytes = encrypted.encryptedBytes;
      originalBytes.fill(0);
      originalBytes = null;
      const uploaded = await uploadEncryptedAttachment(token, selectedConversation.id, {
        encryptedBytes,
        name: 'video-message.mp4',
        mediaType: 'video',
      });
      const payload = JSON.stringify({
        type: 'attachment',
        file_nonce: encrypted.fileNonce,
        file_name: 'Видеосообщение.mp4',
        media_type: 'video',
        mime_type: 'video/mp4',
      });
      const encryptedMessage = encryptMessagePayload(payload, chatKey, currentEpoch);
      await sendEncryptedMessage(
        token,
        selectedConversation.id,
        encryptedMessage.message,
        encryptedMessage.nonce,
        encryptedMessage.keyEpoch,
        'video_note',
        [uploaded.upload_id],
        undefined,
        activeTopicId,
      );
      posthog?.capture('message_sent', { message_type: 'video_note', conversation_type: selectedConversation.type });
      setNotice('Видеосообщение отправлен и зашифрован.');
      await refreshMessages();
      await loadChatList(token);
    } finally {
      originalBytes?.fill(0);
      encryptedBytes?.fill(0);
      await FileSystem.deleteAsync(uri, { idempotent: true }).catch(() => {});
    }
  };

  const handleVideoNoteRecordToggle = async () => {
    if (videoNoteRecording) {
      videoNoteCameraRef.current?.stopRecording();
      return;
    }
    if (!videoNoteCameraRef.current || !videoNoteCameraReady) {
      setNotice('Камера подготавливается. Подождите появления изображения.');
      return;
    }
    setVideoNoteRecording(true);
    setError('');
    try {
      const video = await videoNoteCameraRef.current.recordAsync({
        maxDuration: 60,
        maxFileSize: 50 * 1024 * 1024,
      });
      if (video?.uri) {
        if (cancelVideoNoteRecording.current) {
          await FileSystem.deleteAsync(video.uri, { idempotent: true }).catch(() => {});
          setVideoNoteCameraOpen(false);
          return;
        }
        setBusy(true);
        await handleSendVideoNoteFile(video.uri);
        setVideoNoteCameraOpen(false);
      }
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось записать или отправить видеосообщение.');
    } finally {
      setVideoNoteRecording(false);
      setBusy(false);
    }
  };

  useEffect(() => {
    if (emojiPickerOpen || pendingEmojiScrollRestore.current === null) return;

    // Let Android finish the keyboard/picker resize before restoring the chat.
    const timeout = setTimeout(() => {
      const offset = pendingEmojiScrollRestore.current;
      if (offset === null) return;
      pendingEmojiScrollRestore.current = null;
      messagesScrollRef.current?.scrollTo({ y: offset, animated: false });
    }, 350);

    return () => clearTimeout(timeout);
  }, [emojiPickerOpen]);

  const insertComposerEmoji = (emoji: string) => {
    // Keep the offset captured before the picker opened. While Android switches
    // between the emoji panel and IME, onScroll can report transient offsets.
    if (pendingEmojiScrollRestore.current === null) {
      pendingEmojiScrollRestore.current = scrollOffset.current;
    }
    const start = Math.max(0, Math.min(draftSelection.start, draft.length));
    const end = Math.max(start, Math.min(draftSelection.end, draft.length));
    const nextDraft = draft.slice(0, start) + emoji + draft.slice(end);
    const cursor = start + emoji.length;
    setDraft(nextDraft);
    setDraftSelection({ start: cursor, end: cursor });
    setEmojiPickerOpen(false);
    requestAnimationFrame(() => composerInputRef.current?.focus());
  };

  const handleVoiceRecording = async () => {
    if (!token || (!recorderState.isRecording && rotationRequired)) return;

    const isRecording = recorderState.isRecording || voiceRecordingActive;
    if (!isRecording) {
      if (!selectedConversation) return;
      const chatKey = chatKeys.get(currentEpoch);
      if (!chatKey) {
        setError('Ключ чата недоступен. Запись не отправлена.');
        return;
      }
      try {
        const permission = await AudioModule.requestRecordingPermissionsAsync();
        if (!permission.granted) throw new Error('Разрешите доступ к микрофону в настройках Android.');
        await setAudioModeAsync({ playsInSilentMode: true, allowsRecording: true });
        voiceRecordingContext.current?.chatKey.fill(0);
        voiceRecordingContext.current = {
          chatId: selectedConversation.id,
          keyEpoch: currentEpoch,
          topicId: activeTopicId,
          chatKey: chatKey.slice(),
        };
        await audioRecorder.prepareToRecordAsync();
        audioRecorder.record();
        setVoiceRecordingActive(true);
        setError('');
        setNotice('Идёт запись голосового сообщения. Нажмите ■ для завершения и отправки.');
      } catch (exception) {
        voiceRecordingContext.current?.chatKey.fill(0);
        voiceRecordingContext.current = null;
        setVoiceRecordingActive(false);
        setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось начать запись голосового сообщения.');
        await setAudioModeAsync({ playsInSilentMode: true, allowsRecording: false }).catch(() => {});
      }
      return;
    }

    setBusy(true);
    setError('');
    const context = voiceRecordingContext.current;
    try {
      if (!context) throw new Error('Не найден чат, в котором началась запись. Запись отменена.');
      const recordingKey = context.chatKey;
      const duration = Math.max(1, Math.round(audioRecorder.currentTime || recorderState.durationMillis / 1000));
      await audioRecorder.stop();
      const uri = audioRecorder.uri;
      if (!uri) throw new Error('Запись не сохранилась. Повторите попытку.');
      const originalBytes = await readLocalFileBytes(uri);
      const encryptedFile = encryptAttachmentBytes(originalBytes, recordingKey);
      originalBytes.fill(0);

      try {
        const uploaded = await uploadEncryptedAttachment(token, context.chatId, {
          encryptedBytes: encryptedFile.encryptedBytes,
          name: 'voice-message.m4a',
          mediaType: 'audio',
        });
        const payload = JSON.stringify({
          type: 'voice',
          audio_nonce: encryptedFile.fileNonce,
          duration,
          mime_type: 'audio/mp4',
        });
        const encryptedMessage = encryptMessagePayload(payload, recordingKey, context.keyEpoch);
        await sendEncryptedMessage(
          token,
          context.chatId,
          encryptedMessage.message,
          encryptedMessage.nonce,
          encryptedMessage.keyEpoch,
          'voice',
          [uploaded.upload_id],
          undefined,
          context.topicId,
        );
        posthog?.capture('message_sent', {
          message_type: 'voice',
          conversation_type: conversations.find(item => item.id === context.chatId)?.type ?? null,
        });
      } finally {
        encryptedFile.encryptedBytes.fill(0);
        await FileSystem.deleteAsync(uri, { idempotent: true }).catch(() => {});
      }

      setNotice('Голосовое сообщение отправлено и зашифровано.');
      if (selectedConversation?.id === context.chatId) await refreshMessages();
      await loadChatList(token);
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось отправить голосовое сообщение.');
    } finally {
      context?.chatKey.fill(0);
      voiceRecordingContext.current = null;
      setVoiceRecordingActive(false);
      setBusy(false);
      await setAudioModeAsync({ playsInSilentMode: true, allowsRecording: false }).catch(() => {});
    }
  };

  const applyDraftFormat = (format: 'bold' | 'italic' | 'strike' | 'code' | 'quote' | 'normal') => {
    const start = Math.max(0, Math.min(draftSelection.start, draft.length));
    const end = Math.max(start, Math.min(draftSelection.end, draft.length));
    const selected = draft.slice(start, end);
    const wrappers: Record<string, [string, string]> = {
      bold: ['**', '**'], italic: ['*', '*'], strike: ['~~', '~~'], code: ['`', '`'],
    };
    let replacement = selected;
    let nextStart = start;
    let nextEnd = start;
    if (format === 'quote') {
      replacement = (selected || 'Текст цитаты').split('\n').map(line => line.startsWith('> ') ? line : '> ' + line).join('\n');
      nextEnd = start + replacement.length;
    } else if (format === 'normal') {
      replacement = selected.replace(/^>\s?/gm, '').replace(/\*\*(.*?)\*\*/g, '$1').replace(/~~(.*?)~~/g, '$1').replace(/`([^`]+)`/g, '$1').replace(/(^|[^*])\*([^*]+)\*(?!\*)/g, '$1$2');
      nextEnd = start + replacement.length;
    } else {
      const pair = wrappers[format];
      const content = selected || 'текст';
      replacement = pair[0] + content + pair[1];
      nextStart = start + pair[0].length;
      nextEnd = nextStart + content.length;
    }
    const nextDraft = draft.slice(0, start) + replacement + draft.slice(end);
    setDraft(nextDraft);
    setDraftSelection({ start: nextStart, end: nextEnd });
    requestAnimationFrame(() => composerInputRef.current?.focus());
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
        pendingScrollRestore.current = scrollOffset.current;
        await updateEncryptedMessage(token, editingMessage.id, encrypted.message, encrypted.nonce, currentEpoch);
      } else {
        const mentionAll = ['group', 'channel'].includes(selectedConversation.type)
          && ['owner', 'admin', 'moderator'].includes(selectedConversation.current_role || '')
          && /(?:^|\s)@all\b/i.test(draft.trim());
        const mentionedNames = new Set([...draft.matchAll(/@([a-zA-Z0-9_]{2,32})/g)].map(match => match[1].toLowerCase()));
        const mentionedUserIds = mentionUsers
          .filter(item => item.nickname && mentionedNames.has(item.nickname.toLowerCase()))
          .map(item => item.id);
        await sendEncryptedMessage(token, selectedConversation.id, encrypted.message, encrypted.nonce, encrypted.keyEpoch, 'text', undefined, replyingTo?.id, activeTopicId, messageExpiry || undefined, false, mentionAll, mentionedUserIds);
      }
      if (!editingMessage) {
        posthog?.capture('message_sent', {
          message_type: 'text',
          conversation_type: selectedConversation.type,
          is_reply: Boolean(replyingTo),
        });
        scrollToLatestAfterUpdate.current = true;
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

  const handleOpenChannelStory = async (story: MessengerStory, queue: MessengerStory[] = channelStories) => {
    if (!token || !deviceId || !devicePrivateKey || !selectedConversation) return;
    setBusy(true);
    setError('');
    let storyKey: Uint8Array | null = null;
    let plaintext: Uint8Array | null = null;
    let createdFileUri: string | null = null;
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
      createdFileUri = fileUri;
      await FileSystem.writeAsStringAsync(fileUri, encodeBase64(plaintext), { encoding: FileSystem.EncodingType.Base64 });
      plaintext.fill(0);
      plaintext = null;
      await markChannelStoryViewed(token, deviceId, selectedConversation.id, story.id);
      const previousViewer = storyViewer;
      const viewedStory = { ...story, viewed: true };
      setChannelStories(previous => previous.map(item => item.id === story.id ? viewedStory : item));
      setStoryViewerQueue(queue);
      setStoryViewer({ story: viewedStory, uri: fileUri, mimeType: envelope.mime_type, source: 'channel' });
      if (previousViewer?.uri && previousViewer.uri !== fileUri) void FileSystem.deleteAsync(previousViewer.uri, { idempotent: true }).catch(() => undefined);
    } catch (exception) {
      plaintext?.fill(0);
      if (createdFileUri) void FileSystem.deleteAsync(createdFileUri, { idempotent: true }).catch(() => undefined);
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
    let sourceUri: string | null = null;
    try {
      const selection = await DocumentPicker.getDocumentAsync({ type: ['image/*', 'video/*'], copyToCacheDirectory: true, multiple: false });
      if (selection.canceled || !selection.assets?.length) return;
      const asset = selection.assets[0];
      sourceUri = asset.uri;
      if ((asset.size ?? 0) > 50 * 1024 * 1024) throw new Error('История не может превышать 50 МБ.');
      const mimeType = inferMimeType(asset.name || '', asset.mimeType);
      const mediaType = mimeType.startsWith('image/') ? 'image' : mimeType.startsWith('video/') ? 'video' : null;
      if (!mediaType) throw new Error('Поддерживаются только изображения и видео.');
      setBusy(true);
      setError('');
      const recipients = await getChannelStoryRecipientDevices(token, deviceId, selectedConversation.id);
      if (!recipients.length) throw new Error('Нет активных Seed v2 устройств участников канала.');
      if (!recipients.some(device => device.device_id === deviceId)) {
        throw new Error('Текущее устройство отсутствует среди активных Seed v2 устройств участников канала.');
      }
      originalBytes = await readLocalFileBytes(asset.uri);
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
      posthog?.capture('story_published', { story_scope: 'channel', media_type: mediaType });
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
      originalBytes?.fill(0);
      encryptedStoryBytes?.fill(0);
      storyKey?.fill(0);
      if (sourceUri) await FileSystem.deleteAsync(sourceUri, { idempotent: true }).catch(() => {});
      setBusy(false);
    }
  };

  const handleChannelStoryReaction = async (story: MessengerStory, reaction: string) => {
    if (!token || !deviceId || !selectedConversation) return;
    try {
      await reactToChannelStory(token, deviceId, selectedConversation.id, story.id, reaction);
      const nextReaction = story.my_reaction === reaction ? null : reaction;
      setChannelStories(previous => previous.map(item => item.id === story.id ? { ...item, my_reaction: nextReaction } : item));
      setStoryViewer(previous => previous?.story.id === story.id ? { ...previous, story: { ...previous.story, my_reaction: nextReaction } } : previous);
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось отправить реакцию.');
    }
  };

  const handlePublishStoryMedia = async (uri: string, mimeType: string | null | undefined, fileName: string) => {
    if (!token || !deviceId || !devicePrivateKey) return;
    let storyKey: Uint8Array | null = null;
    let originalBytes: Uint8Array | null = null;
    let encryptedStoryBytes: Uint8Array | null = null;
    try {
      setBusy(true);
      setError('');
      const resolvedMimeType = inferMimeType(fileName, mimeType);
      const mediaType = resolvedMimeType.startsWith('image/') ? 'image' : resolvedMimeType.startsWith('video/') ? 'video' : null;
      if (!mediaType) throw new Error('Поддерживаются только изображения и видео.');
      const recipientDevices = await getStoryRecipientDevices(token, deviceId);
      if (!recipientDevices.length) throw new Error('Нет зарегистрированных Seed v2 устройств для получения истории.');
      if (!recipientDevices.some(device => device.device_id === deviceId)) {
        throw new Error('Текущее устройство отсутствует среди активных Seed v2 устройств. Проверьте регистрацию устройства.');
      }
      originalBytes = await readLocalFileBytes(uri);
      if (originalBytes.byteLength > 50 * 1024 * 1024) throw new Error('История не может превышать 50 МБ.');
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
        fileName: fileName || 'story',
        mediaType,
        mimeType: resolvedMimeType,
        fileNonce: encryptedMedia.fileNonce,
        expiresHours: 24,
        keys,
      });
      posthog?.capture('story_published', { story_scope: 'personal', media_type: mediaType });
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
      originalBytes?.fill(0);
      encryptedStoryBytes?.fill(0);
      storyKey?.fill(0);
      await FileSystem.deleteAsync(uri, { idempotent: true }).catch(() => {});
      setBusy(false);
    }
  };

  const handleCreateStory = async () => {
    if (!token || !deviceId || !devicePrivateKey) return;
    try {
      const selection = await DocumentPicker.getDocumentAsync({
        type: ['image/*', 'video/*'],
        copyToCacheDirectory: true,
        multiple: false,
      });
      if (selection.canceled || !selection.assets?.length) return;
      const asset = selection.assets[0];
      await handlePublishStoryMedia(asset.uri, asset.mimeType, asset.name || 'story');
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось выбрать файл истории.');
    }
  };

  const handleOpenStoryCamera = async () => {
    if (!token || !deviceId || !devicePrivateKey) return;
    if (!cameraPermission?.granted) {
      const permission = await requestCameraPermission();
      if (!permission.granted) {
        setError('Для создания истории разрешите доступ к камере.');
        return;
      }
    }
    cancelStoryCameraRecording.current = false;
    setStoryCameraReady(false);
    setStoryCameraMode('picture');
    setStoryCameraOpen(true);
  };

  const handleSetStoryCameraMode = async (mode: 'picture' | 'video') => {
    if (mode === 'video' && !cameraMicrophonePermission?.granted) {
      const permission = await requestCameraMicrophonePermission();
      if (!permission.granted) {
        setError('Для видеозаписи истории нужен доступ к микрофону.');
        return;
      }
    }
    setStoryCameraReady(false);
    setStoryCameraMode(mode);
  };

  const cancelStoryCamera = () => {
    cancelStoryCameraRecording.current = true;
    if (storyCameraRecording) storyCameraRef.current?.stopRecording();
    else setStoryCameraOpen(false);
  };

  const handleStoryCameraCapture = async () => {
    if (!storyCameraRef.current || busy) return;
    if (!storyCameraReady) {
      setNotice('Камера подготавливается. Подождите появления изображения.');
      return;
    }
    setError('');
    if (storyCameraMode === 'picture') {
      try {
        setBusy(true);
        const photo = await storyCameraRef.current.takePictureAsync({ quality: 0.9 });
        if (photo?.uri) {
          try {
            await handlePublishStoryMedia(photo.uri, 'image/jpeg', 'story.jpg');
          } finally {
            await FileSystem.deleteAsync(photo.uri, { idempotent: true }).catch(() => {});
          }
          setStoryCameraOpen(false);
        }
      } catch (exception) {
        setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось снять фото для истории.');
      } finally {
        setBusy(false);
      }
      return;
    }
    if (storyCameraRecording) {
      storyCameraRef.current.stopRecording();
      return;
    }
    if (!cameraMicrophonePermission?.granted) {
      const permission = await requestCameraMicrophonePermission();
      if (!permission.granted) {
        setError('Для записи видеоистории разрешите доступ к микрофону.');
        return;
      }
    }
    cancelStoryCameraRecording.current = false;
    setStoryCameraRecording(true);
    try {
      const video = await storyCameraRef.current.recordAsync({ maxDuration: 60, maxFileSize: 50 * 1024 * 1024 });
      if (video?.uri) {
        if (cancelStoryCameraRecording.current) {
          await FileSystem.deleteAsync(video.uri, { idempotent: true }).catch(() => {});
          setStoryCameraOpen(false);
          return;
        }
        try {
          await handlePublishStoryMedia(video.uri, 'video/mp4', 'story.mp4');
        } finally {
          await FileSystem.deleteAsync(video.uri, { idempotent: true }).catch(() => {});
        }
        setStoryCameraOpen(false);
      }
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось записать видео для истории.');
    } finally {
      setStoryCameraRecording(false);
      setBusy(false);
    }
  };

  const handleOpenStory = async (story: MessengerStory, queue: MessengerStory[] = stories) => {
    if (!token || !deviceId || !devicePrivateKey) return;
    setBusy(true);
    setError('');
    let storyKey: Uint8Array | null = null;
    let plaintext: Uint8Array | null = null;
    let createdFileUri: string | null = null;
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
      createdFileUri = fileUri;
      await FileSystem.writeAsStringAsync(fileUri, encodeBase64(plaintext), {
        encoding: FileSystem.EncodingType.Base64,
      });
      plaintext.fill(0);
      plaintext = null;
      await markStoryViewed(token, deviceId, story.id);
      const previousViewer = storyViewer;
      const viewedStory = { ...story, viewed: true };
      setStories(previous => previous.map(item => item.id === story.id ? viewedStory : item));
      setStoryViewerQueue(queue);
      setStoryViewer({ story: viewedStory, uri: fileUri, mimeType: envelope.mime_type, source: 'personal' });
      if (previousViewer?.uri && previousViewer.uri !== fileUri) void FileSystem.deleteAsync(previousViewer.uri, { idempotent: true }).catch(() => undefined);
    } catch (exception) {
      plaintext?.fill(0);
      if (createdFileUri) void FileSystem.deleteAsync(createdFileUri, { idempotent: true }).catch(() => undefined);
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
      setStoryViewer(previous => previous?.story.id === story.id ? { ...previous, story: { ...previous.story, my_reaction: previous.story.my_reaction === reaction ? null : reaction } } : previous);
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось отправить реакцию.');
    }
  };

  const handleShowStoryViews = async (story: MessengerStory) => {
    if (!token) return;
    try {
      const views = storyViewer?.source === 'channel' && selectedConversation
        ? await getChannelStoryViews(token, selectedConversation.id, story.id)
        : await getStoryViews(token, story.id);
      const details = views.map(view => `${view.name} · ${new Date(view.viewed_at).toLocaleString('ru-RU')}`).join('\n');
      Alert.alert(`Просмотры · ${views.length}`, details || 'Пока никто не посмотрел эту историю.');
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось загрузить список просмотров.');
    }
  };

  const handleDeleteStory = (story: MessengerStory) => {
    Alert.alert('Удалить историю?', 'История будет удалена для всех получателей.', [
      { text: 'Отмена', style: 'cancel' },
      { text: 'Удалить', style: 'destructive', onPress: () => {
        void (async () => {
          if (!token) return;
          try {
            if (storyViewer?.source === 'channel' && selectedConversation) {
              await deleteChannelStory(token, selectedConversation.id, story.id);
              setChannelStories(previous => previous.filter(item => item.id !== story.id));
            } else {
              await deleteStory(token, story.id);
              setStories(previous => previous.filter(item => item.id !== story.id));
            }
            if (storyViewer?.story.id === story.id) closeStoryViewer();
            setNotice('История удалена.');
          } catch (exception) {
            setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось удалить историю.');
          }
        })();
      } },
    ]);
  };

  const closeStoryViewer = () => {
    const current = storyViewer;
    setStoryViewer(null);
    setStoryViewerQueue([]);
    if (current?.uri) void FileSystem.deleteAsync(current.uri, { idempotent: true }).catch(() => undefined);
  };

  const navigateStoryViewer = (direction: -1 | 1) => {
    if (!storyViewer) return;
    const list = storyViewerQueue.length ? storyViewerQueue : (storyViewer.source === 'channel' ? channelStories : stories);
    const index = list.findIndex(item => item.id === storyViewer.story.id);
    const target = list[index + direction];
    if (!target) return;
    if (storyViewer.source === 'channel') void handleOpenChannelStory(target, list);
    else void handleOpenStory(target, list);
  };

  const storyViewerList = storyViewerQueue.length ? storyViewerQueue : (storyViewer?.source === 'channel' ? channelStories : stories);
  const storyViewerIndex = storyViewer ? storyViewerList.findIndex(item => item.id === storyViewer.story.id) : -1;
  const storyViewerElement = (
    <StoryViewer
      story={storyViewer?.story ?? null}
      uri={storyViewer?.uri ?? null}
      visible={Boolean(storyViewer)}
      onClose={closeStoryViewer}
      onPrevious={() => navigateStoryViewer(-1)}
      onNext={() => navigateStoryViewer(1)}
      onReact={reaction => {
        if (!storyViewer) return;
        if (storyViewer.source === 'channel') void handleChannelStoryReaction(storyViewer.story, reaction);
        else void handleStoryReaction(storyViewer.story, reaction);
      }}
      onShowViews={() => { if (storyViewer?.story.is_own || storyViewer?.story.can_manage) void handleShowStoryViews(storyViewer.story); }}
      onDelete={() => { if (storyViewer?.story.is_own || storyViewer?.story.can_manage) handleDeleteStory(storyViewer.story); }}
      hasPrevious={storyViewerIndex > 0}
      hasNext={storyViewerIndex >= 0 && storyViewerIndex < storyViewerList.length - 1}
      progressCount={storyViewerList.length}
      progressIndex={storyViewerIndex}
    />
  );

  const openChatInfo = async () => {
    if (!token || !selectedConversation) return;
    setBusy(true);
    setError('');
    try {
      const details = await getConversation(token, selectedConversation.id);
      setSelectedConversation(previous => previous ? { ...previous, ...details.conversation } : previous);
      setMutedUntil(details.conversation.muted_until ?? null);
      setAllowCopyMessages(details.conversation.allow_copy_messages ?? true);
      setAllowForwardMessages(details.conversation.allow_forward_messages ?? true);
      setAllowAdminPhoto(details.conversation.allow_admin_photo ?? false);
      setAllowModeratorPhoto(details.conversation.allow_moderator_photo ?? false);
      setAllowAdminStories(details.conversation.allow_admin_stories ?? false);
      setAllowModeratorStories(details.conversation.allow_moderator_stories ?? false);
      setParticipantCandidates([]);
      setParticipantQuery('');
      setChatInfoOpen(true);
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось загрузить информацию о чате.');
    } finally { setBusy(false); }
  };

  const searchChatParticipants = async () => {
    if (!token) return;
    setBusy(true);
    try {
      const result = await getContacts(token, participantQuery.trim());
      const current = new Set((selectedConversation?.participants || []).map(item => item.id));
      setParticipantCandidates([...result.contacts, ...result.search_results]
        .filter((item, index, list) => !current.has(item.id) && list.findIndex(other => other.id === item.id) === index));
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось найти участников.');
    } finally { setBusy(false); }
  };

  const handleAddChatParticipant = async (contact: MessengerContact) => {
    if (!token || !deviceId || !devicePrivateKey || !selectedConversation) return;
    const chatKey = chatKeys.get(currentEpoch);
    if (!chatKey) { setError('Ключ чата недоступен.'); return; }
    setBusy(true);
    setError('');
    try {
      const devicesByUser = await getDevicePublicKeys(token, [contact.id]);
      const devices = (devicesByUser[String(contact.id)] || []).filter(device => Boolean(device.public_key));
      if (!devices.length) throw new Error('У пользователя нет зарегистрированных Seed v2 устройств.');
      const envelopes = devices.map(device => ({
        device_id: device.id,
        ...encryptChatKeyForDevice(chatKey, device.public_key, devicePrivateKey),
      }));
      await addChatParticipant(token, selectedConversation.id, contact.id, deviceId, envelopes);
      const details = await getConversation(token, selectedConversation.id);
      setSelectedConversation(previous => previous ? { ...previous, ...details.conversation } : previous);
      setRotationRequired(Boolean(details.conversation.rotation_required));
      setParticipantCandidates([]);
      setParticipantQuery('');
      await loadChatList(token);
      setNotice(contact.name + ' добавлен(а) в чат.');
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось добавить участника.');
    } finally { setBusy(false); }
  };

  const handleRemoveChatParticipant = (participant: Conversation['participants'][number]) => {
    if (!token || !selectedConversation) return;
    Alert.alert('Удалить участника?', 'Для остальных участников будет обновлён ключ чата.', [
      { text: 'Отмена', style: 'cancel' },
      { text: 'Удалить', style: 'destructive', onPress: () => {
        void (async () => {
          setBusy(true);
          try {
            await removeChatParticipant(token, selectedConversation.id, participant.id);
            const details = await getConversation(token, selectedConversation.id);
            setSelectedConversation(previous => previous ? { ...previous, ...details.conversation } : previous);
            setRotationRequired(Boolean(details.conversation.rotation_required));
            await loadChatList(token);
            if (details.conversation.rotation_required) await handleRotateChatKey();
            setNotice(participant.name + ' удалён(а) из чата.');
          } catch (exception) {
            setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось удалить участника.');
          } finally { setBusy(false); }
        })();
      } },
    ]);
  };

  const handleChangeParticipantRole = (participant: Conversation['participants'][number]) => {
    if (!token || !selectedConversation || selectedConversation.current_role !== 'owner') return;
    const applyRole = async (role: 'admin' | 'moderator' | 'member') => {
      try {
        await updateChatParticipantRole(token, selectedConversation.id, participant.id, role);
        const details = await getConversation(token, selectedConversation.id);
        setSelectedConversation(previous => previous ? { ...previous, ...details.conversation } : previous);
      } catch (exception) { setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось изменить роль.'); }
    };
    Alert.alert('Роль участника', participant.name, [
      { text: 'Администратор', onPress: () => { void applyRole('admin'); } },
      { text: 'Модератор', onPress: () => { void applyRole('moderator'); } },
      { text: 'Участник', onPress: () => { void applyRole('member'); } },
      { text: 'Отмена', style: 'cancel' },
    ]);
  };

  const handleMuteChat = async (duration: number | null) => {
    if (!token || !selectedConversation) return;
    try {
      const value = await updateChatMute(token, selectedConversation.id, duration);
      setMutedUntil(value);
      setSelectedConversation(previous => previous ? { ...previous, muted_until: value } : previous);
      setNotice(value ? 'Уведомления отключены до ' + new Date(value).toLocaleString('ru-RU') : 'Уведомления включены.');
    } catch (exception) { setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось изменить уведомления.'); }
  };

  const handleSaveChatModerationSettings = async () => {
    if (!token || !selectedConversation) return;
    try {
      await updateChatModerationSettings(token, selectedConversation.id, {
        allow_copy_messages: allowCopyMessages, allow_forward_messages: allowForwardMessages,
      });
      setNotice('Права копирования и пересылки сохранены.');
    } catch (exception) { setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось сохранить настройки.'); }
  };

  const handleSaveChannelSettings = async () => {
    if (!token || !selectedConversation) return;
    try {
      await updateChannelSettings(token, selectedConversation.id, {
        allow_admin_photo: allowAdminPhoto,
        allow_moderator_photo: allowModeratorPhoto,
        allow_admin_stories: allowAdminStories,
        allow_moderator_stories: allowModeratorStories,
      });
      setNotice('Настройки канала сохранены.');
    } catch (exception) { setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось сохранить настройки канала.'); }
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

  const handleUnlockDeviceManagement = async () => {
    if (!user) return;
    let secret: Uint8Array | null = null;
    try {
      secret = deriveAccountSecret(deviceSeedMnemonic, deviceSeedPassphrase);
      if (encodeBase64(nacl.scalarMult.base(secret)) !== user.public_key) {
        throw new Error('Seed v2 не совпадает с публичным ключом аккаунта.');
      }
      await saveAccountSecret(user.id, encodeBase64(secret));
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

      const preparedStories: Array<{ storyId: number; encryptedKey: string; nonce: string }> = [];
      const preparedChannelStories: Array<{ chatId: number; storyId: number; encryptedKey: string; nonce: string }> = [];

      for (const story of await getStories(token, deviceId)) {
        const envelope = await getStoryKey(token, deviceId, story.id);
        const key = nacl.box.open(decodeBase64(envelope.encrypted_key), decodeBase64(envelope.nonce), decodeBase64(envelope.sender_public_key), devicePrivateKey);
        if (!key) throw new Error('Не удалось расшифровать ключ истории «' + story.author_name + '». Передача отменена.');
        try {
          const wrapped = encryptChatKeyForDevice(key, target.public_key, devicePrivateKey);
          preparedStories.push({ storyId: story.id, encryptedKey: wrapped.encrypted_key, nonce: wrapped.nonce });
        } finally { key.fill(0); }
      }

      for (const channel of conversations.filter(item => item.type === 'channel')) {
        for (const story of await getChannelStories(token, deviceId, channel.id)) {
          const envelope = await getChannelStoryKey(token, deviceId, channel.id, story.id);
          const key = nacl.box.open(decodeBase64(envelope.encrypted_key), decodeBase64(envelope.nonce), decodeBase64(envelope.sender_public_key), devicePrivateKey);
          if (!key) throw new Error('Не удалось расшифровать ключ истории канала «' + channel.name + '». Передача отменена.');
          try {
            const wrapped = encryptChatKeyForDevice(key, target.public_key, devicePrivateKey);
            preparedChannelStories.push({ chatId: channel.id, storyId: story.id, encryptedKey: wrapped.encrypted_key, nonce: wrapped.nonce });
          } finally { key.fill(0); }
        }
      }

      let transferred = 0;
      for (const item of prepared) {
        await shareDeviceChatKeys(token, deviceId, target.id, item.chatId, item.encryptedDeviceKeys);
        transferred += 1;
      }
      for (const item of preparedStories) {
        await shareStoryKeyToDevice(token, deviceId, item.storyId, target.device_uuid, item.encryptedKey, item.nonce);
      }
      for (const item of preparedChannelStories) {
        await shareChannelStoryKeyToDevice(token, deviceId, item.chatId, item.storyId, target.device_uuid, item.encryptedKey, item.nonce);
      }
      setNotice('Переданы ключи ' + transferred + ' чатов, ' + preparedStories.length + ' историй и ' + preparedChannelStories.length + ' историй каналов. На целевом устройстве обновите списки.');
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

  const repeatCallFromHistory = async (item: MessengerCallHistoryItem) => {
    if (!token) return;
    let conversation = conversations.find(candidate => candidate.id === item.chat_id);
    if (!conversation) {
      try {
        const latest = await getConversations(token);
        setConversations(latest);
        conversation = latest.find(candidate => candidate.id === item.chat_id);
      } catch (exception) {
        setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось открыть чат для повторного звонка.');
        return;
      }
    }
    if (!conversation) {
      setError('Чат для этого звонка больше недоступен.');
      return;
    }
    if (await openConversation(conversation)) setDirectCallOpen(true);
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
      posthog?.capture('conversation_created', { conversation_type: 'personal' });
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

  const handleSaveMessageToSaved = async (message: UiMessage) => {
    if (!token || !user || !deviceId || !devicePrivateKey || !selectedConversation) return;
    if (message.view_once) {
      setError('Одноразовые вложения нельзя сохранять или пересылать.');
      return;
    }
    setBusy(true);
    setError('');
    let generatedSavedKey: Uint8Array | null = null;
    let targetKeys: Map<number, Uint8Array> | null = null;
    let plaintext: Uint8Array | null = null;
    let encryptedTargetBytes: Uint8Array | null = null;
    try {
      let list = await getConversations(token);
      let saved = list.find(item => item.type === 'saved');
      if (!saved) {
        const devicesByUser = await getDevicePublicKeys(token, [user.id]);
        const ownDevices = (devicesByUser[String(user.id)] ?? []).filter(item => Boolean(item.public_key));
        if (!ownDevices.length) throw new Error('Нет активных устройств для создания «Сохранённых сообщений».');
        generatedSavedKey = createChatKey();
        const encryptedDeviceKeys = ownDevices.map(device => ({
          device_id: device.id,
          ...encryptChatKeyForDevice(generatedSavedKey as Uint8Array, device.public_key, devicePrivateKey),
        }));
        await createSavedMessages(token, deviceId, encryptedDeviceKeys);
        generatedSavedKey.fill(0);
        generatedSavedKey = null;
        list = await getConversations(token);
        saved = list.find(item => item.type === 'saved');
      }
      if (!saved) throw new Error('Не удалось создать чат «Сохранённое».');

      const keyData = await getChatKey(token, saved.id, deviceId);
      const savedEpochs = keyData.key_epochs.length ? keyData.key_epochs : [{
        key_epoch: keyData.key_epoch,
        encrypted_key: keyData.encrypted_key,
        nonce: keyData.nonce,
        initiator_public_key: keyData.initiator_public_key,
        key_scope: keyData.key_scope,
      }];
      targetKeys = decryptChatKeyEnvelopes(savedEpochs, devicePrivateKey, accountSecret ?? undefined);
      const targetEpoch = Number(keyData.key_epoch) || 1;
      const targetKey = targetKeys.get(targetEpoch);
      if (!targetKey) throw new Error('Не удалось получить ключ «Сохранённого» на этом устройстве.');

      if (message.message_type === 'text') {
        const encrypted = encryptMessagePayload(message.plaintext, targetKey, targetEpoch);
        await sendEncryptedMessage(token, saved.id, encrypted.message, encrypted.nonce, encrypted.keyEpoch, 'text');
      } else if (message.voiceData && message.attachments?.[0]) {
        const sourceKey = chatKeys.get(Number(message.key_epoch) || 1);
        if (!sourceKey) throw new Error('Ключ исходного голосового сообщения недоступен.');
        const encryptedSource = await downloadEncryptedAttachment(token, selectedConversation.id, message.id, message.attachments[0].id);
        plaintext = decryptAttachmentBytes(encryptedSource, message.voiceData.audio_nonce, sourceKey);
        encryptedSource.fill(0);
        const encrypted = encryptAttachmentBytes(plaintext, targetKey);
        encryptedTargetBytes = encrypted.encryptedBytes;
        plaintext.fill(0);
        plaintext = null;
        const uploaded = await uploadEncryptedAttachment(token, saved.id, {
          encryptedBytes: encryptedTargetBytes,
          name: 'voice-message.m4a',
          mediaType: 'audio',
        });
        const payload = JSON.stringify({
          type: 'voice',
          audio_nonce: encrypted.fileNonce,
          duration: message.voiceData.duration,
          mime_type: message.voiceData.mime_type,
        });
        const messageCipher = encryptMessagePayload(payload, targetKey, targetEpoch);
        await sendEncryptedMessage(token, saved.id, messageCipher.message, messageCipher.nonce, messageCipher.keyEpoch, 'voice', [uploaded.upload_id]);
      } else if (message.attachmentData && message.attachments?.[0]) {
        const sourceKey = chatKeys.get(Number(message.key_epoch) || 1);
        if (!sourceKey) throw new Error('Ключ исходного вложения недоступен.');
        const mediaType = message.attachmentData.media_type as 'image' | 'video' | 'audio' | 'file';
        const encryptedSource = await downloadEncryptedAttachment(token, selectedConversation.id, message.id, message.attachments[0].id);
        plaintext = decryptAttachmentBytes(encryptedSource, message.attachmentData.file_nonce, sourceKey);
        encryptedSource.fill(0);
        const encrypted = encryptAttachmentBytes(plaintext, targetKey);
        encryptedTargetBytes = encrypted.encryptedBytes;
        plaintext.fill(0);
        plaintext = null;
        const uploaded = await uploadEncryptedAttachment(token, saved.id, {
          encryptedBytes: encryptedTargetBytes,
          name: message.attachmentData.file_name,
          mediaType,
        });
        const payload = JSON.stringify({
          type: 'attachment',
          file_nonce: encrypted.fileNonce,
          file_name: message.attachmentData.file_name,
          media_type: mediaType,
          mime_type: message.attachmentData.mime_type,
        });
        const messageCipher = encryptMessagePayload(payload, targetKey, targetEpoch);
        const messageType = message.message_type === 'video_note' ? 'video_note' : mediaType === 'file' ? 'file' : 'media';
        await sendEncryptedMessage(token, saved.id, messageCipher.message, messageCipher.nonce, messageCipher.keyEpoch, messageType, [uploaded.upload_id]);
      } else {
        throw new Error('Этот тип сообщения пока нельзя сохранить в «Избранное».');
      }
      setConversations(list);
      await loadChatList(token);
      setNotice('Сообщение сохранено в «Избранное».');
      setMessageMenuFor(null);
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось сохранить сообщение в «Избранное».');
    } finally {
      generatedSavedKey?.fill(0);
      plaintext?.fill(0);
      encryptedTargetBytes?.fill(0);
      targetKeys?.forEach(key => key.fill(0));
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
      const createConversation = groupType === 'channel' ? createChannelConversation : createGroupConversation;
      const chatId = await createConversation(
        token,
        groupName.trim(),
        selectedGroupUserIds,
        deviceId,
        encryptedDeviceKeys,
      );
      posthog?.capture('conversation_created', {
        conversation_type: groupType,
        invited_count: selectedGroupUserIds.length,
      });
      chatKey.fill(0);
      chatKey = null;
      const updatedList = await getConversations(token);
      setConversations(updatedList);
      const created = updatedList.find(item => item.id === chatId);
      if (!created) throw new Error('Группа создана, но не появилась в списке.');
      setGroupMode(false);
      setGroupType('group');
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
      posthog?.capture('contact_request_sent');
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
      posthog?.capture('contact_request_accepted');
      await refreshContacts(contactQuery);
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось принять заявку.');
    } finally {
      setBusy(false);
    }
  };

  const handleBarcode = async ({ data }: { data: string }) => {
    if (scanLock.current) return;

    const pairingQr = parseDevicePairingQr(data);
    if (pairingQr) {
      if (token) {
        setError('Новое устройство должно быть не авторизовано. Сначала выйдите из аккаунта на этом телефоне и отсканируйте QR ещё раз.');
        return;
      }
      scanLock.current = true;
      setBusy(true);
      setError('');
      let generatedPrivateKey: Uint8Array | null = null;
      let openedPairing = false;
      try {
        const devicePair = createDeviceKeyPair();
        generatedPrivateKey = devicePair.privateKey;
        const deviceId = createDeviceUuid();
        const clientNonce = encodeBase64(nacl.randomBytes(16))
          .replace(/\+/g, '-')
          .replace(/\//g, '_')
          .replace(/=+$/g, '');
        const joined = await joinDevicePairing(
          pairingQr.challengeId,
          pairingQr.joinCapability,
          deviceId,
          'DAODES DESChat · ' + (Platform.OS === 'android' ? 'Android' : 'Mobile'),
          encodeBase64(devicePair.publicKey),
          clientNonce,
        );
        if (!joined.device || !joined.authorized_device || !joined.origin || !joined.join_nonce || !joined.account_public_key) {
          throw new Error('Сервер не вернул полный транскрипт подключения. Создайте новый QR-код.');
        }
        const safetyCode = calculateDevicePairingSafetyCode({
          origin: joined.origin,
          challenge_id: joined.challenge_id,
          join_nonce: joined.join_nonce,
          authorized_device: joined.authorized_device,
          device: joined.device,
        });
        const devicePublicKey = encodeBase64(devicePair.publicKey);
        pairingContextRef.current = {
          challengeId: pairingQr.challengeId,
          joinCapability: pairingQr.joinCapability,
          deviceId,
          devicePublicKey,
          devicePrivateKey: devicePair.privateKey,
        };
        pairingSeedMnemonicRef.current = '';
        pairingSeedPassphraseRef.current = '';
        setDevicePairing({ challengeId: pairingQr.challengeId, deviceId, devicePublicKey, state: joined, safetyCode });
        setPairingSeedReady(false);
        setPairingCodeConfirmed(false);
        openedPairing = true;
        setScreen('devicePairing');
      } catch (exception) {
        generatedPrivateKey?.fill(0);
        pairingContextRef.current = null;
        scanLock.current = false;
        setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось подключить новое устройство.');
      } finally {
        setBusy(false);
        if (!openedPairing) scanLock.current = false;
      }
      return;
    }

    if (!token) {
      setError('Этот QR-код не является запросом добавления устройства. Для входа используйте Seed v2 или пароль.');
      return;
    }

    const challengeId = parseBrowserLoginQr(data);
    if (!challengeId) {
      setError('QR-код не распознан. Нужен QR-код DAODES для входа в браузер или добавления нового телефона.');
      return;
    }

    scanLock.current = true;
    setBusy(true);
    setError('');
    let openedConfirmation = false;
    try {
      const details = await getQrLoginDetails(challengeId, token);
      if (!details.browser_public_key || !details.browser_device_id) {
        throw new Error('QR-код устарел или не содержит ключ нового браузера. Обновите код на компьютере.');
      }
      if (!user?.public_key || user.seed_version !== 2) {
        throw new Error('Для защищённого подключения браузера сначала настройте Seed v2.');
      }

      setPendingChallenge(challengeId);
      setPendingBrowserName(details.browser_name);
      setPendingExpiresAt(details.expires_at);
      setPendingBrowserPublicKey(details.browser_public_key);
      setPendingBrowserDeviceId(details.browser_device_id);
      setPendingQrApproved(false);
      openedConfirmation = true;
      setScreen('confirmQr');
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'QR-запрос недоступен.');
    } finally {
      setBusy(false);
      if (!openedConfirmation) scanLock.current = false;
    }
  };

  const handleApproveQr = async () => {
    if (!token || !pendingChallenge || !pendingBrowserPublicKey || !pendingBrowserDeviceId || !user?.public_key) return;
    setBusy(true);
    setError('');
    let secret: Uint8Array | null = null;
    let transferredChats = 0;
    let transferredStories = 0;
    let transferredChannelStories = 0;
    try {
      if (!deviceId || !devicePrivateKey) {
        throw new Error('Сначала завершите настройку этого телефона как устройства DESChat.');
      }
      if (accountSecret) {
        secret = accountSecret.slice();
      } else {
        const cachedSecret = await loadAccountSecret(user.id);
        if (cachedSecret) {
          try {
            const restoredSecret = decodeBase64(cachedSecret);
            if (
              restoredSecret.length === nacl.secretbox.keyLength
              && encodeBase64(nacl.scalarMult.base(restoredSecret)) === user.public_key
            ) {
              secret = restoredSecret;
            } else {
              restoredSecret.fill(0);
              await clearAccountSecret(user.id);
            }
          } catch {
            await clearAccountSecret(user.id);
          }
        }
      }
      if (!secret) {
        throw new Error('На этом телефоне нет сохранённого ключа аккаунта. QR-подтверждение не запрашивает Seed. Сначала выполните отдельный вход по Seed v2 и завершите настройку устройства, затем повторите QR-подключение.');
      }
      if (
        secret.length !== nacl.secretbox.keyLength
        || encodeBase64(nacl.scalarMult.base(secret)) !== user.public_key
      ) {
        throw new Error('Seed v2 не совпадает с публичным ключом текущего аккаунта.');
      }
      await saveAccountSecret(user.id, encodeBase64(secret));
      setAccountSecret(secret.slice());

      if (!pendingQrApproved) {
        const browserPublicKey = decodeBase64(pendingBrowserPublicKey);
        if (browserPublicKey.length !== nacl.box.publicKeyLength) {
          throw new Error('Публичный ключ браузера имеет неверный формат. Создайте новый QR-код.');
        }
        const nonce = nacl.randomBytes(nacl.box.nonceLength);
        const encrypted = nacl.box(secret, nonce, browserPublicKey, secret);
        if (!encrypted) throw new Error('Не удалось зашифровать ключ для браузера.');
        await approveQrLogin(pendingChallenge, token, {
          encrypted_account_secret: encodeBase64(encrypted),
          account_secret_nonce: encodeBase64(nonce),
        });
        posthog?.capture('browser_login_approved');
        setPendingQrApproved(true);
      }

      let browserDevice: MessengerDevice | undefined;
      for (let attempt = 0; attempt < 30; attempt += 1) {
        const registered = await getDevices(token);
        browserDevice = registered.find(item =>
          item.device_uuid === pendingBrowserDeviceId && !item.revoked_at,
        );
        if (browserDevice) break;
        await new Promise(resolve => setTimeout(resolve, 1000));
      }
      if (!browserDevice) {
        throw new Error('Вход подтверждён, но браузер ещё не зарегистрировал ключ устройства. Нажмите кнопку повторно через несколько секунд.');
      }

      const shareableChats = await getShareableChats(token, deviceId);
      const preparedChats: Array<{
        chatId: number;
        encryptedDeviceKeys: Array<{ key_epoch: number; encrypted_key: string; nonce: string }>;
      }> = [];

      for (const chat of shareableChats) {
        const keyData = await getChatKey(token, chat.id, deviceId);
        const envelopes = keyData.key_epochs?.length ? keyData.key_epochs : [{
          key_epoch: keyData.key_epoch,
          encrypted_key: keyData.encrypted_key,
          nonce: keyData.nonce,
          initiator_public_key: keyData.initiator_public_key,
          key_scope: keyData.key_scope,
        }];
        const chatKeysByEpoch = decryptChatKeyEnvelopes(envelopes, devicePrivateKey, secret);
        try {
          if (chatKeysByEpoch.size !== envelopes.length) {
            throw new Error(`Не все версии ключей чата «${chat.name}» доступны на этом телефоне. Передача на ПК отменена до отправки.`);
          }
          const encryptedDeviceKeys = envelopes.map(envelope => {
            const keyEpoch = Number(envelope.key_epoch) || 1;
            const chatKey = chatKeysByEpoch.get(keyEpoch);
            if (!chatKey) throw new Error(`Не найден ключ версии ${keyEpoch} чата «${chat.name}».`);
            const encrypted = encryptChatKeyForDevice(chatKey, browserDevice.public_key, devicePrivateKey);
            return {
              key_epoch: keyEpoch,
              encrypted_key: encrypted.encrypted_key,
              nonce: encrypted.nonce,
            };
          });
          preparedChats.push({ chatId: chat.id, encryptedDeviceKeys });
        } finally {
          chatKeysByEpoch.forEach(key => key.fill(0));
        }
      }

      const preparedStories: Array<{ storyId: number; encryptedKey: string; nonce: string }> = [];
      const preparedChannelStories: Array<{ chatId: number; storyId: number; encryptedKey: string; nonce: string }> = [];

      for (const story of await getStories(token, deviceId)) {
        const envelope = await getStoryKey(token, deviceId, story.id);
        const key = nacl.box.open(
          decodeBase64(envelope.encrypted_key),
          decodeBase64(envelope.nonce),
          decodeBase64(envelope.sender_public_key),
          devicePrivateKey,
        );
        if (!key) throw new Error(`Не удалось расшифровать ключ истории «${story.author_name}». Передача на ПК отменена до отправки.`);
        try {
          const wrapped = encryptChatKeyForDevice(key, browserDevice.public_key, devicePrivateKey);
          preparedStories.push({ storyId: story.id, encryptedKey: wrapped.encrypted_key, nonce: wrapped.nonce });
        } finally {
          key.fill(0);
        }
      }

      for (const channel of conversations.filter(item => item.type === 'channel')) {
        for (const story of await getChannelStories(token, deviceId, channel.id)) {
          const envelope = await getChannelStoryKey(token, deviceId, channel.id, story.id);
          const key = nacl.box.open(
            decodeBase64(envelope.encrypted_key),
            decodeBase64(envelope.nonce),
            decodeBase64(envelope.sender_public_key),
            devicePrivateKey,
          );
          if (!key) throw new Error(`Не удалось расшифровать ключ истории канала «${channel.name}». Передача на ПК отменена до отправки.`);
          try {
            const wrapped = encryptChatKeyForDevice(key, browserDevice.public_key, devicePrivateKey);
            preparedChannelStories.push({
              chatId: channel.id,
              storyId: story.id,
              encryptedKey: wrapped.encrypted_key,
              nonce: wrapped.nonce,
            });
          } finally {
            key.fill(0);
          }
        }
      }

      for (const item of preparedChats) {
        await shareDeviceChatKeys(token, deviceId, browserDevice.id, item.chatId, item.encryptedDeviceKeys);
        transferredChats += 1;
      }
      for (const item of preparedStories) {
        await shareStoryKeyToDevice(token, deviceId, item.storyId, browserDevice.device_uuid, item.encryptedKey, item.nonce);
        transferredStories += 1;
      }
      for (const item of preparedChannelStories) {
        await shareChannelStoryKeyToDevice(
          token,
          deviceId,
          item.chatId,
          item.storyId,
          browserDevice.device_uuid,
          item.encryptedKey,
          item.nonce,
        );
        transferredChannelStories += 1;
      }

      setAccountSecret(secret.slice());
      setNotice(
        `Браузер подключён. Переданы ключи ${transferredChats} чатов, ${transferredStories} историй и ${transferredChannelStories} историй каналов. Телефон остаётся активным.`,
      );
      setPendingChallenge(null);
      setPendingBrowserPublicKey(null);
      setPendingBrowserDeviceId(null);
      setPendingQrApproved(false);
      
      
      scanLock.current = false;
      setScreen('chats');
    } catch (exception) {
      const message = exception instanceof Error ? localizedError(exception.message) : 'Не удалось подключить браузер.';
      const partial = transferredChats + transferredStories + transferredChannelStories;
      setError(partial > 0
        ? `${message} Уже передано: ${transferredChats} чатов, ${transferredStories} историй и ${transferredChannelStories} историй каналов. Повторите передачу для завершения.`
        : message);
    } finally {
      secret?.fill(0);
      setBusy(false);
    }
  };

  const handleCompleteDevicePairing = async () => {
    const pairing = devicePairing;
    const pairingContext = pairingContextRef.current;
    if (!pairing || !pairingContext) return;
    if (!pairingCodeConfirmed) {
      setError('Сначала сравните все шесть слов с экраном авторизованного устройства.');
      return;
    }

    setBusy(true);
    setError('');
    let accountSecretBytes: Uint8Array | null = null;
    let proof: Uint8Array | null = null;
    let deviceProof: Uint8Array | null = null;
    try {
      if (!pairingSeedMnemonicRef.current.trim() || !pairingSeedPassphraseRef.current.trim()) {
        throw new Error('Введите Seed v2 и passphrase на этом телефоне.');
      }
      const latest = await getDevicePairingStatus(pairingContext.challengeId, pairingContext.joinCapability);
      if (latest.status === 'expired' || latest.status === 'cancelled') {
        throw new Error('QR-запрос истёк или отменён. Создайте новый QR на авторизованном компьютере.');
      }
      if (latest.status === 'completed') {
        pairingContext.devicePrivateKey.fill(0);
        pairingContextRef.current = null;
        setDevicePairing(null);
        pairingSeedMnemonicRef.current = '';
        pairingSeedPassphraseRef.current = '';
        setPairingSeedReady(false);
        setPairingCodeConfirmed(false);
        scanLock.current = false;
        setScreen('login');
        throw new Error('Устройство уже зарегистрировано. Войдите в аккаунт обычным способом — ключи сохранены на этом телефоне.');
      }
      if (latest.status !== 'approved') {
        throw new Error('Ожидается подтверждение на авторизованном компьютере. Сверьте код и нажмите «Подтвердить» там.');
      }
      if (
        !latest.device
        || latest.device.device_id !== pairingContext.deviceId
        || latest.device.device_public_key !== pairingContext.devicePublicKey
        || latest.transcript_hash !== pairing.state.transcript_hash
        || !latest.account_public_key
      ) {
        throw new Error('Параметры подключения изменились. Отмените запрос и отсканируйте новый QR-код.');
      }

      accountSecretBytes = deriveAccountSecret(pairingSeedMnemonicRef.current, pairingSeedPassphraseRef.current);
      const accountPublicKey = encodeBase64(nacl.scalarMult.base(accountSecretBytes));
      if (accountPublicKey !== latest.account_public_key) {
        throw new Error('Seed v2 не соответствует публичному ключу аккаунта, который показан в QR-подключении.');
      }

      const seedChallenge = await requestDevicePairingSeedChallenge(pairingContext.challengeId, pairingContext.joinCapability);
      proof = openSeedChallenge(seedChallenge, accountSecretBytes);
      deviceProof = nacl.box.open(
        decodeBase64(seedChallenge.encrypted_device_challenge),
        decodeBase64(seedChallenge.device_nonce),
        decodeBase64(seedChallenge.device_server_public_key),
        pairingContext.devicePrivateKey,
      ) ?? null;
      if (!deviceProof || deviceProof.length !== nacl.secretbox.keyLength) {
        throw new Error('Не удалось подтвердить владение ключом нового устройства.');
      }
      const backup = encryptDeviceBackup(pairingContext.devicePrivateKey, accountSecretBytes);

      // Persist only protected device/account secrets before the one-time server
      // completion. If the HTTP response is lost, a normal login can restore
      // this identity after the server has committed the device enrollment.
      await saveDeviceIdentity(pairingContext.deviceId, encodeBase64(pairingContext.devicePrivateKey));
      if (!latest.account_user_id) throw new Error('Сервер не вернул идентификатор аккаунта для защищённого сохранения ключа.');
      await saveAccountSecret(latest.account_user_id, encodeBase64(accountSecretBytes));
      const completed = await completeDevicePairing(pairingContext.challengeId, {
        join_capability: pairingContext.joinCapability,
        challenge_response: encodeBase64(proof),
        device_challenge_response: encodeBase64(deviceProof),
        account_public_key: accountPublicKey,
        device_public_key: pairingContext.devicePublicKey,
        encrypted_private_key: backup.encrypted,
        nonce: backup.nonce,
      });
      await saveAccessToken(completed.access_token);
      pairingContext.devicePrivateKey.fill(0);
      pairingContextRef.current = null;
      setDevicePairing(null);
      pairingSeedMnemonicRef.current = '';
      pairingSeedPassphraseRef.current = '';
      setPairingSeedReady(false);
      setPairingCodeConfirmed(false);
      scanLock.current = false;
      await activateSession(completed.access_token, completed.user, 'qr');
    } catch (exception) {
      setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось завершить добавление устройства.');
    } finally {
      accountSecretBytes?.fill(0);
      proof?.fill(0);
      deviceProof?.fill(0);
      setBusy(false);
    }
  };

  const handleNativeBack = () => {
    if (activeCall) return false;
    if (screen === 'devicePairing') {
      pairingContextRef.current?.devicePrivateKey.fill(0);
      pairingContextRef.current = null;
      setDevicePairing(null);
      pairingSeedMnemonicRef.current = '';
      pairingSeedPassphraseRef.current = '';
      setPairingSeedReady(false);
      setPairingCodeConfirmed(false);
      scanLock.current = false;
      setScreen(user ? 'chats' : 'login');
      return true;
    }
    if (storyViewer) { setStoryViewer(null); return true; }
    if (videoNoteCameraOpen) { setVideoNoteCameraOpen(false); return true; }
    if (storyCameraOpen) { setStoryCameraOpen(false); return true; }
    if (directCallOpen) { setDirectCallOpen(false); return true; }
    if (messageMenuFor) { setMessageMenuFor(null); return true; }
    if (forwardingMessage) { setForwardingMessage(null); return true; }
    if (reportingMessage) { setReportingMessage(null); return true; }
    if (chatInfoOpen) { setChatInfoOpen(false); return true; }
    if (emojiPickerOpen) { setEmojiPickerOpen(false); return true; }
    if (attachmentMenuOpen) { setAttachmentMenuOpen(false); return true; }
    if (meetingPanelOpen) { setMeetingPanelOpen(false); return true; }
    if (pollComposer) { setPollComposer(false); return true; }
    if (schedulePanelOpen) { setSchedulePanelOpen(false); return true; }
    if (topicPanelOpen) { setTopicPanelOpen(false); return true; }
    if (screen === 'conversation') {
      setScreen('chats');
      setSelectedConversation(null);
      return true;
    }
    if (screen === 'register' || screen === 'seedLogin' || screen === 'qrLogin') {
      setMobileQr(null);
      setError('');
      setScreen('login');
      return true;
    }
    if (screen === 'confirmQr' || screen === 'scan' || screen === 'devices' || screen === 'notifications' || screen === 'moderation' || screen === 'keyRecovery') {
      setScreen(screen === 'moderation' ? 'conversation' : screen === 'scan' && !user ? 'login' : 'chats');
      return true;
    }
    if (screen === 'calls' || screen === 'contacts' || screen === 'stories' || screen === 'channelStories' || screen === 'settings') {
      setScreen('chats');
      return true;
    }
    return false;
  };

  backHandlerRef.current = handleNativeBack;
  useEffect(() => {
    const subscription = BackHandler.addEventListener('hardwareBackPress', () => backHandlerRef.current());
    return () => subscription.remove();
  }, [backHandlerRef]);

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

  if (screen === 'qrLogin' && mobileQr) {
    return (
      <View style={styles.scanScreen}>
        <Pressable onPress={() => { setMobileQr(null); setScreen('login'); setError(''); }} style={styles.backButton}>
          <Text style={styles.backText}>‹ Назад ко входу</Text>
        </Pressable>
        <View style={styles.qrLoginPanel}>
          <Text style={styles.eyebrow}>БЕЗОПАСНЫЙ ВХОД ПО QR</Text>
          <Text style={styles.heading}>Подтвердите вход</Text>
          <Text style={styles.bodyText}>Откройте DAODES в браузере на устройстве, где вы уже вошли в аккаунт. Отсканируйте код и подтвердите вход именно в мобильное приложение.</Text>
          <View style={styles.qrCodeFrame}>
            <QRCode value={mobileQr.confirm_url} size={224} backgroundColor="#FFFFFF" color="#0B0C18" />
          </View>
          <Text style={styles.qrUrl} selectable>{mobileQr.confirm_url}</Text>
          <Text style={styles.authHint}>Одноразовый запрос действует 2 минуты. Не подтверждайте QR-код, который вы не создавали.</Text>
          {error ? <Text style={styles.error}>{error}</Text> : null}
          <ActivityIndicator color={colors.accent} />
        </View>
      </View>
    );
  }

  if (busy && !user && screen === 'login') {
    return <View style={styles.center}><ActivityIndicator color={colors.accent} size="large" /><Text style={styles.muted}>Подготавливаем защищённое подключение…</Text></View>;
  }

  if (screen === 'devicePairing' && devicePairing) {
    return (
      <KeyboardAvoidingView style={styles.container} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        <ScrollView contentContainerStyle={styles.loginContent} keyboardShouldPersistTaps="handled">
          <Pressable disabled={busy} onPress={() => {
            pairingContextRef.current?.devicePrivateKey.fill(0);
            pairingContextRef.current = null;
            setDevicePairing(null);
            pairingSeedMnemonicRef.current = '';
            pairingSeedPassphraseRef.current = '';
            setPairingSeedReady(false);
            setPairingCodeConfirmed(false);
            scanLock.current = false;
            setScreen(user ? 'chats' : 'login');
          }}><Text style={styles.backText}>‹ Отмена подключения</Text></Pressable>
          <View style={styles.card}>
            <Text style={styles.eyebrow}>ДОБАВЛЕНИЕ НОВОГО УСТРОЙСТВА</Text>
            <Text style={styles.heading}>Сверьте код безопасности</Text>
            <Text style={styles.bodyText}>Авторизованное устройство: {devicePairing.state.authorized_device?.device_name || 'DAODES browser'} ({devicePairing.state.authorized_device?.device_id || '—'})</Text>
            <Text style={styles.bodyText}>На авторизованном компьютере должен отображаться тот же набор из шести слов. Если слова или имя устройства отличаются — отмените подключение.</Text>
            <Text selectable style={{ color: colors.accent, fontSize: 20, fontWeight: '900', lineHeight: 32, textAlign: 'center', marginVertical: 16 }}>{devicePairing.safetyCode}</Text>
            <Pressable onPress={() => setPairingCodeConfirmed(value => !value)} style={{ flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 12 }}>
              <Text style={styles.backText}>{pairingCodeConfirmed ? '☑' : '□'}</Text>
              <Text style={styles.bodyText}>Шесть слов совпадают с авторизованным устройством.</Text>
            </Pressable>
            <Text style={styles.fieldLabel}>24 слова Seed v2</Text>
            <TextInput defaultValue="" onChangeText={value => { pairingSeedMnemonicRef.current = value; setPairingSeedReady(Boolean(value.trim() && pairingSeedPassphraseRef.current.trim())); }} placeholder="Введите 24 слова через пробел" placeholderTextColor={colors.muted} multiline autoCapitalize="none" autoCorrect={false} style={[styles.input, styles.multiline]} editable={!busy} />
            <Text style={styles.fieldLabel}>Секретная passphrase Seed v2</Text>
            <TextInput defaultValue="" onChangeText={value => { pairingSeedPassphraseRef.current = value; setPairingSeedReady(Boolean(pairingSeedMnemonicRef.current.trim() && value.trim())); }} placeholder="Введите секретную фразу" placeholderTextColor={colors.muted} secureTextEntry autoCapitalize="none" autoCorrect={false} style={styles.input} editable={!busy} />
            <Text style={styles.authHint}>Seed и passphrase используются только локально на этом телефоне. Сервер получает только криптографическое подтверждение и зашифрованную резервную копию ключа нового устройства.</Text>
            {error ? <Text style={styles.error}>{error}</Text> : null}
            <Pressable
              style={[styles.primaryButton, busy || !pairingCodeConfirmed || !pairingSeedReady ? styles.disabledButton : null]}
              onPress={handleCompleteDevicePairing}
              disabled={busy || !pairingCodeConfirmed || !pairingSeedReady}
            >
              {busy ? <ActivityIndicator color={colors.accent} /> : <Text style={styles.primaryButtonText}>Подтвердить Seed v2 и добавить устройство</Text>}
            </Pressable>
          </View>
        </ScrollView>
      </KeyboardAvoidingView>
    );
  }

  if (screen === 'confirmQr') {
    return (
      <View style={styles.scanScreen}>
        <Pressable disabled={busy || pendingQrApproved} onPress={() => { setPendingChallenge(null); setPendingBrowserPublicKey(null); setPendingBrowserDeviceId(null); setPendingQrApproved(false);   scanLock.current = false; setScreen('chats'); }} style={styles.backButton}><Text style={styles.backText}>‹ Отмена</Text></Pressable>
        <View style={styles.card}>
          <Text style={styles.eyebrow}>ЗАПРОС НА ВХОД</Text>
          <Text style={styles.heading}>Подтвердить вход?</Text>
          <Text style={styles.bodyText}>Компьютер запрашивает вход в ваш аккаунт DAODES.</Text>
          <View style={styles.metaRow}><Text style={styles.metaLabel}>Устройство</Text><Text style={styles.metaValue}>{pendingBrowserName}</Text></View>
          <View style={styles.metaRow}><Text style={styles.metaLabel}>Срок действия</Text><Text style={styles.metaValue}>{pendingExpiresAt ? new Date(pendingExpiresAt.replace(' ', 'T') + 'Z').toLocaleTimeString('ru-RU') : 'Ограничен'}</Text></View>
          <Text style={styles.bodyText}>После подтверждения телефон автоматически передаст необходимые ключи браузеру в зашифрованном виде. Seed и секретная фраза не отправляются серверу.</Text>
            <Text style={styles.muted}>Ключ аккаунта берётся только из защищённого хранилища этого телефона. Seed и секретная фраза в QR-подтверждении не запрашиваются.</Text>
          {error ? <Text style={styles.error}>{error}</Text> : null}
          <Pressable style={styles.primaryButton} onPress={handleApproveQr} disabled={busy}><Text style={styles.primaryButtonText}>{busy ? 'Подключаем…' : pendingQrApproved ? 'Повторить передачу ключей' : 'Подтвердить и подключить браузер'}</Text></Pressable>
        </View>
      </View>
    );
  }

  if (screen === 'scan') {
    return (
      <View style={styles.scanScreen}>
        <Pressable onPress={() => setScreen(user ? 'chats' : 'login')} style={styles.backButton}><Text style={styles.backText}>‹ Назад</Text></Pressable>
        <Text style={styles.heading}>Сканирование QR-кода</Text>
        <Text style={styles.muted}>Наведите камеру на QR-код добавления нового телефона или входа в браузер.</Text>
        {cameraPermission?.granted ? (
          <View style={styles.cameraFrame}>
            <CameraView
            style={StyleSheet.absoluteFill}
            facing="back"
            barcodeScannerSettings={{ barcodeTypes: ['qr'] }}
            onBarcodeScanned={handleBarcode}
            onCameraReady={() => setError('')}
            onMountError={({ message }) => setError('Камера не запустилась: ' + message)}
          />
            <View pointerEvents="none" style={styles.scanCorners} />
          </View>
        ) : (
          <View style={styles.card}>
            <Text style={styles.bodyText}>Для подтверждения входа нужен доступ к камере.</Text>
            {cameraPermission?.canAskAgain === false ? (
              <>
                <Text style={styles.muted}>Разрешение камеры запрещено в настройках Android. Откройте настройки приложения и включите доступ к камере.</Text>
                <Pressable style={styles.primaryButton} onPress={() => { void Linking.openSettings(); }}><Text style={styles.primaryButtonText}>Открыть настройки приложения</Text></Pressable>
              </>
            ) : (
              <Pressable style={styles.primaryButton} onPress={() => { void requestCameraPermission(); }}><Text style={styles.primaryButtonText}>Разрешить камеру</Text></Pressable>
            )}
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
        {storyViewerElement}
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
            <View style={{ flexDirection: 'row', gap: 14 }}>
              <Pressable onPress={handleCreateStory}><Text style={styles.backText}>＋ Из галереи</Text></Pressable>
              <Pressable onPress={() => { void handleOpenStoryCamera(); }}><Text style={styles.backText}>📷 Камера</Text></Pressable>
            </View>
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
        {storyViewerElement}
        <MainTabBar
        screen={screen as 'chats' | 'calls' | 'contacts' | 'stories' | 'settings'}
        styles={styles}
        onNavigate={target => {
          setError('');
          setNotice('');
          if (target === 'contacts') openContacts();
          else if (target === 'stories') openStories();
          else setScreen(target);
        }}
      />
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
        <MainTabBar
        screen={screen as 'chats' | 'calls' | 'contacts' | 'stories' | 'settings'}
        styles={styles}
        onNavigate={target => {
          setError('');
          setNotice('');
          if (target === 'contacts') openContacts();
          else if (target === 'stories') openStories();
          else setScreen(target);
        }}
      />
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
            <Text style={styles.eyebrow}>ПРИВАТНОСТЬ</Text>
            <Pressable
              style={styles.settingsOption}
              disabled={!analyticsConsentLoaded}
              onPress={() => { void updateAnalyticsConsent(!analyticsConsent); }}
              accessibilityRole="switch"
              accessibilityState={{ checked: analyticsConsent, disabled: !analyticsConsentLoaded }}
            >
              <View style={styles.settingsOptionCopy}>
                <Text style={styles.settingsOptionText}>Аналитика использования</Text>
                <Text style={styles.settingsOptionDescription}>
                  Помогает улучшать DESChat. Передаём события функций и внутренний ID аккаунта, но не переписку, файлы, Seed, ключи или расшифровки. По умолчанию выключена.
                </Text>
              </View>
              <Text style={styles.settingsOptionCheck}>
                {!analyticsConsentLoaded ? '…' : analyticsConsent ? '✓' : '○'}
              </Text>
            </Pressable>
          </View>
          <View style={styles.settingsSection}>
            <Text style={styles.eyebrow}>АККАУНТ И БЕЗОПАСНОСТЬ</Text>
            <Pressable style={styles.settingsAction} onPress={openDevices}><Text style={styles.settingsActionText}>Управление устройствами и ключами ›</Text></Pressable>
            <Pressable style={styles.settingsAction} onPress={openNotifications}><Text style={styles.settingsActionText}>Центр уведомлений ›</Text></Pressable>
            <Pressable style={styles.settingsAction} onPress={openStories}><Text style={styles.settingsActionText}>Мои истории ›</Text></Pressable>
            <Pressable style={styles.settingsAction} onPress={handleLogout}><Text style={[styles.settingsActionText, { color: colors.danger }]}>Выйти из аккаунта</Text></Pressable>
          </View>
        </ScrollView>
        <MainTabBar
        screen={screen as 'chats' | 'calls' | 'contacts' | 'stories' | 'settings'}
        styles={styles}
        onNavigate={target => {
          setError('');
          setNotice('');
          if (target === 'contacts') openContacts();
          else if (target === 'stories') openStories();
          else setScreen(target);
        }}
      />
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

  if (screen === 'calls' && user) {
    const callStatusLabels: Record<string, string> = {
      ringing: 'Вызываем', accepted: 'Состоялся', rejected: 'Отклонён',
      ended: 'Завершён', missed: 'Пропущен', cancelled: 'Отменён',
    };
    return (
      <View style={styles.container}>
        <View style={styles.chatHeader}>
          <Pressable onPress={() => setScreen('chats')}><Text style={styles.backText}>‹ Чаты</Text></Pressable>
          <Text style={styles.chatTitle}>Звонки</Text>
          <Pressable onPress={() => {
            if (!token) return;
            setCallHistoryLoading(true);
            getCallHistory(token).then(result => setCallHistory(result.calls))
              .catch(exception => setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось обновить звонки.'))
              .finally(() => setCallHistoryLoading(false));
          }}><Text style={styles.backText}>Обновить</Text></Pressable>
        </View>
        {error ? <Text style={styles.error}>{error}</Text> : null}
        {callHistoryLoading ? <ActivityIndicator color={colors.accent} style={{ marginVertical: 16 }} /> : null}
        <ScrollView style={styles.chatList} contentContainerStyle={{ paddingBottom: 18 }}>
          {callHistory.map(call => {
            const duration = Math.max(0, Number(call.duration_seconds) || 0);
            const durationLabel = duration > 0 ? ' · ' + Math.floor(duration / 60) + ' мин ' + (duration % 60) + ' сек' : '';
            return (
              <View key={call.id} style={styles.contactRow}>
                <View style={styles.avatar}><Text style={styles.avatarText}>{call.call_type === 'video' ? '▣' : '☎'}</Text></View>
                <View style={styles.conversationCopy}>
                  <Text style={styles.conversationName}>{call.peer_name || 'Пользователь'}</Text>
                  <Text style={styles.muted}>{call.direction === 'outgoing' ? 'Исходящий' : 'Входящий'} · {callStatusLabels[call.status] || 'Звонок'}</Text>
                  <Text style={styles.muted}>{new Date(call.created_at).toLocaleString('ru-RU')}{durationLabel}</Text>
                </View>
                <Pressable onPress={() => { void repeatCallFromHistory(call); }} accessibilityRole="button" accessibilityLabel={'Повторить звонок: ' + call.peer_name}>
                  <Text style={styles.backText}>Позвонить</Text>
                </Pressable>
              </View>
            );
          })}
          {!callHistoryLoading && !callHistory.length ? <Text style={styles.muted}>История звонков пока пуста.</Text> : null}
        </ScrollView>
        <MainTabBar
          screen={screen as 'chats' | 'calls' | 'contacts' | 'stories' | 'settings'}
          styles={styles}
          onNavigate={target => { setError(''); setNotice(''); if (target === 'contacts') openContacts(); else if (target === 'stories') openStories(); else setScreen(target); }}
        />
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
          <Pressable onPress={() => { setGroupMode(!groupMode); setGroupType('group'); setSelectedGroupUserIds([]); setError(''); }}>
            <Text style={styles.backText}>{groupMode && groupType === 'group' ? 'Отмена' : '＋ Группа'}</Text>
          </Pressable>
          <Pressable onPress={() => { setGroupMode(true); setGroupType('channel'); setSelectedGroupUserIds([]); setError(''); }}>
            <Text style={styles.backText}>{groupMode && groupType === 'channel' ? 'Канал выбран' : '＋ Канал'}</Text>
          </Pressable>
          {groupMode ? <Text style={styles.muted}>Выбрано: {selectedGroupUserIds.length}</Text> : null}
        </View>
        {groupMode ? (
          <View style={styles.groupComposer}>
            <Text style={styles.eyebrow}>{groupType === 'channel' ? 'НОВЫЙ ЗАЩИЩЁННЫЙ КАНАЛ' : 'НОВАЯ ЗАЩИЩЁННАЯ ГРУППА'}</Text>
            <TextInput value={groupName} onChangeText={setGroupName} placeholder={groupType === 'channel' ? 'Название канала' : 'Название группы'} placeholderTextColor={colors.muted} style={styles.searchInput} />
            <Pressable style={styles.primaryButton} onPress={handleCreateGroup} disabled={busy || selectedGroupUserIds.length < 1 || !groupName.trim()}>
              <Text style={styles.primaryButtonText}>{groupType === 'channel' ? 'Создать защищённый канал' : 'Создать защищённую группу'}</Text>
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
          {contacts?.outgoing_requests.length ? <Text style={styles.sectionLabel}>ОТПРАВЛЕННЫЕ ЗАЯВКИ</Text> : null}
          {contacts?.outgoing_requests.map(item => (
            <View key={item.id} style={styles.contactRow}>
              <View style={styles.avatar}><Text style={styles.avatarText}>{item.name.slice(0, 1).toUpperCase()}</Text></View>
              <View style={styles.conversationCopy}>
                <Text style={styles.conversationName}>{item.name}</Text>
                <Text style={styles.muted}>{item.nickname ? '@' + item.nickname : 'Ожидает подтверждения'}</Text>
                <Text style={styles.muted}>Отправлено {new Date(item.created_at).toLocaleDateString('ru-RU')}</Text>
              </View>
              <Pressable style={styles.smallActionMuted} disabled={busy} onPress={async () => {
                if (!token) return;
                setBusy(true);
                setError('');
                try {
                  await cancelContactRequest(token, item.id);
                  await refreshContacts(contactQuery);
                  setNotice('Заявка пользователю ' + item.name + ' отозвана.');
                } catch (exception) {
                  setError(exception instanceof Error ? localizedError(exception.message) : 'Не удалось отозвать заявку.');
                } finally {
                  setBusy(false);
                }
              }}><Text style={styles.smallActionText}>Отозвать</Text></Pressable>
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
          {contacts && !contacts.contacts.length && !contacts.incoming_requests.length && !contacts.outgoing_requests.length && !contacts.search_results.length ? <Text style={styles.muted}>Контактов пока нет. Найдите пользователя по логину.</Text> : null}
        </ScrollView>
        <MainTabBar
        screen={screen as 'chats' | 'calls' | 'contacts' | 'stories' | 'settings'}
        styles={styles}
        onNavigate={target => {
          setError('');
          setNotice('');
          if (target === 'contacts') openContacts();
          else if (target === 'stories') openStories();
          else setScreen(target);
        }}
      />
      </View>
    );
  }

  if (screen === 'conversation' && selectedConversation) {
    return (
      <View style={styles.container}>
        <View style={styles.chatHeader}>
          <Pressable style={styles.chatBackButton} onPress={() => { setScreen('chats'); setSelectedConversation(null); }} accessibilityLabel="Назад к чатам">
            <Text style={styles.chatHeaderAction}>‹</Text>
          </Pressable>
          <View style={styles.chatHeaderAvatar}><Text style={styles.chatHeaderAvatarText}>{selectedConversation.name.slice(0, 1).toUpperCase()}</Text></View>
          <Pressable style={styles.chatHeaderIdentity} onPress={() => chatInfoOpen ? setChatInfoOpen(false) : void openChatInfo()}>
            <Text style={styles.chatTitle} numberOfLines={1}>{selectedConversation.name}</Text>
          </Pressable>
          <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.chatHeaderTools}>
            {selectedConversation.type === 'channel' ? (
              <Pressable style={styles.chatHeaderTool} onPress={openChannelStories}><Text style={styles.chatHeaderAction}>◉</Text></Pressable>
            ) : null}
            {selectedConversation.type === 'group' ? (
              <Pressable style={[styles.chatHeaderTool, topicPanelOpen ? styles.chatHeaderToolActive : null]} onPress={() => setTopicPanelOpen(!topicPanelOpen)}><Text style={styles.chatHeaderAction}>▤</Text></Pressable>
            ) : null}
            {selectedConversation.type !== 'channel' ? (
              <Pressable style={styles.chatHeaderTool} onPress={() => {
                if (selectedConversation.type === 'personal') {
                  if (!chatKeys.get(currentEpoch)) setError('Ключ текущего чата недоступен для защищённого звонка.');
                  else setDirectCallOpen(true);
                } else {
                  void handleStartInstantCall();
                }
              }} disabled={busy}><Text style={styles.chatHeaderAction}>☎</Text></Pressable>
            ) : null}
            <Pressable style={styles.chatHeaderTool} onPress={() => chatInfoOpen ? setChatInfoOpen(false) : void openChatInfo()}><Text style={styles.chatHeaderAction}>ⓘ</Text></Pressable>
            {['owner', 'admin', 'moderator'].includes(selectedConversation.current_role || '') ? (
              <Pressable style={styles.chatHeaderTool} onPress={openModeration}><Text style={styles.chatHeaderAction}>!</Text></Pressable>
            ) : null}
            <Pressable style={styles.chatHeaderTool} onPress={async () => {
              const next = !meetingPanelOpen;
              setMeetingPanelOpen(next);
              if (next && token) await refreshMeetings(selectedConversation.id, token, chatKeys, currentEpoch);
            }}><Text style={styles.chatHeaderAction}>▦</Text></Pressable>
            <Pressable style={styles.chatHeaderTool} onPress={refreshMessages}><Text style={styles.chatHeaderAction}>↻</Text></Pressable>
          </ScrollView>
        </View>
        <View style={{ minHeight: 30, flexDirection: 'row', alignItems: 'center', paddingHorizontal: 14, gap: 12, borderBottomWidth: 1, borderBottomColor: colors.border, backgroundColor: colors.surface }}>
          <Text style={{ color: colors.accent, fontSize: 10, fontWeight: '900', letterSpacing: 0.6 }}>{selectedConversation.type === 'personal' ? 'ЛИЧНЫЙ ЧАТ' : selectedConversation.type === 'group' ? 'ГРУППА' : 'КАНАЛ'}</Text>
          <Text style={{ color: colors.muted, fontSize: 11, fontWeight: '600' }}>{selectedConversation.participants.length} участников</Text>
          <Pressable onPress={() => void openChatInfo()} accessibilityRole="button" accessibilityLabel="Открыть список участников" style={{ marginLeft: 'auto', paddingVertical: 5 }}>
            <Text style={{ color: colors.accent, fontSize: 11, fontWeight: '700' }}>Участники · Информация</Text>
          </Pressable>
        </View>
        {pinnedMessages.length ? (
          <View style={{ paddingHorizontal: 12, paddingVertical: 9, backgroundColor: colors.surface, borderBottomWidth: 1, borderBottomColor: colors.border, gap: 7 }}>
            <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }}>
              <Text style={styles.eyebrow}>📌 ЗАКРЕПЛЁННЫЕ · {pinnedMessages.length}</Text>
              <Text style={styles.muted}>Нажмите для перехода</Text>
            </View>
            <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 8, paddingRight: 4 }}>
              {pinnedMessages.map(item => {
                const pinnedPreview = messages.find(message => message.id === item.message_id);
                return (
                  <View key={item.message_id} style={{ flexDirection: 'row', alignItems: 'center', maxWidth: 270, minHeight: 42, borderRadius: 13, borderWidth: 1, borderColor: colors.borderStrong, backgroundColor: colors.surfaceRaised, overflow: 'hidden' }}>
                    <Pressable onPress={() => void handleJumpToPinnedMessage(item)} disabled={busy} style={{ paddingLeft: 11, paddingRight: 7, paddingVertical: 8, flexShrink: 1 }} accessibilityRole="button" accessibilityLabel={`Перейти к закреплённому сообщению ${item.message_id}`}>
                      <Text style={{ color: colors.text, fontSize: 12, fontWeight: '700' }} numberOfLines={1}>{pinnedPreview?.plaintext || `Сообщение #${item.message_id}`}</Text>
                      <Text style={{ color: colors.muted, fontSize: 10 }} numberOfLines={1}>{item.sender_name} · {new Date(item.pinned_at).toLocaleString('ru-RU')}</Text>
                    </Pressable>
                    {item.can_unpin ? (
                      <Pressable onPress={() => void handleTogglePin(item.message_id)} disabled={busy} accessibilityRole="button" accessibilityLabel={`Открепить сообщение ${item.message_id}`} style={{ width: 34, height: 42, alignItems: 'center', justifyContent: 'center', borderLeftWidth: 1, borderLeftColor: colors.border }}>
                        <Text style={{ color: colors.muted, fontSize: 21, fontWeight: '500' }}>×</Text>
                      </Pressable>
                    ) : null}
                  </View>
                );
              })}
            </ScrollView>
          </View>
        ) : null}
        {chatInfoOpen ? (
          <View style={styles.meetingPanel}>
            <Text style={styles.eyebrow}>УЧАСТНИКИ И НАСТРОЙКИ</Text>
            {selectedConversation.participants.map(participant => (
              <View key={participant.id} style={styles.contactRow}>
                <View style={styles.conversationCopy}>
                  <Text style={styles.conversationName}>{participant.name}</Text>
                  <Text style={styles.muted}>{participant.nickname ? '@' + participant.nickname : ''} · {participant.role || 'Участник'}</Text>
                </View>
                {participant.id !== user?.id && ['owner', 'admin'].includes(selectedConversation.current_role || '') ? (
                  <Pressable style={styles.smallActionMuted} onPress={() => handleRemoveChatParticipant(participant)} disabled={busy}><Text style={styles.smallActionText}>Удалить</Text></Pressable>
                ) : null}
                {participant.id !== user?.id && selectedConversation.current_role === 'owner' ? (
                  <Pressable style={styles.smallAction} onPress={() => handleChangeParticipantRole(participant)} disabled={busy}><Text style={styles.smallActionText}>Роль</Text></Pressable>
                ) : null}
              </View>
            ))}
            {['group', 'channel'].includes(selectedConversation.type) && ['owner', 'admin'].includes(selectedConversation.current_role || '') ? (
              <View style={styles.groupComposer}>
                <Text style={styles.sectionLabel}>ДОБАВИТЬ УЧАСТНИКА</Text>
                <View style={styles.searchRow}>
                  <TextInput value={participantQuery} onChangeText={setParticipantQuery} placeholder="Имя или никнейм" placeholderTextColor={colors.muted} style={styles.searchInput} />
                  <Pressable style={styles.searchButton} onPress={searchChatParticipants} disabled={busy}><Text style={styles.sendButtonText}>⌕</Text></Pressable>
                </View>
                {participantCandidates.map(contact => (
                  <Pressable key={contact.id} style={styles.contactRow} onPress={() => handleAddChatParticipant(contact)} disabled={busy}>
                    <Text style={styles.conversationName}>{contact.name}</Text><Text style={styles.backText}>Добавить ›</Text>
                  </Pressable>
                ))}
              </View>
            ) : null}
            <Text style={styles.sectionLabel}>УВЕДОМЛЕНИЯ</Text>
            <View style={styles.topicChips}>
              {[60, 480, 1440, 10080, 43200].map(duration => (
                <Pressable key={duration} style={styles.folderChip} onPress={() => handleMuteChat(duration)} disabled={busy}>
                  <Text style={styles.folderChipText}>{duration === 60 ? '1 час' : duration === 480 ? '8 часов' : duration === 1440 ? '1 день' : duration === 10080 ? '7 дней' : '30 дней'}</Text>
                </Pressable>
              ))}
              <Pressable style={styles.folderChip} onPress={() => handleMuteChat(null)} disabled={busy}><Text style={styles.folderChipText}>Включить</Text></Pressable>
            </View>
            {mutedUntil ? <Text style={styles.muted}>Отключены до {new Date(mutedUntil).toLocaleString('ru-RU')}</Text> : <Text style={styles.muted}>Уведомления включены</Text>}
            {selectedConversation.current_role === 'owner' && ['group', 'channel'].includes(selectedConversation.type) ? (
              <View style={styles.pollComposer}>
                <Text style={styles.sectionLabel}>ПРАВА УЧАСТНИКОВ</Text>
                <Pressable onPress={() => setAllowCopyMessages(value => !value)}><Text style={styles.backText}>{allowCopyMessages ? '☑' : '□'} Разрешить копирование сообщений</Text></Pressable>
                <Pressable onPress={() => setAllowForwardMessages(value => !value)}><Text style={styles.backText}>{allowForwardMessages ? '☑' : '□'} Разрешить пересылку сообщений</Text></Pressable>
                <Pressable style={styles.primaryButton} onPress={handleSaveChatModerationSettings}><Text style={styles.primaryButtonText}>Сохранить права</Text></Pressable>
              </View>
            ) : null}
            {selectedConversation.type === 'channel' && selectedConversation.current_role === 'owner' ? (
              <View style={styles.pollComposer}>
                <Text style={styles.sectionLabel}>НАСТРОЙКИ КАНАЛА</Text>
                <Pressable onPress={() => setAllowAdminPhoto(value => !value)}><Text style={styles.backText}>{allowAdminPhoto ? '☑' : '□'} Администраторам менять фото</Text></Pressable>
                <Pressable onPress={() => setAllowModeratorPhoto(value => !value)}><Text style={styles.backText}>{allowModeratorPhoto ? '☑' : '□'} Модераторам менять фото</Text></Pressable>
                <Pressable onPress={() => setAllowAdminStories(value => !value)}><Text style={styles.backText}>{allowAdminStories ? '☑' : '□'} Администраторам публиковать истории</Text></Pressable>
                <Pressable onPress={() => setAllowModeratorStories(value => !value)}><Text style={styles.backText}>{allowModeratorStories ? '☑' : '□'} Модераторам публиковать истории</Text></Pressable>
                <Pressable style={styles.primaryButton} onPress={handleSaveChannelSettings}><Text style={styles.primaryButtonText}>Сохранить канал</Text></Pressable>
              </View>
            ) : null}
            {selectedConversation.type === 'personal' ? (
              <Pressable style={styles.smallActionMuted} onPress={() => {
                const peer = selectedConversation.participants.find(participant => participant.id !== user?.id);
                if (peer && token) Alert.alert('Заблокировать контакт?', peer.name + ' не сможет отправлять сообщения и звонить.', [
                  { text: 'Отмена', style: 'cancel' },
                  { text: 'Заблокировать', style: 'destructive', onPress: () => { void blockContact(token, peer.id).then(() => { posthog?.capture('contact_blocked'); setNotice('Контакт заблокирован.'); }).catch(exception => setError(localizedError(String(exception)))); } },
                ]);
              }}><Text style={styles.smallActionText}>Заблокировать контакт</Text></Pressable>
            ) : null}
          </View>
        ) : null}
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
        <View style={styles.searchRow}>
          <TextInput value={messageSearch} onChangeText={setMessageSearch} placeholder="Поиск по загруженной истории" placeholderTextColor={colors.muted} style={styles.searchInput} autoCorrect={false} />
          <Pressable style={styles.smallAction} onPress={handleSearchEntireHistory} disabled={busy || !messageSearch.trim()}>
            <Text style={styles.smallActionText}>Вся история</Text>
          </Pressable>
          <Text style={styles.muted}>{visibleMessages.length}/{messages.length}</Text>
        </View>
        <KeyboardChatScrollView
          ref={messagesScrollRef}
          keyboardLiftBehavior="whenAtEnd"
          offset={Math.max(0, insets.bottom - 4)}
          extraContentPadding={composerExtraContentPadding}
          style={styles.messages}
          contentContainerStyle={styles.messagesContent}
          maintainVisibleContentPosition={{ minIndexForVisible: 0 }}
          scrollEventThrottle={16}
          onScroll={event => {
            const { contentOffset, contentSize, layoutMeasurement } = event.nativeEvent;
            scrollOffset.current = contentOffset.y;
            setShowScrollToBottom(contentSize.height - contentOffset.y - layoutMeasurement.height > 160);
          }}
          onContentSizeChange={() => {
            if (pendingPinnedJumpId.current !== null) {
              const messageId = pendingPinnedJumpId.current;
              pendingPinnedJumpId.current = null;
              requestAnimationFrame(() => requestAnimationFrame(() => {
                const offset = messagePositions.current.get(messageId);
                if (offset !== undefined) messagesScrollRef.current?.scrollTo({ y: Math.max(0, offset - 24), animated: true });
                else setNotice('Сообщение закреплено, но не удалось определить его позицию в истории.');
              }));
              return;
            }
            if (pendingScrollRestore.current !== null) {
              const offset = pendingScrollRestore.current;
              pendingScrollRestore.current = null;
              requestAnimationFrame(() => messagesScrollRef.current?.scrollTo({ y: offset, animated: false }));
              return;
            }
            if (scrollToLatestAfterUpdate.current) {
              scrollToLatestAfterUpdate.current = false;
              messagesScrollRef.current?.scrollToEnd({ animated: true });
            }
          }}
        >
          {messages.length >= 50 ? (
            <Pressable style={styles.loadOlderButton} onPress={loadOlderMessages} disabled={loadingOlder}>
              <Text style={styles.backText}>{loadingOlder ? 'Загружаем…' : 'Загрузить предыдущие сообщения'}</Text>
            </Pressable>
          ) : null}
          {visibleMessages.map(message => (
            <Pressable key={message.id} style={[styles.messageBubble, message.sender.id === user?.id ? styles.myMessage : null]} accessibilityRole="button" accessibilityLabel={`Сообщение от ${message.sender.name}, ${new Date(message.created_at).toLocaleString('ru-RU')}. Удерживайте для действий.`} onLayout={event => messagePositions.current.set(message.id, event.nativeEvent.layout.y)} onLongPress={() => setMessageMenuFor(message)}>
              {message.reply_to_message_id ? (() => {
                const parent = messages.find(item => item.id === message.reply_to_message_id);
                return (
                  <View style={styles.messageReplyPreview}>
                    <Text style={styles.messageReplyTitle}>↪ Ответ на {parent ? (parent.sender.id === user?.id ? 'ваше сообщение' : parent.sender.name) : 'сообщение'}</Text>
                    <Text style={styles.messageReplyText} numberOfLines={2}>{parent?.plaintext || 'Исходное сообщение не загружено'}</Text>
                  </View>
                );
              })() : null}
              <View style={styles.messageHeader}>
                <Text style={styles.messageSender}>{message.sender.id === user?.id ? 'Вы' : message.sender.name}</Text>
                <Pressable style={styles.messageMenuButton} onPress={() => setMessageMenuFor(message)} accessibilityRole="button" accessibilityLabel="Действия с сообщением"><Text style={styles.messageMenuDots}>⋮</Text></Pressable>
              </View>
              {message.voiceData && message.attachments?.[0] && chatKeys.get(Number(message.key_epoch) || 1) ? (
                <NativeVoiceMessage
                  token={token || ''}
                  chatId={selectedConversation.id}
                  messageId={message.id}
                  attachmentId={message.attachments[0].id}
                  audioNonce={message.voiceData.audio_nonce}
                  mimeType={message.voiceData.mime_type}
                  duration={message.voiceData.duration}
                  chatKey={chatKeys.get(Number(message.key_epoch) || 1) as Uint8Array}
                />
              ) : message.attachmentData && ['image', 'video'].includes(message.attachmentData.media_type) && message.attachments?.[0] && chatKeys.get(Number(message.key_epoch) || 1) ? (
                <NativeMediaMessage
                  token={token || ''}
                  chatId={selectedConversation.id}
                  messageId={message.id}
                  attachmentId={message.attachments[0].id}
                  fileNonce={message.attachmentData.file_nonce}
                  mimeType={message.attachmentData.mime_type}
                  mediaType={message.attachmentData.media_type as 'image' | 'video'}
                  fileName={message.attachmentData.file_name}
                  chatKey={chatKeys.get(Number(message.key_epoch) || 1) as Uint8Array}
                  videoNote={message.message_type === 'video_note'}
                />
              ) : message.attachmentData ? (
                <View style={styles.attachmentCard}>
                  <Text style={styles.messageText}>{message.plaintext}</Text>
                  <Text style={styles.muted}>{translateMediaType(message.attachmentData.media_type)} · {Math.round((message.attachments?.[0]?.byte_size ?? 0) / 1024)} КБ</Text>
                  {message.view_once ? <Text style={styles.muted}>{message.attachments?.[0]?.viewed_by_me ? 'Однократный просмотр уже использован' : 'Можно открыть только один раз'}</Text> : null}
                  {message.expires_at ? <Text style={styles.muted}>Удалится: {new Date(message.expires_at).toLocaleString('ru-RU')}</Text> : null}
                  <Pressable onPress={() => handleDownloadAttachment(message)} disabled={busy || Boolean(message.view_once && message.attachments?.[0]?.viewed_by_me)}><Text style={styles.backText}>{message.view_once && message.attachments?.[0]?.viewed_by_me ? 'Просмотр завершён' : 'Скачать и открыть'}</Text></Pressable>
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
                <FormattedMessage text={message.plaintext || (message.activity_only ? 'Обновление активности' : 'Сообщение недоступно')} style={styles.messageText} quoteStyle={styles.messageQuote} codeStyle={styles.messageCode} mentionStyle={styles.messageMention} linkStyle={styles.messageLink} />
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
          {messages.length > 0 && visibleMessages.length === 0 ? <Text style={styles.muted}>Совпадений в загруженной истории нет. Загрузите предыдущие сообщения и повторите поиск.</Text> : null}
        </KeyboardChatScrollView>
        {showScrollToBottom ? (
          <Pressable
            style={{ position: 'absolute', right: 18, bottom: 184, zIndex: 30, width: 48, height: 48, borderRadius: 24, backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.borderStrong, alignItems: 'center', justifyContent: 'center', shadowColor: '#000000', shadowOpacity: 0.22, shadowRadius: 10, shadowOffset: { width: 0, height: 3 }, elevation: 8 }}
            onPress={() => messagesScrollRef.current?.scrollToEnd({ animated: true })}
            accessibilityRole="button"
            accessibilityLabel="Перейти к последнему сообщению"
          >
            <Text style={{ color: colors.accent, fontSize: 27, fontWeight: '800', lineHeight: 30 }}>↓</Text>
          </Pressable>
        ) : null}
        <KeyboardStickyView offset={{ opened: Math.max(0, insets.bottom - 4) }}>
          <View style={{ backgroundColor: colors.background, flexShrink: 0 }}>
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
        <ScrollView
          horizontal
          style={styles.formatToolbar}
          contentContainerStyle={styles.formatToolbarContent}
          keyboardShouldPersistTaps="always"
          showsHorizontalScrollIndicator={false}
        >
          <Pressable style={styles.formatButton} onPress={() => applyDraftFormat('bold')}><Text style={styles.formatButtonBold}>B</Text></Pressable>
          <Pressable style={styles.formatButton} onPress={() => applyDraftFormat('italic')}><Text style={styles.formatButtonItalic}>I</Text></Pressable>
          <Pressable style={styles.formatButton} onPress={() => applyDraftFormat('quote')}><Text style={styles.formatButtonText}>❝</Text></Pressable>
          <Pressable style={styles.formatButton} onPress={() => applyDraftFormat('strike')}><Text style={styles.formatButtonStrike}>S</Text></Pressable>
          <Pressable style={styles.formatButton} onPress={() => applyDraftFormat('code')}><Text style={styles.formatButtonCode}>{'</>'}</Text></Pressable>
          <Pressable style={styles.formatButton} onPress={() => applyDraftFormat('normal')}><Text style={styles.formatButtonText}>T</Text></Pressable>
          <Pressable style={[styles.formatButton, attachmentMenuOpen ? styles.chatHeaderToolActive : null]} onPress={() => setAttachmentMenuOpen(true)} disabled={busy} accessibilityRole="button" accessibilityLabel="Дополнительные действия и вложения">
            <Text style={{ color: colors.accent, fontSize: 20, fontWeight: '800' }}>📎</Text>
          </Pressable>
        </ScrollView>
        <View style={styles.composerInputRow}>
          <IconButton
            icon={() => <Text style={styles.attachButtonText}>😀</Text>}
            size={24}
            mode="contained-tonal"
            containerColor={colors.surface}
            style={styles.attachButton}
            onPress={() => {
              if (emojiPickerOpen) {
                setEmojiPickerOpen(false);
                requestAnimationFrame(() => composerInputRef.current?.focus());
              } else {
                // Snapshot before blur: subsequent Android keyboard/picker layout
                // events may temporarily report y=0 and must not replace this value.
                pendingEmojiScrollRestore.current = scrollOffset.current;
                composerInputRef.current?.blur();
                setEmojiPickerOpen(true);
              }
              setEmojiCategory('Часто');
            }}
            disabled={busy}
            accessibilityLabel="Открыть панель эмодзи"
          />
          <TextInput
            ref={composerInputRef}
            value={draft}
            selection={draftSelection}
            onSelectionChange={event => setDraftSelection(event.nativeEvent.selection)}
            onFocus={() => setEmojiPickerOpen(false)}
            onChangeText={value => {
              setDraft(value);
              const match = value.match(/(?:^|\s)@([a-zA-Z0-9_]{0,32})$/);
              setMentionQuery(match ? match[1].toLowerCase() : null);
            }}
            placeholder="Сообщение…"
            placeholderTextColor={colors.muted}
            style={styles.composerInput}
            onLayout={(event: LayoutChangeEvent) => {
              composerExtraContentPadding.value = withTiming(Math.max(event.nativeEvent.layout.height - 46, 0), { duration: 180 });
            }}
            multiline
            blurOnSubmit={false}
            returnKeyType="default"
            accessibilityLabel="Текст сообщения"
          />
          {(recorderState.isRecording || voiceRecordingActive) ? (
            <Pressable
              style={[styles.attachButton, styles.folderChipActive]}
              onPress={() => { void handleVoiceRecording(); }}
              disabled={busy}
              accessibilityRole="button"
              accessibilityLabel="Завершить и отправить голосовое сообщение"
            >
              <Text style={styles.attachButtonText}>■ {Math.floor(recorderState.durationMillis / 1000)}с</Text>
            </Pressable>
          ) : null}
          <IconButton
            icon={() => <Text style={styles.sendButtonText}>➤</Text>}
            size={24}
            mode="contained"
            containerColor={colors.accent}
            style={styles.sendButton}
            onPress={handleSend}
            disabled={busy || !draft.trim() || rotationRequired}
            accessibilityLabel={editingMessage ? 'Сохранить изменения' : 'Отправить сообщение'}
          />
        </View>
        </View>
        <Modal transparent animationType="slide" visible={attachmentMenuOpen} onRequestClose={() => setAttachmentMenuOpen(false)}>
          <View style={styles.messageMenuBackdrop}>
            <Pressable style={{ flex: 1 }} onPress={() => setAttachmentMenuOpen(false)} />
            <View style={styles.messageActionSheet}>
              <Text style={styles.messageActionTitle}>ВЛОЖЕНИЯ И ДОПОЛНИТЕЛЬНО</Text>
              <Pressable style={styles.messageActionItem} disabled={busy || recorderState.isRecording || voiceRecordingActive} onPress={() => { setAttachmentMenuOpen(false); void handlePickAttachment(); }}>
                <Text style={styles.messageActionIcon}>＋</Text><Text style={styles.messageActionText}>Фото, видео и файлы</Text>
              </Pressable>
              <Pressable style={styles.messageActionItem} disabled={busy || Boolean(editingMessage) || rotationRequired} onPress={() => { setAttachmentMenuOpen(false); void handleVoiceRecording(); }}>
                <Text style={styles.messageActionIcon}>🎙</Text><Text style={styles.messageActionText}>Записать голосовое сообщение</Text>
              </Pressable>
              <Pressable style={styles.messageActionItem} disabled={busy || Boolean(editingMessage) || rotationRequired} onPress={() => { setAttachmentMenuOpen(false); setViewOnceAttachments(false); setVideoNoteMode(false); void handleOpenVideoNoteCamera(); }}>
                <Text style={styles.messageActionIcon}>◉</Text><Text style={styles.messageActionText}>Записать видеосообщение</Text>
              </Pressable>
              <Pressable style={styles.messageActionItem} disabled={busy} onPress={() => { setAttachmentMenuOpen(false); setPollComposer(value => !value); }}>
                <Text style={styles.messageActionIcon}>▤</Text><Text style={styles.messageActionText}>Создать опрос</Text>
              </Pressable>
              <Pressable style={styles.messageActionItem} disabled={busy || recorderState.isRecording || voiceRecordingActive} onPress={() => { setAttachmentMenuOpen(false); setSchedulePanelOpen(value => !value); }}>
                <Text style={styles.messageActionIcon}>◷</Text><Text style={styles.messageActionText}>Отложенная отправка</Text>
              </Pressable>
              <Pressable style={styles.messageActionItem} disabled={busy || Boolean(editingMessage)} onPress={() => { setMessageExpiry(current => current === 0 ? 60 : current === 60 ? 3600 : current === 3600 ? 86400 : current === 86400 ? 604800 : 0); }}>
                <Text style={styles.messageActionIcon}>∞</Text><Text style={styles.messageActionText}>Срок жизни: {messageExpiry === 0 ? 'без ограничения' : messageExpiry === 60 ? '1 минута' : messageExpiry === 3600 ? '1 час' : messageExpiry === 86400 ? '1 день' : '7 дней'}</Text>
              </Pressable>
              <Pressable style={styles.messageActionItem} disabled={busy || Boolean(editingMessage)} onPress={() => { setViewOnceAttachments(value => !value); setVideoNoteMode(false); }}>
                <Text style={styles.messageActionIcon}>1×</Text><Text style={styles.messageActionText}>{viewOnceAttachments ? 'Однократный просмотр: включён' : 'Однократный просмотр: выключен'}</Text>
              </Pressable>
              <Pressable style={styles.messageActionCancel} onPress={() => setAttachmentMenuOpen(false)}><Text style={styles.messageActionCancelText}>Закрыть</Text></Pressable>
            </View>
          </View>
        </Modal>
        <Modal transparent animationType="slide" visible={emojiPickerOpen} onRequestClose={() => setEmojiPickerOpen(false)}>
          <View style={{ flex: 1, justifyContent: 'flex-end', backgroundColor: 'rgba(0,0,0,0.55)' }}>
            <Pressable style={{ flex: 1 }} onPress={() => setEmojiPickerOpen(false)} />
            <View style={{ maxHeight: '48%', backgroundColor: colors.surface, borderTopLeftRadius: 22, borderTopRightRadius: 22, padding: 14, paddingBottom: Math.max(14, insets.bottom), borderTopWidth: 1, borderColor: colors.borderStrong }}>
              <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 10 }}>
                <Text style={{ color: colors.text, fontSize: 17, fontWeight: '700' }}>Эмодзи</Text>
                <Pressable onPress={() => setEmojiPickerOpen(false)}><Text style={{ color: colors.muted, fontSize: 24 }}>×</Text></Pressable>
              </View>
              <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 8, paddingBottom: 10 }}>
                {CHAT_EMOJI_GROUPS.map(group => (
                  <Pressable key={group.label} onPress={() => setEmojiCategory(group.label)} style={{ paddingHorizontal: 12, paddingVertical: 8, borderRadius: 14, backgroundColor: emojiCategory === group.label ? colors.accentSoft : colors.surfaceRaised }}>
                    <Text style={{ color: '#F4F7FC', fontSize: 12 }}>{group.label}</Text>
                  </Pressable>
                ))}
              </ScrollView>
              <ScrollView keyboardShouldPersistTaps="always">
                <View style={{ flexDirection: 'row', flexWrap: 'wrap', justifyContent: 'space-between' }}>
                  {(CHAT_EMOJI_GROUPS.find(group => group.label === emojiCategory)?.emojis ?? CHAT_EMOJI_GROUPS[0].emojis).map(emoji => (
                    <Pressable key={emoji} onPress={() => insertComposerEmoji(emoji)} style={{ width: '12.5%', minHeight: 42, alignItems: 'center', justifyContent: 'center' }}>
                      <Text style={{ fontSize: 27 }}>{emoji}</Text>
                    </Pressable>
                  ))}
                </View>
              </ScrollView>
            </View>
          </View>
        </Modal>
        <Modal visible={storyCameraOpen} animationType="slide" onRequestClose={cancelStoryCamera}>
          <View style={{ flex: 1, backgroundColor: '#080D16' }}>
            <CameraView
              ref={storyCameraRef}
              style={{ flex: 1 }}
              facing="back"
              mode={storyCameraMode}
              videoQuality="720p"
              onCameraReady={() => setStoryCameraReady(true)}
              onMountError={({ message }) => { setStoryCameraReady(false); setError('Камера не запустилась: ' + message); }}
            />
            <SafeAreaView edges={['bottom', 'left', 'right']} style={{ padding: 18, paddingBottom: 18, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', backgroundColor: '#080D16' }}>
              <Pressable onPress={cancelStoryCamera} disabled={busy}><Text style={{ color: '#FFFFFF', fontSize: 16 }}>Отмена</Text></Pressable>
              <View style={{ flexDirection: 'row', gap: 10 }}>
                <Pressable onPress={() => { void handleSetStoryCameraMode('picture'); }} disabled={busy || storyCameraRecording} style={{ padding: 10, borderRadius: 12, backgroundColor: storyCameraMode === 'picture' ? '#174C55' : '#202B3D' }}><Text style={{ color: '#FFFFFF' }}>Фото</Text></Pressable>
                <Pressable onPress={() => { void handleSetStoryCameraMode('video'); }} disabled={busy || storyCameraRecording} style={{ padding: 10, borderRadius: 12, backgroundColor: storyCameraMode === 'video' ? '#174C55' : '#202B3D' }}><Text style={{ color: '#FFFFFF' }}>Видео</Text></Pressable>
              </View>
              <Pressable onPress={() => { void handleStoryCameraCapture(); }} disabled={busy || !storyCameraReady} style={{ width: 68, height: 68, borderRadius: 36, borderWidth: 5, borderColor: storyCameraRecording ? '#FF5B67' : '#42D6C5', alignItems: 'center', justifyContent: 'center' }}>
                <View style={{ width: storyCameraRecording ? 24 : 46, height: storyCameraRecording ? 24 : 46, borderRadius: storyCameraRecording ? 5 : 24, backgroundColor: storyCameraRecording ? '#FF5B67' : '#42D6C5' }} />
              </Pressable>
            </SafeAreaView>
          </View>
        </Modal>
        <Modal visible={videoNoteCameraOpen} animationType="slide" onRequestClose={cancelVideoNoteCapture}>
          <View style={{ flex: 1, backgroundColor: '#080D16' }}>
            <CameraView
              ref={videoNoteCameraRef}
              style={{ flex: 1 }}
              facing={videoNoteCameraFacing}
              mode="video"
              videoQuality="480p"
              onCameraReady={() => setVideoNoteCameraReady(true)}
              onMountError={({ message }) => { setVideoNoteCameraReady(false); setError('Камера не запустилась: ' + message); }}
            />
            <SafeAreaView edges={['bottom', 'left', 'right']} style={{ padding: 18, paddingBottom: 18, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', backgroundColor: '#080D16' }}>
              <Pressable onPress={cancelVideoNoteCapture} disabled={busy}>
                <Text style={{ color: '#FFFFFF', fontSize: 16 }}>Отмена</Text>
              </Pressable>
              <Pressable onPress={() => setVideoNoteCameraFacing(current => current === 'front' ? 'back' : 'front')} disabled={busy || videoNoteRecording} style={{ padding: 10, borderRadius: 12, backgroundColor: '#202B3D' }}>
                <Text style={{ color: '#FFFFFF', fontSize: 13 }}>↻ {videoNoteCameraFacing === 'front' ? 'Передняя' : 'Задняя'}</Text>
              </Pressable>
              <Pressable onPress={() => { void handleVideoNoteRecordToggle(); }} disabled={busy || !videoNoteCameraReady} style={{ width: 76, height: 76, borderRadius: 40, borderWidth: 5, borderColor: videoNoteRecording ? '#FF5B67' : '#42D6C5', alignItems: 'center', justifyContent: 'center' }}>
                <View style={{ width: videoNoteRecording ? 25 : 52, height: videoNoteRecording ? 25 : 52, borderRadius: videoNoteRecording ? 5 : 28, backgroundColor: videoNoteRecording ? '#FF5B67' : '#42D6C5' }} />
              </Pressable>
              <Text style={{ color: '#FFFFFF', fontSize: 13, width: 58, textAlign: 'right' }}>{videoNoteRecording ? 'Запись' : 'До 60 с'}</Text>
            </SafeAreaView>
          </View>
        </Modal>
        {mentionQuery !== null ? (
          <View style={styles.pollComposer}>
            {mentionUsers
              .filter(item => item.nickname && item.nickname.toLowerCase().startsWith(mentionQuery))
              .slice(0, 8)
              .map(item => (
                <Pressable
                  key={item.id}
                  style={styles.contactRow}
                  onPress={() => {
                    setDraft(previous => previous.replace(/(?:^|\s)@[a-zA-Z0-9_]{0,32}$/, match => {
                      const prefix = match.match(/^\s/) ? ' ' : '';
                      return prefix + '@' + item.nickname + ' ';
                    }));
                    setMentionQuery(null);
                  }}
                >
                  <Text style={styles.conversationName}>{item.name}</Text>
                  <Text style={styles.muted}>@{item.nickname}</Text>
                </Pressable>
              ))}
            {!mentionUsers.some(item => item.nickname && item.nickname.toLowerCase().startsWith(mentionQuery)) ? (
              <Text style={styles.muted}>Участники с таким никнеймом не найдены.</Text>
            ) : null}
          </View>
        ) : null}
          </View>
        </KeyboardStickyView>
        {selectedConversation.type === 'personal' && chatKeys.get(currentEpoch) ? (
        <NativeDirectCallScreen
          token={token || ''}
          chatId={selectedConversation.id}
          peerName={selectedConversation.participants.find(participant => participant.id !== user?.id)?.name || selectedConversation.name}
          chatKey={chatKeys.get(currentEpoch) as Uint8Array}
          visible={directCallOpen}
          onClose={() => setDirectCallOpen(false)}
        />
      ) : null}
              <Modal transparent animationType="fade" visible={Boolean(messageMenuFor)} onRequestClose={() => setMessageMenuFor(null)}>
          <Pressable style={styles.messageMenuBackdrop} onPress={() => setMessageMenuFor(null)}>
            <View style={styles.messageActionSheet}>
              <Text style={styles.messageActionTitle}>Действия с сообщением</Text>
              {messageMenuFor ? (
                <>
                  <Pressable style={styles.messageActionItem} onPress={() => { setReplyingTo(messageMenuFor); setEditingMessage(null); setMessageMenuFor(null); }}><Text style={styles.messageActionIcon}>↩</Text><Text style={styles.messageActionText}>Ответить</Text></Pressable>
                  {allowForwardMessages && !messageMenuFor.view_once ? <Pressable style={styles.messageActionItem} onPress={() => { const target = messageMenuFor; void handleSaveMessageToSaved(target); }}><Text style={styles.messageActionIcon}>☆</Text><Text style={styles.messageActionText}>Сохранить в Избранное</Text></Pressable> : null}
                  {messageMenuFor.sender.id === user?.id && messageMenuFor.message_type === 'text' ? <Pressable style={styles.messageActionItem} onPress={() => { handleEditMessage(messageMenuFor); setMessageMenuFor(null); }}><Text style={styles.messageActionIcon}>✎</Text><Text style={styles.messageActionText}>Редактировать</Text></Pressable> : null}
                  {allowCopyMessages ? <Pressable style={styles.messageActionItem} onPress={() => { void Clipboard.setStringAsync(messageMenuFor.plaintext).then(() => setNotice('Сообщение скопировано')).catch(() => setError('Не удалось скопировать сообщение.')); setMessageMenuFor(null); }}><Text style={styles.messageActionIcon}>▢</Text><Text style={styles.messageActionText}>Копировать</Text></Pressable> : null}
                  {allowForwardMessages && !messageMenuFor.view_once && ['text', 'poll', 'media', 'file', 'video_note', 'voice'].includes(messageMenuFor.message_type) ? <Pressable style={styles.messageActionItem} onPress={() => { setForwardingMessage(messageMenuFor); setMessageMenuFor(null); }}><Text style={styles.messageActionIcon}>➦</Text><Text style={styles.messageActionText}>Переслать</Text></Pressable> : null}
                  {(selectedConversation.type === 'personal' || ['owner', 'admin', 'moderator'].includes(selectedConversation.current_role || '') || canUnpinMessageIds.has(messageMenuFor.id)) ? <Pressable style={styles.messageActionItem} onPress={() => { void handleTogglePin(messageMenuFor.id); setMessageMenuFor(null); }}><Text style={styles.messageActionIcon}>⌖</Text><Text style={styles.messageActionText}>{pinnedMessageIds.has(messageMenuFor.id) ? 'Открепить' : 'Закрепить'}</Text></Pressable> : null}
                  {messageMenuFor.sender.id !== user?.id && ['group', 'channel'].includes(selectedConversation.type) ? <Pressable style={styles.messageActionItem} onPress={() => { setReportingMessage(messageMenuFor); setMessageMenuFor(null); }}><Text style={styles.messageActionIcon}>⚑</Text><Text style={styles.messageActionText}>Пожаловаться</Text></Pressable> : null}
                  {(messageMenuFor.sender.id === user?.id || ['owner', 'admin', 'moderator'].includes(selectedConversation.current_role || '')) ? <Pressable style={styles.messageActionItem} onPress={() => { const target = messageMenuFor; setMessageMenuFor(null); Alert.alert('Удалить сообщение?', 'Это действие нельзя отменить.', [{ text: 'Отмена', style: 'cancel' }, { text: 'Удалить', style: 'destructive', onPress: () => { void handleDeleteMessage(target); } }]); }}><Text style={[styles.messageActionIcon, { color: colors.danger }]}>⌫</Text><Text style={[styles.messageActionText, { color: colors.danger }]}>Удалить</Text></Pressable> : null}
                </>
              ) : null}
              <Pressable style={styles.messageActionCancel} onPress={() => setMessageMenuFor(null)}><Text style={styles.messageActionCancelText}>Закрыть</Text></Pressable>
            </View>
          </Pressable>
        </Modal>
        <Modal transparent animationType="slide" visible={Boolean(forwardingMessage)} onRequestClose={() => setForwardingMessage(null)}>
          <Pressable style={styles.messageMenuBackdrop} onPress={() => setForwardingMessage(null)}>
            <View style={styles.messageActionSheet}>
              <Text style={styles.messageActionTitle}>ПЕРЕСЛАТЬ СООБЩЕНИЕ</Text>
              <Text style={styles.muted}>Выберите чат. Сообщение будет заново зашифровано ключом получателя; вложения будут перенесены в зашифрованном виде.</Text>
              <ScrollView style={styles.forwardTargets} keyboardShouldPersistTaps="always">
                {conversations.filter(item => item.id !== selectedConversation?.id).map(item => (
                  <Pressable key={item.id} style={styles.forwardTarget} disabled={busy} onPress={() => {
                    const source = forwardingMessage;
                    setForwardingMessage(null);
                    void handleForwardMessage(item, source);
                  }}>
                    <View style={styles.avatar}><Text style={styles.avatarText}>{item.name.slice(0, 1).toUpperCase()}</Text></View>
                    <View style={styles.conversationCopy}><Text style={styles.conversationName}>{item.name}</Text><Text style={styles.muted}>{item.type === 'personal' ? 'Личный чат' : item.type === 'channel' ? 'Канал' : item.type === 'saved' ? 'Сохранённое' : 'Группа'}</Text></View>
                  </Pressable>
                ))}
                {conversations.filter(item => item.id !== selectedConversation?.id).length === 0 ? <Text style={styles.muted}>Нет других чатов для пересылки.</Text> : null}
              </ScrollView>
              <Pressable style={styles.messageActionCancel} onPress={() => setForwardingMessage(null)}><Text style={styles.messageActionCancelText}>Отмена</Text></Pressable>
            </View>
          </Pressable>
        </Modal>
        <Modal transparent animationType="slide" visible={Boolean(reportingMessage)} onRequestClose={() => setReportingMessage(null)}>
          <Pressable style={styles.messageMenuBackdrop} onPress={() => setReportingMessage(null)}>
            <View style={styles.messageActionSheet}>
              <Text style={styles.messageActionTitle}>ПОЖАЛОВАТЬСЯ НА СООБЩЕНИЕ</Text>
              {([
                ['spam', 'Спам'], ['abuse', 'Оскорбления'], ['harassment', 'Травля'],
                ['scam', 'Мошенничество'], ['inappropriate', 'Неприемлемое'], ['other', 'Другое'],
              ] as const).map(([reason, label]) => (
                <Pressable key={reason} style={styles.messageActionItem} onPress={() => {
                  const target = reportingMessage;
                  setReportingMessage(null);
                  if (target) void handleReportMessage(target, reason);
                }}><Text style={styles.messageActionIcon}>⚑</Text><Text style={styles.messageActionText}>{label}</Text></Pressable>
              ))}
              <Pressable style={styles.messageActionCancel} onPress={() => setReportingMessage(null)}><Text style={styles.messageActionCancelText}>Отмена</Text></Pressable>
            </View>
          </Pressable>
        </Modal>
</View>
    );
  }

  if (screen === 'chats' && user) {
    return (
      <View style={styles.container}>
        <View style={styles.compactTopBar}>
          <View style={styles.compactBrandMark}><Image source={require('./assets/DESChat-logo.png')} style={styles.compactBrandImage} resizeMode="contain" /></View>
          <View style={styles.compactBrandCopy}>
            <Text style={styles.compactBrand}>DESChat</Text>
            <Text style={styles.compactBrandSub}>{user.name} · защищённая связь</Text>
          </View>
          <Pressable style={styles.headerIconButton} onPress={() => { setError(''); setScreen('scan'); if (!cameraPermission?.granted) requestCameraPermission(); }} accessibilityLabel="Сканировать QR"><Text style={styles.headerIconText}>⌗</Text></Pressable>
          <Pressable style={styles.headerIconButton} onPress={openNotifications} accessibilityLabel="Уведомления"><Text style={styles.headerIconText}>♧</Text></Pressable>
          <Pressable style={styles.headerIconButton} onPress={openDevices} accessibilityLabel="Устройства"><Text style={styles.headerIconText}>⋯</Text></Pressable>
        </View>
        <View style={styles.chatListHeading}>
          <Text style={styles.chatListTitle}>Сообщения</Text>
          <Pressable onPress={handleOpenSavedMessages} disabled={busy}><Text style={styles.chatListUtility}>Сохранённое ↗</Text></Pressable>
        </View>
        <ScrollView horizontal showsHorizontalScrollIndicator={false} style={styles.storyStrip} contentContainerStyle={styles.storyStripContent}>
          <Pressable style={styles.storyBubble} onPress={handleCreateStory} disabled={busy}>
            <View style={styles.storyRingOwn}><Text style={styles.storyPlus}>＋</Text></View>
            <Text style={styles.storyBubbleName} numberOfLines={1}>Моя история</Text>
          </Pressable>
          {storyGroups.map(group => {
            const first = group.stories[0];
            const viewed = group.stories.every(item => item.viewed);
            const nextStory = group.stories.find(item => !item.viewed) ?? first;
            return (
              <Pressable key={group.userId} style={styles.storyBubble} onPress={() => { void handleOpenStory(nextStory, group.stories); }} disabled={busy}>
                <View style={[styles.storyRing, viewed ? styles.storyRingViewed : null]}>
                  <View style={styles.storyAvatar}><Text style={styles.storyAvatarText}>{first.author_name.slice(0, 1).toUpperCase()}</Text></View>
                </View>
                <Text style={styles.storyBubbleName} numberOfLines={1}>{first.is_own ? 'Вы' : first.author_name}</Text>
              </Pressable>
            );
          })}
          {!stories.length ? <Pressable style={styles.storyBubble} onPress={openStories}><View style={styles.storyRingViewed}><View style={styles.storyAvatar}><Text style={styles.storyAvatarText}>◌</Text></View></View><Text style={styles.storyBubbleName}>Все истории</Text></Pressable> : null}
        </ScrollView>
        {notice ? <Text style={styles.notice}>{notice}</Text> : null}
        {error ? <Text style={styles.error}>{error}</Text> : null}
        <View style={[styles.searchRow, styles.chatSearch]}>
          <TextInput value={chatSearch} onChangeText={setChatSearch} placeholder="Поиск по диалогам" placeholderTextColor={colors.muted} style={styles.searchInput} autoCapitalize="none" autoCorrect={false} accessibilityLabel="Поиск по диалогам" />
        </View>
        <View style={styles.folderFilters}>
          <Pressable style={[styles.folderChip, activeFolderId === null && !favoritesOnly ? styles.folderChipActive : null]} onPress={() => { setActiveFolderId(null); setFavoritesOnly(false); }}>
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
        <MainTabBar
        screen={screen as 'chats' | 'calls' | 'contacts' | 'stories' | 'settings'}
        styles={styles}
        onNavigate={target => {
          setError('');
          setNotice('');
          if (target === 'contacts') openContacts();
          else if (target === 'stories') openStories();
          else setScreen(target);
        }}
      />
        {storyViewerElement}
      </View>
    );
  }

  if (screen === 'register') {
    return (
      <KeyboardAvoidingView style={styles.container} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        <ScrollView contentContainerStyle={styles.loginContent} keyboardShouldPersistTaps="handled">
          <Pressable onPress={() => { setError(''); setScreen('login'); }}><Text style={styles.backText}>‹ Назад ко входу</Text></Pressable>
          <View style={styles.authBrand}><Text style={styles.authBrandProduct}>DESChat</Text></View>
          <Text style={styles.loginSubtitle}>Создайте аккаунт и настройте Seed v2 прямо в приложении.</Text>
          <View style={styles.card}>
            <Text style={styles.eyebrow}>НОВЫЙ АККАУНТ DAODES</Text>
            <Text style={styles.fieldLabel}>Логин</Text>
            <TextInput value={registerName} onChangeText={setRegisterName} placeholder="3–20 символов: латиница, цифры, _ -" placeholderTextColor={colors.muted} autoCapitalize="none" autoCorrect={false} style={styles.input} editable={!busy} />
            <Text style={styles.fieldLabel}>Пароль</Text>
            <TextInput value={registerPassword} onChangeText={setRegisterPassword} placeholder="Не менее 8 символов" placeholderTextColor={colors.muted} secureTextEntry autoCapitalize="none" style={styles.input} editable={!busy} />
            <Text style={styles.fieldLabel}>Повторите пароль</Text>
            <TextInput value={registerPasswordConfirmation} onChangeText={setRegisterPasswordConfirmation} placeholder="Повторите пароль" placeholderTextColor={colors.muted} secureTextEntry autoCapitalize="none" style={styles.input} editable={!busy} />
            <Pressable
              onPress={() => { void updateAnalyticsConsent(!analyticsConsent); }}
              disabled={!analyticsConsentLoaded || busy}
              accessibilityRole="switch"
              accessibilityState={{ checked: analyticsConsent, disabled: !analyticsConsentLoaded || busy }}
              style={{ flexDirection: 'row', alignItems: 'flex-start', gap: 10, paddingVertical: 12 }}
            >
              <Text style={styles.backText}>{analyticsConsent ? '☑' : '□'}</Text>
              <View style={{ flex: 1 }}>
                <Text style={styles.bodyText}>Разрешить аналитику использования (необязательно)</Text>
                <Text style={styles.authHint}>Передаём только события функций и внутренний ID аккаунта. Переписка, файлы, Seed и ключи не отправляются.</Text>
              </View>
            </Pressable>
            <Pressable onPress={() => setRegisterTermsAccepted(value => !value)} style={{ flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 14 }}>
              <Text style={styles.backText}>{registerTermsAccepted ? '☑' : '□'}</Text>
              <Text style={styles.bodyText}>Я принимаю условия использования DAODES.</Text>
            </Pressable>
            {error ? <Text style={styles.error}>{error}</Text> : null}
            <Pressable style={[styles.primaryButton, busy || !registerName.trim() || registerPassword.length < 8 || registerPassword !== registerPasswordConfirmation || !registerTermsAccepted ? styles.disabledButton : null]} onPress={handleRegister} disabled={busy || !registerName.trim() || registerPassword.length < 8 || registerPassword !== registerPasswordConfirmation || !registerTermsAccepted}>
              {busy ? <ActivityIndicator color={colors.accent} /> : <Text style={styles.primaryButtonText}>Создать аккаунт</Text>}
            </Pressable>
            <Text style={styles.authHint}>После создания аккаунта приложение предложит сохранить 24 слова Seed v2 и секретную фразу. Без них восстановить ключи будет невозможно.</Text>
          </View>
        </ScrollView>
      </KeyboardAvoidingView>
    );
  }
  return (
    <KeyboardAvoidingView style={styles.container} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
      <View style={[styles.loginContent, { flex: 1, paddingVertical: 8 }]} accessibilityLabel="Экран входа DESChat">
        <View style={styles.authBrand}>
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
          <Pressable style={styles.secondaryButton} onPress={handleStartMobileQrLogin} disabled={busy}>
            <Text style={styles.secondaryButtonText}>Войти через QR-код</Text>
          </Pressable>
          <Pressable style={styles.secondaryButton} onPress={() => { setError(''); setScreen('scan'); if (!cameraPermission?.granted) requestCameraPermission(); }} disabled={busy}>
            <Text style={styles.secondaryButtonText}>Добавить новое устройство по QR</Text>
          </Pressable>
          <Pressable style={styles.secondaryButton} onPress={() => { setError(''); setScreen('register'); }} disabled={busy}>
            <Text style={styles.secondaryButtonText}>Создать аккаунт</Text>
          </Pressable>
        </View>
        <Text style={styles.footer}>Ключи устройства и токен хранятся в защищённом хранилище Android.</Text>
      </View>
    </KeyboardAvoidingView>

  );
}

export default function App() {
  const systemColorScheme = useColorScheme();
  const [themePreferences, setThemePreferences] = useState<ThemePreferences>(DEFAULT_THEME_PREFERENCES);

  useEffect(() => {
    let active = true;
    void loadThemePreferences().then(preferences => {
      if (active) setThemePreferences(preferences);
    });
    return () => { active = false; };
  }, []);

  const colors = useMemo(
    () => resolveThemeColors(themePreferences, systemColorScheme),
    [themePreferences, systemColorScheme],
  );
  const isDark = themePreferences.theme === 'system'
    ? systemColorScheme !== 'light'
    : themePreferences.theme !== 'pearl';
  const paperTheme = useMemo(
    () => createDESPaperTheme(colors, isDark),
    [colors, isDark],
  );

  const backHandlerRef = useRef<() => boolean>(() => false);
  const edgeBackResponder = useMemo(() => PanResponder.create({
    onStartShouldSetPanResponder: () => false,
    onMoveShouldSetPanResponderCapture: (_event, gesture) =>
      gesture.x0 >= Dimensions.get('window').width - 28 &&
      gesture.dx < -24 &&
      Math.abs(gesture.dx) > Math.abs(gesture.dy) * 1.3,
    onPanResponderRelease: (_event, gesture) => {
      if (gesture.dx <= -64 && Math.abs(gesture.dy) < 72) {
        backHandlerRef.current();
      }
    },
  }), []);

  const appTree = (
    <View style={{ flex: 1 }} {...edgeBackResponder.panHandlers}>
    <SafeAreaProvider>
      <KeyboardProvider>
      <PaperProvider theme={paperTheme}>
        <SafeAreaView
          edges={['top', 'right', 'bottom', 'left']}
          style={{ flex: 1, backgroundColor: colors.background }}
        >
          <AppContent
            themePreferences={themePreferences}
            setThemePreferences={setThemePreferences}
            systemColorScheme={systemColorScheme === 'light' ? 'light' : systemColorScheme === 'dark' ? 'dark' : null}
            backHandlerRef={backHandlerRef}
          />
        </SafeAreaView>
      </PaperProvider>
      </KeyboardProvider>
    </SafeAreaProvider>
    </View>
  );

  // Screen autocapture needs a navigation library; this app switches screens with state.
  return posthog ? (
    <PostHogProvider client={posthog} autocapture={{ captureScreens: false }}>
      {appTree}
    </PostHogProvider>
  ) : (
    appTree
  );
}
