import nacl from 'tweetnacl';

/**
 * Accept only the canonical DAODES browser-login QR URL.
 * Query strings and fragments are ignored; lookalike hosts and insecure URLs
 * are rejected before making an authenticated API request.
 */
export function parseBrowserLoginQr(value: string): string | null {
  const raw = String(value ?? '').trim();
  if (!raw) return null;

  try {
    const url = new URL(raw);
    const host = url.hostname.toLowerCase();
    if (url.protocol !== 'https:' || !['daodes.space', 'www.daodes.space'].includes(host)) {
      return null;
    }

    const match = url.pathname.match(/^\/login\/qr\/([0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12})\/?$/i);
    return match?.[1] ?? null;
  } catch {
    return null;
  }
}

export type DevicePairingQr = {
  challengeId: string;
  joinCapability: string;
  expiresAt: number;
};

export function parseDevicePairingQr(value: string, nowSeconds = Math.floor(Date.now() / 1000)): DevicePairingQr | null {
  const raw = String(value ?? '').trim();
  if (!raw) return null;

  try {
    const url = new URL(raw);
    if (url.protocol !== 'https:' || !['daodes.space', 'www.daodes.space'].includes(url.hostname.toLowerCase())) {
      return null;
    }
    if (url.pathname !== '/deschat/download') return null;

    const fragment = new URLSearchParams(url.hash.replace(/^#/, ''));
    const challengeId = fragment.get('challenge') || '';
    const joinCapability = fragment.get('cap') || '';
    const expiresAt = Number(fragment.get('expires'));
    if (fragment.get('device-pair') !== 'v1'
      || !/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i.test(challengeId)
      || !/^[A-Za-z0-9_-]{43}$/.test(joinCapability)
      || !Number.isInteger(expiresAt)
      || expiresAt <= nowSeconds
      || expiresAt > nowSeconds + 180) {
      return null;
    }

    return { challengeId, joinCapability, expiresAt };
  } catch {
    return null;
  }
}

const DEVICE_PAIRING_WORDS = [
  'абрикос','аврора','адрес','аккорд','алмаз','альфа','апрель','аромат',
  'бабочка','баланс','банан','берег','билет','бирюза','бобр','бриз',
  'вагон','ветер','вишня','вокзал','волна','ворон','восход','выбор',
  'газета','галактика','гвоздика','геометрия','гитара','глобус','голубь','город',
  'дельфин','дерево','дождь','дорога','дракон','дружба','дуб','дым',
  'ежевика','единство','ель','жемчуг','журнал','завтра','закат','звезда',
  'игра','изумруд','июнь','йогурт','кактус','камень','капля','картина',
  'касание','кедр','клен','книга','комета','корабль','космос','кристалл',
] as const;

export function calculateDevicePairingSafetyCode(state: {
  origin: string;
  challenge_id: string;
  join_nonce: string;
  authorized_device: {
    device_id: string;
    device_name: string;
    device_public_key: string;
  };
  device: {
    device_id: string;
    device_name: string;
    device_public_key: string;
    client_nonce: string;
  };
}): string {
  const transcript = [
    'DAODES-DESCHAT-PAIRING-V1',
    state.origin,
    state.challenge_id,
    state.authorized_device.device_id,
    state.authorized_device.device_name,
    state.authorized_device.device_public_key,
    state.join_nonce,
    state.device.device_id,
    state.device.device_name,
    state.device.device_public_key,
    state.device.client_nonce,
  ].join('\n');
  const digest = nacl.hash(new TextEncoder().encode(transcript));
  return Array.from(digest.slice(0, 6), byte => DEVICE_PAIRING_WORDS[byte & 63]).join(' · ');
}
