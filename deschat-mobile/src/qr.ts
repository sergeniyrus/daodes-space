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
