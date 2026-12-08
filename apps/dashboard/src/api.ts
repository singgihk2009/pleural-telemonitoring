export type Group = 'INTERVENSI' | 'KONTROL'
export type Status = 'AKTIF' | 'SELESAI' | 'DROP_OUT'
export type Contact = {
  initials: string | null
  patient_contact: string | null
  family_contact: string | null
}
export type Participant = {
  id: string
  kode: string
  kelompok: Group
  tanggal_pulang: string
  tanggal_tindakan?: string | null
  vas_baseline_mm: number
  tanggal_consent: string
  versi_consent: string
  status: Status
  updated_at: string | null
}
export type Enrollment = Participant & {
  synthetic_profile?: { full_name: string | null; gender: string | null; age: number | null; diagnosis: string | null } | null
  alasan_drop_out: string | null
  contact: Contact | null
  baseline_locked: boolean
  procedure_date_locked?: boolean
}
export type Results = {
  data: Participant[]
  meta: {
    total: number
    intervensi: number
    kontrol: number
    aktif: number
    current_page: number
    last_page: number
  }
}
export type Session = { token: string; expiresAt: string; syntheticProfileEnabled?: boolean; researchFinalEnabled?: boolean; staffDirectoryOnly?: boolean; monitoringOnly?: boolean }
export class ApiError extends Error {
  status: number
  fields: Record<string, string[]>
  retryAfter?: number
  outcome?: string
  constructor(status: number, fields: Record<string, string[]> = {}, retryAfter?: number, outcome?: string) {
    super('Permintaan tidak dapat diselesaikan.')
    this.status = status
    this.fields = fields
    this.retryAfter = retryAfter
    this.outcome = outcome
  }
}
const base = (import.meta.env.VITE_API_BASE_URL || 'http://localhost:8000/api/v1').replace(
  /\/$/,
  '',
)
export async function request<T>(
  path: string,
  token: string | null,
  method = 'GET',
  data?: unknown,
  signal?: AbortSignal,
): Promise<T> {
  const response = await fetch(`${base}${path}`, {
    method,
    signal,
    credentials: 'omit',
    cache: 'no-store',
    headers: {
      Accept: 'application/json',
      ...(data !== undefined ? { 'Content-Type': 'application/json' } : {}),
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
    },
    ...(data !== undefined ? { body: JSON.stringify(data) } : {}),
  })
  const body = await response.json().catch(() => ({}))
  if (!response.ok) {
    const retry = response.headers.get('Retry-After')
    throw new ApiError(response.status, body.errors || {}, retry && /^\d+$/.test(retry) ? Number(retry) : undefined, body.outcome)
  }
  return body as T
}
export function errorMessage(error: unknown): string {
  if (!(error instanceof ApiError))
    return 'Tidak dapat terhubung ke layanan. Periksa koneksi dan coba lagi.'
  if (error.status === 409)
    return 'Data telah diperbarui oleh peneliti lain. Tutup editor dan muat ulang sebelum menyimpan kembali.'
  if (error.status === 422) return 'Periksa kembali isian yang ditandai.'
  if (error.status === 403) return 'Akun ini tidak memiliki izin untuk tindakan tersebut.'
  if (error.status === 429) return 'Terlalu banyak percobaan masuk. Tunggu sebelum mencoba lagi.'
  if (error.status === 401) return 'Sesi telah berakhir. Silakan masuk kembali.'
  return 'Layanan belum dapat memproses permintaan. Coba lagi nanti.'
}

export async function downloadResearchCsv(dataset: string, token: string, mode: 'synthetic' | 'pilot' = 'synthetic'): Promise<void> {
  const section = mode === 'pilot' ? 'pilot' : 'synthetic-data'
  const response = await fetch(`${base}/research/${section}/exports/${encodeURIComponent(dataset)}`, {
    credentials: 'omit',
    cache: 'no-store',
    headers: {Accept: 'text/csv', Authorization: `Bearer ${token}`},
  })
  if (!response.ok) throw new ApiError(response.status)
  if (!response.headers.get('Content-Type')?.startsWith('text/csv')) throw new Error('Unexpected response format')
  const url = URL.createObjectURL(await response.blob())
  const link = document.createElement('a')
  link.href = url
  link.download = `telenapas-${mode === 'pilot' ? 'research' : 'synthetic'}-${dataset}.csv`
  link.click()
  window.setTimeout(() => URL.revokeObjectURL(url), 1000)
}

export function matchesResearchProfile(marker: { synthetic_uat?: boolean; research_final?: boolean }, researchFinal: boolean | undefined): boolean {
  return researchFinal
    ? marker.research_final === true && marker.synthetic_uat === undefined
    : marker.synthetic_uat === true && marker.research_final === undefined
}
