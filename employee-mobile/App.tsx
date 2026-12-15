import React, { useCallback, useEffect, useMemo, useState } from "react";
import {
  ActivityIndicator, KeyboardAvoidingView, Platform, Pressable, RefreshControl,
  ScrollView, StatusBar, StyleSheet, Text, TextInput, View,
} from "react-native";
import { api, ApiError, setApiToken, type Employee, type Order } from "./src/api";
import { storage } from "./src/storage";

type Mode = "login" | "activate" | "recovery";
type Screen = "organizations" | "home" | "orders" | "team" | "chat" | "notifications" | "settings";

type ThemePalette = {
  id: string; name: string; description: string;
  background: string; surface: string; text: string; muted: string; border: string;
  primary: string; primarySoft: string; accent: string; bubble: string; input: string;
};
const THEMES: ThemePalette[] = [
  { id: "aurora", name: "Aurora", description: "Бирюзовый цифровой стиль", background: "#071c2b", surface: "#102d40", text: "#ecf8ff", muted: "#9db8c8", border: "#24465b", primary: "#19b6c8", primarySoft: "#173f4e", accent: "#7cddcf", bubble: "#12394b", input: "#0c2638" },
  { id: "nordic", name: "Nordic", description: "Сдержанная северная палитра", background: "#eef2f5", surface: "#ffffff", text: "#1e293b", muted: "#64748b", border: "#dbe3eb", primary: "#52718d", primarySoft: "#e7eef5", accent: "#b58b62", bubble: "#f1f5f9", input: "#f8fafc" },
  { id: "minimal", name: "Minimal", description: "Чистый светлый интерфейс", background: "#f4f6f3", surface: "#ffffff", text: "#263126", muted: "#718071", border: "#e5e9e3", primary: "#647a45", primarySoft: "#e7ede2", accent: "#8b5034", bubble: "#f3f6ef", input: "#fbfcfa" },
  { id: "editorial", name: "Editorial", description: "Графит и тёплая бумага", background: "#f1eee8", surface: "#fffdf9", text: "#282521", muted: "#777064", border: "#e6dfd4", primary: "#3e4b46", primarySoft: "#e9eee9", accent: "#b26d45", bubble: "#f4eee6", input: "#fffaf3" },
  { id: "neon", name: "Neon", description: "Тёмная тема с яркими акцентами", background: "#090b16", surface: "#13172a", text: "#f3f4ff", muted: "#a0a5c0", border: "#2b3150", primary: "#8b5cf6", primarySoft: "#292044", accent: "#22d3ee", bubble: "#1a2039", input: "#101528" },
  { id: "warm", name: "Warm", description: "Тёплые природные оттенки", background: "#f7f0e7", surface: "#fffaf3", text: "#3b2d23", muted: "#8b7968", border: "#ead9c6", primary: "#a45f35", primarySoft: "#f3e4d5", accent: "#71824d", bubble: "#f7eadc", input: "#fffdf9" },
  { id: "glass", name: "Glass", description: "Глубокое стекло и холодный свет", background: "#0b1420", surface: "#172535", text: "#edf5ff", muted: "#9fb0c3", border: "#31465c", primary: "#4f9bd8", primarySoft: "#233b52", accent: "#9b8cff", bubble: "#1c344a", input: "#102031" },
];
let styles: any;

styles = createStyles(THEMES[2]);

