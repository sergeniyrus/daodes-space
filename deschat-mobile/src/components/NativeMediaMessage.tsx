import React, { useEffect, useState } from 'react';
import { Image, Platform, Pressable, StyleSheet, Text, View } from 'react-native';
import { VideoView, useVideoPlayer } from 'expo-video';
import * as FileSystem from 'expo-file-system/legacy';
import * as Sharing from 'expo-sharing';
import { downloadEncryptedAttachment } from '../api';
import { decryptAttachmentBytes, encodeBase64 } from '../crypto';

type Props = {
  token: string;
  chatId: number;
  messageId: number;
  attachmentId: number;
  fileNonce: string;
  fileName: string;
  mediaType: string;
  mimeType: string;
  chatKey: Uint8Array;
  videoNote?: boolean;
};

function InlineVideo({ uri, videoNote }: { uri: string; videoNote: boolean }) {
  const [playing, setPlaying] = useState(false);
  const player = useVideoPlayer(uri, instance => {
    instance.loop = false;
    instance.muted = false;
  });
  const togglePlayback = () => {
    if (playing) {
      player.pause();
      setPlaying(false);
    } else {
      player.play();
      setPlaying(true);
    }
  };
  return (
    <View style={videoNote ? styles.videoNoteFrame : styles.videoFrame}>
      <VideoView
        player={player}
        style={styles.video}
        contentFit={videoNote ? 'cover' : 'contain'}
        surfaceType={Platform.OS === 'android' && videoNote ? 'textureView' : 'surfaceView'}
        nativeControls={!videoNote}
      />
      {videoNote ? (
        <Pressable style={styles.videoNotePlayback} onPress={togglePlayback} accessibilityRole="button" accessibilityLabel={playing ? 'Приостановить видеосообщение' : 'Воспроизвести видеосообщение'}>
          <Text style={styles.videoNotePlaybackText}>{playing ? 'Ⅱ' : '▶'}</Text>
        </Pressable>
      ) : null}
    </View>
  );
}

export default function NativeMediaMessage({
  token, chatId, messageId, attachmentId, fileNonce, fileName, mediaType, mimeType, chatKey, videoNote = false,
}: Props) {
  const [uri, setUri] = useState<string | null>(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');

  useEffect(() => {
    return () => {
      if (uri) void FileSystem.deleteAsync(uri, { idempotent: true }).catch(() => undefined);
    };
  }, [uri]);

  const open = async () => {
    if (loading) return;
    if (uri) {
      if (mediaType !== 'image' && mediaType !== 'video') {
        if (await Sharing.isAvailableAsync()) await Sharing.shareAsync(uri, { mimeType, dialogTitle: fileName });
      }
      return;
    }

    setLoading(true);
    setError('');
    let encrypted: Uint8Array | null = null;
    let plaintext: Uint8Array | null = null;
    let createdUri: string | null = null;
    try {
      encrypted = await downloadEncryptedAttachment(token, chatId, messageId, attachmentId);
      plaintext = decryptAttachmentBytes(encrypted, fileNonce, chatKey);
      encrypted.fill(0);
      encrypted = null;
      if (!FileSystem.cacheDirectory) throw new Error('Недоступно временное хранилище файлов.');
      const safeName = fileName.replace(/[^a-zA-Z0-9._-]/g, '_').slice(0, 80) || 'attachment';
      const extension = safeName.includes('.') ? safeName.split('.').pop() : (mediaType === 'image' ? 'jpg' : mediaType === 'video' ? 'mp4' : 'bin');
      createdUri = `${FileSystem.cacheDirectory}deschat-plaintext-media-${messageId}-${Date.now()}.${extension}`;
      await FileSystem.writeAsStringAsync(createdUri, encodeBase64(plaintext), { encoding: FileSystem.EncodingType.Base64 });
      plaintext.fill(0);
      plaintext = null;

      if (mediaType === 'image' || mediaType === 'video') {
        setUri(createdUri);
        createdUri = null;
      } else {
        if (!(await Sharing.isAvailableAsync())) throw new Error('На устройстве недоступно открытие файлов.');
        await Sharing.shareAsync(createdUri, { mimeType, dialogTitle: fileName });
        await FileSystem.deleteAsync(createdUri, { idempotent: true });
        createdUri = null;
      }
    } catch (exception) {
      encrypted?.fill(0);
      plaintext?.fill(0);
      if (createdUri) await FileSystem.deleteAsync(createdUri, { idempotent: true }).catch(() => undefined);
      setError(exception instanceof Error ? exception.message : 'Не удалось открыть вложение.');
    } finally {
      setLoading(false);
    }
  };

  return (
    <View style={styles.root}>
      {!uri ? (
        <Pressable onPress={() => { void open(); }} disabled={loading} style={styles.openButton}>
          <Text style={styles.openText}>{loading ? 'Загружаем и расшифровываем…' : mediaType === 'image' ? 'Показать изображение' : mediaType === 'video' ? (videoNote ? '▶ Видеосообщение' : '▶ Воспроизвести видео') : 'Открыть файл'}</Text>
          <Text style={styles.fileName} numberOfLines={1}>{fileName}</Text>
        </Pressable>
      ) : mediaType === 'image' ? (
        <Image source={{ uri }} style={styles.image} resizeMode="contain" />
      ) : mediaType === 'video' ? (
        <InlineVideo uri={uri} videoNote={videoNote} />
      ) : null}
      {uri && mediaType !== 'image' && mediaType !== 'video' ? (
        <Pressable onPress={() => { void open(); }} style={styles.openButton}><Text style={styles.openText}>Поделиться файлом</Text></Pressable>
      ) : null}
      {error ? <Text style={styles.error}>{error}</Text> : null}
    </View>
  );
}

const styles = StyleSheet.create({
  root: { gap: 6, marginTop: 6, maxWidth: 280 },
  openButton: { borderWidth: 1, borderColor: '#59647A', borderRadius: 13, paddingHorizontal: 13, paddingVertical: 11, backgroundColor: 'rgba(27,34,48,0.72)' },
  openText: { color: '#D9B875', fontSize: 13, fontWeight: '700' },
  fileName: { color: '#AAB5C8', fontSize: 11, marginTop: 4 },
  image: { width: 250, height: 250, borderRadius: 14, backgroundColor: '#10141D' },
  videoFrame: { width: 260, height: 190, borderRadius: 14, overflow: 'hidden', backgroundColor: '#050608' },
  videoNoteFrame: { width: 230, height: 230, aspectRatio: 1, borderRadius: 16, overflow: 'hidden', backgroundColor: '#050608', alignSelf: 'flex-start', position: 'relative' },
  videoNotePlayback: { ...StyleSheet.absoluteFill, alignItems: 'center', justifyContent: 'center', backgroundColor: 'rgba(0,0,0,0.12)' },
  videoNotePlaybackText: { color: '#FFFFFF', fontSize: 34, fontWeight: '900', textShadowColor: '#000000', textShadowRadius: 8 },
  video: { width: '100%', height: '100%' },
  error: { color: '#FF8B8B', fontSize: 11 },
});