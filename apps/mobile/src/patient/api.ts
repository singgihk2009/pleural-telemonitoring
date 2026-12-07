// No patient data, PINs, tokens or response bodies are logged.
export function apiBase(): string {
  const base = process.env.EXPO_PUBLIC_API_BASE_URL ?? '';
  const url = base.replace(/\/$/, '');
  if (process.env.EXPO_PUBLIC_SYNTHETIC_UAT === 'local' && url === 'http://127.0.0.1:18026/api/v1') return url;
  if (
    !/^https:\/\/[^\s]+\/api\/v1$/.test(url) &&
    !(__DEV__ && /^http:\/\/(localhost|127\.0\.0\.1|10\.0\.2\.2)(:\d+)?\/api\/v1$/.test(url))
  ) {
    throw new ApiError(0, 'TeleNapas belum siap digunakan. Hubungi tim penelitian.');
  }
  return url;
}
export class ApiError extends Error {
  constructor(
    public status: number,
    message: string,
    public retryAfterMs = 0,
  ) {
    super(message);
  }
}
export async function request<T>(path: string, token?: string, body?: object): Promise<T> {
  const controller = new AbortController();
  const timeout = setTimeout(() => controller.abort(), 15000);
  try {
    const response = await fetch(`${apiBase()}${path}`, {
      method: body ? 'POST' : 'GET',
      signal: controller.signal,
      cache: 'no-store',
      credentials: 'omit',
      headers: {
        Accept: 'application/json',
        ...(process.env.EXPO_PUBLIC_RESEARCH_FINAL === 'true' ? { 'X-TeleNapas-Mode': 'research-final' } : {}),
        ...(process.env.EXPO_PUBLIC_RESEARCH_PILOT === 'true' ? { 'X-TeleNapas-Mode': 'research-pilot' } : {}),
        ...(body ? { 'Content-Type': 'application/json' } : {}),
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
      },
      ...(body ? { body: JSON.stringify(body) } : {}),
    });
    if (!response.ok)
      throw new ApiError(
        response.status,
        response.status === 429
          ? 'Terlalu banyak percobaan. Tunggu sebelum mencoba lagi.'
          : response.status === 401
            ? 'Kode atau PIN tidak sesuai, atau sesi berakhir. Silakan masuk kembali.'
            : response.status === 403
              ? 'Akses tidak diizinkan. Hubungi tim penelitian.'
              : 'Layanan belum dapat memproses permintaan. Coba lagi.',
        retryAfter(response.headers?.get?.('Retry-After')),
      );
    return (await response.json()) as T;
  } catch (error) {
    if (error instanceof ApiError) throw error;
    throw new ApiError(0, 'Tidak dapat terhubung. Periksa koneksi internet lalu coba lagi.');
  } finally {
    clearTimeout(timeout);
  }
}
export function retryAfter(value: string | null | undefined): number {
  if (!value) return 0;
  const seconds = Number(value);
  const delay = Number.isFinite(seconds) ? seconds * 1000 : Date.parse(value) - Date.now();
  return Number.isFinite(delay) ? Math.max(0, delay) : 0;
}
export type Session = { token: string; expires: string };
export type Profile = { id: string; status: string; tanggal_pulang: string; tanggal_tindakan?: string | null; credential_revision?: string | null };
export function studyDay(anchor: string | null | undefined, now = new Date()): number | null {
  // Existing Laravel immutable_date responses serialize as UTC midnight.
  if (!anchor || !/^\d{4}-\d{2}-\d{2}(T00:00:00(?:\.0+)?Z)?$/.test(anchor)) return null;
  anchor = anchor.slice(0, 10);
  const instant = Date.parse(`${anchor}T00:00:00Z`);
  if (!Number.isFinite(instant) || new Date(instant).toISOString().slice(0, 10) !== anchor)
    return null;
  const wib = new Date(now.getTime() + 7 * 3600000).toISOString().slice(0, 10);
  return Math.floor((Date.parse(`${wib}T00:00:00Z`) - instant) / 86400000);
}

export type ResearchProfileMarker = { synthetic_uat?: boolean; research_final?: boolean };

export function matchesResearchProfile(marker: ResearchProfileMarker): boolean {
  return process.env.EXPO_PUBLIC_RESEARCH_FINAL === 'true'
    ? marker.research_final === true && marker.synthetic_uat === undefined
    : marker.synthetic_uat === true && marker.research_final === undefined;
}