export default function App() {
  const [mode, setMode] = useState<Mode>("login");
  const [screen, setScreen] = useState<Screen>("organizations");
  const [employee, setEmployee] = useState<Employee | null>(null);
  const [organizationId, setOrganizationId] = useState<number | null>(null);
  const [role, setRole] = useState("");
  const [phone, setPhone] = useState("");
  const [password, setPassword] = useState("");
  const [code, setCode] = useState("");
  const [orgInput, setOrgInput] = useState("");
  const [busy, setBusy] = useState(false);
  const [refreshing, setRefreshing] = useState(false);
  const [message, setMessage] = useState("");
  const [orders, setOrders] = useState<Order[]>([]);
  const [cachedAt, setCachedAt] = useState<string | null>(null);
  const [overview, setOverview] = useState<Record<string, number> | null>(null);
  const [paidToday, setPaidToday] = useState<string | number>(0);
  const [team, setTeam] = useState<{ id: number; name: string; phone: string; role: string; status: string; last_seen_at: string | null }[]>([]);
  const [inviteName, setInviteName] = useState("");
  const [invitePhone, setInvitePhone] = useState("");
  const [inviteRole, setInviteRole] = useState<"cook" | "courier">("cook");
  const [chatMessages, setChatMessages] = useState<{ id: number; employee_id: number; employee_name: string; body: string; created_at: string }[]>([]);
  const [chatDraft, setChatDraft] = useState("");
  const [notifications, setNotifications] = useState<{ id: number; title: string; message: string; event_type: string; read_at: string | null; created_at: string | null; order_id: number | null; feedback_id: number | null }[]>([]);
  const [unreadCount, setUnreadCount] = useState(0);
  const [orderSearch, setOrderSearch] = useState("");
  const [orderStatusFilter, setOrderStatusFilter] = useState("all");
  const [orderPaymentFilter, setOrderPaymentFilter] = useState("all");
  const [selectedTheme, setSelectedTheme] = useState("minimal");

  const selectedOrganization = useMemo(
    () => employee?.organizations.find(item => item.id === organizationId) || null,
    [employee, organizationId]
  );

  const loadSession = useCallback(async () => {
    const savedToken = await storage.getToken();
    if (!savedToken) return;
    setApiToken(savedToken);
    try {
      const result = await api.me();
      setEmployee(result.employee);
      setScreen("organizations");
    } catch (error) {
      // Не уничтожаем сохранённую сессию из-за временной сетевой/серверной ошибки.
      // Токен удаляем только когда сервер явно отклонил авторизацию.
      if (error instanceof ApiError && [401, 403].includes(error.status)) {
        setApiToken(null);
        await storage.clearToken();
      } else {
        setMessage(error instanceof Error
          ? `Не удалось восстановить сессию: ${error.message}`
          : "Не удалось восстановить сессию. Проверьте соединение и повторите запуск.");
      }
    }
  }, []);

  useEffect(() => { loadSession(); }, [loadSession]);

  useEffect(() => {
    storage.getTheme().then(id => {
      const saved = THEMES.find(item => item.id === id);
      if (saved) {
        styles = createStyles(saved);
        setSelectedTheme(saved.id);
      }
    }).catch(() => undefined);
  }, []);

  const chooseTheme = (id: string) => {
    const next = THEMES.find(item => item.id === id);
    if (!next) return;
    styles = createStyles(next);
    setSelectedTheme(id);
    storage.saveTheme(id).catch(() => setMessage("Не удалось сохранить тему на устройстве."));
  };


  const loadOrders = useCallback(async (id: number, currentRole: string) => {
    const cached = await storage.getOrders(id);
    if (cached) {
      setOrders(cached.orders);
      setCachedAt(cached.savedAt);
    }
    try {
      const result = currentRole === "admin"
        ? await api.adminOrders(id, {
            q: orderSearch.trim() || undefined,
            status: orderStatusFilter === "all" ? undefined : orderStatusFilter,
            payment_status: orderPaymentFilter === "all" ? undefined : orderPaymentFilter,
          })
        : await api.orders(id);
      const rows = result.data?.data || [];
      setOrders(rows);
      setCachedAt(null);
      await storage.saveOrders(id, rows);
    } catch (error) {
      if (!cached) throw error;
      setMessage(error instanceof Error ? error.message : "Показан последний сохранённый список.");
    }
  }, [orderSearch, orderStatusFilter, orderPaymentFilter]);

  const loadChat = useCallback(async (id: number) => {
    const result = await api.organizationChat(id);
    setChatMessages(result.data);
  }, []);

  const inviteEmployee = async () => {
    if (!organizationId || !invitePhone.trim()) { setMessage("Укажите телефон с подтверждённым номером."); return; }
    setBusy(true); setMessage("");
    try {
      const result = await api.adminInviteEmployee(organizationId, inviteName.trim(), invitePhone.trim(), inviteRole);
      const staff = await api.adminTeam(organizationId);
      setTeam(staff.data); setInviteName(""); setInvitePhone(""); setMessage(result.data.status === "pending" ? result.message + " ID организации для активации: " + result.data.organization_id : result.message);
    } catch (error) { setMessage(error instanceof Error ? error.message : "Не удалось добавить сотрудника."); }
    finally { setBusy(false); }
  };

  const updateEmployee = async (id: number, data: { role?: "cook" | "courier"; status?: "active" | "blocked" }) => {
    if (!organizationId) return;
    setBusy(true); setMessage("");
    try {
      await api.adminUpdateEmployee(organizationId, id, data);
      const staff = await api.adminTeam(organizationId); setTeam(staff.data);
    } catch (error) { setMessage(error instanceof Error ? error.message : "Не удалось изменить доступ."); }
    finally { setBusy(false); }
  };

  const sendChatMessage = async () => {
    if (!organizationId || !chatDraft.trim() || busy) return;
    setBusy(true); setMessage("");
    try {
      const result = await api.sendOrganizationMessage(organizationId, chatDraft.trim());
      setChatMessages(current => [...current, result.data].slice(-100)); setChatDraft("");
    } catch (error) { setMessage(error instanceof Error ? error.message : "Не удалось отправить сообщение."); }
    finally { setBusy(false); }
  };

  const loadNotifications = useCallback(async (id: number) => {
    const result = await api.notifications(id);
    setNotifications(result.notifications);
    setUnreadCount(result.unread_count);
  }, []);

  const loadOrganization = useCallback(async (id: number) => {
    setBusy(true);
    setMessage("");
    try {
      const context = await api.organizationContext(id);
      setOrganizationId(id);
      setRole(context.membership.role);
      setScreen("home");
      await loadNotifications(id);
      if (context.membership.role === "admin") {
        const [stats, staff] = await Promise.all([api.adminOverview(id), api.adminTeam(id)]);
        await loadOrders(id, "admin");
        setOverview(stats.stats);
        setPaidToday(stats.paid_today);
        setTeam(staff.data);
      } else if (context.membership.role === "cook" || context.membership.role === "courier") {
        await loadOrders(id, context.membership.role);
      } else {
        setOrders([]);
      }
    } catch (error) {
      setMessage(error instanceof Error ? error.message : "Не удалось открыть организацию.");
    } finally {
      setBusy(false);
    }
  }, [loadOrders, loadNotifications, loadChat]);

  const refresh = useCallback(async () => {
    if (!organizationId) return;
    setRefreshing(true);
    setMessage("");
    try {
      await loadNotifications(organizationId).catch(() => undefined);
      if (screen === "chat") await loadChat(organizationId);
      if (role === "admin") {
        const [stats, staff] = await Promise.all([api.adminOverview(organizationId), api.adminTeam(organizationId)]);
        setOverview(stats.stats);
        setPaidToday(stats.paid_today);
        setTeam(staff.data);
        if (screen === "orders") await loadOrders(organizationId, role);
        loadNotifications(organizationId).catch(() => undefined);
      } else if (role === "cook" || role === "courier") {
        await loadOrders(organizationId, role);
      }
    } catch (error) {
      setMessage(error instanceof Error ? error.message : "Не удалось обновить данные.");
    } finally {
      setRefreshing(false);
    }
  }, [organizationId, role, screen, loadOrders, loadNotifications, loadChat]);

  useEffect(() => {
    if (!employee || !organizationId) return;
    const timer = setInterval(() => {
      loadNotifications(organizationId).catch(() => undefined);
      if (screen === "chat") loadChat(organizationId).catch(() => undefined);
      if (role === "admin") {
        Promise.all([api.adminOverview(organizationId), api.adminTeam(organizationId)])
          .then(([stats, staff]) => {
            setOverview(stats.stats);
            setPaidToday(stats.paid_today);
            setTeam(staff.data);
          })
          .catch(() => undefined);
        if (screen === "orders") loadOrders(organizationId, role).catch(() => undefined);
      } else if (role === "cook" || role === "courier") {
        loadOrders(organizationId, role).catch(() => undefined);
        loadNotifications(organizationId).catch(() => undefined);
      }
    }, 25000);
    return () => clearInterval(timer);
  }, [employee, organizationId, role, screen, loadOrders, loadNotifications, loadChat]);

  const doLogin = async () => {
    setBusy(true); setMessage("");
    try {
      const result = await api.login(phone.trim(), password);
      setApiToken(result.access_token);
      await storage.saveToken(result.access_token);
      setEmployee(result.employee);
      setScreen("organizations");
      setMode("login");
      setPassword("");
    } catch (error) {
      setMessage(error instanceof Error ? error.message : "Не удалось войти.");
    } finally { setBusy(false); }
  };

  const requestActivation = async () => {
    const id = Number(orgInput);
    if (!Number.isInteger(id) || id < 1) { setMessage("Укажите ID организации из приглашения."); return; }
    setBusy(true); setMessage("");
    try { const result = await api.requestActivation(phone.trim(), id); setMessage(result.message); }
    catch (error) { setMessage(error instanceof Error ? error.message : "Не удалось запросить код."); }
    finally { setBusy(false); }
  };

  const confirmActivation = async () => {
    const id = Number(orgInput);
    setBusy(true); setMessage("");
    try {
      const result = await api.activate(phone.trim(), id, code.trim(), password);
      setMessage(result.message);
      setMode("login");
      setPassword("");
      setCode("");
    } catch (error) { setMessage(error instanceof Error ? error.message : "Активация не выполнена."); }
    finally { setBusy(false); }
  };

  const requestRecovery = async () => {
    setBusy(true); setMessage("");
    try { const result = await api.requestRecovery(phone.trim()); setMessage(result.message); }
    catch (error) { setMessage(error instanceof Error ? error.message : "Не удалось запросить код."); }
    finally { setBusy(false); }
  };

  const resetPassword = async () => {
    setBusy(true); setMessage("");
    try {
      const result = await api.resetPassword(phone.trim(), code.trim(), password);
      setMessage(result.message);
      setMode("login"); setPassword(""); setCode("");
    } catch (error) { setMessage(error instanceof Error ? error.message : "Не удалось изменить пароль."); }
    finally { setBusy(false); }
  };

  const logout = async () => {
    try { await api.logout(); } catch { /* local token is still removed */ }
    setApiToken(null);
    await storage.clearToken();
    setEmployee(null); setOrganizationId(null); setOrders([]); setOverview(null); setTeam([]); setNotifications([]); setUnreadCount(0);
    setMode("login"); setScreen("organizations");
  };

  const orderAction = async (order: Order, action: "claim" | "status" | "payment", status?: string) => {
    if (!organizationId) return;
    setBusy(true); setMessage("");
    try {
      if (action === "claim") await api.claim(organizationId, order.id);
      if (action === "status" && status) {
        if (role === "admin") await api.adminUpdateStatus(organizationId, order.id, status);
        else await api.updateStatus(organizationId, order.id, status);
      }
      if (action === "payment") {
        if (role === "admin") await api.adminReceivePayment(organizationId, order.id);
        else await api.receivePayment(organizationId, order.id);
      }
      await loadOrders(organizationId, role);
    } catch (error) { setMessage(error instanceof Error ? error.message : "Действие не выполнено."); }
    finally { setBusy(false); }
  };

  const title = selectedOrganization?.name || "DAODES Сотрудник";
  const showAuth = !employee;

  return (
    <View style={styles.root}>
      <StatusBar barStyle={["aurora", "neon", "glass"].includes(selectedTheme) ? "light-content" : "dark-content"} />
      <View style={styles.header}>
        <View>
          <Text style={styles.brand}>DAODES</Text>
          <Text style={styles.headerTitle}>{showAuth ? "Рабочее приложение" : title}</Text>
        </View>
        {employee ? <View style={styles.headerActions}><Pressable onPress={() => setScreen("settings")}><Text style={styles.headerAction}>Оформление</Text></Pressable><Pressable onPress={logout}><Text style={styles.headerAction}>Выйти</Text></Pressable></View> : null}
      </View>

      {showAuth ? (
        <KeyboardAvoidingView style={styles.flex} behavior={Platform.OS === "ios" ? "padding" : undefined}>
          <ScrollView contentContainerStyle={styles.authContent} keyboardShouldPersistTaps="handled">
            <Text style={styles.heroTitle}>{mode === "login" ? "Вход сотрудника" : mode === "activate" ? "Активация доступа" : "Восстановление пароля"}</Text>
            <Text style={styles.muted}>Используйте номер телефона, указанный менеджером организации.</Text>
            <Field label="Телефон" value={phone} onChangeText={setPhone} placeholder="+79991234567" keyboardType="phone-pad" />
            {mode === "activate" ? <Field label="ID организации" value={orgInput} onChangeText={setOrgInput} keyboardType="number-pad" placeholder="Например, 2" /> : null}
            {mode !== "login" && mode !== "activate" ? <Field label="Код из SMS" value={code} onChangeText={setCode} keyboardType="number-pad" placeholder="6 цифр" /> : null}
            {mode === "activate" ? <Field label="Код из SMS" value={code} onChangeText={setCode} keyboardType="number-pad" placeholder="6 цифр" /> : null}
            {mode !== "recovery" || code.length > 0 ? <Field label={mode === "recovery" ? "Новый пароль" : "Пароль"} value={password} onChangeText={setPassword} secureTextEntry placeholder="Не менее 10 символов" /> : null}
            {mode === "login" ? (
              <>
                <PrimaryButton title="Войти" onPress={doLogin} busy={busy} />
                <View style={styles.linkRow}>
                  <Text onPress={() => { setMode("activate"); setMessage(""); }} style={styles.link}>Первый вход / активация</Text>
                  <Text onPress={() => { setMode("recovery"); setMessage(""); setCode(""); setPassword(""); }} style={styles.link}>Забыли пароль?</Text>
                </View>
              </>
            ) : mode === "activate" ? (
              <>
                <PrimaryButton title="Запросить SMS-код" onPress={requestActivation} busy={busy} />
                <PrimaryButton title="Подтвердить и задать пароль" onPress={confirmActivation} busy={busy} secondary />
                <Text onPress={() => { setMode("login"); setMessage(""); }} style={styles.link}>Назад ко входу</Text>
              </>
            ) : (
              <>
                <PrimaryButton title="Запросить SMS-код" onPress={requestRecovery} busy={busy} />
                <PrimaryButton title="Сохранить новый пароль" onPress={resetPassword} busy={busy} secondary />
                <Text onPress={() => { setMode("login"); setMessage(""); }} style={styles.link}>Назад ко входу</Text>
              </>
            )}
            {message ? <Text style={styles.message}>{message}</Text> : null}
          </ScrollView>
        </KeyboardAvoidingView>
      ) : !organizationId && screen !== "settings" ? (
        <ScrollView contentContainerStyle={styles.content}>
          <Text style={styles.heroTitle}>Выберите организацию</Text>
          {employee?.organizations.map(org => (
            <Pressable key={org.id} style={styles.orgCard} onPress={() => loadOrganization(org.id)}>
              <View style={styles.flex}><Text style={styles.cardTitle}>{org.name}</Text><Text style={styles.muted}>Роль: {roleName(org.role)}</Text></View>
              <Text style={styles.chevron}>›</Text>
            </Pressable>
          ))}
          {!employee?.organizations.length ? <Text style={styles.message}>Нет активных организаций. Обратитесь к менеджеру.</Text> : null}
          {message ? <Text style={styles.message}>{message}</Text> : null}
        </ScrollView>
      ) : (
        <>
          <View style={styles.nav}>
            <NavButton label="Обзор" active={screen === "home"} onPress={() => setScreen("home")} />
            {role !== "admin" ? <NavButton label="Заказы" active={screen === "orders"} onPress={() => setScreen("orders")} /> : <>
              <NavButton label="Заказы" active={screen === "orders"} onPress={() => setScreen("orders")} />
              <NavButton label="Команда" active={screen === "team"} onPress={() => setScreen("team")} />
            </>}
            <NavButton label="Чат" active={screen === "chat"} onPress={() => { setScreen("chat"); organizationId && loadChat(organizationId).catch(error => setMessage(error.message)); }} />
            <NavButton label={unreadCount ? `Уведомления ${unreadCount}` : "Уведомления"} active={screen === "notifications"} onPress={() => setScreen("notifications")} />
            <NavButton label="Тема" active={screen === "settings"} onPress={() => setScreen("settings")} />
            <Pressable onPress={() => { setOrganizationId(null); setScreen("organizations"); }}><Text style={styles.navText}>Организации</Text></Pressable>
          </View>
          <ScrollView
            contentContainerStyle={styles.content}
            refreshControl={<RefreshControl refreshing={refreshing} onRefresh={refresh} />}
          >
            {screen === "home" ? (
              role === "admin" ? <AdminOverview stats={overview} paidToday={paidToday} /> :
                <View style={styles.panel}><Text style={styles.heroTitle}>{roleName(role)}</Text><Text style={styles.muted}>Операционная очередь организации. Потяните экран вниз для обновления.</Text><PrimaryButton title="Открыть заказы" onPress={() => setScreen("orders")} busy={busy} /></View>
            ) : screen === "settings" ? (
              <View style={styles.panel}>
                <Text style={styles.sectionTitle}>Оформление приложения</Text>
                <Text style={styles.muted}>Выберите тему для всех экранов DAODES Employee. Выбор сохраняется на этом устройстве.</Text>
                {THEMES.map(item => (
                  <Pressable key={item.id} onPress={() => chooseTheme(item.id)} style={[styles.themeCard, selectedTheme === item.id && styles.themeCardActive]}>
                    <View style={[styles.themeSwatch, { backgroundColor: item.primary }]}>
                      <View style={[styles.themeSwatchDot, { backgroundColor: item.surface }]} />
                      <View style={[styles.themeSwatchDot, { backgroundColor: item.accent }]} />
                      <View style={[styles.themeSwatchDot, { backgroundColor: item.background, borderColor: item.border, borderWidth: 1 }]} />
                    </View>
                    <View style={styles.flex}>
                      <Text style={styles.cardTitle}>{item.name}</Text>
                      <Text style={styles.muted}>{item.description}</Text>
                    </View>
                    <Text style={styles.themeSelected}>{selectedTheme === item.id ? "✓" : "○"}</Text>
                  </Pressable>
                ))}
                <Text style={styles.muted}>Активная тема: {THEMES.find(item => item.id === selectedTheme)?.name || "Minimal"}</Text>
              </View>
            ) : screen === "notifications" ? (
              <View style={styles.panel}>
                <Text style={styles.sectionTitle}>Уведомления</Text>
                {notifications.map(item => <Pressable key={item.id} style={styles.teamRow} onPress={async () => { if (!organizationId) return; try { await api.markNotificationRead(organizationId, item.id); await loadNotifications(organizationId); } catch (error) { setMessage(error instanceof Error ? error.message : "Не удалось отметить уведомление."); } }}>
                  <View style={styles.flex}><Text style={styles.cardTitle}>{item.title}</Text><Text style={styles.muted}>{item.message}</Text><Text style={styles.muted}>{item.created_at ? new Date(item.created_at).toLocaleString() : ""}</Text></View><Text style={styles.status}>{item.read_at ? "Прочитано" : "Новое"}</Text>
                </Pressable>)}
                {!notifications.length ? <Text style={styles.muted}>Уведомлений пока нет.</Text> : null}
              </View>
            ) : screen === "team" ? (
              <View style={styles.panel}>
                <Text style={styles.sectionTitle}>Управление командой</Text>
                <Text style={styles.muted}>Добавлять можно только сотрудников с подтверждённым телефоном.</Text>
                <TextInput value={inviteName} onChangeText={setInviteName} placeholder="Имя сотрудника" placeholderTextColor={THEMES.find(item => item.id === selectedTheme)?.muted || "#718071"} style={styles.searchInput} />
                <TextInput value={invitePhone} onChangeText={setInvitePhone} placeholder="+79991234567" placeholderTextColor={THEMES.find(item => item.id === selectedTheme)?.muted || "#718071"} keyboardType="phone-pad" style={styles.searchInput} />
                <View style={styles.filterRow}>
                  <FilterChip label="Повар" active={inviteRole === "cook"} onPress={() => setInviteRole("cook")} />
                  <FilterChip label="Курьер" active={inviteRole === "courier"} onPress={() => setInviteRole("courier")} />
                </View>
                <PrimaryButton title="Добавить сотрудника" onPress={inviteEmployee} busy={busy} />
                {team.map(person => <View key={person.id} style={styles.teamRow}>
                  <View style={styles.flex}>
                    <Text style={styles.cardTitle}>{person.name}</Text><Text style={styles.muted}>{person.phone} · {roleName(person.role)}</Text>
                    {person.role !== "admin" ? <View style={styles.filterRow}>
                      <FilterChip label="Повар" active={person.role === "cook"} onPress={() => updateEmployee(person.id, { role: "cook" })} />
                      <FilterChip label="Курьер" active={person.role === "courier"} onPress={() => updateEmployee(person.id, { role: "courier" })} />
                      <FilterChip label={person.status === "active" ? "Блокировать" : "Включить"} active={false} onPress={() => updateEmployee(person.id, { status: person.status === "active" ? "blocked" : "active" })} />
                    </View> : null}
                  </View><Text style={styles.status}>{person.status === "active" ? "Активен" : person.status === "pending" ? "Ожидает" : "Заблокирован"}</Text>
                </View>)}
              </View>
            ) : screen === "chat" ? (
              <View style={styles.panel}>
                <Text style={styles.sectionTitle}>Чат организации</Text>
                <Text style={styles.muted}>Общая переписка активных сотрудников. Требуется подтверждённый телефон.</Text>
                {chatMessages.map(item => <View key={item.id} style={styles.chatBubble}>
                  <Text style={styles.chatAuthor}>{item.employee_name} · {new Date(item.created_at).toLocaleTimeString()}</Text>
                  <Text style={styles.chatBody}>{item.body}</Text>
                </View>)}
                {!chatMessages.length ? <Text style={styles.muted}>Сообщений пока нет.</Text> : null}
                <TextInput value={chatDraft} onChangeText={setChatDraft} placeholder="Сообщение команде…" placeholderTextColor={THEMES.find(item => item.id === selectedTheme)?.muted || "#718071"} multiline style={styles.chatInput} />
                <PrimaryButton title="Отправить" onPress={sendChatMessage} busy={busy} />
              </View>
            ) : (
              <View style={styles.panel}>
                <Text style={styles.sectionTitle}>{role === "admin" ? "Заказы организации" : role === "cook" ? "Кухня · общая очередь" : "Доставки"}</Text>
                {role === "admin" ? (
                  <View style={styles.filterPanel}>
                    <TextInput
                      value={orderSearch}
                      onChangeText={setOrderSearch}
                      placeholder="Номер, имя или телефон клиента"
                      placeholderTextColor={THEMES.find(item => item.id === selectedTheme)?.muted || "#718071"}
                      returnKeyType="search"
                      onSubmitEditing={() => organizationId && loadOrders(organizationId, role)}
                      style={styles.searchInput}
                    />
                    <Text style={styles.filterLabel}>Статус заказа</Text>
                    <View style={styles.filterRow}>
                      {[
                        ["all", "Все"], ["new", "Новые"], ["preparing", "Готовятся"],
                        ["ready", "Готовы"], ["in_transit", "В пути"], ["delivered", "Доставлены"],
                        ["completed", "Завершены"], ["cancelled", "Отменены"],
                      ].map(([value, label]) => (
                        <FilterChip key={value} label={label} active={orderStatusFilter === value} onPress={() => setOrderStatusFilter(value)} />
                      ))}
                    </View>
                    <Text style={styles.filterLabel}>Оплата</Text>
                    <View style={styles.filterRow}>
                      {[["all", "Любая"], ["pending", "Ожидает"], ["succeeded", "Оплачено"]].map(([value, label]) => (
                        <FilterChip key={value} label={label} active={orderPaymentFilter === value} onPress={() => setOrderPaymentFilter(value)} />
                      ))}
                    </View>
                    <PrimaryButton title="Применить фильтры" onPress={() => organizationId && loadOrders(organizationId, role)} busy={busy} />
                    <Text style={styles.muted}>Показано заказов: {orders.length}. Для следующих страниц используйте серверную фильтрацию после уточнения периода.</Text>
                  </View>
                ) : null}
                {cachedAt ? <Text style={styles.warning}>Офлайн-кэш от {new Date(cachedAt).toLocaleString()}</Text> : null}
                {orders.map(order => <OrderCard key={order.id} order={order} role={role} busy={busy} onAction={orderAction} />)}
                {!orders.length ? <Text style={styles.muted}>Заказов по выбранным условиям нет.</Text> : null}
              </View>
            )}
            {message ? <Text style={styles.message}>{message}</Text> : null}
          </ScrollView>
        </>
      )}
      {busy ? <View style={styles.busy}><ActivityIndicator color="#fff" /></View> : null}
    </View>
  );
}

