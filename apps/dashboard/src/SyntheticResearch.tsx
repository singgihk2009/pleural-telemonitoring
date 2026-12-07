import {useEffect, useRef, useState, type FormEvent} from 'react'
import {ApiError, downloadResearchCsv, errorMessage, request, type Session} from './api'

type Outcome = {
  participant_code: string
  research_group: string
  vas_day30_mm: number | null
  readmission: 0 | 1 | null
  readmission_date_wib: string | null
  source: string | null
}
type Stats = {answered: number; missing: number; mean: string | null; interpretation: string | null}
type Preview = {
  participant_code: string
  instrument_version: string
  preview: {label: string; overall: Stats; subscales: (Stats & {label: string})[]}
}
type Page = {data: (Outcome | Preview)[]; meta: {current_page: number; last_page: number}}
const datasets = {
  participants: 'Peserta dan baseline',
  daily: 'Asesmen Harian',
  monitoring: 'Monitoring dan tindak lanjut',
  'health-itues': 'Jawaban mentah Health-ITUES',
  outcomes: 'Observasi luaran',
}
const sources: Record<string, string> = {
  REKAM_MEDIS: 'Rekam medis',
  LAPORAN_PASIEN_KELUARGA: 'Laporan pasien atau keluarga',
  KONFIRMASI_FASILITAS: 'Konfirmasi fasilitas',
}

function StatsRow({stats}: {stats: Stats}) {
  return <>{stats.answered} terisi, {stats.missing} kosong · {stats.mean === null ? 'Tidak ada skor' : `${stats.mean} · ${stats.interpretation}`}</>
}

