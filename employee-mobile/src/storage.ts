import AsyncStorage from "@react-native-async-storage/async-storage";
import * as SecureStore from "expo-secure-store";
import type { Order } from "./api";

const TOKEN_KEY = "daodes.employee.token";
const CACHE_PREFIX = "daodes.employee.orders.";
const THEME_KEY = "daodes.employee.theme";

export const storage = {
  getToken: () => SecureStore.getItemAsync(TOKEN_KEY),
  saveToken: (token: string) => SecureStore.setItemAsync(TOKEN_KEY, token),
  clearToken: () => SecureStore.deleteItemAsync(TOKEN_KEY),
  getTheme: () => AsyncStorage.getItem(THEME_KEY),
  saveTheme: (theme: string) => AsyncStorage.setItem(THEME_KEY, theme),
  saveOrders: (organizationId: number, orders: Order[]) =>
    AsyncStorage.setItem(CACHE_PREFIX + organizationId, JSON.stringify({ savedAt: new Date().toISOString(), orders })),
  getOrders: async (organizationId: number): Promise<{ savedAt: string; orders: Order[] } | null> => {
    const value = await AsyncStorage.getItem(CACHE_PREFIX + organizationId);
    if (!value) return null;
    try { return JSON.parse(value); } catch { return null; }
  },
};