function Field(props: { label: string; value: string; onChangeText: (value: string) => void; placeholder?: string; secureTextEntry?: boolean; keyboardType?: "default" | "phone-pad" | "number-pad" }) {
  return <View style={styles.field}><Text style={styles.fieldLabel}>{props.label}</Text><TextInput value={props.value} onChangeText={props.onChangeText} placeholder={props.placeholder} secureTextEntry={props.secureTextEntry} keyboardType={props.keyboardType || "default"} autoCapitalize="none" style={styles.input} /></View>;
}

function PrimaryButton({ title, onPress, busy, secondary }: { title: string; onPress: () => void; busy: boolean; secondary?: boolean }) {
  return <Pressable disabled={busy} onPress={onPress} style={[styles.button, secondary && styles.buttonSecondary, busy && styles.disabled]}><Text style={[styles.buttonText, secondary && styles.buttonSecondaryText]}>{title}</Text></Pressable>;
}

function NavButton({ label, active, onPress }: { label: string; active: boolean; onPress: () => void }) {
  return <Pressable onPress={onPress}><Text style={[styles.navText, active && styles.navActive]}>{label}</Text></Pressable>;
}

function FilterChip({ label, active, onPress }: { label: string; active: boolean; onPress: () => void }) {
  return (
    <Pressable onPress={onPress} style={[styles.filterChip, active && styles.filterChipActive]}>
      <Text style={[styles.filterChipText, active && styles.filterChipTextActive]}>{label}</Text>
    </Pressable>
  );
}

