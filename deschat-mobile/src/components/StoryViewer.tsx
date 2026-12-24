import React from 'react';
import { Image, Modal, Pressable, StatusBar, StyleSheet, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { VideoView, useVideoPlayer } from 'expo-video';
import type { MessengerStory } from '../api';

type Props = {
  story: MessengerStory | null;
  uri: string | null;
  visible: boolean;
  onClose: () => void;
  onPrevious: () => void;
  onNext: () => void;
  onReact: (reaction: string) => void;
  onShowViews: () => void;
  onDelete: () => void;
  hasPrevious: boolean;
  hasNext: boolean;
  progressCount: number;
  progressIndex: number;
};

function StoryVideo({ uri }: { uri: string }) {
  const player = useVideoPlayer(uri, instance => {
    instance.loop = true;
    instance.play();
  });
  return <VideoView player={player} style={styles.media} contentFit="contain" nativeControls />;
}

export default function StoryViewer({
  story, uri, visible, onClose, onPrevious, onNext, onReact, onShowViews, onDelete, hasPrevious, hasNext, progressCount, progressIndex,
}: Props) {
  const insets = useSafeAreaInsets();
  return (
    <Modal visible={visible} animationType="fade" presentationStyle="fullScreen" statusBarTranslucent onRequestClose={onClose}>
      <View style={styles.root}>
        <StatusBar hidden />
        {uri && story ? (
          story.media_type === 'video'
            ? <StoryVideo key={uri} uri={uri} />
            : <Image source={{ uri }} style={styles.media} resizeMode="contain" />
        ) : null}
        <View style={[styles.top, { top: insets.top + 12 }]}>
          <View style={styles.progressSegments}>
            {Array.from({ length: Math.max(1, progressCount) }, (_, index) => (
              <View key={index} style={styles.progressTrack}>
                <View style={[styles.progressFill, index <= progressIndex ? styles.progressComplete : null]} />
              </View>
            ))}
          </View>
          <View style={styles.header}>
            <View style={styles.identity}>
              <Text style={styles.name} numberOfLines={1}>{story?.publisher_name || story?.author_name || 'История'}</Text>
              <Text style={styles.date}>{story ? new Date(story.created_at).toLocaleString('ru-RU') : ''}</Text>
            </View>
            <Pressable onPress={onClose} hitSlop={12} style={styles.close}><Text style={styles.closeText}>×</Text></Pressable>
          </View>
        </View>
        <View style={styles.navigation}>
          <Pressable style={styles.navHalf} onPress={onPrevious} disabled={!hasPrevious} accessibilityLabel="Предыдущая история" />
          <Pressable style={styles.navHalf} onPress={onNext} disabled={!hasNext} accessibilityLabel="Следующая история" />
        </View>
        <View style={[styles.bottom, { bottom: insets.bottom + 16 }]}>
          {story?.is_own || story?.can_manage ? (
            <View style={styles.ownerActions}>
              <Pressable style={styles.reaction} onPress={onShowViews}><Text style={styles.reactionText}>◉ Просмотры</Text></Pressable>
              <Pressable style={styles.deleteAction} onPress={onDelete}><Text style={styles.reactionText}>Удалить</Text></Pressable>
            </View>
          ) : story ? (
            <View style={styles.reactions}>
              {['❤️', '🔥', '😂', '😮', '👏', '😢'].map(reaction => (
                <Pressable key={reaction} style={[styles.reactionChoice, story.my_reaction === reaction ? styles.reactionSelected : null]} onPress={() => onReact(reaction)}>
                  <Text style={styles.reactionEmoji}>{reaction}</Text>
                </Pressable>
              ))}
            </View>
          ) : <View />}
          <Text style={styles.counter}>{story?.viewed ? 'Просмотрено' : 'Новая история'}</Text>
        </View>
      </View>
    </Modal>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: '#050608', justifyContent: 'center' },
  media: { width: '100%', height: '100%' },
  top: { position: 'absolute', left: 14, right: 14 },
  progressSegments: { flexDirection: 'row', gap: 3, marginBottom: 13 },
  progressTrack: { flex: 1, height: 3, borderRadius: 2, backgroundColor: 'rgba(255,255,255,0.28)', overflow: 'hidden' },
  progressFill: { height: 3, backgroundColor: '#D6B56D' },
  progressComplete: { width: '100%' },
  header: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  identity: { flex: 1 },
  name: { color: '#FFFFFF', fontSize: 15, fontWeight: '800' },
  date: { color: 'rgba(255,255,255,0.7)', fontSize: 11, marginTop: 3 },
  close: { width: 38, height: 38, borderRadius: 19, backgroundColor: 'rgba(0,0,0,0.45)', alignItems: 'center', justifyContent: 'center' },
  closeText: { color: '#FFFFFF', fontSize: 30, lineHeight: 34 },
  navigation: { position: 'absolute', top: '20%', bottom: '20%', left: 0, right: 0, flexDirection: 'row' },
  navHalf: { flex: 1 },
  bottom: { position: 'absolute', left: 18, right: 18, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 8 },
  reactions: { flexDirection: 'row', alignItems: 'center', gap: 5 },
  ownerActions: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  reactionChoice: { width: 38, height: 38, borderRadius: 19, backgroundColor: 'rgba(0,0,0,0.5)', alignItems: 'center', justifyContent: 'center', borderWidth: 1, borderColor: 'rgba(255,255,255,0.28)' },
  reactionSelected: { borderColor: '#D6B56D', backgroundColor: 'rgba(214,181,109,0.25)' },
  reactionEmoji: { color: '#FFFFFF', fontSize: 19 },
  deleteAction: { borderWidth: 1, borderColor: 'rgba(255,100,100,0.7)', borderRadius: 22, paddingHorizontal: 15, paddingVertical: 11, backgroundColor: 'rgba(0,0,0,0.42)' },
  reaction: { borderWidth: 1, borderColor: 'rgba(255,255,255,0.4)', borderRadius: 22, paddingHorizontal: 18, paddingVertical: 11, backgroundColor: 'rgba(0,0,0,0.42)' },
  reactionText: { color: '#FFFFFF', fontSize: 14, fontWeight: '700' },
  counter: { color: 'rgba(255,255,255,0.75)', fontSize: 11 },
});
