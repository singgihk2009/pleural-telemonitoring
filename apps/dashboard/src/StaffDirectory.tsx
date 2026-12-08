import { OperationalEmails } from './OperationalEmails'
import { useEffect, useState, type FormEvent } from 'react'
import { ApiError, errorMessage, request, type Session } from './api'

type Destination = {destination: string; active: boolean; verified: boolean; archived: boolean; priority: number | null; availability: string | null}
type Staff = {staff_id: number; name: string; roles: string[]; email: Destination | null; contact: Destination | null}
type Assignment = {id: number; staff_id: number; kind: string; starts_at: string; ends_at: string | null; state: string}
type ParticipantOption = {id: string; kode: string; kelompok: string}
const root = '/research/synthetic-staff'
const stamp = (value: string) => new Date(value).toLocaleString('id-ID', {timeZone: 'Asia/Jakarta'})

export function StaffDirectory({session, onExpired}: {session: Session; onExpired(): void}) {
  const [section, setSection] = useState<'email' | 'contact' | 'assignment'>('email')
  const [staff, setStaff] = useState<Staff[] | null>(null)
  const [evidence, setEvidence] = useState<{deliveries: Record<string, number>; history: {action: string; at: string}[]} | null>(null)
  const [target, setTarget] = useState<Staff | null>(null)
  const [filter, setFilter] = useState('')
  const [show, setShow] = useState('')
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [busy, setBusy] = useState(false)
  const [revision, refresh] = useState(0)

  function failure(cause: unknown) {
    if (cause instanceof ApiError && cause.status === 401) onExpired()
    else setError(errorMessage(cause))
  }

  useEffect(() => {
    const stop = new AbortController()
    request<{data: Staff[]}>(root, session.token, 'GET', undefined, stop.signal)
      .then(result => { if (!stop.signal.aborted) setStaff(result.data) })
      .catch(err => {
        if (stop.signal.aborted) return
        if (err instanceof ApiError && err.status === 401) onExpired()
        else setError(errorMessage(err))
      })
    return () => stop.abort()
  }, [session.token, revision, onExpired])

  async function write(path: string, method: string, data?: object) {
    setBusy(true); setError(''); setNotice('')
    try {
      await request(path, session.token, method, data)
      setNotice('Perubahan tercatat.')
      setTarget(null)
      refresh(value => value + 1)
    } catch (err) {
      failure(err)
    } finally {
      setBusy(false)
    }
  }

  const filteredStaff = section === 'assignment' ? [] : staff?.filter(row => {
    const destination = row[section]
    const status = destination?.archived ? 'archived' : destination?.active ? 'active' : 'pending'
    return row.name.toLowerCase().includes(filter.trim().toLowerCase()) && (!show || show === status)
  })

  return <section className="form-section" aria-label="Pengaturan Penelitian">
    <h2>Pengaturan Penelitian</h2>
    <nav aria-label="Menu pengaturan">
      {(['email', 'contact', ...(session.staffDirectoryOnly ? [] : ['assignment'])] as const).map(value =>
        <button type="button" className="secondary" key={value} aria-pressed={section === value}
          onClick={() => {setSection(value as typeof section); setTarget(null); setError(''); setNotice('')}}>
          {value === 'email' ? 'Penerima Notifikasi' : value === 'contact' ? 'Kontak Petugas' : 'Penugasan Petugas'}
        </button>)}
    </nav>
    {error && <p role="alert">{error} <button type="button" onClick={() => {setError(''); refresh(n => n + 1)}}>Muat ulang</button></p>}
    {notice && <p role="status">{notice}</p>}
    <button className="secondary" type="button" onClick={() => {
      void request<NonNullable<typeof evidence>>(root + '/evidence', session.token).then(setEvidence).catch(failure)
    }}>Lihat ringkasan pengiriman dan audit</button>
    {evidence && <div>
      <p>Diterima SMTP {evidence.deliveries.ACCEPTED ?? 0} · Gagal {evidence.deliveries.FAILED ?? 0} · Tidak pasti {evidence.deliveries.UNCERTAIN ?? 0} · Pending {evidence.deliveries.PENDING ?? 0}</p>
      <ul>{evidence.history.map((row, index) => <li key={index}>{row.action.replace('synthetic_directory.', '')} · {stamp(row.at)} WIB</li>)}</ul>
    </div>}
    {!staff && !error && <p>Memuat staf…</p>}
    {staff && section === 'assignment' && <Assignments staff={staff} session={session} onExpired={onExpired}/>}
    {session.researchFinalEnabled && section === 'email' && <OperationalEmails session={session} onExpired={onExpired} />}
    {staff && section !== 'assignment' && !(session.researchFinalEnabled && section === 'email') && <>
      <label>Cari staf<input value={filter} onChange={event => setFilter(event.target.value)} /></label>
      <label>Status<select value={show} onChange={event => setShow(event.target.value)}>
        <option value="">Semua</option><option value="active">Aktif</option><option value="pending">Belum aktif</option><option value="archived">Diarsipkan</option>
      </select></label>
      {!!filteredStaff?.length && <div className="table-scroll">
        <table>
          <thead><tr><th scope="col">Nama staf</th><th scope="col">Peran</th><th scope="col">Status</th><th scope="col">Verifikasi</th><th scope="col">Tindakan</th></tr></thead>
          <tbody>{filteredStaff.map(row => <tr key={row.staff_id}>
            <th scope="row">{row.name}</th><td>{row.roles.join(', ')}</td>
            <td>{row[section]?.archived ? 'Diarsipkan' : row[section]?.active ? 'Aktif' : 'Belum aktif'}</td>
            <td>{row[section]?.verified ? 'Terverifikasi' : 'Belum terverifikasi'}</td>
            <td><button className="secondary" type="button" disabled={busy} onClick={() => setTarget(row)}>Kelola {row.name}</button></td>
          </tr>)}</tbody>
        </table>
      </div>}
      {filteredStaff?.length === 0 && <p>{staff.length === 0 ? 'Belum ada staf yang memenuhi syarat.' : 'Tidak ada staf yang sesuai dengan filter.'}</p>}
      {target && <form key={`${section}:${target.staff_id}`} onSubmit={(event: FormEvent<HTMLFormElement>) => {
        event.preventDefault()
        const fields = new FormData(event.currentTarget)
        void write(`${root}/${section}/${target.staff_id}`, 'PATCH', {
          destination: fields.get('destination'), active: fields.has('active'),
          ...(section === 'contact' ? {verify: fields.has('verify'), priority: Number(fields.get('priority')), availability: fields.get('availability') || null} : {}),
        })
      }}>
        <h3>{target.name}</h3>
        <label>{section === 'email' ? 'Email notifikasi' : 'Nomor E.164'}
          <input name="destination" type={section === 'email' ? 'email' : 'tel'} required defaultValue={target[section]?.destination ?? ''} />
        </label>
        <label><input name="active" type="checkbox" defaultChecked={target[section]?.active} /> Aktif</label>
        {section === 'contact' && <>
          <label>Prioritas<input name="priority" type="number" min="0" max="999" required defaultValue={target.contact?.priority ?? 10}/></label>
          <label>Ketersediaan<input name="availability" maxLength={120} defaultValue={target.contact?.availability ?? ''}/></label>
          {target.contact && !target.contact.archived && <label><input name="verify" type="checkbox"/> Saya telah memeriksa nomor ini</label>}
        </>}
        <button type="submit" disabled={busy}>Simpan</button>
        {target[section] && !target[section].archived && <button type="button" disabled={busy}
          onClick={() => { if (window.confirm('Arsipkan tujuan ini?')) void write(`${root}/${section}/${target.staff_id}`, 'DELETE') }}>Arsipkan</button>}
        {section === 'email' && target.email && !target.email.archived && <>
          <button type="button" disabled={busy} onClick={() => {
            if (window.confirm('Kirim kode ke alamat yang diizinkan?')) void write(`${root}/email/${target.staff_id}/challenge`, 'POST', {})
          }}>Kirim kode verifikasi</button>
          <label>Kode verifikasi<input name="code" autoComplete="off" inputMode="numeric" maxLength={6} /></label>
          <button type="button" disabled={busy} onClick={event => {
            const code = event.currentTarget.form ? new FormData(event.currentTarget.form).get('code') : ''
            void write(`${root}/email/${target.staff_id}/verify`, 'POST', {code})
          }}>Verifikasi dan aktifkan</button>
        </>}
      </form>}
    </>}
  </section>
}

