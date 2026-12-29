import React, { useCallback, useEffect, useRef, useState } from 'react';
import {
  ActivityIndicator,
  Dimensions,
  Image,
  Modal,
  Platform,
  Pressable,
  StatusBar,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import { VideoView, useVideoPlayer } from 'expo-video';
import * as FileSystem from 'expo-file-system/legacy';
import * as Sharing from 'expo-sharing';
import { downloadEncryptedAttachment } from '../api';
import { decryptAttachmentBytes, encodeBase64 } from '../crypto';

const MAX_AUTO_IMAGE_PREVIEW_BYTES = 8 * 1024 * 1024;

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
  byteSize?: number;
  viewOnce?: boolean;
  viewedByMe?: boolean;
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
  token,
  chatId,
  messageId,
  attachmentId,
  fileNonce,
  fileName,
  mediaType,
  mimeType,
  chatKey,
  byteSize = 0,
  viewOnce = false,
  viewedByMe = false,
  videoNote = false,
}: Props) {
  const [uri, setUri] = useState<string | null>(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');
  const [viewerVisible, setViewerVisible] = useState(false);
  const [viewOnceConsumed, setViewOnceConsumed] = useState(viewedByMe);
  const [imageSize, setImageSize] = useState<{ width: number; height: number } | null>(null);
  const loadingRef = useRef(false);
  const mountedRef = useRef(true);

  const loadAttachment = useCallback(async (openImageAfterLoad = false) => {
    if (loadingRef.current || (viewOnce && (viewedByMe || viewOnceConsumed))) return;
    loadingRef.current = true;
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
        if (mountedRef.current) {
          setUri(createdUri);
          if (viewOnce) setViewOnceConsumed(true);
          if (mediaType === 'image' && openImageAfterLoad) setViewerVisible(true);
        }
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
      if (mountedRef.current) setError(exception instanceof Error ? exception.message : 'Не удалось открыть вложение.');
    } finally {
      loadingRef.current = false;
      if (mountedRef.current) setLoading(false);
    }
  }, [token, chatId, messageId, attachmentId, fileNonce, chatKey, fileName, mediaType, mimeType, viewOnce, viewedByMe, viewOnceConsumed]);

  useEffect(() => {
    mountedRef.current = true;
    return () => {
      mountedRef.current = false;
    };
  }, []);

  useEffect(() => {
    return () => {
      if (uri) void FileSystem.deleteAsync(uri, { idempotent: true }).catch(() => undefined);
    };
  }, [uri]);

  useEffect(() => {
    if (
      mediaType === 'image'
      && !viewOnce
      && !viewedByMe
      && byteSize <= MAX_AUTO_IMAGE_PREVIEW_BYTES
    ) {
      void loadAttachment(false);
    }
  }, [mediaType, viewOnce, viewedByMe, byteSize, loadAttachment]);

  const closeImageViewer = () => {
    setViewerVisible(false);
    if (viewOnce && uri) {
      void FileSystem.deleteAsync(uri, { idempotent: true }).catch(() => undefined);
      setUri(null);
      setViewOnceConsumed(true);
    }
  };

  const screenWidth = Dimensions.get('window').width;
  const maxPreviewWidth = Math.min(280, Math.max(180, screenWidth - 104));
  const maxPreviewHeight = 340;
  const aspectRatio = imageSize && imageSize.height > 0 ? imageSize.width / imageSize.height : 1;
  const previewWidth = imageSize
    ? Math.min(maxPreviewWidth, maxPreviewHeight * aspectRatio)
    : maxPreviewWidth;
  const previewHeight = imageSize
    ? Math.min(maxPreviewHeight, maxPreviewWidth / aspectRatio)
    : 220;

  return (
    <View style={styles.root}>
      {mediaType === 'image' ? (
        viewOnce && (viewedByMe || viewOnceConsumed) ? (
          <View style={styles.openButton}>
            <Text style={styles.openText}>Просмотр завершён</Text>
            <Text style={styles.fileName} numberOfLines={1}>{fileName}</Text>
          </View>
        ) : uri ? (
          <Pressable
            onPress={() => setViewerVisible(true)}
            accessibilityRole="button"
            accessibilityLabel={`Открыть изображение ${fileName} на весь экран`}
          >
            <Image
              source={{ uri }}
              style={[styles.image, { width: previewWidth, height: previewHeight }]}
              resizeMode="contain"
              onLoad={event => {
                const { width, height } = event.nativeEvent.source;
                if (width > 0 && height > 0) setImageSize({ width, height });
              }}
            />
            <Text style={styles.imageHint}>Нажмите, чтобы открыть полностью</Text>
          </Pressable>
        ) : (
          <Pressable
            onPress={() => { void loadAttachment(viewOnce); }}
            disabled={loading}
            style={styles.openButton}
            accessibilityRole="button"
            accessibilityLabel={loading ? 'Загрузка изображения' : `Показать изображение ${fileName}`}
          >
            {loading ? <ActivityIndicator color="#D9B875" /> : null}
            <Text style={styles.openText}>
              {loading ? 'Загружаем и расшифровываем…' : 'Показать изображение'}
            </Text>
            <Text style={styles.fileName} numberOfLines={1}>{fileName}</Text>
          </Pressable>
        )
      ) : !uri ? (
        <Pressable onPress={() => { void loadAttachment(false); }} disabled={loading} style={styles.openButton}>
          {loading ? <ActivityIndicator color="#D9B875" /> : null}
          <Text style={styles.openText}>{loading ? 'Загружаем и расшифровываем…' : mediaType === 'video' ? (videoNote ? '▶ Видеосообщение' : '▶ Воспроизвести видео') : 'Открыть файл'}</Text>
          <Text style={styles.fileName} numberOfLines={1}>{fileName}</Text>
        </Pressable>
      ) : mediaType === 'video' ? (
        <InlineVideo uri={uri} videoNote={videoNote} />
      ) : null}

      {error ? (
        <View style={styles.errorRow}>
          <Text style={styles.error}>{error}</Text>
          {!loading && !(viewOnce && (viewedByMe || viewOnceConsumed)) ? (
            <Pressable onPress={() => { void loadAttachment(viewOnce); }}>
              <Text style={styles.retry}>Повторить</Text>
            </Pressable>
          ) : null}
        </View>
      ) : null}

      <Modal
        visible={viewerVisible && Boolean(uri)}
        transparent
        animationType="fade"
        presentationStyle="fullScreen"
        statusBarTranslucent
        onRequestClose={closeImageViewer}
      >
        <View style={styles.viewerBackdrop}>
          <StatusBar hidden />
          {uri ? (
            <Image
              source={{ uri }}
              style={styles.fullscreenImage}
              resizeMode="contain"
              accessibilityLabel={fileName}
            />
          ) : null}
          <Pressable
            style={styles.viewerClose}
            onPress={closeImageViewer}
            accessibilityRole="button"
            accessibilityLabel="Закрыть просмотр изображения"
            hitSlop={12}
          >
            <Text style={styles.viewerCloseText}>×</Text>
          </Pressable>
          <Text style={styles.viewerFileName} numberOfLines={1}>{fileName}</Text>
        </View>
      </Modal>
    </View>
  );
}

