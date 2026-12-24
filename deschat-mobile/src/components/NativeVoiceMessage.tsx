import React, { useEffect, useState } from 'react';
import { Pressable, Text, View } from 'react-native';
import { useAudioPlayer, useAudioPlayerStatus } from 'expo-audio';
import * as FileSystem from 'expo-file-system/legacy';
import nacl from 'tweetnacl';
import { downloadEncryptedAttachment, transcribeVoiceMessage } from '../api';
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
  const [playWhenReady, setPlayWhenReady] = useState(false);
  const [loading, setLoading] = useState(false);
  const [transcribing, setTranscribing] = useState(false);
  const [transcript, setTranscript] = useState('');
  const [transcriptVisible, setTranscriptVisible] = useState(false);
  const [error, setError] = useState('');
  const player = useAudioPlayer(sourceUri);
  const status = useAudioPlayerStatus(player);

  useEffect(() => {
    if (sourceUri && playWhenReady) {
      player.play();
      setPlayWhenReady(false);
    }
  }, [sourceUri, playWhenReady, player]);

  useEffect(() => {
    return () => {
      if (sourceUri) void FileSystem.deleteAsync(sourceUri, { idempotent: true }).catch(() => {});
    };
  }, [sourceUri]);

  const prepareAudioFile = async (): Promise<string> => {
    if (sourceUri) return sourceUri;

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
      return uri;
    } catch (exception) {
      encrypted?.fill(0);
      plaintext?.fill(0);
      throw exception;
    }
  };

  const play = async () => {
    if (loading || transcribing) return;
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
    try {
      await prepareAudioFile();
      setPlayWhenReady(true);
    } catch (exception) {
      setError(exception instanceof Error ? exception.message : 'Не удалось воспроизвести голосовое сообщение.');
    } finally {
      setLoading(false);
    }
  };

  const transcribe = async () => {
    if (transcribing || loading) return;
    if (transcript) {
      setTranscriptVisible(value => !value);
      return;
    }

    setTranscribing(true);
    setError('');
    try {
      const uri = await prepareAudioFile();
      const extension = mimeType.toLowerCase().includes('webm') ? 'webm' : 'm4a';
      const text = await transcribeVoiceMessage(token, messageId, uri, `voice-${messageId}.${extension}`, mimeType || 'audio/mp4');
      if (!text) throw new Error('В аудиозаписи не удалось распознать речь.');
      setTranscript(text);
      setTranscriptVisible(true);
    } catch (exception) {
      setError(exception instanceof Error ? exception.message : 'Не удалось распознать голосовое сообщение.');
    } finally {
      setTranscribing(false);
    }
  };

  const seconds = Math.max(0, Math.round(duration));
  const durationLabel = `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;

  return (
    <View style={{ gap: 6, paddingVertical: 4 }}>
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
        <Pressable
          onPress={() => { void play(); }}
          disabled={loading || transcribing}
          style={{ flex: 1, minWidth: 0, borderWidth: 1, borderColor: '#42D6C5', borderRadius: 12, paddingHorizontal: 12, paddingVertical: 9 }}
          accessibilityRole="button"
          accessibilityLabel={status.playing ? 'Приостановить голосовое сообщение' : 'Прослушать голосовое сообщение'}
        >
          <Text style={{ color: '#42D6C5', fontWeight: '700' }}>
            {loading ? 'Загрузка…' : status.playing ? 'Ⅱ Пауза' : sourceUri ? '↻ Повторить' : '▶ Голосовое'} · {durationLabel}
          </Text>
        </Pressable>
        <Pressable
          onPress={() => { void transcribe(); }}
          disabled={loading || transcribing}
          style={{ width: 42, height: 40, alignItems: 'center', justifyContent: 'center', borderWidth: 1, borderColor: '#7D89A8', borderRadius: 12, paddingHorizontal: 5, paddingVertical: 7 }}
          accessibilityRole="button"
          accessibilityLabel={transcriptVisible ? 'Скрыть расшифровку' : 'Преобразовать голосовое сообщение в текст'}
        >
          <Text style={{ color: '#AAB5D0', fontWeight: '600' }}>
            {transcribing ? '…' : transcriptVisible ? 'Aa−' : transcript ? 'Aa✓' : 'Aa'}
          </Text>
        </Pressable>
      </View>
      {transcriptVisible && transcript ? <Text style={{ color: '#E8ECF5', lineHeight: 20 }}>{transcript}</Text> : null}
      {error ? <Text style={{ color: '#FF7777', fontSize: 12 }}>{error}</Text> : null}
    </View>
  );
}
