const API_BASE =
  process.env.EXPO_PUBLIC_API_URL ?? 'https://daodes.space/api/messenger/v1';

export type MessengerUser = {
  id: number;
  name: string;
  public_key: string | null;
  seed_version: number;
};

type LoginResponse = {
  status: 'success';
  token_type: 'Bearer';
  access_token: string;
  user: MessengerUser;
};

async function request<T>(
  path: string,
  options: {
    token?: string;
    method?: 'GET' | 'POST';
    body?: Record<string, unknown>;
  } = {},
): Promise<T> {
  const response = await fetch(`${API_BASE}${path}`, {
    method: options.method ?? 'GET',
    headers: {
      Accept: 'application/json',
      ...(options.body ? { 'Content-Type': 'application/json' } : {}),
      ...(options.token ? { Authorization: `Bearer ${options.token}` } : {}),
    },
    ...(options.body ? { body: JSON.stringify(options.body) } : {}),
  });

  const data = await response.json().catch(() => ({}));
  if (!response.ok) {
    throw new Error(
      typeof data.message === 'string'
        ? data.message
        : `Ошибка сервера: ${response.status}`,
    );
  }
  return data as T;
}

export async function login(
  name: string,
  password: string,
  deviceName: string,
): Promise<LoginResponse> {
  return request<LoginResponse>('/auth/login', {
    method: 'POST',
    body: { name, password, device_name: deviceName },
  });
}

export async function getMe(token: string): Promise<MessengerUser> {
  const data = await request<{ user: MessengerUser }>('/me', { token });
  return data.user;
}

export async function logout(token: string): Promise<void> {
  await request<{ status: string }>('/auth/logout', {
    method: 'POST',
    token,
  });
}

export type QrLoginDetails = {
  status: 'pending';
  browser_name: string;
  expires_at: string;
};

export async function getQrLoginDetails(
  challenge: string,
  token: string,
): Promise<QrLoginDetails> {
  return request<QrLoginDetails>(`/auth/qr/${challenge}`, { token });
}

export async function approveQrLogin(
  challenge: string,
  token: string,
): Promise<void> {
  await request<{ status: string }>(`/auth/qr/${challenge}/approve`, {
    method: 'POST',
    token,
  });
}
