import React, { useEffect, useState } from 'react';
import { Image, Modal, Pressable, Text, View } from 'react-native';
import { VideoView, useVideoPlayer } from 'expo-video';
import * as FileSystem from 'expo-file-system/legacy';
import nacl from 'tweetnacl';
import { downloadEncryptedAttachment } from '../api';
import { decodeBase64, encodeBase64, decryptAttachmentBytes } from '../crypto';

type Props = {
  token: string;
  chatId: number;
  messageId: number;
  attachmentId: number;
  fileNonce: string;
  mimeType: string;
  mediaType: 'image' | 'video';
  fileName: string;
  chatKey: Uint8Array;
  videoNote?: boolean;
};

function VideoAttachment({ uri, videoNote }: { uri: string; videoNote: boolean }) {
  const player = useVideoPlayer(uri, instance => {
    instance.loop = false;
  });
  return (
    <Pressable onPress={() => { if (player.playing) player.pause(); else player.play(); }} style={{ alignSelf: 'flex-start' }}>
      <VideoView
        player={player}
        style={{
          width: videoNote ? 184 : 260,
          height: videoNote ? 184 : 210,
          borderRadius: videoNote ? 92 : 16,
          overflow: 'hidden',
          backgroundColor: '#05080F',
        }}
        contentFit="cover"
        nativeControls={!videoNote}
      />
      {videoNote ? (
        <View pointerEvents="none" style={{ position: 'absolute', alignSelf: 'center', top: 72, width: 40, height: 40, borderRadius: 20, backgroundColor: 'rgba(0,0,0,0.5)', alignItems: 'center', justifyContent: 'center' }}>
          <Text style={{ color: '#FFFFFF', fontSize: 20 }}>▶</Text>
        </View>
      ) : null}
    </Pressable>
  );
}

export default function NativeMediaAttachment({
  token, chatId, messageId, attachmentId, fileNonce, mimeType, mediaType, fileName, chatKey, videoNote = false,
}: Props) {
  const [uri, setUri] = useState<string | null>(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');
  const [imageOpen, setImageOpen] = useState(false);

  useEffect(() => {
    return () => {
      if (uri) void FileSystem.deleteAsync(uri, { idempotent: true }).catch(() => {});
    };
  }, [uri]);

  const loadMedia = async () => {
    if (uri || loading) return;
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
      const extension = mimeType.split('/')[1]?.replace(/[^a-zA-Z0-9]/g, '') || (mediaType === 'image' ? 'jpg' : 'mp4');
      createdUri = `${FileSystem.cacheDirectory}deschat-plaintext-media-${messageId}-${Date.now()}.${extension}`;
      await FileSystem.writeAsStringAsync(createdUri, encodeBase64(plaintext), { encoding: FileSystem.EncodingType.Base64 });
      plaintext.fill(0);
      plaintext = null;
      setUri(createdUri);
      createdUri = null;
    } catch (exception) {
      encrypted?.fill(0);
      plaintext?.fill(0);
      if (createdUri) void FileSystem.deleteAsync(createdUri, { idempotent: true }).catch(() => {});
      setError(exception instanceof Error ? exception.message : 'Не удалось открыть вложение.');
    } finally {
      setLoading(false);
    }
  };

  if (mediaType === 'image') {
    return (
      <View style={{ gap: 7, alignSelf: 'flex-start' }}>
        {uri ? (
          <>
            <Pressable onPress={() => setImageOpen(true)}>
              <Image source={{ uri }} style={{ width: 248, height: 220, borderRadius: 14, backgroundColor: '#111827' }} resizeMode="cover" />
            </Pressable>
            <Modal visible={imageOpen} transparent animationType="fade" onRequestClose={() => setImageOpen(false)}>
              <Pressable onPress={() => setImageOpen(false)} style={{ flex: 1, backgroundColor: '#000000', alignItems: 'center', justifyContent: 'center' }}>
                <Image source={{ uri }} style={{ width: '100%', height: '90%' }} resizeMode="contain" />
                <Text style={{ color: '#FFFFFF', marginTop: 8 }}>Закрыть</Text>
              </Pressable>
            </Modal>
          </>
        ) : (
          <Pressable onPress={() => { void loadMedia(); }} disabled={loading} style={{ borderWidth: 1, borderColor: '#42D6C5', borderRadius: 12, paddingHorizontal: 14, paddingVertical: 11 }}>
            <Text style={{ color: '#42D6C5', fontWeight: '700' }}>{loading ? 'Загрузка фото…' : '▧ Открыть фото'}</Text>
          </Pressable>
        )}
        {error ? <Text style={{ color: '#FF7777', fontSize: 12 }}>{error}</Text> : null}
      </View>
    );
  }

  return (
    <View style={{ gap: 7, alignSelf: 'flex-start' }}>
      {uri ? (
        <VideoAttachment uri={uri} videoNote={videoNote} />
      ) : (
        <Pressable onPress={() => { void loadMedia(); }} disabled={loading} style={{ borderWidth: 1, borderColor: '#42D6C5', borderRadius: videoNote ? 60 : 12, width: videoNote ? 184 : undefined, height: videoNote ? 184 : undefined, alignItems: 'center', justifyContent: 'center', paddingHorizontal: videoNote ? 12 : 14, paddingVertical: videoNote ? 12 : 11, backgroundColor: '#111827' }}>
          <Text style={{ color: '#42D6C5', fontWeight: '700', textAlign: 'center' }}>{loading ? 'Загрузка…' : videoNote ? '▶\nВидеокружок' : '▶ Открыть видео'}</Text>
        </Pressable>
      )}
      <Text style={{ color: '#9BAAC2', fontSize: 11 }}>{fileName}</Text>
      {error ? <Text style={{ color: '#FF7777', fontSize: 12 }}>{error}</Text> : null}
    </View>
  );
}
