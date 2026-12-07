import { useEffect, useState } from 'react'
import { matchesResearchProfile, ApiError, request, type Session } from './api'

const kinds: Record<string, string> = { IGD: 'Kunjungan IGD', RAWAT_INAP: 'Rawat inap', TINDAKAN_ULANG: 'Tindakan ulang' }
type Page = {
  synthetic_uat?: boolean; research_final?: boolean
  data: { submission_id: string; participant_code: string; kind: string; date_wib: string; place: string; reason: string }[]
  meta: { last_page: number }
}
export function SyntheticIncidents({ session, onExpired }: { session: Session; onExpired(): void }) {
  const [results, setResults] = useState<Page | null>(null)
  const [failed, setFailed] = useState(false)
  const [page, setPage] = useState(1)
  const [reload, setReload] = useState(0)
  useEffect(() => {
    const controller = new AbortController()
    void request<Page>(`/research/synthetic-communication/incidents?page=${page}`, session.token, 'GET', undefined, controller.signal)
      .then(result => {
        if (!matchesResearchProfile(result, session.researchFinalEnabled)) throw new Error('Unexpected profile')
        if (!controller.signal.aborted) { setResults(result); setFailed(false) }
      })
      .catch((failure: unknown) => {
        if (controller.signal.aborted) return
        if (failure instanceof ApiError && failure.status === 401) onExpired()
        else setFailed(true)
      })
    return () => controller.abort()
  }, [session.token, session.researchFinalEnabled, onExpired, page, reload])
  return <section className="form-section">
    <h2>{session.researchFinalEnabled ? 'Laporan kejadian' : 'Laporan kejadian UAT'}</h2>
    {!session.researchFinalEnabled && <p>Data sintetis untuk review peneliti.</p>}
    {failed ? <p role="alert">Laporan belum dapat dimuat.</p> : !results ? <p>Memuat laporan…</p>
      : results.data.length === 0 && <p>Belum ada laporan.</p>}
    {!failed && results?.data.map(row => <article key={row.submission_id}>
      <h3>{row.participant_code} · {kinds[row.kind] ?? row.kind}</h3>
      <p>{row.date_wib} WIB · Belum diverifikasi</p>
      <p>Tempat {row.place}</p><p>Alasan {row.reason}</p>
    </article>)}
    <button type="button" className="secondary" onClick={() => { setResults(null); setFailed(false); setReload(n => n + 1) }}>Muat ulang laporan</button>
    {results && results.meta.last_page > 1 && <>
      <button type="button" disabled={page <= 1} onClick={() => { setResults(null); setPage(n => n - 1) }}>Halaman sebelumnya</button>
      <button type="button" disabled={page >= results.meta.last_page} onClick={() => { setResults(null); setPage(n => n + 1) }}>Halaman berikutnya</button>
    </>}
  </section>
}
