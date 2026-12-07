import { useEffect, useState } from 'react'
import { matchesResearchProfile, ApiError, request, type Session } from './api'

const levels = ['HIJAU', 'KUNING', 'MERAH', 'TINJAU_MANUAL']
const states = ['BARU', 'DIKONFIRMASI', 'DITINDAKLANJUTI', 'SELESAI']
type EmailHistory = { action: 'ATTEMPT' | 'CLAIM_EXPIRED' | 'MANUAL_RETRY'; at: string; outcome: string | null; attempt: number | null }
type RecipientSummary = { status: string; eligible: number; invalid: number; unavailable: number }
type Row = {
  id: string; level: string; step: number; state: string; participant_code: string; date_wib: string;
  instrument_version: string | null; rule_version: string; rules: string[]; deadline_at: string | null;
  vas: number | null; baseline: number | null; delta: number | null; sla_breached: boolean;
  email_deliveries?: { id: number; mode: string; status: string; attempts: number; failure_code: string | null; history?: EmailHistory[] }[];
  email_recipient_summary?: RecipientSummary | null;
  acknowledged_at?: string | null; contacted_at?: string | null; manual_repeat_at?: string | null;
  study_day?: number | null; evaluated_at?: string; answers?: { code: string; value: string }[];
  escalated_at?: string | null; escalation_reason?: string | null;
  reassessment: { vas: number; level: string } | null;
}
type Page = { synthetic_uat?: boolean; research_final?: boolean; clinical_rule_v2?: boolean; has_assignments?: boolean; v2_counts?: Record<string, number>; data: Row[]; meta: { current_page: number; last_page: number } }
const stamp = (iso: string) => new Date(iso).toLocaleString('id-ID', { timeZone: 'Asia/Jakarta' })
const base = '/research/synthetic-monitoring'

const emailStatus: Record<string, string> = {
  ACCEPTED: 'Diterima SMTP, status baca tidak diketahui',
  SIMULATED: 'Disimulasikan',
  PENDING: 'Menunggu pengiriman',
  PROCESSING: 'Sedang diproses',
  FAILED: 'Gagal, perlu diperiksa',
  UNCERTAIN: 'Hasil tidak pasti, perlu diperiksa',
  CANCELLED: 'Dibatalkan karena penerima tidak berwenang',
}

const emailHistoryAction = { ATTEMPT: 'Percobaan', CLAIM_EXPIRED: 'Klaim worker kedaluwarsa', MANUAL_RETRY: 'Retry manual' }

function RecipientStatus({ summary }: {summary: RecipientSummary}) {
  if (summary.status === 'DISABLED') return <p>Pengiriman email dinonaktifkan.</p>
  if (summary.status === 'INVALID_MODE') return <p>Mode email tidak valid. Periksa konfigurasi.</p>
  return <>
    {summary.eligible === 0 && <p role="status">Tidak ada penerima email berwenang untuk alert ini.</p>}
    {(summary.invalid > 0 || summary.unavailable > 0) && <p>
      Perlu diperiksa · {summary.invalid} konfigurasi tidak valid · {summary.unavailable} akun tidak tersedia atau tidak memenuhi syarat.
    </p>}
  </>
}

function Deadline({ deadline, active, breached }: { deadline: string; active: boolean; breached: boolean }) {
  const [now, setNow] = useState(Date.now)
  useEffect(() => {
    if (!active) return
    const timer = window.setInterval(() => setNow(Date.now()), 1000)
    return () => window.clearInterval(timer)
  }, [active])
  const minutes = Math.ceil((Date.parse(deadline) - now) / 60000)
  return <p>Batas respons {stamp(deadline)} WIB{breached || (active && now > Date.parse(deadline))
    ? ' · Terlampaui' : active ? ` · ${minutes} menit tersisa` : ''}</p>
}

function RepeatSchedule({ disabled, onSchedule }: {disabled: boolean; onSchedule(due: string): void}) {
  const [local, setLocal] = useState('')
  const due = Date.parse(`${local}+07:00`)
  return <div>
    <label>Waktu VAS ulang (WIB)<input type="datetime-local" value={local} onChange={event => setLocal(event.target.value)} /></label>
    <button type="button" className="secondary" disabled={disabled || !Number.isFinite(due)}
      onClick={() => onSchedule(new Date(due).toISOString())}>Simpan jadwal manual</button>
  </div>
}

