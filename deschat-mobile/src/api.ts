import { File as ExpoFile, Paths, UploadType } from 'expo-file-system';
import { captureApiRequestFailure, captureApiRequestSlow } from './posthog';

const API_BASE = (process.env.EXPO_PUBLIC_API_URL ?? 'https://daodes.space/api/messenger/v1').replace(/\/+$/, '');

export type MessengerUser = {
  id: number;
  name: string;
  public_key: string | null;
  seed_version: number;
};

type LoginResponse = {
  status: 'success';
  token_type: 'Bearer';
  access_token: string;
  user: MessengerUser;
};

const SAFE_API_AREAS = new Set([
  'auth', 'conversations', 'messages', 'chats', 'contacts', 'devices',
  'users', 'push', 'stories', 'meetings', 'notifications', 'files', 'calls',
  'uploads', 'realtime', 'polls', 'chat-folders', 'scheduled-messages',
]);

const SAFE_API_OPERATIONS = new Set([
  'login', 'logout', 'register', 'mobile', 'complete', 'sync', 'key', 'conversations',
  'messages', 'contacts', 'read', 'requests', 'accept', 'decline',
  'seed', 'challenge', 'enroll', 'migrate', 'recovery-backup',
  'favorite', 'folder', 'rotate', 'rotation-context', 'stories',
  'view', 'reactions', 'media', 'polls', 'results', 'vote', 'close',
  'upload', 'download', 'meetings', 'moderation', 'reports', 'topics', 'attachments', 'transcribe',
  'realtime', 'config', 'devices', 'push', 'saved', 'search', 'active', 'signals', 'ice-servers', 'poll-results', 'poll-votes', 'poll-close',
]);

function apiDurationBucket(durationMs: number): string {
  if (durationMs < 250) return 'lt_250ms';
  if (durationMs < 1000) return '250_999ms';
  if (durationMs < 3000) return '1_2_9s';
  if (durationMs < 10000) return '3_9_9s';
  return 'gte_10s';
}

async function downloadEncryptedBytes(
  url: string,
  token: string,
  deviceId: string | undefined,
  apiArea: string,
  apiOperation: string,
  unavailableMessage: (status: number) => string,
): Promise<Uint8Array> {
  const startedAt = Date.now();
  let response: Response;

  try {
    response = await fetch(url, {
      headers: {
        Accept: 'application/octet-stream',
        Authorization: `Bearer ${token}`,
        ...(deviceId ? { 'X-DAODES-DEVICE-ID': deviceId } : {}),
      },
    });
  } catch (error) {
    captureApiRequestFailure(apiArea, apiOperation, 'GET', 'network', null, apiDurationBucket(Date.now() - startedAt));
    throw error;
  }

  if (response.status >= 500 || response.status === 429) {
    captureApiRequestFailure(apiArea, apiOperation, 'GET', 'http', response.status, apiDurationBucket(Date.now() - startedAt));
  }
  if (!response.ok) throw new Error(unavailableMessage(response.status));

  try {
    const bytes = new Uint8Array(await response.arrayBuffer());
    const durationMs = Date.now() - startedAt;
    if (durationMs >= 3000) {
      captureApiRequestSlow(apiArea, apiOperation, 'GET', apiDurationBucket(durationMs));
    }
    return bytes;
  } catch (error) {
    captureApiRequestFailure(apiArea, apiOperation, 'GET', 'network', null, apiDurationBucket(Date.now() - startedAt));
    throw error;
  }
}