const styles = StyleSheet.create({
  root: { gap: 6, marginTop: 6, maxWidth: 280 },
  openButton: { minHeight: 68, justifyContent: 'center', gap: 5, borderWidth: 1, borderColor: '#59647A', borderRadius: 13, paddingHorizontal: 13, paddingVertical: 11, backgroundColor: 'rgba(27,34,48,0.72)' },
  openText: { color: '#D9B875', fontSize: 13, fontWeight: '700' },
  fileName: { color: '#AAB5C8', fontSize: 11, marginTop: 4 },
  image: { borderRadius: 14, backgroundColor: '#10141D' },
  imageHint: { color: '#AAB5C8', fontSize: 10, marginTop: 3 },
  videoFrame: { width: 260, height: 190, borderRadius: 14, overflow: 'hidden', backgroundColor: '#050608' },
  videoNoteFrame: { width: 230, height: 230, aspectRatio: 1, borderRadius: 16, overflow: 'hidden', backgroundColor: '#050608', alignSelf: 'flex-start', position: 'relative' },
  videoNotePlayback: { ...StyleSheet.absoluteFill, alignItems: 'center', justifyContent: 'center', backgroundColor: 'rgba(0,0,0,0.12)' },
  videoNotePlaybackText: { color: '#FFFFFF', fontSize: 34, fontWeight: '900', textShadowColor: '#000000', textShadowRadius: 8 },
  video: { width: '100%', height: '100%' },
  errorRow: { gap: 4 },
  error: { color: '#FF8B8B', fontSize: 11 },
  retry: { color: '#D9B875', fontSize: 12, fontWeight: '700' },
  viewerBackdrop: { flex: 1, backgroundColor: '#000000', alignItems: 'center', justifyContent: 'center' },
  fullscreenImage: { width: '100%', height: '100%' },
  viewerClose: { position: 'absolute', top: Platform.OS === 'android' ? 42 : 54, right: 18, width: 42, height: 42, borderRadius: 21, alignItems: 'center', justifyContent: 'center', backgroundColor: 'rgba(20,24,32,0.72)' },
  viewerCloseText: { color: '#FFFFFF', fontSize: 34, lineHeight: 38, fontWeight: '300' },
  viewerFileName: { position: 'absolute', left: 18, right: 72, top: Platform.OS === 'android' ? 54 : 66, color: '#FFFFFF', fontSize: 12, textShadowColor: '#000000', textShadowRadius: 5 },
});
