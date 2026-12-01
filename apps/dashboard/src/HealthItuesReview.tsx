import {useEffect, useState} from 'react'
import {ApiError, request, type Session} from './api'

type Instrument = {
  version: string
  interpretation_version?: string
  interpretation_bands?: {range: string; label: string}[]
  subscales: {label: string; items: {code: string; statement: string}[]}[]
}

type ResponsePage = {
  data: {participant_code: string; version: string; answers: Record<string, number>}[]
  meta: {current_page: number; last_page: number}
}

export function HealthItuesReview({session, onExpired}: {session: Session; onExpired(): void}) {
  const [instrument, setInstrument] = useState<Instrument|null>(null)
  const [error, setError] = useState('')
  const [page, setPage] = useState(0)
  const [responses, setResponses] = useState<ResponsePage|null>(null)
  const [responseError, setResponseError] = useState('')
  useEffect(() => {
    const controller = new AbortController()
    request<{data: Instrument}>('/research/health-itues/instrument', session.token, 'GET', undefined, controller.signal)
      .then(({data}) => { if (!controller.signal.aborted) setInstrument(data) })
      .catch((failure: unknown) => {
        if (controller.signal.aborted) return
        if (failure instanceof ApiError && failure.status === 401) onExpired()
        else setError(failure instanceof ApiError && failure.status === 403
          ? 'Akun ini tidak memiliki akses review Health-ITUES.'
          : 'Instrumen belum dapat dimuat. Tutup lalu buka kembali review.')
      })
    return () => controller.abort()
  }, [session.token, onExpired])

  useEffect(() => {
    if (!page) return
    const controller = new AbortController()
    request<ResponsePage>(`/research/health-itues/responses?page=${page}`, session.token, 'GET', undefined, controller.signal)
      .then(data => { if (!controller.signal.aborted) setResponses(data) })
      .catch((failure: unknown) => {
        if (controller.signal.aborted) return
        if (failure instanceof ApiError && failure.status === 401) onExpired()
        else setResponseError('Respons Health-ITUES belum dapat ditampilkan.')
      })
    return () => controller.abort()
  }, [page, session.token, onExpired])

  function openPage(next: number) {
    setResponses(null)
    setResponseError('')
    setPage(next)
  }

  return <section className="form-section" id="health-itues-review" aria-labelledby="health-itues-title">
    <h2 id="health-itues-title">Review Health-ITUES</h2>
    {error ? <p role="alert">{error}</p> : !instrument ? <p role="status">Memuat instrumen…</p> : <>
      <p>Versi substansi {instrument.version} · Review baca-saja</p>
      <p>Kelayakan pengisian ditentukan server. Respons mentah ditampilkan menurut kode peserta dan versi.</p>
      {instrument.subscales.map(group => <section key={group.label}>
        <h3>{group.label}</h3>
        <ol>{group.items.map(item => <li key={item.code}><strong>{item.code}</strong> {item.statement}</li>)}</ol>
      </section>)}
      {instrument.interpretation_bands && <details>
        <summary>Referensi interpretasi versi {instrument.interpretation_version}</summary>
        <dl>{instrument.interpretation_bands.map(band => <div key={band.range}><dt>{band.range}</dt><dd>{band.label}</dd></div>)}</dl>
      </details>}
      <section aria-label="Respons mentah Health-ITUES">
        <h3>Respons mentah</h3>
        {page === 0 && <button type="button" className="secondary" onClick={() => openPage(1)}>Lihat respons mentah</button>}
        {responseError ? <><p role="alert">{responseError}</p><button type="button" className="secondary" onClick={() => openPage(0)}>Tutup respons</button></>
          : page > 0 && !responses ? <p role="status">Memuat respons…</p> : responses && <>
            {responses.data.length === 0 && <p>Belum ada respons.</p>}
            {responses.data.map(row => <details key={`${row.participant_code}:${row.version}`}>
              <summary>{row.participant_code} · versi {row.version}</summary>
              <dl>{(row.version === instrument.version
                ? instrument.subscales.flatMap(group => group.items.map(item => item.code))
                : Object.keys(row.answers).sort()).map(code => <div key={code}>
                <dt>{code}</dt><dd>{row.answers[code] ?? 'Tidak diisi'}</dd>
              </div>)}</dl>
            </details>)}
            <button type="button" className="secondary" disabled={page <= 1} onClick={() => openPage(page - 1)}>Halaman sebelumnya</button>
            <button type="button" className="secondary" disabled={page >= responses.meta.last_page} onClick={() => openPage(page + 1)}>Halaman berikutnya</button>
          </>}
      </section>
    </>}
  </section>
}