async function request<T>(
  path: string,
  options: {
    token?: string;
    method?: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';
    body?: Record<string, unknown>;
    headers?: Record<string, string>;
  } = {},
): Promise<T> {
  const startedAt = Date.now();
  const method = options.method ?? 'GET';
  const pathWithoutQuery = path.split(/[?#]/, 1)[0] || '';
  const pathSegments = pathWithoutQuery.split('/').filter(Boolean);
  const firstPathSegment = pathSegments[0] || '';
  const lastPathSegment = pathSegments[pathSegments.length - 1] || '';
  const apiArea = SAFE_API_AREAS.has(firstPathSegment) ? firstPathSegment : 'other';
  const apiOperation = SAFE_API_OPERATIONS.has(lastPathSegment) ? lastPathSegment : 'resource';
  let response: Response;

  try {
    response = await fetch(`${API_BASE}${path}`, {
      method,
      headers: {
        Accept: 'application/json',
        ...(options.body ? { 'Content-Type': 'application/json' } : {}),
        ...(options.token ? { Authorization: `Bearer ${options.token}` } : {}),
        ...(options.headers ?? {}),
      },
      ...(options.body ? { body: JSON.stringify(options.body) } : {}),
    });
  } catch (error) {
    captureApiRequestFailure(apiArea, apiOperation, method, 'network', null, apiDurationBucket(Date.now() - startedAt));
    throw error;
  }

  const durationMs = Date.now() - startedAt;
  const durationBucket = apiDurationBucket(durationMs);
  if (response.status >= 500 || response.status === 429) {
    captureApiRequestFailure(apiArea, apiOperation, method, 'http', response.status, durationBucket);
  } else if (response.ok && durationMs >= 3000) {
    captureApiRequestSlow(apiArea, apiOperation, method, durationBucket);
  }

  const data = await response.json().catch(() => ({}));
  if (!response.ok) {
    throw new Error(
      typeof data.message === 'string'
        ? data.message
        : typeof data.error === 'string'
          ? data.error
          : `Ошибка сервера: ${response.status}`,
    );
  }
  return data as T;
}

export async function login(
  name: string,
  password: string,
  deviceName: string,
): Promise<LoginResponse> {
  return request<LoginResponse>('/auth/login', {
    method: 'POST',
    body: { name, password, device_name: deviceName },
  });
}

export async function registerAccount(
  name: string,
  password: string,
  passwordConfirmation: string,
): Promise<LoginResponse> {
  return request<LoginResponse>('/auth/register', {
    method: 'POST',
    body: { name, password, password_confirmation: passwordConfirmation, agree_to_terms: true, device_name: 'DAODES DESChat' },
  });
}
export type MobileQrChallenge = {
  status: 'pending';
  challenge_id: string;
  browser_key: string;
  confirm_url: string;
  expires_at: string;
  expires_in: number;
};

export type MobileQrLoginResponse = {
  status: 'authenticated';
  token_type: 'Bearer';
  access_token: string;
  user: MessengerUser;
};

export type MobileQrPollResponse = MobileQrLoginResponse | { status: 'pending' } | { status: 'expired' };

export async function createMobileQrChallenge(): Promise<MobileQrChallenge> {
  return request<MobileQrChallenge>('/auth/qr/mobile', { method: 'POST' });
}

export async function completeMobileQrChallenge(
  challengeId: string,
  browserKey: string,
): Promise<MobileQrPollResponse> {
  return request<MobileQrPollResponse>(`/auth/qr/mobile/${challengeId}/complete`, {
    method: 'POST',
    headers: { 'X-QR-Browser-Key': browserKey },
  });
}

export async function registerMessengerPushDevice(
  token: string,
  deviceUuid: string,
  pushToken: string,
  deviceName: string,
): Promise<void> {
  await request('/push/devices', {
    method: 'POST',
    token,
    body: {
      device_uuid: deviceUuid,
      token: pushToken,
      platform: 'android',
      device_name: deviceName,
    },
  });
}

export async function unregisterMessengerPushDevice(token: string, deviceUuid: string): Promise<void> {
  await request('/push/devices', {
    method: 'DELETE',
    token,
    body: { device_uuid: deviceUuid },
  });
}

export async function getMe(token: string): Promise<MessengerUser> {
  const data = await request<{ user: MessengerUser }>('/me', { token });
  return data.user;
}

export async function logout(token: string, deviceId?: string): Promise<void> {
  await request<{ status: string }>('/auth/logout', {
    method: 'POST',
    token,
    headers: deviceId ? { 'X-DAODES-DEVICE-ID': deviceId } : {},
  });
}

export type QrLoginDetails = {
  status: 'pending';
  browser_name: string;
  expires_at: string;
  browser_public_key: string | null;
  browser_device_id: string | null;
};

export async function getQrLoginDetails(
  challenge: string,
  token: string,
): Promise<QrLoginDetails> {
  return request<QrLoginDetails>(`/auth/qr/${challenge}`, { token });
}

export async function approveQrLogin(
  challenge: string,
  token: string,
  payload: { encrypted_account_secret: string; account_secret_nonce: string },
): Promise<void> {
  await request<{ status: string }>(`/auth/qr/${challenge}/approve`, {
    method: 'POST',
    token,
    body: payload,
  });
}

export type MessengerDevice = {
  id: number;
  device_uuid: string;
  device_name: string;
  public_key: string;
  last_seen_at: string | null;
  revoked_at: string | null;
  created_at: string;
};

export type DeviceChallenge = {
  status: 'success';
  challenge_id: string;
  encrypted_challenge: string;
  nonce: string;
  server_public_key: string;
  expires_in: number;
};

export async function createSeedLoginChallenge(publicKey: string): Promise<DeviceChallenge> {
  return request<DeviceChallenge>('/auth/seed/challenge', {
    method: 'POST',
    body: { public_key: publicKey },
  });
}

export async function completeSeedLogin(payload: {
  challenge_id: string;
  public_key: string;
  challenge_response: string;
  device_name: string;
}): Promise<LoginResponse> {
  return request<LoginResponse>('/auth/seed/login', {
    method: 'POST',
    body: payload,
  });
}

export type DeviceBackup = {
  status: 'success';
  device_uuid: string;
  device_public_key: string;
  encrypted_private_key: string;
  nonce: string;
};

export type Conversation = {
  id: number;
  type: 'personal' | 'group' | 'channel' | 'saved' | string;
  name: string;
  updated_at: string | null;
  unread_count: number;
  is_favorite: boolean;
  folder_id: number | null;
  current_role?: string;
  muted_until?: string | null;
  allow_copy_messages?: boolean;
  allow_forward_messages?: boolean;
  allow_admin_photo?: boolean;
  allow_moderator_photo?: boolean;
  allow_admin_stories?: boolean;
  allow_moderator_stories?: boolean;
  topics?: ChatTopic[];
  participants: Array<{ id: number; name: string; nickname: string | null; avatar_url: string | null; role: string | null }>;
  latest_message: { id: number; sender_id: number; sender_name: string | null; message_type: string; key_epoch: number; created_at: string } | null;
};

export type EncryptedMessage = {
  id: number;
  activity_only: boolean;
  topic_id?: number | null;
  sender: { id: number; name: string };
  message: string | null;
  ipfs_cid: string | null;
  message_type: string;
  key_epoch: number;
  created_at: string;
  expires_at?: string | null;
  view_once?: boolean;
  reply_to_message_id: number | null;
  reactions?: Array<{ reaction: string; count: number; mine: boolean }>;
  attachments?: Array<{ id: number; media_type: string; byte_size: number; position?: number; view_once?: boolean; viewed_by_me?: boolean }>;
};

export async function getDevices(token: string): Promise<MessengerDevice[]> {
  const data = await request<{ devices: MessengerDevice[] }>('/devices', { token });
  return data.devices;
}

export async function createSeedChallenge(token: string, publicKey: string): Promise<DeviceChallenge> {
  return request<DeviceChallenge>('/devices/seed-challenge', {
    method: 'POST',
    token,
    body: { public_key: publicKey },
  });
}

export async function createSeedMigrationChallenge(
  token: string,
  publicKey: string,
): Promise<DeviceChallenge> {
  return request<DeviceChallenge>('/devices/seed-migration-challenge', {
    method: 'POST',
    token,
    body: { public_key: publicKey },
  });
}

export async function migrateSeed(
  token: string,
  payload: { challenge_id: string; public_key: string; challenge_response: string; current_password: string },
): Promise<void> {
  await request('/devices/seed-migrate', { method: 'POST', token, body: payload });
}

export async function enrollDevice(
  token: string,
  payload: {
    challenge_id: string;
    public_key: string;
    challenge_response: string;
    device_id: string;
    device_name: string;
    device_public_key: string;
    encrypted_private_key: string;
    nonce: string;
  },
): Promise<void> {
  await request('/devices/enroll', { method: 'POST', token, body: payload });
}

export async function recoverDeviceBackup(
  token: string,
  deviceId: string,
  payload: { challenge_id: string; public_key: string; challenge_response: string },
): Promise<DeviceBackup> {
  return request<DeviceBackup>(`/devices/${deviceId}/recovery-backup`, {
    method: 'POST',
    token,
    body: payload,
  });
}

export async function getConversations(token: string): Promise<Conversation[]> {
  const data = await request<{ data: Conversation[] }>('/conversations?per_page=100', { token });
  return data.data;
}

export async function getConversation(token: string, chatId: number) {
  return request<{ conversation: Conversation & { current_epoch: number; rotation_required: boolean; current_role: string } }>(
    `/conversations/${chatId}`,
    { token },
  );
}

export type ConversationSyncEvent = {
  id: number;
  sequence: number;
  event_type: string;
  actor_user_id: number | null;
  subject_id: number | null;
  metadata: Record<string, string | number | boolean | null> | null;
  created_at: string;
};

export type ConversationSyncPage =
  | {
      status: 'success';
      events: ConversationSyncEvent[];
      next_cursor: string | null;
      has_more: boolean;
      server_watermark: number;
    }
  | {
      status: 'resync_required';
      reason: string;
      server_watermark: number;
    };

export async function getConversationSync(
  token: string,
  chatId: number,
  deviceId: string,
  cursor?: string | null,
  bootstrap = false,
): Promise<ConversationSyncPage> {
  const params = new URLSearchParams();
  if (cursor) params.set('cursor', cursor);
  if (bootstrap) params.set('bootstrap', '1');
  params.set('limit', '200');
  return request<ConversationSyncPage>(
    `/conversations/${chatId}/sync?${params.toString()}`,
    { token, headers: { 'X-DAODES-DEVICE-ID': deviceId } },
  );
}

export async function getChatKey(token: string, chatId: number, deviceId: string) {
  const data = await request<{
    encrypted_key: string;
    nonce: string;
    initiator_public_key: string;
    key_scope: 'device' | 'account';
    key_epoch: number;
    key_epochs: Array<{
      key_epoch: number;
      encrypted_key: string;
      nonce: string;
      initiator_public_key: string;
      key_scope?: 'device' | 'account';
    }>;
  }>(`/conversations/${chatId}/key`, {
    token,
    headers: { 'X-DAODES-DEVICE-ID': deviceId },
  });
  return {
    ...data,
    key_epochs: (data.key_epochs ?? []).map(envelope => ({
      ...envelope,
      key_scope: envelope.key_scope ?? data.key_scope,
    })),
  };
}

export async function getMessages(token: string, chatId: number, beforeId?: number, topicId?: number | null, lastId?: number, editedSince?: string, activitySince?: string, changedIds: number[] = []): Promise<EncryptedMessage[]> {
  const params = [
    beforeId ? 'before_id=' + beforeId : '',
    topicId ? 'topic_id=' + topicId : '',
    lastId ? 'last_id=' + lastId : '',
    editedSince ? 'edited_since=' + encodeURIComponent(editedSince) : '',
    activitySince ? 'activity_since=' + encodeURIComponent(activitySince) : '',
    ...changedIds.slice(0, 500).map(id => 'changed_ids[]=' + encodeURIComponent(String(id))),
  ].filter(Boolean).join('&');
  const suffix = params ? '?' + params : '';
  return request<EncryptedMessage[]>('/conversations/' + chatId + '/messages' + suffix, { token });
}

export async function sendEncryptedMessage(
  token: string,
  chatId: number,
  message: string,
  nonce: string,
  keyEpoch: number,
  messageType = 'text',
  attachmentUploadIds?: number[],
  replyToMessageId?: number,
  topicId?: number | null,
  expiresIn?: 60 | 3600 | 86400 | 604800,
  viewOnce = false,
  mentionAll = false,
  mentionedUserIds?: number[],
): Promise<{ status: string; message: { id: number; ipfs_cid: string } }> {
  return request(`/conversations/${chatId}/messages`, {
    method: 'POST',
    token,
    body: {
      message,
      nonce,
      key_epoch: keyEpoch,
      message_type: messageType,
      ...(attachmentUploadIds?.length ? { attachment_upload_ids: attachmentUploadIds } : {}),
      ...(replyToMessageId ? { reply_to_message_id: replyToMessageId } : {}),
      ...(topicId ? { topic_id: topicId } : {}),
      ...(expiresIn ? { expires_in: expiresIn } : {}),
      ...(viewOnce ? { view_once: true } : {}),
      ...(mentionAll ? { mention_all: true } : {}),
      ...(mentionedUserIds?.length ? { mentioned_user_ids: mentionedUserIds } : {}),
    },
  });
}

export async function markConversationRead(
  token: string,
  chatId: number,
  messageId: number,
  topicId?: number,
): Promise<void> {
  await request(`/conversations/${chatId}/read`, {
    method: 'POST',
    token,
    body: { message_id: messageId, ...(topicId ? { topic_id: topicId } : {}) },
  });
}

export type MessengerContact = {
  id: number;
  name: string;
  nickname: string | null;
  avatar_url: string | null;
};

export type ContactsResponse = {
  contacts: MessengerContact[];
  incoming_requests: Array<{ id: number; user_id: number; name: string; nickname: string | null; avatar_url: string | null; created_at: string }>;
  outgoing_requests: Array<{ id: number; user_id: number; name: string; nickname: string | null; avatar_url: string | null; created_at: string }>;
  search_results: MessengerContact[];
};

export async function getContacts(token: string, query = ''): Promise<ContactsResponse> {
  const suffix = query ? `?q=${encodeURIComponent(query)}` : '';
  return request<ContactsResponse>(`/contacts${suffix}`, { token });
}

export async function sendContactRequest(token: string, userId: number): Promise<void> {
  await request(`/contacts/${userId}/requests`, { method: 'POST', token, body: {} });
}

export async function acceptContactRequest(token: string, requestId: number): Promise<void> {
  await request(`/contacts/requests/${requestId}/accept`, { method: 'POST', token, body: {} });
}

export async function declineContactRequest(token: string, requestId: number): Promise<void> {
  await request(`/contacts/requests/${requestId}/decline`, { method: 'POST', token, body: {} });
}

export async function cancelContactRequest(token: string, requestId: number): Promise<void> {
  await request(`/contacts/requests/${requestId}`, { method: 'DELETE', token });
}

export type DevicePublicKey = {
  id: number;
  user_id: number;
  device_uuid: string;
  device_name: string;
  public_key: string;
};

export async function getDevicePublicKeys(token: string, userIds: number[]): Promise<Record<string, DevicePublicKey[]>> {
  return request<Record<string, DevicePublicKey[]>>('/users/device-public-keys', {
    method: 'POST',
    token,
    body: { user_ids: userIds },
  });
}

export async function createPersonalConversation(
  token: string,
  otherUserId: number,
  deviceId: string,
  encryptedDeviceKeys: Array<{ device_id: number; encrypted_key: string; nonce: string }>,
): Promise<number> {
  const data = await request<{ status: string; chat_id: number }>('/chats', {
    method: 'POST',
    token,
    body: {
      chat_type: 'personal',
      name: '',
      users: JSON.stringify([otherUserId]),
      sender_device_id: deviceId,
      encrypted_device_keys: encryptedDeviceKeys,
    },
  });
  return data.chat_id;
}

export async function getChatKeyRotationContext(token: string, chatId: number, deviceId: string) {
  return request<{
    status: string;
    current_epoch: number;
    rotation_required: boolean;
    devices: Array<{ id: number; user_id: number; public_key: string }>;
  }>(`/chats/${chatId}/keys/rotation-context`, {
    token,
    headers: { 'X-DAODES-DEVICE-ID': deviceId },
  });
}

export async function rotateChatKey(
  token: string,
  chatId: number,
  deviceId: string,
  expectedEpoch: number,
  encryptedDeviceKeys: Array<{ device_id: number; encrypted_key: string; nonce: string }>,
): Promise<{ status: string; current_epoch: number; message: string }> {
  return request(`/chats/${chatId}/keys/rotate`, {
    method: 'POST',
    token,
    headers: { 'X-DAODES-DEVICE-ID': deviceId },
    body: { expected_epoch: expectedEpoch, encrypted_device_keys: encryptedDeviceKeys },
  });
}

async function uploadEncryptedMultipart(
  url: string,
  token: string,
  encryptedBytes: Uint8Array,
  parameters: Record<string, string>,
  deviceId?: string,
  operation: 'attachment' | 'story' | 'channel_story' = 'attachment',
): Promise<Record<string, unknown>> {
  if (!encryptedBytes.byteLength) throw new Error('Зашифрованный файл пуст.');
  const suffix = Math.random().toString(36).slice(2, 10);
  const temporaryFile = new ExpoFile(Paths.cache, `deschat-upload-${Date.now()}-${suffix}.enc`);

  try {
    temporaryFile.create({ intermediates: true, overwrite: true });
    await temporaryFile.write(encryptedBytes);
    if (temporaryFile.size !== encryptedBytes.byteLength) {
      throw new Error('Не удалось полностью записать зашифрованный файл во временное хранилище.');
    }

    const uploadStartedAt = Date.now();
    let response: Awaited<ReturnType<typeof temporaryFile.upload>>;
    try {
      response = await temporaryFile.upload(url, {
        uploadType: UploadType.MULTIPART,
        fieldName: 'file',
        mimeType: 'application/octet-stream',
        headers: {
          Accept: 'application/json',
          Authorization: `Bearer ${token}`,
          ...(deviceId ? { 'X-DAODES-DEVICE-ID': deviceId } : {}),
        },
        parameters,
      });
    } catch (error) {
      captureApiRequestFailure('uploads', operation, 'POST', 'network', null, apiDurationBucket(Date.now() - uploadStartedAt));
      throw error;
    }
    const uploadDurationMs = Date.now() - uploadStartedAt;
    const uploadDuration = apiDurationBucket(uploadDurationMs);
    if (response.status >= 500 || response.status === 429) {
      captureApiRequestFailure('uploads', operation, 'POST', 'http', response.status, uploadDuration);
    } else if (response.status >= 200 && response.status < 300 && uploadDurationMs >= 3000) {
      captureApiRequestSlow('uploads', operation, 'POST', uploadDuration);
    }

    let data: Record<string, unknown> = {};
    try {
      data = JSON.parse(response.body) as Record<string, unknown>;
    } catch {
      // Preserve the HTTP status in the error below when the server did not return JSON.
    }

    if (response.status < 200 || response.status >= 300 || data.status !== 'success') {
      const message = typeof data.message === 'string'
        ? data.message
        : `Ошибка нативной загрузки файла: HTTP ${response.status}`;
      throw new Error(message);
    }

    return data;
  } finally {
    try {
      temporaryFile.delete();
    } catch {
      // Temporary encrypted data is best-effort cleaned up on every exit path.
    }
  }
}

export async function uploadEncryptedAttachment(
  token: string,
  chatId: number,
  file: { encryptedBytes: Uint8Array; name: string; mediaType: 'image' | 'video' | 'audio' | 'file' },
): Promise<{ status: string; upload_id: number; media_type: string; byte_size: number }> {
  const data = await uploadEncryptedMultipart(
    `${API_BASE}/conversations/${chatId}/attachments`,
    token,
    file.encryptedBytes,
    {
      media_type: file.mediaType,
      original_file_name: file.name,
      encrypted: '1',
    },
  );

  if (!Number.isInteger(data.upload_id)) {
    throw new Error('Сервер не подтвердил сохранение вложения.');
  }

  return data as { status: string; upload_id: number; media_type: string; byte_size: number };
}

export async function toggleMessageReaction(
  token: string,
  messageId: number,
  reaction: string,
): Promise<{ status: string; active: boolean; reactions: Array<{ reaction: string; count: number; mine: boolean }> }> {
  return request(`/messages/${messageId}/reactions`, {
    method: 'POST',
    token,
    body: { reaction },
  });
}

export type PollResults = {
  status: string;
  is_anonymous: boolean;
  allows_multiple: boolean;
  option_count: number;
  closed_at: string | null;
  total_voters: number;
  counts: Array<{ option_id: number; count: number }>;
  my_option_ids: number[];
};

export async function sendEncryptedPoll(
  token: string,
  chatId: number,
  message: string,
  nonce: string,
  keyEpoch: number,
  anonymous: boolean,
  allowsMultiple: boolean,
  optionCount: number,
  topicId?: number | null,
): Promise<void> {
  await request(`/conversations/${chatId}/messages`, {
    method: 'POST',
    token,
    body: {
      message,
      nonce,
      key_epoch: keyEpoch,
      message_type: 'poll',
      poll_is_anonymous: anonymous,
      poll_allows_multiple: allowsMultiple,
      poll_option_count: optionCount,
      ...(topicId ? { topic_id: topicId } : {}),    },
  });
}

export async function getPollResults(token: string, messageId: number): Promise<PollResults> {
  return request<PollResults>(`/messages/${messageId}/poll-results`, { token });
}

export async function votePoll(token: string, messageId: number, optionIds: number[]): Promise<PollResults> {
  return request<PollResults>(`/messages/${messageId}/poll-votes`, {
    method: 'POST',
    token,
    body: { option_ids: optionIds },
  });
}

export async function closePoll(token: string, messageId: number): Promise<PollResults> {
  return request<PollResults>(`/messages/${messageId}/poll-close`, {
    method: 'POST',
    token,
    body: {},
  });
}

export async function downloadEncryptedAttachment(
  token: string,
  chatId: number,
  messageId: number,
  attachmentId: number,
): Promise<Uint8Array> {
  return downloadEncryptedBytes(
    `${API_BASE}/conversations/${chatId}/messages/${messageId}/attachments/${attachmentId}`,
    token,
    undefined,
    'conversations',
    'attachments',
    status => status === 410 ? 'Одноразовое вложение уже просмотрено.' : `Файл недоступен: ${status}`,
  );
}

export async function createGroupConversation(
  token: string,
  name: string,
  userIds: number[],
  deviceId: string,
  encryptedDeviceKeys: Array<{ device_id: number; encrypted_key: string; nonce: string }>,
): Promise<number> {
  const data = await request<{ status: string; chat_id: number }>('/chats', {
    method: 'POST',
    token,
    body: {
      chat_type: 'group',
      name,
      users: JSON.stringify(userIds),
      sender_device_id: deviceId,
      encrypted_device_keys: encryptedDeviceKeys,
    },
  });
  return data.chat_id;
}

export async function createChannelConversation(
  token: string,
  name: string,
  userIds: number[],
  deviceId: string,
  encryptedDeviceKeys: Array<{ device_id: number; encrypted_key: string; nonce: string }>,
): Promise<number> {
  const data = await request<{ status: string; chat_id: number }>('/chats', {
    method: 'POST',
    token,
    body: {
      chat_type: 'channel',
      name,
      users: JSON.stringify(userIds),
      sender_device_id: deviceId,
      encrypted_device_keys: encryptedDeviceKeys,
    },
  });
  return data.chat_id;
}

export type ChatMentionUser = { id: number; name: string; nickname: string | null };
export type ChatCall = {
  id: number; chat_id: number; caller_id: number; callee_id: number;
  call_type: 'audio' | 'video'; status: 'ringing' | 'accepted' | 'rejected' | 'ended' | 'missed';
  is_caller: boolean; created_at: string;
};

export async function addChatParticipant(token: string, chatId: number, userId: number, deviceId: string, encryptedDeviceKeys: Array<{ device_id: number; encrypted_key: string; nonce: string }>): Promise<void> {
  await request('/chats/' + chatId + '/participants', {
    method: 'POST', token, headers: { 'X-DAODES-DEVICE-ID': deviceId },
    body: { user_id: userId, encrypted_device_keys: encryptedDeviceKeys },
  });
}
export async function removeChatParticipant(token: string, chatId: number, userId: number): Promise<void> {
  await request('/chats/' + chatId + '/participants/' + userId, { method: 'DELETE', token });
}
export async function updateChatParticipantRole(token: string, chatId: number, userId: number, role: 'admin' | 'moderator' | 'member'): Promise<void> {
  await request('/chats/' + chatId + '/participants/' + userId + '/role', { method: 'PATCH', token, body: { role } });
}
export async function updateChatMute(token: string, chatId: number, duration: number | null): Promise<string | null> {
  const data = await request<{ muted_until: string | null }>('/chats/' + chatId + '/mute', { method: 'POST', token, body: { duration } });
  return data.muted_until;
}
export async function getChatMentionUsers(token: string, chatId: number): Promise<ChatMentionUser[]> {
  return request<ChatMentionUser[]>('/chats/' + chatId + '/mention-users', { token });
}
export async function updateChatModerationSettings(token: string, chatId: number, settings: { allow_copy_messages: boolean; allow_forward_messages: boolean }): Promise<void> {
  await request('/chats/' + chatId + '/moderation-settings', { method: 'PUT', token, body: settings });
}
export async function updateChannelSettings(token: string, chatId: number, settings: { allow_admin_photo: boolean; allow_moderator_photo: boolean; allow_admin_stories: boolean; allow_moderator_stories: boolean }): Promise<void> {
  await request('/chats/' + chatId + '/channel-settings', { method: 'PUT', token, body: settings });
}
export async function blockContact(token: string, userId: number): Promise<void> {
  await request('/contacts/' + userId + '/block', { method: 'POST', token, body: {} });
}
export async function unblockContact(token: string, userId: number): Promise<void> {
  await request('/contacts/' + userId + '/block', { method: 'DELETE', token });
}
export async function getChatCallIceServers(token: string, chatId: number): Promise<{ ice_servers: Array<{ urls: string | string[]; username?: string; credential?: string }>; turn_enabled: boolean }> {
  return request('/chats/' + chatId + '/calls/ice-servers', { token });
}
export async function getActiveChatCall(token: string, chatId: number): Promise<{ call: ChatCall | null }> {
  return request('/chats/' + chatId + '/calls/active', { token });
}

export async function getActiveMessengerCall(token: string): Promise<{ call: ChatCall | null }> {
  return request('/calls/active', { token });
}
export async function startChatCall(token: string, chatId: number, callType: 'audio' | 'video', encryptedOffer: string): Promise<{ status: string; call: ChatCall }> {
  return request('/chats/' + chatId + '/calls', { method: 'POST', token, body: { call_type: callType, encrypted_offer: encryptedOffer } });
}
export async function getChatCallSignals(token: string, callId: number, afterId = 0): Promise<{ status: string; signals: Array<{ id: number; sender_id: number; signal_type: string; encrypted_payload: string | null }> }> {
  return request('/calls/' + callId + '/signals?after_id=' + afterId, { token });
}
export async function sendChatCallSignal(token: string, callId: number, signalType: 'answer' | 'ice' | 'reject' | 'end', encryptedPayload?: string): Promise<void> {
  await request('/calls/' + callId + '/signals', { method: 'POST', token, body: { signal_type: signalType, encrypted_payload: encryptedPayload ?? null } });
}
export async function shareStoryKeyToDevice(token: string, sourceDeviceId: string, storyId: number, targetDeviceId: string, encryptedKey: string, nonce: string): Promise<void> {
  await request('/stories/' + storyId + '/keys/share', {
    method: 'POST', token, headers: { 'X-DAODES-DEVICE-ID': sourceDeviceId },
    body: { recipient_device_uuid: targetDeviceId, encrypted_key: encryptedKey, nonce },
  });
}
export async function shareChannelStoryKeyToDevice(token: string, sourceDeviceId: string, chatId: number, storyId: number, targetDeviceId: string, encryptedKey: string, nonce: string): Promise<void> {
  await request('/chats/' + chatId + '/stories/' + storyId + '/keys/share', {
    method: 'POST', token, headers: { 'X-DAODES-DEVICE-ID': sourceDeviceId },
    body: { recipient_device_uuid: targetDeviceId, encrypted_key: encryptedKey, nonce },
  });
}

export async function transcribeVoiceMessage(
  token: string,
  messageId: number,
  fileUri: string,
  fileName: string,
  mimeType: string,
): Promise<string> {
  const localAudioFile = new ExpoFile(fileUri);
  if (!localAudioFile.exists || !localAudioFile.size) {
    throw new Error('Локальный аудиофайл для распознавания не найден.');
  }

  const transcriptionStartedAt = Date.now();
  let response: Awaited<ReturnType<typeof localAudioFile.upload>>;
  try {
    response = await localAudioFile.upload(
      `${API_BASE}/messages/${messageId}/transcribe`,
      {
        uploadType: UploadType.MULTIPART,
        fieldName: 'audio',
        mimeType,
        headers: {
          Accept: 'application/json',
          Authorization: `Bearer ${token}`,
        },
        parameters: { file_name: fileName },
      },
    );
  } catch (error) {
    captureApiRequestFailure('messages', 'transcribe', 'POST', 'network', null, apiDurationBucket(Date.now() - transcriptionStartedAt));
    throw error;
  }
  const transcriptionDurationMs = Date.now() - transcriptionStartedAt;
  const transcriptionDuration = apiDurationBucket(transcriptionDurationMs);
  if (response.status >= 500 || response.status === 429) {
    captureApiRequestFailure('messages', 'transcribe', 'POST', 'http', response.status, transcriptionDuration);
  } else if (response.status >= 200 && response.status < 300 && transcriptionDurationMs >= 3000) {
    captureApiRequestSlow('messages', 'transcribe', 'POST', transcriptionDuration);
  }

  let data: Record<string, unknown> = {};
  try {
    data = JSON.parse(response.body) as Record<string, unknown>;
  } catch {
    // Preserve the HTTP status in the error below.
  }
  if (response.status < 200 || response.status >= 300 || data.status !== 'success') {
    throw new Error(typeof data.message === 'string' ? data.message : `Не удалось распознать голосовое сообщение: HTTP ${response.status}`);
  }
  return String(data.text || '').trim();
}

export async function getStoryViews(token: string, storyId: number): Promise<Array<{ id: number; name: string; avatar_url: string | null; viewed_at: string }>> {
  return request('/stories/' + storyId + '/views', { token });
}
export async function deleteStory(token: string, storyId: number): Promise<void> {
  await request('/stories/' + storyId, { method: 'DELETE', token });
}
export async function getChannelStoryViews(token: string, chatId: number, storyId: number): Promise<Array<{ id: number; name: string; viewed_at: string }>> {
  return request('/chats/' + chatId + '/stories/' + storyId + '/views', { token });
}
export async function deleteChannelStory(token: string, chatId: number, storyId: number): Promise<void> {
  await request('/chats/' + chatId + '/stories/' + storyId, { method: 'DELETE', token });
}
export async function updateScheduledMessage(token: string, chatId: number, scheduledId: number, payload: { message: string; nonce: string; key_epoch: number; scheduled_for: string }): Promise<void> {
  await request('/chats/' + chatId + '/scheduled-messages/' + scheduledId, { method: 'PATCH', token, body: payload });
}
export async function reorderPinnedMessages(token: string, chatId: number, messageIds: number[]): Promise<void> {
  await request('/conversations/' + chatId + '/pinned-messages/order', { method: 'PATCH', token, body: { message_ids: messageIds } });
}

export async function revokeDevice(
  token: string,
  deviceDbId: number,
  payload: { challenge_id: string; public_key: string; challenge_response: string },
): Promise<{ status: string; deleted_envelopes: number; affected_chat_count: number; message: string }> {
  return request(`/devices/${deviceDbId}`, {
    method: 'DELETE',
    token,
    body: payload,
  });
}

export async function getShareableChats(token: string, deviceId: string): Promise<Array<{ id: number; name: string; current_epoch: number }>> {
  const data = await request<{ chats: Array<{ id: number; name: string; current_epoch: number }> }>('/devices/shareable-chats', {
    token,
    headers: { 'X-DAODES-DEVICE-ID': deviceId },
  });
  return data.chats;
}

export async function shareDeviceChatKeys(
  token: string,
  sourceDeviceId: string,
  targetDeviceDbId: number,
  chatId: number,
  encryptedDeviceKeys: Array<{ key_epoch: number; encrypted_key: string; nonce: string }>,
): Promise<void> {
  await request(`/devices/${targetDeviceDbId}/chat-keys`, {
    method: 'POST',
    token,
    headers: { 'X-DAODES-DEVICE-ID': sourceDeviceId },
    body: { chat_id: chatId, encrypted_device_keys: encryptedDeviceKeys },
  });
}

export type ScheduledMessage = {
  id: number;
  encrypted_message: string;
  nonce: string;
  key_epoch: number;
  scheduled_for: string;
  status: 'pending' | 'failed';
  last_error: string | null;
};

export async function getScheduledMessages(token: string, chatId: number): Promise<ScheduledMessage[]> {
  return request<ScheduledMessage[]>(`/chats/${chatId}/scheduled-messages`, { token });
}

export async function scheduleEncryptedMessage(
  token: string,
  chatId: number,
  encryptedMessage: string,
  nonce: string,
  keyEpoch: number,
  scheduledFor: string,
): Promise<void> {
  await request(`/chats/${chatId}/scheduled-messages`, {
    method: 'POST',
    token,
    body: {
      encrypted_message: encryptedMessage,
      nonce,
      key_epoch: keyEpoch,
      scheduled_for: scheduledFor,
    },
  });
}

export async function deleteScheduledMessage(token: string, chatId: number, scheduledMessageId: number): Promise<void> {
  await request(`/chats/${chatId}/scheduled-messages/${scheduledMessageId}`, {
    method: 'DELETE',
    token,
  });
}

export type PinnedMessage = {
  message_id: number;
  topic_id: number | null;
  sender_name: string;
  pinned_by: number;
  position: number;
  pinned_at: string;
  can_unpin: boolean;
};

export async function getPinnedMessages(token: string, chatId: number): Promise<PinnedMessage[]> {
  return request<PinnedMessage[]>(`/conversations/${chatId}/pinned-messages`, { token });
}

export async function pinMessage(token: string, messageId: number): Promise<void> {
  await request(`/messages/${messageId}/pin`, { method: 'POST', token, body: {} });
}

export async function unpinMessage(token: string, messageId: number): Promise<void> {
  await request(`/messages/${messageId}/pin`, { method: 'DELETE', token });
}

export type MessengerNotification = {
  id: number;
  message_id: number | null;
  chat_id: number | null;
  chat_name: string | null;
  sender_name: string | null;
  created_at: string;
};

export async function getNotifications(token: string): Promise<{ unread_count: number; notifications: MessengerNotification[] }> {
  return request('/notifications', { token });
}

export async function markNotificationRead(token: string, notificationId: number): Promise<void> {
  await request(`/notifications/${notificationId}/mark-as-read`, {
    method: 'POST',
    token,
    body: {},
  });
}

export type MessengerStory = {
  id: number;
  user_id: number;
  direct_chat_id: number | null;
  author_name: string;
  avatar_url: string | null;
  media_type: 'image' | 'video';
  mime_type: string;
  file_nonce: string;
  created_at: string;
  expires_at: string;
  viewed: boolean;
  my_reaction: string | null;
  is_own: boolean;
  publisher_name?: string;
  is_channel?: boolean;
  can_manage?: boolean;
};

export async function getStories(token: string, deviceId: string): Promise<MessengerStory[]> {
  return request<MessengerStory[]>('/stories', {
    token,
    headers: { 'X-DAODES-DEVICE-ID': deviceId },
  });
}

export async function getStoryKey(token: string, deviceId: string, storyId: number) {
  return request<{
    encrypted_key: string;
    nonce: string;
    sender_public_key: string;
    file_nonce: string;
    mime_type: string;
    media_type: string;
  }>(`/stories/${storyId}/key`, {
    token,
    headers: { 'X-DAODES-DEVICE-ID': deviceId },
  });
}

export async function downloadEncryptedStoryMedia(token: string, deviceId: string, storyId: number): Promise<Uint8Array> {
  return downloadEncryptedBytes(
    `${API_BASE}/stories/${storyId}/media`,
    token,
    deviceId,
    'stories',
    'media',
    status => `История недоступна: ${status}`,
  );
}

export async function markStoryViewed(token: string, deviceId: string, storyId: number): Promise<void> {
  await request(`/stories/${storyId}/view`, {
    method: 'POST',
    token,
    headers: { 'X-DAODES-DEVICE-ID': deviceId },
    body: {},
  });
}

export async function reactToStory(token: string, deviceId: string, storyId: number, reaction: string): Promise<void> {
  await request(`/stories/${storyId}/reactions`, {
    method: 'POST',
    token,
    headers: { 'X-DAODES-DEVICE-ID': deviceId },
    body: { reaction },
  });
}

export type StoryRecipientDevice = {
  user_id: number;
  device_id: string;
  public_key: string;
  name: string;
  avatar_url: string | null;
  is_self: boolean;
};

export async function getStoryRecipientDevices(token: string, deviceId: string): Promise<StoryRecipientDevice[]> {
  return request<StoryRecipientDevice[]>('/stories/contacts', {
    token,
    headers: { 'X-DAODES-DEVICE-ID': deviceId },
  });
}

export async function uploadEncryptedStory(
  token: string,
  deviceId: string,
  file: {
    encryptedBytes: Uint8Array;
    fileName: string;
    mediaType: 'image' | 'video';
    mimeType: string;
    fileNonce: string;
    expiresHours: 24 | 48;
    keys: Array<{ device_id: string; encrypted_key: string; nonce: string }>;
  },
): Promise<{ status: string; story_id: number }> {
  const maxEncryptedStoryBytes = 50 * 1024 * 1024;
  if (file.encryptedBytes.byteLength > maxEncryptedStoryBytes) {
    throw new Error('История после шифрования превышает лимит 50 МБ. Выберите файл меньшего размера.');
  }
  if (!file.keys.length) {
    throw new Error('Нет активных устройств получателей с Seed v2. История не опубликована.');
  }

  const parameters: Record<string, string> = {
    media_type: file.mediaType,
    mime_type: file.mimeType,
    file_nonce: file.fileNonce,
    encrypted: '1',
    expires_hours: String(file.expiresHours),
  };
  file.keys.forEach((key, index) => {
    parameters[`keys[${index}][device_id]`] = key.device_id;
    parameters[`keys[${index}][encrypted_key]`] = key.encrypted_key;
    parameters[`keys[${index}][nonce]`] = key.nonce;
  });

  const data = await uploadEncryptedMultipart(
    `${API_BASE}/stories`,
    token,
    file.encryptedBytes,
    parameters,
    deviceId,
    'story',
  );

  if (!Number.isInteger(data.story_id)) {
    throw new Error('Сервер не подтвердил публикацию истории.');
  }

  return data as { status: string; story_id: number };
}

export type MessengerMeeting = {
  id: number;
  chat_id: number;
  organizer_id: number;
  encrypted_title: string;
  title_nonce: string;
  encrypted_description: string | null;
  description_nonce: string | null;
  starts_at: string;
  duration_minutes: number;
  status: 'scheduled' | 'completed' | 'cancelled';
  response: 'accepted' | 'pending' | 'maybe' | 'declined';
  response_counts: { accepted: number; maybe: number; declined: number };
};

export async function getMeetings(token: string, chatId: number): Promise<MessengerMeeting[]> {
  return request<MessengerMeeting[]>(`/chats/${chatId}/meetings`, { token });
}

export async function createMeeting(
  token: string,
  chatId: number,
  payload: {
    encrypted_title: string;
    title_nonce: string;
    starts_at: string;
    duration_minutes: number;
  },
): Promise<{ status: string; meeting_id: number }> {
  return request(`/chats/${chatId}/meetings`, {
    method: 'POST',
    token,
    body: payload,
  });
}

export async function respondToMeeting(
  token: string,
  meetingId: number,
  response: 'accepted' | 'maybe' | 'declined',
): Promise<void> {
  await request(`/meetings/${meetingId}/response`, {
    method: 'POST',
    token,
    body: { response },
  });
}

export async function deleteMeeting(token: string, meetingId: number): Promise<void> {
  await request(`/meetings/${meetingId}`, { method: 'DELETE', token });
}

export async function getLiveKitMeetingToken(
  token: string,
  meetingId: number,
): Promise<{ server_url: string; token: string; room: string; identity: string; expires_at: string; e2ee_required: boolean }> {
  return request(`/meetings/${meetingId}/livekit-token`, {
    method: 'POST',
    token,
    body: {},
  });
}

export type ChatFolder = {
  id: number;
  name: string;
  position: number;
  chats_count: number;
};

export async function getChatFolders(token: string): Promise<ChatFolder[]> {
  return request<ChatFolder[]>('/chat-folders', { token });
}

export async function setChatFavorite(token: string, chatId: number, isFavorite: boolean): Promise<void> {
  await request(`/chats/${chatId}/favorite`, {
    method: 'PATCH',
    token,
    body: { is_favorite: isFavorite },
  });
}

export async function moveChatToFolder(token: string, chatId: number, folderId: number | null): Promise<void> {
  await request(`/chats/${chatId}/folder`, {
    method: 'PATCH',
    token,
    body: { folder_id: folderId },
  });
}

export async function createChatFolder(token: string, name: string): Promise<ChatFolder> {
  const data = await request<{ status: string; folder: ChatFolder }>('/chat-folders', {
    method: 'POST',
    token,
    body: { name },
  });
  return data.folder;
}

export async function renameChatFolder(token: string, folderId: number, name: string): Promise<void> {
  await request(`/chat-folders/${folderId}`, {
    method: 'PATCH',
    token,
    body: { name },
  });
}

export async function deleteChatFolder(token: string, folderId: number): Promise<void> {
  await request(`/chat-folders/${folderId}`, { method: 'DELETE', token });
}

export async function updateEncryptedMessage(
  token: string,
  messageId: number,
  message: string,
  nonce: string,
  keyEpoch: number,
): Promise<void> {
  await request(`/messages/${messageId}`, {
    method: 'PATCH',
    token,
    body: { message, nonce, key_epoch: keyEpoch },
  });
}

export async function deleteMessage(token: string, messageId: number): Promise<void> {
  await request(`/messages/${messageId}`, { method: 'DELETE', token });
}

export async function getChannelStories(token: string, deviceId: string, chatId: number): Promise<MessengerStory[]> {
  return request<MessengerStory[]>(`/chats/${chatId}/stories`, {
    token,
    headers: { 'X-DAODES-DEVICE-ID': deviceId },
  });
}

export async function getChannelStoryRecipientDevices(token: string, deviceId: string, chatId: number): Promise<StoryRecipientDevice[]> {
  return request<StoryRecipientDevice[]>(`/chats/${chatId}/stories/contacts`, {
    token,
    headers: { 'X-DAODES-DEVICE-ID': deviceId },
  });
}

export async function getChannelStoryKey(token: string, deviceId: string, chatId: number, storyId: number) {
  return request<{
    encrypted_key: string;
    nonce: string;
    sender_public_key: string;
    file_nonce: string;
    mime_type: string;
    media_type: string;
  }>(`/chats/${chatId}/stories/${storyId}/key`, {
    token,
    headers: { 'X-DAODES-DEVICE-ID': deviceId },
  });
}

export async function downloadEncryptedChannelStoryMedia(token: string, deviceId: string, chatId: number, storyId: number): Promise<Uint8Array> {
  return downloadEncryptedBytes(
    `${API_BASE}/chats/${chatId}/stories/${storyId}/media`,
    token,
    deviceId,
    'chats',
    'media',
    status => `История канала недоступна: ${status}`,
  );
}

export async function markChannelStoryViewed(token: string, deviceId: string, chatId: number, storyId: number): Promise<void> {
  await request(`/chats/${chatId}/stories/${storyId}/view`, {
    method: 'POST',
    token,
    headers: { 'X-DAODES-DEVICE-ID': deviceId },
    body: {},
  });
}

export async function reactToChannelStory(token: string, deviceId: string, chatId: number, storyId: number, reaction: string): Promise<void> {
  await request(`/chats/${chatId}/stories/${storyId}/reactions`, {
    method: 'POST',
    token,
    headers: { 'X-DAODES-DEVICE-ID': deviceId },
    body: { reaction },
  });
}

export async function uploadEncryptedChannelStory(
  token: string,
  deviceId: string,
  chatId: number,
  file: {
    encryptedBytes: Uint8Array;
    fileName: string;
    mediaType: 'image' | 'video';
    mimeType: string;
    fileNonce: string;
    expiresHours: 24 | 48;
    keys: Array<{ device_id: string; encrypted_key: string; nonce: string }>;
  },
): Promise<{ status: string; story_id: number }> {
  if (file.encryptedBytes.byteLength > 50 * 1024 * 1024) {
    throw new Error('История канала после шифрования превышает лимит 50 МБ.');
  }
  if (!file.keys.length) {
    throw new Error('Нет активных Seed v2 устройств участников канала.');
  }

  const parameters: Record<string, string> = {
    media_type: file.mediaType,
    mime_type: file.mimeType,
    file_nonce: file.fileNonce,
    encrypted: '1',
    expires_hours: String(file.expiresHours),
  };
  file.keys.forEach((key, index) => {
    parameters[`keys[${index}][device_id]`] = key.device_id;
    parameters[`keys[${index}][encrypted_key]`] = key.encrypted_key;
    parameters[`keys[${index}][nonce]`] = key.nonce;
  });

  const data = await uploadEncryptedMultipart(
    `${API_BASE}/chats/${chatId}/stories`,
    token,
    file.encryptedBytes,
    parameters,
    deviceId,
    'channel_story',
  );

  if (!Number.isInteger(data.story_id)) {
    throw new Error('Сервер не подтвердил публикацию истории канала.');
  }

  return data as { status: string; story_id: number };
}

export async function createSavedMessages(
  token: string,
  deviceId: string,
  encryptedDeviceKeys: Array<{ device_id: number; encrypted_key: string; nonce: string }>,
): Promise<{ status: string; redirect_url: string }> {
  return request('/chats/saved', {
    method: 'POST',
    token,
    headers: { 'X-DAODES-DEVICE-ID': deviceId },
    body: { encrypted_device_keys: encryptedDeviceKeys },
  });
}

export async function reportMessage(
  token: string,
  chatId: number,
  messageId: number,
  messageText: string,
  reason: 'spam' | 'abuse' | 'harassment' | 'scam' | 'inappropriate' | 'other',
): Promise<void> {
  await request(`/chats/${chatId}/messages/${messageId}/reports`, {
    method: 'POST',
    token,
    body: { message_text: messageText, reason },
  });
}

export type ModerationReport = {
  id: number;
  message_id: number;
  message_author_name: string;
  message_text: string;
  reason: string;
  status: 'new' | 'reviewing' | 'resolved' | 'rejected';
  created_at: string;
  handled_at: string | null;
  reporter_name: string;
  handler_name: string | null;
};

export async function getModerationReports(token: string, chatId: number): Promise<ModerationReport[]> {
  const data = await request<{ status: string; reports: ModerationReport[] }>(`/chats/${chatId}/moderation`, { token });
  return data.reports;
}

export async function updateModerationReport(
  token: string,
  chatId: number,
  reportId: number,
  status: 'reviewing' | 'resolved' | 'rejected',
): Promise<void> {
  await request(`/chats/${chatId}/moderation/reports/${reportId}`, {
    method: 'PATCH',
    token,
    body: { status },
  });
}

export type ChatTopic = { id: number; name: string; created_at: string };

export async function createChatTopic(token: string, chatId: number, name: string): Promise<ChatTopic> {
  const data = await request<{ status: string; topic: ChatTopic }>(`/chats/${chatId}/topics`, {
    method: 'POST',
    token,
    body: { name },
  });
  return data.topic;
}

export type MessengerRealtimeConfig = {
  key: string | null;
  host: string;
  port: number;
  scheme: 'http' | 'https';
  auth_endpoint: string;
};

export async function getRealtimeConfig(token: string): Promise<MessengerRealtimeConfig> {
  const config = await request<MessengerRealtimeConfig>('/realtime/config', { token });
  return { ...config, auth_endpoint: `${API_BASE}/broadcasting/auth` };
}

export type DeviceRecoveryChatStatus = {
  chat_id: number;
  chat_name: string | null;
  current_epoch: number;
  rotation_required: boolean;
  current_device_has_key: boolean;
  active_devices_with_current_key: number;
  legacy_account_key_available: boolean;
  recoverable_from_registered_device: boolean;
  recoverable_from_legacy_key: boolean;
};

export type DeviceRecoveryStatus = {
  status: string;
  current_device_registered: boolean;
  active_device_count: number;
  chat_count: number;
  recoverable_chat_count: number;
  chats: DeviceRecoveryChatStatus[];
};

export async function getDeviceRecoveryStatus(token: string, deviceId: string): Promise<DeviceRecoveryStatus> {
  return request<DeviceRecoveryStatus>('/devices/recovery-status', {
    token,
    headers: { 'X-DAODES-DEVICE-ID': deviceId },
  });
}
