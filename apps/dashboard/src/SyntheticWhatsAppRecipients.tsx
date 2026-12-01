import { useEffect, useState } from 'react'
import { ApiError, request, type Session } from './api'

type Recipient = {
  staff_id: number; label: string; phone_mask: string | null;
  enabled: boolean; verified: boolean; consent: boolean; levels: string[];
}
const base = '/research/synthetic-whatsapp/recipients'

export function SyntheticWhatsAppRecipients({ session, onExpired }: { session: Session; onExpired(): void }) {
  const [rows, setRows] = useState<Recipient[]>()
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [busy, setBusy] = useState(false)
  const [id, setId] = useState('')
  const [phone, setPhone] = useState('')
  const [enabled, setEnabled] = useState(false)
  const [verified, setVerified] = useState(false)
  const [consent, setConsent] = useState(false)
  const [levels, setLevels] = useState<string[]>([])
  const [revision, setRevision] = useState(0)
  useEffect(() => {
    const controller = new AbortController()
    request<{ synthetic_uat: boolean; data: Recipient[] }>(base, session.token, 'GET', undefined, controller.signal)
      .then(result => {
        if (!result.synthetic_uat) throw new Error('Unexpected profile')
        if (!controller.signal.aborted) setRows(result.data)
      }).catch(failure => {
        if (controller.signal.aborted) return
        if (failure instanceof ApiError && failure.status === 401) onExpired()
        else setError('Daftar penerima simulasi tidak dapat dimuat.')
      })
    return () => controller.abort()
  }, [onExpired, revision, session.token])
  function select(next: string) {
    const current = rows?.find(row => String(row.staff_id) === next)
    setId(next); setPhone(''); setEnabled(current?.enabled ?? false); setVerified(current?.verified ?? false)
    setConsent(current?.consent ?? false); setLevels(current?.levels ?? []); setError(''); setNotice('')
  }
  async function save() {
    setBusy(true); setError(''); setNotice('')
    try {
      const result = await request<{ synthetic_uat: boolean }>(`${base}/${id}`, session.token, 'POST', {
        phone, enabled, verified, consent, levels,
      })
      if (!result.synthetic_uat) throw new Error('Unexpected profile')
      setPhone(''); setNotice('Penerima simulasi tersimpan.'); setRevision(value => value + 1)
    } catch (failure) {
      if (failure instanceof ApiError && failure.status === 401) onExpired()
      else setError(failure instanceof ApiError && failure.status === 409 ? 'Nomor uji sudah dipakai akun lain.' : 'Penerima simulasi tidak dapat disimpan.')
    } finally { setBusy(false) }
  }
  return <section aria-label="Penerima Alert WhatsApp simulasi">
    <h3>Penerima Alert WhatsApp simulasi</h3>
    <p>Gunakan nomor fiktif +12025550100–99. Verifikasi dan persetujuan di sini hanya untuk simulasi.</p>
    {error && <p role="alert">{error}</p>}
    {notice && <p role="status">{notice}</p>}
    {!rows ? <button className="secondary" type="button" onClick={() => {setError('');setRevision(value => value + 1)}}>Muat penerima</button> : <>
      <label>Akun staf simulasi<select value={id} onChange={event => select(event.target.value)}>
        <option value="">Pilih akun</option>
        {rows.map(row => <option key={row.staff_id} value={row.staff_id}>{row.label}</option>)}
      </select></label>
      {id && <>
        <p>Nomor saat ini {rows.find(row => String(row.staff_id) === id)?.phone_mask ?? 'belum diatur'}.</p>
        <label>Nomor uji E.164 <input value={phone} onChange={event => setPhone(event.target.value)} type="tel" maxLength={12} autoComplete="off" /></label>
        <label><input type="checkbox" checked={enabled} onChange={event => setEnabled(event.target.checked)} />Aktif</label>
        <label><input type="checkbox" checked={verified} onChange={event => setVerified(event.target.checked)} />Verifikasi simulasi</label>
        <label><input type="checkbox" checked={consent} onChange={event => setConsent(event.target.checked)} />Persetujuan simulasi</label>
        {['KUNING', 'MERAH'].map(level => <label key={level}><input type="checkbox" checked={levels.includes(level)}
          onChange={() => setLevels(values => values.includes(level) ? values.filter(value => value !== level) : [...values, level])} />{level}</label>)}
        <button type="button" className="secondary" disabled={busy || !/^\+120255501\d{2}$/.test(phone)} onClick={() => {void save()}}>Simpan penerima simulasi</button>
      </>}
    </>}
  </section>
}
