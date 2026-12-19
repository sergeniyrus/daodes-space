import React, { useEffect, useRef, useState } from 'react';
import {
  ActivityIndicator,
  KeyboardAvoidingView,
  Platform,
  Pressable,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  View,
} from 'react-native';
import { CameraView, useCameraPermissions } from 'expo-camera';
import { approveQrLogin, getMe, getQrLoginDetails, login, logout, type MessengerUser } from './src/api';
import { clearAccessToken, loadAccessToken, saveAccessToken } from './src/storage';

type Screen = 'login' | 'home' | 'scan' | 'confirmQr';

const colors = {
  background: '#090D14',
  surface: '#111A25',
  surfaceRaised: '#182433',
  border: '#29394A',
  text: '#F3F7FA',
  muted: '#91A2B3',
  accent: '#C9F36A',
  danger: '#FF8B8B',
};

export default function App() {
  const [screen, setScreen] = useState<Screen>('login');
  const [user, setUser] = useState<MessengerUser | null>(null);
  const [token, setToken] = useState<string | null>(null);
  const [username, setUsername] = useState('');
  const [password, setPassword] = useState('');
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [pendingChallenge, setPendingChallenge] = useState<string | null>(null);
  const [pendingBrowserName, setPendingBrowserName] = useState('');
  const [pendingExpiresAt, setPendingExpiresAt] = useState('');
  const [busy, setBusy] = useState(true);
  const [cameraPermission, requestCameraPermission] = useCameraPermissions();
  const scanLock = useRef(false);

  useEffect(() => {
    let active = true;
    (async () => {
      try {
        const savedToken = await loadAccessToken();
        if (!savedToken) return;
        const currentUser = await getMe(savedToken);
        if (!active) return;
        setToken(savedToken);
        setUser(currentUser);
        setScreen('home');
      } catch {
        await clearAccessToken();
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
      setToken(result.access_token);
      setUser(result.user);
      setPassword('');
      setScreen('home');
    } catch (exception) {
      setError(exception instanceof Error ? exception.message : 'Не удалось войти.');
    } finally {
      setBusy(false);
    }
  };

  const handleLogout = async () => {
    if (!token) return;
    setBusy(true);
    try {
      await logout(token);
    } catch {
      // Local logout must still complete if the network is unavailable.
    } finally {
      await clearAccessToken();
      setToken(null);
      setUser(null);
      setScreen('login');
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
      setError(exception instanceof Error ? exception.message : 'QR-запрос недоступен.');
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
      setScreen('home');
    } catch (exception) {
      setError(exception instanceof Error ? exception.message : 'Не удалось подтвердить вход.');
    } finally {
      setBusy(false);
    }
  };

  if (busy && !user && screen === 'login') {
    return (
      <View style={styles.center}>
        <ActivityIndicator color={colors.accent} size="large" />
        <Text style={styles.muted}>Подключаем защищённую сессию…</Text>
      </View>
    );
  }

  if (screen === 'confirmQr') {
    return (
      <View style={styles.scanScreen}>
        <Pressable onPress={() => {
          setPendingChallenge(null);
          setScreen('home');
        }} style={styles.backButton}>
          <Text style={styles.backText}>‹ Отмена</Text>
        </Pressable>
        <View style={styles.confirmCard}>
          <Text style={styles.eyebrow}>ЗАПРОС НА ВХОД</Text>
          <Text style={styles.scanTitle}>Подтвердить вход?</Text>
          <Text style={styles.bodyText}>Компьютер запрашивает вход в ваш аккаунт DAODES.</Text>
          <View style={styles.metaRow}>
            <Text style={styles.metaLabel}>Устройство</Text>
            <Text style={styles.metaValue}>{pendingBrowserName}</Text>
          </View>
          <View style={styles.metaRow}>
            <Text style={styles.metaLabel}>Срок действия</Text>
            <Text style={styles.metaValue}>{pendingExpiresAt ? new Date(pendingExpiresAt.replace(' ', 'T') + 'Z').toLocaleTimeString() : 'Ограничен'}</Text>
          </View>
          <Text style={styles.muted}>Подтверждайте только если вы сами начали вход на этом компьютере.</Text>
          {error ? <Text style={styles.error}>{error}</Text> : null}
          <Pressable style={styles.primaryButton} onPress={handleApproveQr} disabled={busy}>
            {busy ? <ActivityIndicator color={colors.background} /> : <Text style={styles.primaryButtonText}>Подтвердить вход на компьютере</Text>}
          </Pressable>
          <Pressable style={styles.secondaryButton} onPress={() => {
            setPendingChallenge(null);
            setScreen('home');
          }} disabled={busy}>
            <Text style={styles.secondaryButtonText}>Не подтверждать</Text>
          </Pressable>
        </View>
      </View>
    );
  }

  if (screen === 'scan') {
    return (
      <View style={styles.scanScreen}>
        <View style={styles.scanHeader}>
          <Pressable onPress={() => setScreen('home')} style={styles.backButton}>
            <Text style={styles.backText}>‹ Назад</Text>
          </Pressable>
          <Text style={styles.scanTitle}>Подтверждение входа</Text>
          <Text style={styles.muted}>Наведите камеру на QR-код на компьютере.</Text>
        </View>
        {cameraPermission?.granted ? (
          <View style={styles.cameraFrame}>
            <CameraView
              style={StyleSheet.absoluteFill}
              facing="back"
              barcodeScannerSettings={{ barcodeTypes: ['qr'] }}
              onBarcodeScanned={handleBarcode}
            />
            <View pointerEvents="none" style={styles.scanCorners} />
          </View>
        ) : (
          <View style={styles.permissionCard}>
            <Text style={styles.bodyText}>Для подтверждения входа нужен доступ к камере.</Text>
            <Pressable style={styles.primaryButton} onPress={requestCameraPermission}>
              <Text style={styles.primaryButtonText}>Разрешить камеру</Text>
            </Pressable>
          </View>
        )}
        {busy ? <ActivityIndicator color={colors.accent} /> : null}
        {error ? <Text style={styles.error}>{error}</Text> : null}
      </View>
    );
  }

  if (user && screen === 'home') {
    return (
      <View style={styles.container}>
        <View style={styles.topBar}>
          <View style={styles.brandMark}><Text style={styles.brandMarkText}>D</Text></View>
          <View style={styles.brandCopy}>
            <Text style={styles.brand}>DESChat</Text>
            <Text style={styles.brandSub}>DAODES · защищённый мессенджер</Text>
          </View>
          <View style={styles.onlineDot} />
        </View>

        <View style={styles.welcomeCard}>
          <Text style={styles.eyebrow}>АККАУНТ ПОДКЛЮЧЁН</Text>
          <Text style={styles.welcome}>Здравствуйте, {user.name}</Text>
          <Text style={styles.bodyText}>Защищённая авторизация активна. Следующий этап — подключение списка диалогов и синхронизации ключей.</Text>
          <View style={styles.metaRow}>
            <Text style={styles.metaLabel}>ID аккаунта</Text>
            <Text style={styles.metaValue}>#{user.id}</Text>
          </View>
          <View style={styles.metaRow}>
            <Text style={styles.metaLabel}>Ключ аккаунта</Text>
            <Text style={styles.metaValue}>{user.public_key ? 'Seed v2 настроен' : 'Требуется настройка'}</Text>
          </View>
        </View>

        <Pressable style={styles.primaryButton} onPress={() => {
          setError('');
          setScreen('scan');
          if (!cameraPermission?.granted) requestCameraPermission();
        }}>
          <Text style={styles.primaryButtonText}>Сканировать QR для входа на компьютере</Text>
        </Pressable>

        {notice ? <Text style={styles.notice}>{notice}</Text> : null}
        {error ? <Text style={styles.error}>{error}</Text> : null}

        <View style={styles.nextCard}>
          <Text style={styles.nextTitle}>Подключаем мессенджер</Text>
          <Text style={styles.muted}>Список чатов, E2EE, файлы/IPFS, звонки, истории и уведомления будут подключаться к существующим сервисам DAODES — без отдельной несовместимой системы сообщений.</Text>
        </View>

        <Pressable style={styles.secondaryButton} onPress={handleLogout} disabled={busy}>
          <Text style={styles.secondaryButtonText}>{busy ? 'Выходим…' : 'Выйти из аккаунта'}</Text>
        </Pressable>
      </View>
    );
  }

  return (
    <KeyboardAvoidingView
      style={styles.container}
      behavior={Platform.OS === 'ios' ? 'padding' : undefined}
    >
      <ScrollView contentContainerStyle={styles.loginContent} keyboardShouldPersistTaps="handled">
        <View style={styles.brandMarkLarge}><Text style={styles.brandMarkLargeText}>D</Text></View>
        <Text style={styles.loginTitle}>DESChat</Text>
        <Text style={styles.loginSubtitle}>Ваши разговоры. Ваши ключи. Ваш контроль.</Text>

        <View style={styles.loginCard}>
          <Text style={styles.eyebrow}>ВХОД В DAODES</Text>
          <Text style={styles.fieldLabel}>Логин</Text>
          <TextInput
            value={username}
            onChangeText={setUsername}
            placeholder="Введите логин DAODES"
            placeholderTextColor={colors.muted}
            autoCapitalize="none"
            autoCorrect={false}
            style={styles.input}
            editable={!busy}
          />
          <Text style={styles.fieldLabel}>Пароль</Text>
          <TextInput
            value={password}
            onChangeText={setPassword}
            placeholder="Пароль"
            placeholderTextColor={colors.muted}
            secureTextEntry
            autoCapitalize="none"
            style={styles.input}
            editable={!busy}
            onSubmitEditing={handleLogin}
          />
          {error ? <Text style={styles.error}>{error}</Text> : null}
          <Pressable
            style={[styles.primaryButton, busy || !username.trim() || !password ? styles.disabledButton : null]}
            onPress={handleLogin}
            disabled={busy || !username.trim() || !password}
          >
            {busy ? <ActivityIndicator color={colors.background} /> : <Text style={styles.primaryButtonText}>Войти безопасно</Text>}
          </Pressable>
        </View>
        <Text style={styles.footer}>Сессия хранится в защищённом хранилище устройства.</Text>
      </ScrollView>
    </KeyboardAvoidingView>
  );
}

const styles = StyleSheet.create({
  container: { flex: 1, backgroundColor: colors.background, paddingHorizontal: 22, paddingTop: 58 },
  center: { flex: 1, backgroundColor: colors.background, alignItems: 'center', justifyContent: 'center', gap: 14 },
  loginContent: { flexGrow: 1, justifyContent: 'center', paddingVertical: 36 },
  brandMarkLarge: { width: 76, height: 76, borderRadius: 24, backgroundColor: colors.accent, alignItems: 'center', justifyContent: 'center', alignSelf: 'center', marginBottom: 18 },
  brandMarkLargeText: { color: colors.background, fontSize: 44, fontWeight: '900' },
  loginTitle: { color: colors.text, fontSize: 34, fontWeight: '800', textAlign: 'center', letterSpacing: 1 },
  loginSubtitle: { color: colors.muted, fontSize: 14, textAlign: 'center', marginTop: 8, marginBottom: 34 },
  loginCard: { backgroundColor: colors.surface, borderColor: colors.border, borderWidth: 1, borderRadius: 22, padding: 22 },
  eyebrow: { color: colors.accent, fontSize: 11, fontWeight: '800', letterSpacing: 1.8, marginBottom: 20 },
  fieldLabel: { color: colors.text, fontSize: 13, fontWeight: '700', marginBottom: 8, marginTop: 12 },
  input: { color: colors.text, backgroundColor: colors.surfaceRaised, borderColor: colors.border, borderWidth: 1, borderRadius: 12, paddingHorizontal: 14, paddingVertical: 14, fontSize: 15 },
  primaryButton: { backgroundColor: colors.accent, borderRadius: 13, paddingHorizontal: 18, paddingVertical: 15, alignItems: 'center', justifyContent: 'center', marginTop: 18, minHeight: 50 },
  primaryButtonText: { color: colors.background, fontWeight: '800', fontSize: 14, textAlign: 'center' },
  disabledButton: { opacity: 0.45 },
  footer: { color: colors.muted, fontSize: 12, textAlign: 'center', marginTop: 22 },
  topBar: { flexDirection: 'row', alignItems: 'center', marginBottom: 28 },
  brandMark: { width: 42, height: 42, borderRadius: 13, backgroundColor: colors.accent, alignItems: 'center', justifyContent: 'center' },
  brandMarkText: { color: colors.background, fontSize: 25, fontWeight: '900' },
  brandCopy: { marginLeft: 12, flex: 1 },
  brand: { color: colors.text, fontSize: 19, fontWeight: '800' },
  brandSub: { color: colors.muted, fontSize: 10, marginTop: 2 },
  onlineDot: { width: 9, height: 9, borderRadius: 5, backgroundColor: colors.accent },
  welcomeCard: { backgroundColor: colors.surface, borderColor: colors.border, borderWidth: 1, borderRadius: 22, padding: 22 },
  welcome: { color: colors.text, fontSize: 25, fontWeight: '800', marginBottom: 10 },
  bodyText: { color: colors.muted, fontSize: 14, lineHeight: 21 },
  metaRow: { flexDirection: 'row', justifyContent: 'space-between', paddingTop: 14, marginTop: 14, borderTopColor: colors.border, borderTopWidth: 1 },
  metaLabel: { color: colors.muted, fontSize: 12 },
  metaValue: { color: colors.text, fontSize: 12, fontWeight: '700' },
  nextCard: { backgroundColor: colors.surfaceRaised, borderRadius: 16, padding: 18, marginTop: 22 },
  nextTitle: { color: colors.text, fontSize: 16, fontWeight: '800', marginBottom: 8 },
  muted: { color: colors.muted, fontSize: 13, lineHeight: 20, textAlign: 'center' },
  secondaryButton: { borderWidth: 1, borderColor: colors.border, borderRadius: 13, padding: 15, alignItems: 'center', marginTop: 'auto', marginBottom: 28 },
  secondaryButtonText: { color: colors.text, fontSize: 14, fontWeight: '700' },
  error: { color: colors.danger, fontSize: 13, lineHeight: 19, marginTop: 12 },
  notice: { color: colors.accent, fontSize: 13, marginTop: 14 },
  scanScreen: { flex: 1, backgroundColor: colors.background, padding: 22, paddingTop: 58 },
  scanHeader: { marginBottom: 26 },
  backButton: { alignSelf: 'flex-start', marginBottom: 20 },
  backText: { color: colors.accent, fontSize: 15, fontWeight: '700' },
  scanTitle: { color: colors.text, fontSize: 24, fontWeight: '800', marginBottom: 8 },
  cameraFrame: { flex: 1, maxHeight: 430, borderRadius: 22, overflow: 'hidden', borderWidth: 1, borderColor: colors.border, marginVertical: 20 },
  scanCorners: { position: 'absolute', top: '18%', left: '12%', right: '12%', bottom: '18%', borderWidth: 3, borderColor: colors.accent, borderRadius: 18 },
  permissionCard: { backgroundColor: colors.surface, padding: 20, borderRadius: 18, marginTop: 30 },
  confirmCard: { backgroundColor: colors.surface, borderColor: colors.border, borderWidth: 1, borderRadius: 22, padding: 22, marginTop: 40 },
});
