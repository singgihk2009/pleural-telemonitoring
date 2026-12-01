import {useEffect, useState} from 'react'
import {ApiError, errorMessage, request, type Session} from './api'
import type {Entry} from './AssessmentHistory'
import './assessment-trend.css'

type TrendEntry = Omit<Entry, 'answers'> & {answers: Pick<Entry['answers'][number], 'question_label' | 'answer_label'>[]}
type Trend = {data: TrendEntry[]; meta: {calendar_policy: 'discharge_v1'; study_day: number | null; date_wib: string; vas_baseline_mm: number | null}}
const days = Array.from({length: 30}, (_, index) => index + 1)
const x = (day: number) => (day - 1) / 29 * 100

export function AssessmentTrend({participantId, session, onExpired}: {
  participantId: string; session: Session; onExpired(): void
}) {
  const [trend, setTrend] = useState<Trend>()
  const [error, setError] = useState('')
  const [retry, setRetry] = useState(0)
  const [selectedDay, setSelectedDay] = useState<number>()
  useEffect(() => {
    const controller = new AbortController()
    void request<Trend>(`/participants/${encodeURIComponent(participantId)}/assessments?view=trend`,
      session.token, 'GET', undefined, controller.signal)
      .then(result => {
        if (controller.signal.aborted) return
        if (result.meta.calendar_policy === 'discharge_v1') setTrend(result)
        else setError('Konteks kalender grafik belum tersedia dari API.')
      })
      .catch(failure => {
        if (controller.signal.aborted) return
        if (failure instanceof ApiError && failure.status === 401) onExpired()
        else setError(errorMessage(failure))
      })
    return () => controller.abort()
  }, [participantId, session.token, onExpired, retry])
  if (error) return <><p role="alert">{error}</p><button type="button" onClick={() => { setError(''); setRetry(n => n + 1) }}>Coba muat tren VAS</button></>
  if (!trend) return <p role="status">Memuat tren VAS…</p>
  const {data, meta} = trend
  const byDay = new Map(data.map(entry => [entry.study_day, entry]))
  const selected = byDay.get(selectedDay ?? 0) ?? data.at(-1)
  return <section aria-label="Tren VAS 30 hari" className="vas-trend">
    <h4>Tren VAS harian (mm)</h4>
    <p>Baseline: {meta.vas_baseline_mm === null ? 'belum tersedia' : `${meta.vas_baseline_mm} mm`}. Grafik memakai tanggal pulang. VAS ulang dan kalender historis berbasis tindakan tersedia di daftar catatan.</p>
    <div className="vas-chart">
      <div className="vas-scale" aria-hidden="true"><span>100</span><span>50</span><span>0</span></div>
      <div>
        <div className="vas-plot" aria-hidden="true">
          {meta.vas_baseline_mm !== null && <div className="vas-baseline" style={{top: `${100 - meta.vas_baseline_mm}%`}} />}
          {data.map((entry, index) => {
            const previous = data[index - 1]
            const currentX = x(entry.study_day)
            const currentY = 100 - entry.vas_mm
            const adjacent = previous?.study_day === entry.study_day - 1
            const dx = adjacent ? currentX - x(previous.study_day) : 0
            // The border-free plot is twice as wide as tall. Express both axes in % of its width.
            const dy = adjacent ? (previous.vas_mm - entry.vas_mm) / 2 : 0
            return <span key={entry.id}>
              {adjacent && <span className="vas-segment" style={{
                left: `${x(previous.study_day)}%`, top: `${100 - previous.vas_mm}%`,
                width: `${Math.hypot(dx, dy)}%`, translate: '0 -50%', transform: `rotate(${Math.atan2(dy, dx)}rad)`,
              }} />}
              <span className="vas-point" style={{left: `${currentX}%`, top: `${currentY}%`}} />
            </span>
          })}
        </div>
        <div className="vas-ends"><span>Hari 1</span><span>Hari 30</span></div>
      </div>
    </div>
    {data.length === 0 && <p>Belum ada asesmen harian tersimpan.</p>}
    <h4>Kalender pengisian</h4>
    <p>{meta.date_wib} WIB · {meta.study_day === null ? 'Hari penelitian belum tersedia' : `Hari ${meta.study_day}`}</p>
    <p>✓ Tersimpan · • Hari ini · – Hari lalu tanpa isian · ○ Mendatang · ? Hari belum diketahui</p>
    <div className="vas-calendar">
      {days.map(day => {
        const entry = byDay.get(day)
        const symbol = entry ? '✓' : meta.study_day === null ? '?' : day === meta.study_day ? '•' : day < meta.study_day ? '–' : '○'
        const status = entry ? `Tersimpan di server, VAS ${entry.vas_mm} mm` : meta.study_day === null ? 'Hari belum diketahui'
          : day === meta.study_day ? 'Hari ini belum diisi' : day < meta.study_day ? 'Hari lalu tanpa isian' : 'Mendatang'
        return <button key={day} type="button" className="secondary" data-status={symbol} disabled={!entry}
          aria-pressed={selected?.study_day === day} aria-label={`Hari ${day}, ${status}`} onClick={() => setSelectedDay(day)}>
          <span>{day}</span><span aria-hidden="true">{symbol}</span>
        </button>
      })}
    </div>
    {selected && <div aria-live="polite">
      <h4>Harian · Hari {selected.study_day} · {selected.date_wib} WIB</h4>
      <p>VAS {selected.vas_mm} mm · {selected.filled_by === 'KELUARGA' ? 'Keluarga' : selected.filled_by === 'PASIEN' ? 'Pasien' : 'Pengisi tidak tersedia'}</p>
      {selected.answers.length ? <ul>{selected.answers.map((answer, index) => <li key={index}>
        {answer.question_label ?? 'Label pertanyaan tidak tersedia'}: {answer.answer_label ?? 'Label jawaban tidak tersedia'}
      </li>)}</ul> : <p>Tidak ada jawaban gejala tersimpan.</p>}
    </div>}
  </section>
}