export function SyntheticResearch({session, onExpired}: {session: Session; onExpired(): void}) {
  const [section, setSection] = useState<'outcomes' | 'health-itues-preview'>('outcomes')
  const [page, setPage] = useState(1)
  const [revision, setRevision] = useState(0)
  const [result, setResult] = useState<Page | null>(null)
  const [loadError, setLoadError] = useState('')
  const [action, setAction] = useState('')
  const [actionError, setActionError] = useState(false)
  const [busy, setBusy] = useState(false)
  const [code, setCode] = useState('')
  const [discharge, setDischarge] = useState<{code: string; date: string | null; owner: string}>()
  const [lookupStatus, setLookupStatus] = useState<{state: 'loading' | 'verified' | 'error'; message: string}>()
  const lookupRequest = useRef<AbortController | null>(null)
  const today = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Asia/Jakarta' }).format(new Date())
  const minimum = discharge?.code === code.trim() && discharge.owner === session.token ? discharge.date : null
  const [readmission, setReadmission] = useState('')
  const [dataset, setDataset] = useState('participants')

  useEffect(() => {
    const abort = new AbortController()
    request<Page>(`/research/synthetic-data/${section}?page=${page}`, session.token, 'GET', undefined, abort.signal)
      .then(value => { if (!abort.signal.aborted) setResult(value) })
      .catch((err: unknown) => {
        if (abort.signal.aborted) return
        if (err instanceof ApiError && err.status === 401) onExpired()
        else setLoadError(errorMessage(err))
      })
    return () => abort.abort()
  }, [section, page, revision, session.token, onExpired])

  useEffect(() => () => {
    lookupRequest.current?.abort()
    lookupRequest.current = null
  }, [])

  function changeCode(value: string) {
    lookupRequest.current?.abort()
    lookupRequest.current = null
    setCode(value)
    setDischarge(undefined)
    setLookupStatus(undefined)
  }

  async function verifyCode() {
    const target = code.trim()
    if (!target || target.length > 32 || lookupRequest.current || discharge?.owner === session.token) return
    const controller = new AbortController()
    lookupRequest.current = controller
    setLookupStatus({state: 'loading', message: 'Memverifikasi kode peserta…'})
    try {
      const {data} = await request<{data: {participant_code: string; discharge_date_wib: string | null}}>(
        '/research/synthetic-data/participant-discharge', session.token, 'POST', {participant_code: target}, controller.signal)
      if (controller.signal.aborted) return
      setDischarge({code: target, date: data.discharge_date_wib, owner: session.token})
      setLookupStatus({state: 'verified', message: data.discharge_date_wib
        ? 'Kode peserta terverifikasi.' : 'Kode peserta terverifikasi. Tanggal pulang belum tercatat.'})
    } catch (err) {
      if (controller.signal.aborted) return
      const status = err instanceof ApiError ? err.status : null
      const message = status === 404 ? 'Kode peserta tidak ditemukan.'
        : status === 429 ? 'Terlalu banyak verifikasi. Tunggu sebelum memilih Coba Verifikasi Lagi.'
        : status === 401 || status === 403 ? 'Sesi ini tidak memiliki izin untuk memverifikasi kode.'
        : errorMessage(err)
      setLookupStatus({state: 'error', message})
      if (status === 401) onExpired()
    } finally {
      if (lookupRequest.current === controller) lookupRequest.current = null
    }
  }

  function navigate(nextPage: number, nextSection = section) {
    setResult(null)
    setLoadError('')
    setPage(nextPage)
    setSection(nextSection)
    setRevision(value => value + 1)
  }

  async function run(operation: () => Promise<void>, success: string) {
    setBusy(true)
    setAction('')
    setActionError(false)
    try {
      await operation()
      setAction(success)
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) onExpired()
      else {
        setActionError(true)
        setAction(err instanceof ApiError && err.status === 409 ? 'Luaran peserta sudah tercatat. Muat ulang untuk meninjau rekaman.' : errorMessage(err))
      }
    } finally {
      setBusy(false)
    }
  }

  function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const form = event.currentTarget
    const values = new FormData(form)
    const vas = values.get('vas')
    const date = readmission === 'yes' ? String(values.get('date') || '') : ''
    if (date && (!minimum || date < minimum || date > today)) {
      setActionError(true)
      setAction('Pilih tanggal antara tanggal pulang dan hari ini (WIB).')
      return
    }
    void run(async () => {
      await request('/research/synthetic-data/outcomes', session.token, 'POST', {
        participant_code: String(values.get('code') ?? '').trim(),
        vas_day30_mm: vas === '' ? null : Number(vas),
        readmission: readmission === '' ? null : readmission === 'yes',
        readmission_date_wib: date || null,
        source: values.get('source'),
      })
      form.reset()
      setReadmission('')
      changeCode('')
      navigate(1)
    }, session.researchFinalEnabled ? 'Observasi disimpan.' : 'Observasi sintetis disimpan.')
  }

  return <section className="form-section" id="synthetic-research" aria-labelledby="synthetic-research-heading">
    <h2 id="synthetic-research-heading">{session.researchFinalEnabled ? 'Luaran dan ekspor penelitian' : 'Luaran dan ekspor UAT sintetis'}</h2>
    <label>Dataset CSV<select value={dataset} onChange={event => setDataset(event.target.value)}>
      {Object.entries(datasets).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
    </select></label>
    <button type="button" className="secondary" disabled={busy} onClick={() =>
      void run(() => downloadResearchCsv(dataset, session.token), 'Unduhan CSV disiapkan.')
    }>Unduh CSV</button>
    {action && <p role={actionError ? 'alert' : 'status'}>{action}</p>}
    <div>
      <button type="button" className="secondary" aria-pressed={section === 'outcomes'} onClick={() => navigate(1, 'outcomes')}>Observasi luaran</button>
      {!session.researchFinalEnabled && <button type="button" className="secondary" aria-pressed={section === 'health-itues-preview'} onClick={() => navigate(1, 'health-itues-preview')}>Pratinjau simulasi Health-ITUES</button>}
    </div>
    {section === 'outcomes' ? <form onSubmit={save}>
      <h3>Catat observasi</h3>
      <p>Gunakan kode peserta intervensi atau kontrol. Isi sedikitnya satu observasi. Entri tersimpan tidak dapat ditimpa melalui formulir ini.</p>
      <label>Kode peserta<input name="code" required maxLength={32} value={code} onChange={event => changeCode(event.target.value)}/></label>
      <button type="button" className="secondary"
        disabled={busy || !code.trim() || code.trim().length > 32 || lookupStatus?.state === 'loading' || discharge?.owner === session.token}
        onClick={() => { void verifyCode() }}>
        {lookupStatus?.state === 'error' ? 'Coba Verifikasi Lagi' : 'Verifikasi Kode'}
      </button>
      {lookupStatus && <p role={lookupStatus.state === 'error' ? 'alert' : 'status'}>{lookupStatus.message}</p>}
      <label>VAS hari ke-30 (mm)<input name="vas" type="number" min={0} max={100} step={1}/></label>
      <label>Rawat inap kembali<select value={readmission} onChange={event => setReadmission(event.target.value)}>
        <option value="">Belum diketahui</option><option value="yes">Ya</option><option value="no">Tidak</option>
      </select></label>
      {readmission === 'yes' && <label>Tanggal rawat inap kembali (WIB)
        <input key={code} name="date" type="date" min={minimum ?? undefined} max={today} disabled={!minimum || minimum > today}/>
        {!minimum && <span>Tanggal pulang peserta harus terverifikasi sebelum memilih tanggal.</span>}
      </label>}
      <label>Sumber observasi<select name="source" required defaultValue="">
        <option value="" disabled>Pilih sumber</option>
        {Object.entries(sources).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
      </select></label>
      <button type="submit" disabled={busy}>{session.researchFinalEnabled ? 'Simpan observasi' : 'Simpan observasi sintetis'}</button>
    </form> : <p><strong>SIMULASI UAT — BUKAN SKOR PENELITIAN FINAL</strong>. Rerata jawaban valid yang terisi, dibulatkan dua desimal dengan half-up. Respons kosong tidak memiliki skor.</p>}
    {loadError ? <><p role="alert">{loadError}</p><button type="button" onClick={() => navigate(page)}>Coba lagi</button></>
      : !result ? <p role="status">Memuat data…</p> : <>
        {result.data.length === 0 && <p>Belum ada rekaman.</p>}
        {result.data.map(row => 'preview' in row
          ? <details key={row.participant_code}>
            <summary>{row.participant_code} · {row.instrument_version} · <StatsRow stats={row.preview.overall}/></summary>
            <dl>{row.preview.subscales.map(group => <div key={group.label}><dt>{group.label}</dt><dd><StatsRow stats={group}/></dd></div>)}</dl>
          </details>
          : <dl key={row.participant_code}>
            <dt>Peserta</dt><dd>{row.participant_code} · {row.research_group}</dd>
            <dt>VAS Hari 30</dt><dd>{row.vas_day30_mm ?? 'Belum diketahui'}</dd>
            <dt>Rawat inap kembali</dt><dd>{row.readmission === null ? 'Belum diketahui' : row.readmission ? 'Ya' : 'Tidak'} {row.readmission_date_wib && new Date(row.readmission_date_wib + 'T00:00:00Z').toLocaleDateString('id-ID', { timeZone: 'UTC', dateStyle: 'long' })}</dd>
            <dt>Sumber</dt><dd>{row.source ? sources[row.source] : 'Belum diketahui'}</dd>
          </dl>)}
        <button type="button" className="secondary" disabled={page === 1} onClick={() => navigate(page - 1)}>Halaman sebelumnya</button>
        <button type="button" className="secondary" disabled={page >= result.meta.last_page} onClick={() => navigate(page + 1)}>Halaman berikutnya</button>
      </>}
  </section>
}