function Assignments({staff, session, onExpired}: {staff: Staff[]; session: Session; onExpired(): void}) {
  const [options, setOptions] = useState<ParticipantOption[] | null>(null)
  const [search, setSearch] = useState('')
  const [participant, setParticipant] = useState('')
  const [rows, setRows] = useState<Assignment[] | null>(null)
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [revision, refresh] = useState(0)
  const base = `/research/synthetic-assignments/${participant}`
  useEffect(() => {
    if (!participant) return
    const stop = new AbortController()
    request<{data: Assignment[]}>(base, session.token, 'GET', undefined, stop.signal)
      .then(result => {if (!stop.signal.aborted) setRows(result.data)})
      .catch(err => {
        if (stop.signal.aborted) return
        if (err instanceof ApiError && err.status === 401) onExpired()
        else setError(errorMessage(err))
      })
    return () => stop.abort()
  }, [base, onExpired, participant, revision, session.token])
  async function operation(action: () => Promise<unknown>) {
    setBusy(true); setError('')
    try { await action() }
    catch (err) {
      if (err instanceof ApiError && err.status === 401) onExpired()
      else setError(errorMessage(err))
    } finally { setBusy(false) }
  }
  return <>
    {error && <p role="alert">{error}</p>}
    <form onSubmit={event => {
      event.preventDefault()
      setParticipant(''); setRows(null); setOptions(null)
      void operation(async () => {
        const result = await request<{data: ParticipantOption[]}>('/research/participants/search', session.token, 'POST', {search, group: 'INTERVENSI'})
        setOptions(result.data.filter(row => session.researchFinalEnabled || row.kode.startsWith('SYN-UAT-')))
      })
    }}>
      <label>{session.researchFinalEnabled ? 'Cari kode peserta' : 'Cari kode peserta sintetis'}<input value={search} required onChange={event => setSearch(event.target.value)} /></label>
      <button type="submit" disabled={busy}>Cari peserta</button>
    </form>
    <label>Pilih peserta<select value={participant} onChange={event => {setRows(null); setParticipant(event.target.value)}}>
      <option value="">Pilih…</option>{options?.map(row => <option key={row.id} value={row.id}>{row.kode}</option>)}
    </select></label>
    {options?.length === 0 && <p>{session.researchFinalEnabled ? 'Tidak ada peserta yang sesuai.' : 'Tidak ada peserta sintetis yang sesuai.'}</p>}
    {participant && (rows ? <ul>{rows.map(row => <li key={row.id}>
      {staff.find(option => option.staff_id === row.staff_id)?.name ?? `Staf #${row.staff_id}`} · {row.kind} · {row.state} · {stamp(row.starts_at)} WIB
      {row.ends_at && <> sampai {stamp(row.ends_at)} WIB</>}
      {row.state !== 'EXPIRED' && <button type="button" disabled={busy} onClick={() => {
        if (window.confirm('Akhiri penugasan ini?')) void operation(async () => {
          await request(`${base}/${row.id}/end`, session.token, 'POST', {})
          refresh(value => value + 1)
        })
      }}>Akhiri</button>}
    </li>)}</ul> : <p>Memuat penugasan…</p>)}
    {rows?.length === 0 && <p>Belum ada penugasan.</p>}
    {participant && <form key={participant} onSubmit={event => {
      event.preventDefault()
      const values = new FormData(event.currentTarget)
      const wib = (key: string) => values.get(key) ? `${values.get(key)}:00+07:00` : null
      void operation(async () => {
        await request(base, session.token, 'POST', {staff_id: Number(values.get('staff')), kind: values.get('kind'), starts_at: wib('start'), ends_at: wib('end')})
        refresh(value => value + 1)
      })
    }}>
      <label>Perawat<select name="staff" required><option value="">Pilih…</option>
        {staff.filter(row => row.roles.some(role => ['PERAWAT_PEMANTAU', 'PERAWAT_CADANGAN'].includes(role)))
          .map(row => <option key={row.staff_id} value={row.staff_id}>{row.name}</option>)}
      </select></label>
      <label>Jenis<select name="kind"><option value="PEMANTAU">Utama</option><option value="CADANGAN">Cadangan</option></select></label>
      <label>Mulai WIB<input required name="start" type="datetime-local"/></label>
      <label>Akhir WIB<input name="end" type="datetime-local"/></label>
      <button type="submit" disabled={busy}>Tambah penugasan</button>
    </form>}
  </>
}
