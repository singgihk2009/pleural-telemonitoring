import {useState} from 'react'
import {ApiError, downloadResearchCsv, errorMessage, type Session} from './api'

export function ResearchPilotDownloads({session, onExpired}: {session: Session; onExpired(): void}) {
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  async function download(dataset: 'participants' | 'daily') {
    setBusy(true)
    setError('')
    try {
      await downloadResearchCsv(dataset, session.token, 'pilot')
    } catch (failure) {
      if (failure instanceof ApiError && failure.status === 401) onExpired()
      else setError(errorMessage(failure))
    } finally {
      setBusy(false)
    }
  }
  return <section className="form-section" aria-label="Ekspor data pilot penelitian">
    <h2>Ekspor data pilot penelitian</h2>
    <button type="button" className="secondary" disabled={busy} onClick={() => void download('participants')}>Unduh baseline peserta</button>
    <button type="button" className="secondary" disabled={busy} onClick={() => void download('daily')}>Unduh asesmen harian mentah</button>
    {busy && <p role="status">Menyiapkan CSV…</p>}
    {error && <p role="alert">{error}</p>}
  </section>
}