export function SyntheticMonitoring({ session, onExpired }: { session: Session; onExpired(): void }) {
  const [level, setLevel] = useState('')
  const [state, setState] = useState('')
  const [date, setDate] = useState('')
  const [page, setPage] = useState(1)
  const [reload, setReload] = useState(0)
  const [results, setResults] = useState<Page | null>(null)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [busy, setBusy] = useState(false)
  const monitoringOnly = session.monitoringOnly
  useEffect(() => {
    const controller = new AbortController()
    const params = new URLSearchParams({ page: String(page) })
    if (level) params.set('level', level)
    if (state) params.set('state', state)
    if (date) params.set('date_wib', date)
    void request<Page>(`${base}?${params}`, session.token, 'GET', undefined, controller.signal)
      .then(result => {
        if (!matchesResearchProfile(result, session.researchFinalEnabled)) throw new Error('Unexpected profile')
        if (!controller.signal.aborted) setResults(result)
      })
      .catch((failure: unknown) => {
        if (controller.signal.aborted) return
        setResults(null)
        if (failure instanceof ApiError && (failure.status === 401 || (monitoringOnly && failure.status === 403))) onExpired()
        else setError('Monitoring belum dapat dimuat.')
      })
    return () => controller.abort()
  }, [date, level, monitoringOnly, onExpired, page, reload, session.token, session.researchFinalEnabled, state])

  async function update(path: string, body: object) {
    if (busy) return
    setBusy(true); setError(''); setNotice('')
    try {
      const result = await request<{ synthetic_uat?: boolean; research_final?: boolean; created?: number; state?: string }>(path, session.token, 'POST', body)
      if (!matchesResearchProfile(result, session.researchFinalEnabled)) throw new Error('Unexpected profile')
      setNotice(result.state ? `Status${session.researchFinalEnabled ? '' : ' simulasi'} ${result.state}.` : result.created === undefined ? 'Perubahan tersimpan.' : `${result.created} kejadian dicatat.`)
    } catch (failure) {
      if (failure instanceof ApiError && (failure.status === 401 || (monitoringOnly && failure.status === 403))) onExpired()
      else setNotice(session.researchFinalEnabled
        ? 'Perubahan belum terverifikasi. Periksa status terbaru.'
        : 'Perubahan belum terverifikasi. Periksa status terbaru. Simulasi absensi dibuka pukul 09.00 WIB.')
    } finally {
      invalidate()
      setReload(n => n + 1); setBusy(false)
    }
  }
  function invalidate() { setResults(null); setError('') }

  return <section id="synthetic-monitoring" className="form-section">
    <h2>{session.researchFinalEnabled ? 'Monitoring penelitian' : 'Monitoring simulasi UAT'}</h2>
    {!session.researchFinalEnabled && <p>Data sintetis. Hasil ini tidak digunakan untuk perawatan.</p>}
    <label>Tingkat<select value={level} onChange={e => { invalidate(); setPage(1); setLevel(e.target.value) }}><option value="">Semua</option>{levels.map(v => <option key={v}>{v}</option>)}</select></label>
    <label>Status<select value={state} onChange={e => { invalidate(); setPage(1); setState(e.target.value) }}><option value="">Semua</option>{states.map(v => <option key={v}>{v}</option>)}</select></label>
    <label>Tanggal WIB<input type="date" value={date} onChange={e => { invalidate(); setPage(1); setDate(e.target.value) }} /></label>
    <button type="button" className="secondary" disabled={busy} onClick={() => { invalidate(); setReload(n => n + 1) }}>Muat ulang</button>
    {!session.researchFinalEnabled && results && !results.clinical_rule_v2 && <button type="button" className="secondary" disabled={busy} onClick={() => { void update(base + '/missed', {}) }}>Simulasikan absensi</button>}
    {!session.researchFinalEnabled && results && !results.clinical_rule_v2 && import.meta.env.VITE_SYNTHETIC_COMMUNICATION === 'true' && <button type="button" className="secondary" disabled={busy}
      onClick={() => { void update(base + '/escalations', {}) }}>Periksa eskalasi SLA simulasi</button>}
    {notice && <p role="status">{notice}</p>}
    {error ? <p role="alert">{error}</p> : !results ? <p>Memuat monitoring…</p> : <>
      {results.v2_counts && <p>{monitoringOnly ? 'Kasus dalam penugasan' : 'Semua assessment V2'} · Hijau {results.v2_counts.HIJAU} · Kuning {results.v2_counts.KUNING} · Merah {results.v2_counts.MERAH}</p>}
      {results.data.length === 0 && <p>{monitoringOnly && results.has_assignments === false
        ? 'Belum ada peserta dalam penugasan Anda.' : 'Belum ada kasus yang cocok.'}</p>}
      {results.data.map(row => <article key={row.id}>
        <h3>{row.participant_code} · {row.level} · {row.state}</h3>
        <p>{row.date_wib} WIB · {row.rule_version} · {row.instrument_version ?? 'Absensi'}</p>
        <p>VAS {row.vas ?? '—'} · Baseline {row.baseline ?? '—'} · Delta {row.delta ?? '—'}</p>
        {row.evaluated_at && <p>Hari {row.study_day ?? '—'} · Evaluasi {stamp(row.evaluated_at)} WIB</p>}
        {!!row.answers?.length && <ul>{row.answers.map(answer => <li key={answer.code}>{answer.code}: {answer.value}</li>)}</ul>}
        {row.rules.length > 0 && <p>{row.rules.join(', ')}</p>}
        {!monitoringOnly && row.email_deliveries && row.level !== 'HIJAU' && <div>
          <p>Email · {row.email_deliveries.length ? 'Status pengiriman' : 'Tidak ada pengiriman tercatat'}</p>
          {row.email_recipient_summary && <RecipientStatus summary={row.email_recipient_summary} />}
          <ul>{row.email_deliveries.map(delivery => <li key={delivery.id}>
            #{delivery.id} · {delivery.mode === 'smtp' ? 'SMTP' : 'Simulasi'} · {emailStatus[delivery.status] ?? delivery.status}
            {' · '}{delivery.attempts} percobaan
            {delivery.failure_code && <> · {delivery.failure_code}</>}
            {!!delivery.history?.length && <details>
              <summary>Riwayat percobaan email #{delivery.id}</summary>
              <ol>{delivery.history.map((entry, index) => <li key={index}>
                {stamp(entry.at)} WIB · {emailHistoryAction[entry.action]}{entry.attempt !== null ? ` #${entry.attempt}` : ''}
                {entry.outcome ? ` · ${entry.outcome}` : ''}
              </li>)}</ol>
            </details>}
          </li>)}</ul>
        </div>}
        {row.acknowledged_at && <p>Konfirmasi {stamp(row.acknowledged_at)} WIB</p>}
        {row.rule_version === 'CLINICAL-VAS-V2' && <>
          {row.deadline_at && <Deadline deadline={row.deadline_at} active={!row.contacted_at} breached={row.sla_breached} />}
          {row.contacted_at ? <p>Kontak pasien {stamp(row.contacted_at)} WIB</p> : row.level !== 'HIJAU' &&
            <button type="button" className="secondary" disabled={busy} onClick={() => { void update(`${base}/${row.id}/contact`, {}) }}>Catat kontak pasien sekarang</button>}
          {row.manual_repeat_at ? <p>Jadwal ulang manual {stamp(row.manual_repeat_at)} WIB</p> : row.level === 'KUNING' &&
            <RepeatSchedule disabled={busy} onSchedule={dueAt => { void update(`${base}/${row.id}/repeat-schedule`, {due_at: dueAt}) }} />}
        </>}
        {row.rule_version !== 'CLINICAL-VAS-V2' && row.deadline_at && <Deadline deadline={row.deadline_at} active={row.step === 0} breached={row.sla_breached} />}
        {row.escalated_at && <p>Eskalasi {stamp(row.escalated_at)} WIB · {row.escalation_reason === 'SLA_EXPIRED_LATE_ACK'
          ? 'Konfirmasi terlambat' : 'SLA habis sebelum dikonfirmasi'}</p>}
        {row.reassessment && <p>VAS ulang {row.reassessment.vas} mm · {row.reassessment.level}</p>}
        {row.level !== 'HIJAU' && row.step < 3 && <button type="button" className="secondary" disabled={busy}
          onClick={() => { void update(`${base}/${row.id}/follow-up`, { expected_step: row.step }) }}>
          {['Konfirmasi', 'Catat tindak lanjut', 'Selesaikan'][row.step]}
        </button>}
      </article>)}
      <button type="button" className="secondary" disabled={page <= 1} onClick={() => { invalidate(); setPage(p => p - 1) }}>Halaman sebelumnya</button>
      <button type="button" className="secondary" disabled={page >= results.meta.last_page} onClick={() => { invalidate(); setPage(p => p + 1) }}>Halaman berikutnya</button>
    </>}
  </section>
}
