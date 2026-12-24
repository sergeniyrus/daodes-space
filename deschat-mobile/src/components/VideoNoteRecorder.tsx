import React, { useRef, useState } from 'react';
import { CameraView } from 'expo-camera';
import * as FileSystem from 'expo-file-system/legacy';
import { Modal, Pressable, StyleSheet, Text, View } from 'react-native';

type Props = {
  visible: boolean;
  onClose: () => void;
  onRecorded: (uri: string) => void;
};

export default function VideoNoteRecorder({ visible, onClose, onRecorded }: Props) {
  const cameraRef = useRef<CameraView | null>(null);
  const recordingPromise = useRef<Promise<{ uri: string } | undefined> | null>(null);
  const [cameraReady, setCameraReady] = useState(false);
  const [recording, setRecording] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');

  const startRecording = () => {
    if (!cameraReady || recording || busy || !cameraRef.current) return;
    setError('');
    try {
      const promise = cameraRef.current.recordAsync({ maxDuration: 60, maxFileSize: 50 * 1024 * 1024 });
      recordingPromise.current = promise;
      setRecording(true);
      void promise.catch(exception => {
        setError(exception instanceof Error ? exception.message : 'Не удалось записать видеосообщение.');
        setRecording(false);
        recordingPromise.current = null;
      });
    } catch (exception) {
      setError(exception instanceof Error ? exception.message : 'Не удалось начать запись видео.');
    }
  };

  const stopRecording = async () => {
    if (!recordingPromise.current || busy) return;
    setBusy(true);
    cameraRef.current?.stopRecording();
    try {
      const result = await recordingPromise.current;
      recordingPromise.current = null;
      setRecording(false);
      if (!result?.uri) throw new Error('Видеозапись не сохранилась. Повторите попытку.');
      onRecorded(result.uri);
    } catch (exception) {
      setError(exception instanceof Error ? exception.message : 'Не удалось завершить запись видео.');
      setBusy(false);
    }
  };

  const cancelRecording = async () => {
    const pending = recordingPromise.current;
    if (pending) {
      cameraRef.current?.stopRecording();
      try {
        const result = await pending;
        if (result?.uri) await FileSystem.deleteAsync(result.uri, { idempotent: true });
      } catch {
        // A cancelled recording may not produce a file.
      }
    }
    recordingPromise.current = null;
    setRecording(false);
    setBusy(false);
    setCameraReady(false);
    setError('');
    onClose();
  };

  return (
    <Modal visible={visible} animationType="slide" presentationStyle="fullScreen" onRequestClose={() => { void cancelRecording(); }}>
      <View style={styles.root}>
        <View style={styles.header}>
          <Pressable onPress={() => { void cancelRecording(); }}><Text style={styles.cancel}>Отмена</Text></Pressable>
          <Text style={styles.title}>Видеокружок</Text>
          <Text style={styles.limit}>до 60 сек.</Text>
        </View>
        <View style={styles.previewFrame}>
          <CameraView
            ref={cameraRef}
            style={styles.camera}
            facing="front"
            mode="video"
            onCameraReady={() => setCameraReady(true)}
          />
          {!cameraReady ? <View style={styles.loading}><Text style={styles.loadingText}>Подключаем камеру…</Text></View> : null}
          {recording ? <View style={styles.recordingBadge}><View style={styles.recordingDot} /><Text style={styles.recordingText}>Идёт запись</Text></View> : null}
        </View>
        <Text style={styles.hint}>Держите лицо в центре круга. Видео будет зашифровано перед отправкой.</Text>
        {error ? <Text style={styles.error}>{error}</Text> : null}
        <View style={styles.controls}>
          {!recording ? (
            <Pressable onPress={startRecording} disabled={!cameraReady || busy} style={[styles.recordButton, !cameraReady ? styles.disabled : null]}>
              <View style={styles.recordInner} />
            </Pressable>
          ) : (
            <Pressable onPress={() => { void stopRecording(); }} disabled={busy} style={styles.stopButton}>
              <View style={styles.stopInner} />
              <Text style={styles.stopText}>{busy ? 'Обработка…' : 'Завершить и отправить'}</Text>
            </Pressable>
          )}
        </View>
      </View>
    </Modal>
  );
}

const styles = StyleSheet.create({
  root: { flex: 1, backgroundColor: '#090D15', paddingTop: 54, paddingHorizontal: 20, alignItems: 'center' },
  header: { width: '100%', flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginBottom: 26 },
  title: { color: '#F3F5FA', fontSize: 17, fontWeight: '800' },
  cancel: { color: '#D9B875', fontSize: 14, fontWeight: '700' },
  limit: { color: '#9AA6BA', fontSize: 12 },
  previewFrame: { width: 300, height: 300, borderRadius: 150, overflow: 'hidden', backgroundColor: '#151C29', borderWidth: 2, borderColor: '#D9B875' },
  camera: { width: '100%', height: '100%' },
  loading: { ...StyleSheet.absoluteFillObject, alignItems: 'center', justifyContent: 'center', backgroundColor: '#151C29' },
  loadingText: { color: '#FFFFFF' },
  recordingBadge: { position: 'absolute', top: 18, alignSelf: 'center', flexDirection: 'row', alignItems: 'center', gap: 7, backgroundColor: 'rgba(0,0,0,0.65)', paddingHorizontal: 12, paddingVertical: 7, borderRadius: 20 },
  recordingDot: { width: 8, height: 8, borderRadius: 4, backgroundColor: '#FF4D5E' },
  recordingText: { color: '#FFFFFF', fontSize: 12, fontWeight: '700' },
  hint: { color: '#AAB5C8', fontSize: 12, lineHeight: 18, textAlign: 'center', marginTop: 22, maxWidth: 290 },
  error: { color: '#FF8B8B', fontSize: 12, marginTop: 12, textAlign: 'center' },
  controls: { flex: 1, justifyContent: 'center', alignItems: 'center' },
  recordButton: { width: 76, height: 76, borderRadius: 38, borderWidth: 4, borderColor: '#D9B875', alignItems: 'center', justifyContent: 'center' },
  recordInner: { width: 54, height: 54, borderRadius: 27, backgroundColor: '#E54858' },
  disabled: { opacity: 0.4 },
  stopButton: { minWidth: 220, minHeight: 58, borderRadius: 30, backgroundColor: '#D9B875', flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 12, paddingHorizontal: 20 },
  stopInner: { width: 14, height: 14, borderRadius: 3, backgroundColor: '#141923' },
  stopText: { color: '#141923', fontSize: 14, fontWeight: '800' },
});