function AdminOverview({ stats, paidToday }: { stats: Record<string, number> | null; paidToday: string | number }) {
  const labels: Record<string, string> = { orders_today: "Заказов сегодня", new_orders: "Новые", kitchen_orders: "На кухне", ready_orders: "Готовы", delivery_orders: "В доставке", completed_today: "Завершено сегодня", cancelled_today: "Отменено сегодня" };
  return <View style={styles.panel}><Text style={styles.sectionTitle}>Показатели сегодня</Text>{Object.entries(labels).map(([key, label]) => <View key={key} style={styles.statRow}><Text style={styles.muted}>{label}</Text><Text style={styles.statValue}>{stats?.[key] ?? "—"}</Text></View>)}<View style={styles.statRow}><Text style={styles.muted}>Оплачено сегодня</Text><Text style={styles.statValue}>{paidToday}</Text></View></View>;
}

function OrderCard({ order, role, busy, onAction }: { order: Order; role: string; busy: boolean; onAction: (order: Order, action: "claim" | "status" | "payment", status?: string) => void }) {
  const assigned = order.assignments?.some(a => a.role === "courier" && a.unassigned_at == null);
  const nextStatus = role === "cook" ? (order.status === "preparing" ? "ready" : ["new", "confirmed"].includes(order.status) ? "preparing" : null) :
    role === "courier" ? (order.status === "handed_to_courier" ? "in_transit" : order.status === "in_transit" ? "delivered" : order.status === "delivered" && order.payment_status === "succeeded" ? "completed" : null) : null;
  const managerCanCancel = role === "admin" &&
    ["new", "confirmed", "preparing", "ready"].includes(order.status) &&
    order.payment_status !== "succeeded";
  const managerCanServe = role === "admin" &&
    order.status === "ready" && order.fulfillment_type === "dine_in";
  const managerCanComplete = role === "admin" &&
    ["delivered", "issued", "served"].includes(order.status) &&
    order.payment_status === "succeeded";
  const requiredPaymentStatus = order.fulfillment_type === "delivery" ? "delivered" :
    order.fulfillment_type === "pickup" ? "issued" :
    order.fulfillment_type === "dine_in" ? "served" : "";
  const managerCanReceivePayment = role === "admin" &&
    order.payment_status === "pending" &&
    !["online", "guest_account"].includes(order.payment_method) &&
    order.status === requiredPaymentStatus;
  const itemLabel = (item: Order["items"][number]) => item.name || item.menu_item_name || "Позиция";
  return <View style={styles.orderCard}>
    <View style={styles.orderTop}><Text style={styles.cardTitle}>Заказ №{order.order_number || order.id}</Text><Text style={styles.status}>{statusName(order.status)}</Text></View>
    <Text style={styles.muted}>{order.customer_name || "Клиент"} · {order.customer_phone || "Телефон не указан"}</Text>
    {order.fulfillment_type === "delivery" && order.delivery_address ? <Text style={styles.deliveryAddress}>Адрес доставки: {formatDeliveryAddress(order.delivery_address)}</Text> : null}
    {order.items?.map(item => <Text key={item.id} style={styles.itemText}>{itemLabel(item)} × {item.quantity}</Text>)}
    <Text style={styles.total}>{order.total} {order.currency || "₽"}</Text>
    {role === "courier" && order.status === "ready" && !assigned ? <PrimaryButton title="Забрать доставку" onPress={() => onAction(order, "claim")} busy={busy} /> : null}
    {nextStatus ? <PrimaryButton title={statusButton(nextStatus)} onPress={() => onAction(order, "status", nextStatus)} busy={busy} secondary /> : null}
    {role === "courier" && order.status === "delivered" && order.payment_status === "pending" ? <PrimaryButton title="Подтвердить оплату" onPress={() => onAction(order, "payment")} busy={busy} /> : null}
    {managerCanServe ? <PrimaryButton title="Отметить подачу" onPress={() => onAction(order, "status", "served")} busy={busy} secondary /> : null}
    {managerCanReceivePayment ? <PrimaryButton title="Подтвердить получение оплаты" onPress={() => onAction(order, "payment")} busy={busy} /> : null}
    {managerCanComplete ? <PrimaryButton title="Завершить заказ" onPress={() => onAction(order, "status", "completed")} busy={busy} secondary /> : null}
    {managerCanCancel ? <PrimaryButton title="Отменить заказ" onPress={() => onAction(order, "status", "cancelled")} busy={busy} secondary /> : null}
  </View>;
}

