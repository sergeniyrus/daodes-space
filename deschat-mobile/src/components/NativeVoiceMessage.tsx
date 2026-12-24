import React, { useEffect, useState } from 'react';
import { Pressable, Text, View } from 'react-native';
import { useAudioPlayer, useAudioPlayerStatus } from 'expo-audio';
import * as FileSystem from 'expo-file-system/legacy';
import nacl from 'tweetnacl';
import { downloadEncryptedAttachment } from '../api';
import { decodeBase64, encodeBase64 } from '../crypto';

export default function NativeVoiceMessage({
  token,
  chatId,
  messageId,
  attachmentId,
  audioNonce,
  mimeType,
  duration,
  chatKey,
}: {
  token: string;
  chatId: number;
  messageId: number;
  attachmentId: number;
  audioNonce: string;
  mimeType: string;
  duration: number;
  chatKey: Uint8Array;
}) {
  const [sourceUri, setSourceUri] = useState<string | null>(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');
  const player = useAudioPlayer(sourceUri);
  const status = useAudioPlayerStatus(player);

  useEffect(() => {
    return () => {
      if (sourceUri) void FileSystem.deleteAsync(sourceUri, { idempotent: true }).catch(() => {});
    };
  }, [sourceUri]);

  useEffect(() => {
    if (sourceUri) player.play();
  }, [sourceUri, player]);

  const play = async () => {
    if (loading) return;
    setError('');
    if (sourceUri) {
      if (status.playing) {
        player.pause();
      } else {
        if (status.duration > 0 && status.currentTime >= status.duration) player.seekTo(0);
        player.play();
      }
      return;
    }

    setLoading(true);
    let encrypted: Uint8Array | null = null;
    let plaintext: Uint8Array | null = null;
    try {
      encrypted = await downloadEncryptedAttachment(token, chatId, messageId, attachmentId);
      plaintext = nacl.secretbox.open(encrypted, decodeBase64(audioNonce), chatKey);
      encrypted.fill(0);
      encrypted = null;
      if (!plaintext) throw new Error('Не удалось расшифровать голосовое сообщение.');
      if (!FileSystem.cacheDirectory) throw new Error('Недоступно временное хранилище аудио.');
      const extension = mimeType.toLowerCase().includes('webm') ? 'webm' : 'm4a';
      const uri = `${FileSystem.cacheDirectory}deschat-plaintext-voice-${messageId}-${Date.now()}.${extension}`;
      await FileSystem.writeAsStringAsync(uri, encodeBase64(plaintext), {
        encoding: FileSystem.EncodingType.Base64,
      });
      plaintext.fill(0);
      plaintext = null;
      setSourceUri(uri);
    } catch (exception) {
      encrypted?.fill(0);
      plaintext?.fill(0);
      setError(exception instanceof Error ? exception.message : 'Не удалось воспроизвести голосовое сообщение.');
    } finally {
      setLoading(false);
    }
  };

  const seconds = Math.max(0, Math.round(duration));
  const durationLabel = `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;

  return (
    <View style={{ gap: 6, paddingVertical: 4 }}>
      <Pressable
        onPress={() => { void play(); }}
        disabled={loading}
        style={{ alignSelf: 'flex-start', borderWidth: 1, borderColor: '#42D6C5', borderRadius: 12, paddingHorizontal: 12, paddingVertical: 9 }}
        accessibilityRole="button"
        accessibilityLabel={status.playing ? 'Приостановить голосовое сообщение' : 'Прослушать голосовое сообщение'}
      >
        <Text style={{ color: '#42D6C5', fontWeight: '700' }}>
          {loading ? 'Загрузка…' : status.playing ? 'Ⅱ Пауза' : sourceUri ? '↻ Повторить' : '▶ Голосовое сообщение'} · {durationLabel}
        </Text>
      </Pressable>
      {error ? <Text style={{ color: '#FF7777', fontSize: 12 }}>{error}</Text> : null}
    </View>
  );
}
