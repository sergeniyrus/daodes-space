export type Employee = {
  id: number;
  name: string;
  phone: string;
  organizations: { id: number; name: string; role: string }[];
};

export type EmployeeNotification = {
  id: number;
  title: string;
  message: string;
  event_type: string;
  read_at: string | null;
  created_at: string | null;
  order_id: number | null;
  feedback_id: number | null;
};

export type Order = {
  id: number;
  order_number: string;
  status: string;
  payment_status: string;
  payment_method: string;
  fulfillment_type: string;
  customer_name?: string;
  customer_phone?: string;
  delivery_address?: unknown;
  total: string | number;
  currency: string;
  items: { id: number; name?: string; menu_item_name?: string; quantity: number; price?: string | number }[];
  assignments?: { employee_id: number; role: string; unassigned_at?: string | null; employee?: { name: string } }[];
};

const API_URL = (process.env.EXPO_PUBLIC_API_URL || "https://daodes.space/api/employee/v1").replace(/\/$/, "");
const API_ORIGIN = new URL(API_URL).origin;
let token: string | null = null;

export function setApiToken(value: string | null) {
  token = value;
}

function employeeQrChallengeFromUrl(value: string): string {
  let parsed: URL;
  try {
    parsed = new URL(value);
  } catch {
    throw new Error("Это не ссылка подтверждения DAODES.");
  }

  if (parsed.protocol !== "https:" || parsed.origin !== API_ORIGIN) {
    throw new Error("QR-код принадлежит неизвестному сайту. Откройте QR-код на DAODES.");
  }

  const match = parsed.pathname.match(/^\/staff\/login\/qr\/([0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12})$/i);
  if (!match) throw new Error("В QR-коде нет действительного запроса входа сотрудника.");
  return match[1];
}

async function request<T>(path: string, options: RequestInit = {}): Promise<T> {
  const headers = new Headers(options.headers || {});
  headers.set("Accept", "application/json");
  if (options.body && !headers.has("Content-Type")) headers.set("Content-Type", "application/json");
  if (token) headers.set("Authorization", `Bearer ${token}`);

  let response: Response;
  try {
    response = await fetch(`${API_URL}${path}`, { ...options, headers });
  } catch {
    throw new Error("Нет соединения с сервером. Проверьте интернет и повторите попытку.");
  }

  const body = await response.json().catch(() => ({}));
  if (!response.ok) {
    const validation = body?.errors && Object.values(body.errors).flat().join("\n");
    throw new Error(validation || body?.message || `Ошибка сервера: ${response.status}`);
  }
  return body as T;
}

const json = (method: string, data?: unknown): RequestInit => ({
  method,
  ...(data === undefined ? {} : { body: JSON.stringify(data) }),
});

export const api = {
  login: (phone: string, password: string) =>
    request<{ token: string; employee: Employee }>("/auth/login", json("POST", { phone, password, device_name: "DAODES Employee Android" })),
  me: () => request<{ employee: Employee }>("/me"),
  logout: () => request<{ message: string }>("/auth/logout", json("POST")),
  employeeQrChallengeFromUrl,
  approveQrLogin: (challenge: string) =>
    request<{ status: string; message: string }>(`/auth/qr/${encodeURIComponent(challenge)}/approve`, json("POST")),
  requestActivation: (phone: string, organization_id: number) =>
    request<{ message: string }>("/activation/request", json("POST", { phone, organization_id })),
  activate: (phone: string, organization_id: number, code: string, password: string) =>
    request<{ message: string }>("/activation/confirm", json("POST", { phone, organization_id, code, password, password_confirmation: password })),
  requestRecovery: (phone: string) =>
    request<{ message: string }>("/password/recovery/request", json("POST", { phone })),
  resetPassword: (phone: string, code: string, password: string) =>
    request<{ message: string }>("/password/recovery/reset", json("POST", { phone, code, password, password_confirmation: password })),
  organizationContext: (organizationId: number) =>
    request<{ organization: { id: number; name: string }; membership: { role: string } }>(`/organizations/${organizationId}/context`),
  orders: (organizationId: number) =>
    request<{ data: { data: Order[] } }>(`/organizations/${organizationId}/orders`),
  order: (organizationId: number, orderId: number) =>
    request<{ data: Order }>(`/organizations/${organizationId}/orders/${orderId}`),
  claim: (organizationId: number, orderId: number) =>
    request<{ message: string }>(`/organizations/${organizationId}/orders/${orderId}/claim`, json("POST")),
  updateStatus: (organizationId: number, orderId: number, status: string) =>
    request<{ message: string }>(`/organizations/${organizationId}/orders/${orderId}/status`, json("PATCH", { status })),
  receivePayment: (organizationId: number, orderId: number) =>
    request<{ message: string }>(`/organizations/${organizationId}/orders/${orderId}/payment`, json("PATCH")),
  adminOverview: (organizationId: number) =>
    request<{ organization: { id: number; name: string }; stats: Record<string, number>; paid_today: string | number }>(`/organizations/${organizationId}/admin/overview`),
  adminTeam: (organizationId: number) =>
    request<{ data: { id: number; name: string; phone: string; role: string; status: string; last_seen_at: string | null }[] }>(`/organizations/${organizationId}/admin/team`),
  adminInviteEmployee: (organizationId: number, name: string, phone: string, role: "cook" | "courier") =>
    request<{ message: string; data: { status: string; organization_id: number } }>(`/organizations/${organizationId}/admin/team/invite`, json("POST", { name, phone, role })),
  adminUpdateEmployee: (organizationId: number, membershipId: number, data: { role?: "cook" | "courier"; status?: "active" | "blocked" }) =>
    request<{ message: string }>(`/organizations/${organizationId}/admin/team/${membershipId}`, json("PATCH", data)),
  organizationChat: (organizationId: number) =>
    request<{ data: { id: number; employee_id: number; employee_name: string; body: string; created_at: string }[] }>(`/organizations/${organizationId}/chat`),
  sendOrganizationMessage: (organizationId: number, body: string) =>
    request<{ message: string; data: { id: number; employee_id: number; employee_name: string; body: string; created_at: string } }>(`/organizations/${organizationId}/chat`, json("POST", { body })),
  notifications: (organizationId: number) =>
    request<{ unread_count: number; notifications: EmployeeNotification[] }>("/organizations/" + organizationId + "/notifications"),
  markNotificationRead: (organizationId: number, notificationId: number) =>
    request<{ marked_read: boolean }>("/organizations/" + organizationId + "/notifications/" + notificationId + "/read", json("POST")),
  adminOrders: (organizationId: number, filters: { q?: string; status?: string; payment_status?: string } = {}) => {
    const params = new URLSearchParams();
    Object.entries(filters).forEach(([key, value]) => {
      if (value) params.set(key, value);
    });
    const query = params.toString();
    return request<{ data: { data: Order[] } }>(
      `/organizations/${organizationId}/admin/orders${query ? `?${query}` : ""}`
    );
  },

  adminUpdateStatus: (organizationId: number, orderId: number, status: string) =>
    request<{ message: string; data: Order }>(
      `/organizations/${organizationId}/admin/orders/${orderId}/status`,
      json("PATCH", { status })
    ),
  adminReceivePayment: (organizationId: number, orderId: number) =>
    request<{ message: string }>(
      `/organizations/${organizationId}/admin/orders/${orderId}/payment`,
      json("PATCH")
    ),

};