function formatDeliveryAddress(value: unknown): string {
  if (typeof value === "string") return value;
  if (!value || typeof value !== "object") return "Адрес не указан";
  const values = Object.values(value as Record<string, unknown>)
    .filter((item): item is string | number => typeof item === "string" || typeof item === "number")
    .map(item => String(item).trim())
    .filter(Boolean);
  return values.length ? values.join(", ") : "Адрес не указан";
}

function roleName(role: string) { return ({ admin: "Администратор", cook: "Повар", courier: "Курьер", employee: "Сотрудник" } as Record<string, string>)[role] || role; }
function statusName(status: string) { return ({ new: "Новый", confirmed: "Подтверждён", preparing: "Готовится", ready: "Готов", handed_to_courier: "У курьера", in_transit: "В пути", delivered: "Доставлен", issued: "Выдан", served: "Подан", completed: "Завершён", cancelled: "Отменён" } as Record<string, string>)[status] || status; }
function statusButton(status: string) { return ({ preparing: "Начать приготовление", ready: "Отметить готовность", in_transit: "Начать доставку", delivered: "Отметить доставку", completed: "Закрыть заказ" } as Record<string, string>)[status] || "Обновить статус"; }

function createStyles(palette: ThemePalette) { return StyleSheet.create({
  root: { flex: 1, backgroundColor: palette.background },
  flex: { flex: 1 },
  header: { paddingTop: Platform.OS === "android" ? 42 : 58, paddingHorizontal: 20, paddingBottom: 16, backgroundColor: palette.surface, flexDirection: "row", justifyContent: "space-between", alignItems: "center", borderBottomWidth: 1, borderBottomColor: palette.border },
  brand: { color: palette.primary, fontSize: 12, fontWeight: "800", letterSpacing: 2 },
  headerTitle: { color: palette.text, fontSize: 19, fontWeight: "800", marginTop: 3 },
  headerAction: { color: palette.primary, fontWeight: "700" },
  headerActions: { flexDirection: "row", alignItems: "center", gap: 16 },
  authContent: { padding: 22, paddingTop: 42, gap: 14 },
  content: { padding: 16, gap: 14, paddingBottom: 36 },
  heroTitle: { color: palette.text, fontSize: 25, fontWeight: "800", marginBottom: 4 },
  muted: { color: palette.muted, fontSize: 13, lineHeight: 19 },
  field: { gap: 6 },
  fieldLabel: { color: palette.text, fontSize: 13, fontWeight: "700" },
  input: { borderWidth: 1, borderColor: palette.border, backgroundColor: palette.surface, borderRadius: 12, paddingHorizontal: 14, paddingVertical: 13, fontSize: 16, color: palette.text },
  button: { backgroundColor: palette.primary, borderRadius: 12, paddingVertical: 14, paddingHorizontal: 16, alignItems: "center", marginTop: 5 },
  buttonSecondary: { backgroundColor: palette.primarySoft, borderWidth: 1, borderColor: palette.border },
  buttonText: { color: palette.surface, fontWeight: "800", fontSize: 14 },
  buttonSecondaryText: { color: palette.primary },
  disabled: { opacity: 0.55 },
  linkRow: { flexDirection: "row", justifyContent: "space-between", gap: 12, flexWrap: "wrap" },
  link: { color: palette.primary, fontWeight: "700", paddingVertical: 8 },
  message: { color: palette.accent, backgroundColor: palette.primarySoft, padding: 12, borderRadius: 10, lineHeight: 19 },
  orgCard: { flexDirection: "row", alignItems: "center", backgroundColor: palette.surface, padding: 18, borderRadius: 14, borderWidth: 1, borderColor: palette.border },
  cardTitle: { color: palette.text, fontWeight: "800", fontSize: 15 },
  chevron: { color: palette.muted, fontSize: 28, paddingLeft: 12 },
  nav: { flexDirection: "row", flexWrap: "wrap", rowGap: 10, columnGap: 14, justifyContent: "space-around", alignItems: "center", backgroundColor: palette.surface, paddingVertical: 13, paddingHorizontal: 10, borderBottomWidth: 1, borderBottomColor: palette.border },
  navText: { color: palette.muted, fontWeight: "700", fontSize: 13 },
  navActive: { color: palette.primary },
  panel: { backgroundColor: palette.surface, borderRadius: 16, padding: 16, gap: 12, borderWidth: 1, borderColor: palette.border },
  filterPanel: { gap: 9, paddingBottom: 8 },
  searchInput: { borderWidth: 1, borderColor: palette.border, backgroundColor: palette.input, borderRadius: 11, paddingHorizontal: 13, paddingVertical: 11, fontSize: 14, color: palette.text },
  filterLabel: { color: palette.primary, fontSize: 12, fontWeight: "800", marginTop: 3 },
  filterRow: { flexDirection: "row", flexWrap: "wrap", gap: 7 },
  filterChip: { borderWidth: 1, borderColor: palette.border, backgroundColor: palette.input, borderRadius: 20, paddingHorizontal: 11, paddingVertical: 7 },
  filterChipActive: { backgroundColor: palette.primary, borderColor: palette.primary },
  filterChipText: { color: palette.muted, fontSize: 12, fontWeight: "700" },
  filterChipTextActive: { color: palette.surface },
  sectionTitle: { color: palette.text, fontSize: 19, fontWeight: "800", marginBottom: 4 },
  statRow: { flexDirection: "row", justifyContent: "space-between", alignItems: "center", paddingVertical: 8, borderBottomWidth: 1, borderBottomColor: palette.border },
  statValue: { color: palette.primary, fontSize: 18, fontWeight: "800" },
  teamRow: { flexDirection: "row", alignItems: "center", paddingVertical: 10, borderBottomWidth: 1, borderBottomColor: palette.border, gap: 8 },
  chatBubble: { alignSelf: "stretch", backgroundColor: palette.bubble, borderRadius: 12, padding: 11, borderWidth: 1, borderColor: palette.border, gap: 4 },
  chatAuthor: { color: palette.primary, fontSize: 11, fontWeight: "800" },
  chatBody: { color: "#273329", fontSize: 14, lineHeight: 20 },
  chatInput: { minHeight: 48, maxHeight: 120, borderWidth: 1, borderColor: palette.border, backgroundColor: palette.input, borderRadius: 12, paddingHorizontal: 13, paddingVertical: 11, fontSize: 14, color: palette.text, textAlignVertical: "top" },
  status: { color: palette.muted, fontSize: 12, fontWeight: "700" },
  orderCard: { borderWidth: 1, borderColor: palette.border, borderRadius: 13, padding: 13, gap: 8, marginTop: 8 },
  orderTop: { flexDirection: "row", justifyContent: "space-between", alignItems: "center", gap: 8 },
  itemText: { color: palette.text, fontSize: 13 },
  deliveryAddress: { color: palette.primary, fontSize: 13, lineHeight: 19, backgroundColor: palette.primarySoft, padding: 10, borderRadius: 9 },
  total: { color: palette.primary, fontWeight: "800", fontSize: 17, marginTop: 2 },
  warning: { color: palette.accent, fontSize: 12, paddingVertical: 4 },
  busy: { position: "absolute", bottom: 24, alignSelf: "center", backgroundColor: palette.text, borderRadius: 24, padding: 12 },
}); }
