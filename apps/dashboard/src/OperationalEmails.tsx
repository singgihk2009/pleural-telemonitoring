import { useEffect, useState } from 'react'
import { ApiError, errorMessage, request, type Session } from './api'

const path = '/research/notification-emails'
type Test = { reference: string; outcome: string; tested_at: string; confirmable: boolean }
type Employee = {
  staff_id: number; name: string; roles: string[]; login_email: string; can_manage: boolean
  current: { email: string | null; active: boolean; activation_method: string | null; confirmed_at: string | null; test: Test | null } | null
  pending: { id: string; email: string | null; test: Test | null } | null
}
const date = (value: string) => new Date(value).toLocaleString('id-ID', { timeZone: 'Asia/Jakarta' }) + ' WIB'
const outcome = (value: string) => value === 'ACCEPTED' ? 'SMTP diterima'
  : value === 'UNCERTAIN' ? 'Status pengiriman belum pasti' : 'Pengiriman gagal'

function TestStatus({ test }: { test: Test | null }) {
  return test ? <p>{outcome(test.outcome)} · {date(test.tested_at)}<br />Referensi: <code>{test.reference}</code></p>
    : <p>Belum diuji</p>
}

export function OperationalEmails({ session, onExpired }: { session: Session; onExpired(): void }) {
  const [staff, setStaff] = useState<Employee[]>([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [revision, refresh] = useState(0)
  const [selected, setSelected] = useState<number | null>(null)
  useEffect(() => {
    const controller = new AbortController()
    request<{ data: Employee[] }>(path, session.token, 'GET', undefined, controller.signal)
      .then(result => { if (!controller.signal.aborted) { setStaff(result.data); setError(''); setLoading(false) } })
      .catch((failure: unknown) => {
        if (controller.signal.aborted) return
        if (failure instanceof ApiError && failure.status === 401) onExpired()
        else {
          setStaff([]); setError(errorMessage(failure)); setLoading(false)
        }
      })
    return () => controller.abort()
  }, [session.token, onExpired, revision])

  return <section className="form-section" aria-label="Email notifikasi">
    <h2>Email notifikasi</h2>
    {loading && <p>Memuat email notifikasi…</p>}
    {error && <p role="alert">{error} <button type="button" onClick={() => refresh(value => value + 1)}>Muat ulang</button></p>}
    {!loading && !error && staff.length === 0 && <p>Belum ada staf yang memenuhi syarat.</p>}
    {staff.map(member => <article key={member.staff_id}>
      <h3>{member.name}</h3>
      <p>{member.roles.join(', ')} · Email masuk: {member.login_email}</p>
      <p>Email notifikasi aktif: {member.current?.active ? member.current.email : '—'}</p>
      {member.current?.active && <p>{member.current.activation_method === 'ADMIN_CONFIRMED' ? 'Aktif — Konfirmasi administratif'
        : member.current.activation_method === 'OTP_VERIFIED' ? 'Aktif — Verifikasi OTP' : 'Aktif — Verifikasi sebelumnya'}</p>}
      {member.current?.confirmed_at && <p>Konfirmasi terakhir: {date(member.current.confirmed_at)}</p>}
      {(member.current?.test || !member.pending) && <TestStatus test={member.current?.test ?? null} />}
      {member.pending && <div>
        <p>Email pengganti: {member.pending.email}</p>
        <TestStatus test={member.pending.test} />
        {member.pending.test?.outcome === 'ACCEPTED' && <p>{member.pending.test.confirmable
          ? 'Menunggu konfirmasi penerima' : 'Referensi kedaluwarsa. Kirim email test baru.'}</p>}
      </div>}
      {member.can_manage && <button type="button" className="secondary" aria-expanded={selected === member.staff_id}
        onClick={() => setSelected(selected === member.staff_id ? null : member.staff_id)}>Kelola email {member.name}</button>}
      {member.can_manage && selected === member.staff_id && <EmailActions member={member} token={session.token}
        onExpired={onExpired} refresh={() => refresh(value => value + 1)} />}
    </article>)}
  </section>
}

function EmailActions({ member, token, refresh, onExpired }: {
  member: Employee; token: string; refresh(): void; onExpired(): void
}) {
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [nextSend, setNextSend] = useState(0)
  const [remaining, setRemaining] = useState(0)
  const base = `${path}/${member.staff_id}`
  const pending = member.pending

  useEffect(() => {
    if (!nextSend) return
    const tick = () => setRemaining(Math.max(0, Math.ceil((nextSend - Date.now()) / 1000)))
    tick()
    const timer = window.setInterval(tick, 1000)
    return () => window.clearInterval(timer)
  }, [nextSend])

  function wait(seconds: number) {
    setRemaining(seconds)
    setNextSend(Date.now() + seconds * 1000)
  }

  async function write(action: string, payload: object, success: string) {
    if (busy) return
    setBusy(true); setError(''); setNotice('')
    const sending = action === 'test' || action === 'otp'
    try {
      const result = await request<{ retry_after?: number }>(action ? `${base}/${action}` : base, token, action ? 'POST' : 'PATCH', payload)
      if (sending) wait(result.retry_after ?? 60)
      setNotice(success)
      refresh()
    } catch (failure) {
      if (failure instanceof ApiError && failure.status === 401) onExpired()
      else if (failure instanceof ApiError && failure.status === 429) {
        if (sending) wait(failure.retryAfter ?? 60)
        setError('Terlalu banyak permintaan email. Tunggu sebelum mencoba lagi.')
      } else if (sending && failure instanceof ApiError && failure.status === 503) {
        wait(failure.retryAfter ?? 60)
        setError(failure.outcome ? outcome(failure.outcome) : 'Status pengiriman belum pasti')
        refresh()
      } else {
        setError(failure instanceof ApiError && failure.status === 409
          ? 'Alamat, konfirmasi atau konfigurasi sudah berubah atau belum siap. Muat ulang dan periksa kembali.'
          : errorMessage(failure))
        refresh()
      }
    } finally {
      setBusy(false)
    }
  }

  return <div className="form-section">
    {error && <p role="alert">{error}</p>}
    {notice && <p role="status">{notice}</p>}
    <form onSubmit={event => {
      event.preventDefault()
      const form = new FormData(event.currentTarget)
      void write('', { destination: form.get('destination'), recipient_authorized: form.has('authorized') }, 'Email pengganti tersimpan.')
    }}>
      <label>Email notifikasi pengganti<input type="email" name="destination" maxLength={190} required /></label>
      <label><input type="checkbox" name="authorized" required /> Penerima telah mengizinkan penggunaan alamat ini untuk notifikasi.</label>
      <button type="submit" disabled={busy}>Ganti Email Notifikasi</button>
    </form>
    {pending && <div key={pending.id}>
      {remaining > 0 && <p>Kirim ulang dalam {remaining} detik.</p>}
      <button type="button" disabled={busy || remaining > 0}
        onClick={() => { void write('test', { change_id: pending.id }, 'SMTP menerima email test. Tunggu konfirmasi penerima.') }}>Kirim Email Test</button>
      <button type="button" disabled={busy || remaining > 0}
        onClick={() => { void write('otp', { change_id: pending.id }, 'SMTP menerima email OTP.') }}>Kirim Kode OTP</button>
      <form onSubmit={event => {
        event.preventDefault()
        const code = new FormData(event.currentTarget).get('code')
        void write('verify', { change_id: pending.id, code }, 'Email aktif melalui verifikasi OTP.')
      }}>
        <label>Kode OTP<input name="code" inputMode="numeric" autoComplete="off" pattern="[0-9]{6}" maxLength={6} required /></label>
        <button type="submit" disabled={busy}>Verifikasi OTP</button>
      </form>
      {pending.test?.confirmable && <form key={pending.test.reference} onSubmit={event => {
        event.preventDefault()
        const form = new FormData(event.currentTarget)
        void write('confirm', { change_id: pending.id, reference: String(form.get('reference')).trim(),
          recipient_confirmed: form.has('received') }, 'Email aktif melalui konfirmasi administratif.')
      }}>
        <label>Referensi yang dikonfirmasi penerima<input name="reference" maxLength={36} required /></label>
        <label><input type="checkbox" name="received" required /> Saya telah menghubungi penerima melalui kanal resmi dan penerima mengonfirmasi penerimaan email test dengan referensi ini.</label>
        <button type="submit" disabled={busy}>Konfirmasi Penerimaan dan Aktifkan</button>
      </form>}
      <button type="button" disabled={busy}
        onClick={() => { void write('cancel', { change_id: pending.id }, 'Penggantian email dibatalkan.') }}>Batalkan Perubahan</button>
    </div>}
    {member.current?.active && <button type="button" disabled={busy} onClick={() => {
      if (window.confirm('Nonaktifkan email notifikasi aktif?')) {
        void write('deactivate', { destination: member.current?.email, confirmed: true }, 'Email notifikasi dinonaktifkan.')
      }
    }}>Nonaktifkan Email</button>}
  </div>
}
