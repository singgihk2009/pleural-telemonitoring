// @vitest-environment jsdom
import { act, render, screen, cleanup, fireEvent, waitFor, within } from '@testing-library/react'
import { afterEach, beforeEach, expect, test, vi } from 'vitest'
import App from './App'
import type { Enrollment, Participant } from './api'

const token = 'SYNTHETIC-BROWSER-TOKEN'
const participant: Enrollment = {
  id: '00000000-0000-0000-0000-000000000001',
  kode: 'SYN-STUDY-001',
  kelompok: 'INTERVENSI',
  tanggal_pulang: '2026-11-01',
  vas_baseline_mm: 0,
  tanggal_consent: '2026-11-01',
  versi_consent: 'SYN-v1',
  status: 'AKTIF',
  updated_at: '2026-11-03T02:00:00.123456Z',
  contact: null,
  alasan_drop_out: null,
  baseline_locked: false,
}
let rows: Participant[]
let overrides: (
  path: string,
  method: string,
  data: Record<string, unknown>,
) => Response | undefined | Promise<Response | undefined>
let calls: {
  url: string
  path: string
  method: string
  data: Record<string, unknown>
  options: RequestInit
}[]
function json(data: unknown, status = 200) {
  return new Response(JSON.stringify(data), {
    status,
    headers: { 'Content-Type': 'application/json' },
  })
}
beforeEach(() => {
  rows = [participant]
  calls = []
  overrides = () => undefined
  vi.stubGlobal(
    'fetch',
    vi.fn(async (input: string, options: RequestInit = {}) => {
      const path = new URL(input).pathname.replace('/api/v1', '')
      const method = options.method || 'GET'
      const data = options.body ? JSON.parse(String(options.body)) : {}
      calls.push({ url: input, path, method, data, options })
      const overridden = await overrides(path, method, data)
      if (overridden) return overridden
      if (path === '/auth/staff/login')
        return json({
          access_token: token,
          token_type: 'Bearer',
          expires_at: new Date(Date.now() + 3600000).toISOString(),
        })
      if (path === '/research/access') return json({ data: { can_manage_enrollment: true } })
      if (path === '/research/participants/search')
        return json({
          data: rows,
          meta: {
            total: rows.length,
            intervensi: rows.filter((row) => row.kelompok === 'INTERVENSI').length,
            kontrol: rows.filter((row) => row.kelompok === 'KONTROL').length,
            aktif: rows.filter((row) => row.status === 'AKTIF').length,
            current_page: 1,
            last_page: 1,
          },
        })
      if (path === `/research/participants/${participant.id}` && method === 'GET')
        return json({ data: participant })
      if (path === '/research/participants' && method === 'POST') {
        const created = { ...participant, ...data, id: 'synthetic-created' } as Participant
        rows = [created, ...rows]
        return json({ data: created }, 201)
      }
      if (method === 'PATCH') return json({ data: { ...participant, ...data } })
      if (path === '/auth/logout') return json({ message: 'Logged out.' })
      return json({ message: 'Not Found.' }, 404)
    }),
  )
})
afterEach(() => {
  cleanup()
  vi.unstubAllGlobals()
  vi.restoreAllMocks()
})
async function signIn(heading = 'Partisipan penelitian') {
  render(<App />)
  fireEvent.change(screen.getByLabelText('Email staf'), {
    target: { value: 'synthetic@example.invalid' },
  })
  fireEvent.change(screen.getByLabelText('Kata sandi'), { target: { value: 'synthetic-password' } })
  fireEvent.click(screen.getByRole('button', { name: 'Masuk ke ruang penelitian' }))
  await screen.findByRole('heading', { name: heading })
}
async function newForm() {
  fireEvent.click(screen.getByRole('button', { name: 'Daftarkan partisipan' }))
  return screen.getByRole('dialog')
}
function fillForm(dialog: HTMLElement, values = { kode: 'SYN-CREATED-002', vas: '0' }) {
  const form = within(dialog)
  fireEvent.change(form.getByLabelText('Kode responden *'), { target: { value: values.kode } })
  fireEvent.change(form.getByLabelText('Tanggal pulang (Hari 0) *'), {
    target: { value: '2026-11-01' },
  })
  fireEvent.change(form.getByLabelText('VAS baseline *'), { target: { value: values.vas } })
  fireEvent.change(form.getByLabelText('Tanggal persetujuan *'), {
    target: { value: '2026-11-01' },
  })
  fireEvent.change(form.getByLabelText('Versi dokumen persetujuan *'), {
    target: { value: 'SYN-v1' },
  })
}

test('sends the procedure date distinctly from discharge during enrollment', async () => {
  await signIn()
  const dialog = await newForm()
  fillForm(dialog)
  fireEvent.change(within(dialog).getByLabelText('Tanggal tindakan (metadata klinis)'), {
    target: { value: '2026-10-31' },
  })
  fireEvent.click(within(dialog).getByRole('button', { name: 'Daftarkan partisipan' }))
  await waitFor(() => expect(calls.find(call=>call.method==='POST' && call.path==='/research/participants')?.data)
    .toMatchObject({tanggal_pulang:'2026-11-01', tanggal_tindakan:'2026-10-31'}))
})

test('researcher login keeps token in memory and all requests omit cookies', async () => {
  const persist = vi.spyOn(Storage.prototype, 'setItem')
  await signIn()
  await screen.findByText(participant.kode)
  expect(calls.some((call) => call.path === '/research/access')).toBe(true)
  expect(persist).not.toHaveBeenCalled()
  for (const call of calls) {
    expect(call.options.credentials).toBe('omit')
    expect(call.options.cache).toBe('no-store')
  }
  const search = calls.find((call) => call.path === '/research/participants/search')
  expect((search?.options.headers as Record<string, string> | undefined)?.Authorization).toBe(
    `Bearer ${token}`,
  )
  expect(screen.queryByText('SYNTHETIC-NOT-A-PHONE')).toBeNull()
})

test('unauthorized staff are denied before any participant data is loaded and token is revoked', async () => {
  overrides = (path) =>
    path === '/research/access' ? json({ message: 'Forbidden.' }, 403) : undefined
  render(<App />)
  fireEvent.change(screen.getByLabelText('Email staf'), {
    target: { value: 'synthetic@example.invalid' },
  })
  fireEvent.change(screen.getByLabelText('Kata sandi'), { target: { value: 'synthetic-password' } })
  fireEvent.click(screen.getByRole('button', { name: 'Masuk ke ruang penelitian' }))
  await screen.findByRole('alert')
  expect(calls.some((call) => call.path === '/research/participants/search')).toBe(false)
  expect(calls.some((call) => call.path === '/auth/logout')).toBe(true)
  expect(screen.queryByText(participant.kode)).toBeNull()
})

test('a false server capability does not open the workspace', async () => {
  overrides = (path) =>
    path === '/research/access' ? json({ data: { can_manage_enrollment: false } }) : undefined
  render(<App />)
  fireEvent.change(screen.getByLabelText('Email staf'), {
    target: { value: 'synthetic@example.invalid' },
  })
  fireEvent.change(screen.getByLabelText('Kata sandi'), { target: { value: 'synthetic-password' } })
  fireEvent.click(screen.getByRole('button', { name: 'Masuk ke ruang penelitian' }))
  await screen.findByRole('alert')
  expect(calls.some((call) => call.path === '/research/participants/search')).toBe(false)
})

test('search and filters are sent in JSON with no respondent code in URLs', async () => {
  await signIn()
  await screen.findByText(participant.kode)
  fireEvent.change(screen.getByLabelText('Cari kode responden'), {
    target: { value: 'SYN-PRIVATE-CODE' },
  })
  fireEvent.click(screen.getByRole('button', { name: 'Cari' }))
  fireEvent.change(screen.getByLabelText('Kelompok'), { target: { value: 'KONTROL' } })
  fireEvent.change(screen.getByLabelText('Status'), { target: { value: 'SELESAI' } })
  await waitFor(() =>
    expect(
      calls.some(
        (call) =>
          call.data.search === 'SYN-PRIVATE-CODE' &&
          call.data.group === 'KONTROL' &&
          call.data.status === 'SELESAI',
      ),
    ).toBe(true),
  )
  expect(calls.every((call) => !call.url.includes('SYN-PRIVATE-CODE'))).toBe(true)
  fireEvent.click(screen.getByRole('button', { name: 'Reset filter' }))
  await waitFor(() => expect(calls.at(-1)?.data.search).toBeNull())
})

test('pagination submits the selected page and displays matching rows', async () => {
  overrides = (path, _method, body) =>
    path === '/research/participants/search'
      ? json({
          data: [{ ...participant, kode: body.page === 2 ? 'SYN-PAGE-TWO' : participant.kode }],
          meta: {
            total: 26,
            intervensi: 26,
            kontrol: 0,
            aktif: 26,
            current_page: body.page,
            last_page: 2,
          },
        })
      : undefined
  await signIn()
  await screen.findByText(participant.kode)
  fireEvent.click(screen.getByRole('button', { name: 'Halaman berikutnya' }))
  await screen.findByText('SYN-PAGE-TWO')
  expect(screen.getByText('Halaman 2 dari 2')).toBeTruthy()
  expect(calls.some((call) => call.data.page === 2)).toBe(true)
})

test('enrollment accepts zero VAS and control group without issuing patient credentials', async () => {
  await signIn()
  const dialog = await newForm()
  fillForm(dialog)
  fireEvent.change(within(dialog).getByLabelText('Kelompok penelitian *'), {
    target: { value: 'KONTROL' },
  })
  fireEvent.click(within(dialog).getByRole('button', { name: 'Daftarkan partisipan' }))
  await screen.findByText('Partisipan berhasil didaftarkan.')
  const saved = calls.find(
    (call) => call.path === '/research/participants' && call.method === 'POST',
  )
  expect(saved?.data.vas_baseline_mm).toBe(0)
  expect(saved?.data.kelompok).toBe('KONTROL')
  expect(calls.some((call) => call.path.includes('credentials'))).toBe(false)
  expect(screen.queryByRole('dialog')).toBeNull()
})

test('invalid baseline and missing drop-out reason are rejected before submission', async () => {
  await signIn()
  const dialog = await newForm()
  fillForm(dialog, { kode: 'SYN-INVALID', vas: '101' })
  fireEvent.change(within(dialog).getByLabelText('Status penelitian'), {
    target: { value: 'DROP_OUT' },
  })
  fireEvent.click(within(dialog).getByRole('button', { name: 'Daftarkan partisipan' }))
  expect(await within(dialog).findByText('Masukkan bilangan bulat 0–100 mm.')).toBeTruthy()
  expect(within(dialog).getByText('Alasan wajib diisi untuk DROP_OUT.')).toBeTruthy()
  expect(calls.some((call) => call.path === '/research/participants')).toBe(false)
})

test('duplicate code validation stays in the form without losing entered values', async () => {
  overrides = (path, method) =>
    path === '/research/participants' && method === 'POST'
      ? json(
          { message: 'Validation failed.', errors: { kode: ['Kode responden sudah digunakan.'] } },
          422,
        )
      : undefined
  await signIn()
  const dialog = await newForm()
  fillForm(dialog)
  fireEvent.click(within(dialog).getByRole('button', { name: 'Daftarkan partisipan' }))
  await within(dialog).findByText('Kode responden sudah digunakan.')
  expect((within(dialog).getByLabelText('Kode responden *') as HTMLInputElement).value).toBe(
    'SYN-CREATED-002',
  )
})

test('editor preserves immutable identity and locked baseline and submits the exact version', async () => {
  overrides = (path, method) =>
    path === `/research/participants/${participant.id}` && method === 'GET'
      ? json({
          data: {
            ...participant,
            baseline_locked: true,
            contact: {
              initials: 'SYN',
              patient_contact: 'SYNTHETIC-CONTACT',
              family_contact: null,
            },
          },
        })
      : undefined
  await signIn()
  await screen.findByText(participant.kode)
  fireEvent.click(screen.getByRole('button', { name: `Ubah partisipan ${participant.kode}` }))
  const dialog = screen.getByRole('dialog')
  await within(dialog).findByText(
    'Baseline dan tanggal pulang terkunci karena sudah ada catatan penelitian.',
  )
  for (const name of [
    'Kode responden *',
    'Kelompok penelitian *',
    'VAS baseline *',
    'Tanggal pulang (Hari 0) *',
  ])
    expect((within(dialog).getByLabelText(name) as HTMLInputElement).disabled).toBe(true)
  fireEvent.change(within(dialog).getByLabelText('Status penelitian'), {
    target: { value: 'DROP_OUT' },
  })
  fireEvent.change(within(dialog).getByLabelText('Alasan DROP_OUT *'), {
    target: { value: 'SYNTHETIC REASON' },
  })
  fireEvent.click(within(dialog).getByRole('button', { name: 'Simpan perubahan' }))
  await screen.findByText('Perubahan partisipan berhasil disimpan.')
  const change = calls.find((call) => call.method === 'PATCH')
  expect(change?.data.expected_updated_at).toBe(participant.updated_at)
  expect(change?.data).not.toHaveProperty('kode')
  expect(change?.data).not.toHaveProperty('kelompok')
  expect(change?.data.alasan_drop_out).toBe('SYNTHETIC REASON')
})

test('stale edits show conflict without silently retrying or overwriting', async () => {
  overrides = (_path, method) =>
    method === 'PATCH' ? json({ message: 'Conflict.' }, 409) : undefined
  await signIn()
  await screen.findByText(participant.kode)
  fireEvent.click(screen.getByRole('button', { name: `Ubah partisipan ${participant.kode}` }))
  const dialog = screen.getByRole('dialog')
  await within(dialog).findByDisplayValue('SYN-v1')
  fireEvent.click(within(dialog).getByRole('button', { name: 'Simpan perubahan' }))
  await within(dialog).findByText(/Data telah diperbarui oleh peneliti lain/)
  expect(calls.filter((call) => call.method === 'PATCH')).toHaveLength(1)
  expect(screen.getByRole('dialog')).toBeTruthy()
})

test('expired sessions remove participant data and return to login', async () => {
  await signIn()
  await screen.findByText(participant.kode)
  overrides = (path) =>
    path === '/research/participants/search' ? json({ message: 'Unauthorized.' }, 401) : undefined
  fireEvent.click(screen.getByRole('button', { name: 'Muat ulang daftar' }))
  await screen.findByRole('heading', { name: 'Selamat datang kembali' })
  expect(screen.getByRole('img', { name: 'TeleNapas' }).getAttribute('src')).toContain('telenapas-logo.png')
  expect(screen.queryByText(participant.kode)).toBeNull()
})

test('list failure can be retried and empty states contain no fabricated participants', async () => {
  let attempts = 0
  rows = []
  overrides = (path) =>
    path === '/research/participants/search' && attempts++ === 0
      ? json({ message: 'Service Unavailable.' }, 503)
      : undefined
  await signIn()
  await screen.findByRole('alert')
  fireEvent.click(screen.getByRole('button', { name: 'Coba lagi' }))
  await screen.findByRole('heading', { name: 'Belum ada partisipan' })
  expect(screen.queryByText(participant.kode)).toBeNull()
})

test('logout clears local participant data even when server revocation cannot be reached', async () => {
  await signIn()
  await screen.findByText(participant.kode)
  overrides = (path) => {
    if (path === '/auth/logout') throw new Error('synthetic network failure')
    return undefined
  }
  fireEvent.click(screen.getByRole('button', { name: 'Keluar' }))
  await screen.findByRole('heading', { name: 'Selamat datang kembali' })
  expect(screen.queryByText(participant.kode)).toBeNull()
  await screen.findByText(
    'Keluar dari perangkat ini. Pencabutan sesi server belum dapat dikonfirmasi.',
  )
})

const credentialPath = `/participants/${participant.id}/credentials`
const credentialReads = () => calls.filter(call => call.path === credentialPath && call.method === 'GET')
const credentialWrites = () => calls.filter(call => call.path === credentialPath && call.method === 'POST')
const receiptName = 'PIN Android berhasil diterbitkan'

async function openCredentialEditor() {
  const readsBefore = credentialReads().length
  // Opening the editor only reads immediate fixtures. Let both mounted effects commit.
  await act(async () => {
    fireEvent.click(screen.getByRole('button', { name: `Ubah partisipan ${participant.kode}` }))
  })
  expect(credentialReads()).toHaveLength(readsBefore + 1)
  const dialog = screen.getByRole('dialog')
  return { dialog, editor: within(dialog) }
}

test('researcher manages Android PIN inside the existing participant editor without saving enrollment', async () => {
  let status = 'BELUM_DITERBITKAN'
  let revision: string | null = null
  overrides = (path, method) => {
    if (path !== credentialPath) return undefined
    if (method === 'POST') {
      status = 'AKTIF'
      revision = '00000000-0000-4000-8000-000000000001'
      return json({ message: 'Success', data: { revision } }, 201)
    }
    return json({ data: { status, revision } })
  }

  await signIn()
  await screen.findByText(participant.kode)
  const { editor: initialEditor } = await openCredentialEditor()
  expect(credentialReads()).toHaveLength(1)
  await act(async () => {
    fireEvent.click(initialEditor.getByRole('button', { name: 'Terbitkan PIN Android' }))
  })
  const reveal = within(initialEditor.getByRole('region', { name: receiptName }))
  expect(reveal.getByText(participant.kode, { exact: false })).toBeTruthy()
  const issued = calls.filter(call => call.path === credentialPath && call.method === 'POST')
  expect(issued).toHaveLength(1)
  expect(issued[0].data.pin).toMatch(/^[0-9]{6}$/)
  expect(reveal.getByText(/^[0-9]{6}$/).textContent === issued[0].data.pin).toBe(true)
  expect(credentialReads()).toHaveLength(2)

  fireEvent.click(initialEditor.getByRole('button', { name: 'Tutup editor' }))
  expect(screen.queryByRole('dialog')).toBeNull()
  expect(screen.queryByRole('region', { name: receiptName })).toBeNull()
  const { editor: reopenedEditor } = await openCredentialEditor()
  expect(credentialReads()).toHaveLength(3)
  expect(reopenedEditor.getByRole('button', { name: 'Reset PIN Android' })).toBeTruthy()
  expect(reopenedEditor.getByRole('button', { name: 'Cabut Akses Android' })).toBeTruthy()
  expect(reopenedEditor.queryByRole('region', { name: receiptName })).toBeNull()
  expect(calls.some(call => call.method === 'PATCH')).toBe(false)
})

test('credential denial invalidates staff session without revealing PIN', async () => {
  overrides = (path, method) => path.endsWith('/credentials') ?
    method === 'GET' ? json({ data: { status: 'BELUM_DITERBITKAN', revision: null } }) : json({}, 403) : undefined
  await signIn(); await screen.findByText(participant.kode)
  const { editor } = await openCredentialEditor()
  await act(async () => fireEvent.click(editor.getByRole('button', { name: 'Terbitkan PIN Android' })))
  expect(credentialWrites()).toHaveLength(1)
  expect(screen.getByRole('button', { name: 'Masuk ke ruang penelitian' })).toBeTruthy()
  expect(screen.queryByRole('region', { name: 'PIN Android berhasil diterbitkan' })).toBeNull()
})

test('ordinary editor close, Escape and enrollment save cannot discard a pending successful PIN', async () => {
  let status = 'BELUM_DITERBITKAN'
  let revision: string | null = null
  let release!: (response: Response) => void
  overrides = (path, method) => {
    if (path !== `/participants/${participant.id}/credentials`) return undefined
    if (method === 'POST') return new Promise<Response>(done => { release = done })
    return json({ data: { status, revision } })
  }
  await signIn(); await screen.findByText(participant.kode)
  const { dialog, editor } = await openCredentialEditor()
  fireEvent.click(editor.getByRole('button', { name: 'Terbitkan PIN Android' }))
  const close = editor.getByRole('button', { name: 'Tutup editor' })
  const save = editor.getByRole('button', { name: 'Simpan perubahan' })
  expect(close.hasAttribute('disabled')).toBe(true)
  expect(save.hasAttribute('disabled')).toBe(true)
  fireEvent.click(close)
  fireEvent.click(save)
  fireEvent.keyDown(dialog, { key: 'Escape' })
  expect(screen.getByRole('dialog')).toBe(dialog)
  expect(credentialWrites()).toHaveLength(1)
  expect(credentialWrites()[0].options.signal?.aborted).toBe(false)
  expect(credentialReads()).toHaveLength(1)
  expect(editor.queryByRole('region', { name: receiptName })).toBeNull()
  expect(calls.some(c => c.method === 'PATCH')).toBe(false)
  status = 'AKTIF'; revision = '00000000-0000-4000-8000-000000000001'
  await act(async () => release(json({ message: 'Success', data: { revision } }, 201)))
  expect(editor.getByRole('region', { name: receiptName })).toBeTruthy()
  expect(close.hasAttribute('disabled')).toBe(false)
  fireEvent.click(close)
  expect(screen.queryByRole('region', { name: 'PIN Android berhasil diterbitkan' })).toBeNull()
})

test('explicit logout remains available while a credential write is pending and discards its late receipt', async () => {
  let release!: (response: Response) => void
  overrides = (path, method) => {
    if (!path.endsWith('/credentials')) return undefined
    if (method === 'POST') return new Promise<Response>(done => { release = done })
    return json({ data: { status: 'BELUM_DITERBITKAN', revision: null } })
  }
  await signIn(); await screen.findByText(participant.kode)
  const { editor } = await openCredentialEditor()
  fireEvent.click(editor.getByRole('button', { name: 'Terbitkan PIN Android' }))
  expect(credentialWrites()).toHaveLength(1)
  expect(credentialWrites()[0].options.signal?.aborted).toBe(false)
  await act(async () => fireEvent.click(editor.getByRole('button', { name: 'Keluar dan hapus PIN' })))
  expect(screen.getByRole('button', { name: 'Masuk ke ruang penelitian' })).toBeTruthy()
  expect(credentialWrites()[0].options.signal?.aborted).toBe(true)
  await act(async () => release(json({ data: { revision: '00000000-0000-4000-8000-000000000001' } }, 201)))
  expect(calls.filter(c => c.path === '/auth/logout' && c.method === 'POST')).toHaveLength(1)
  expect(credentialReads()).toHaveLength(1)
  expect(calls.some(c => c.method === 'PATCH')).toBe(false)
  expect(screen.queryByRole('region', { name: 'PIN Android berhasil diterbitkan' })).toBeNull()
  expect(screen.queryByRole('dialog')).toBeNull()
})

const nurseWorkspace = 'Ruang pemantauan perawat'
const monitoringPath = '/research/synthetic-monitoring'
const nurseAccess = {
  can_manage_enrollment: false, staff_directory_only: false, monitoring_only: true, research_final_enabled: true,
}
const monitoringCase = {
  id: '00000000-0000-0000-0000-000000000008', participant_code: 'SYN-FINAL-ASSIGNED',
  level: 'KUNING', step: 0, state: 'BARU', date_wib: '2026-12-07',
  rules: ['ABSOLUTE_VAS'], rule_version: 'CLINICAL-VAS-V2', email_deliveries: [],
}
function nursePage(data: typeof monitoringCase[], hasAssignments = true) {
  return json({ research_final: true, clinical_rule_v2: true, has_assignments: hasAssignments,
    data, meta: { current_page: 1, last_page: 1 } })
}

test('nurse signs in without enrollment access, sees the assignment empty state and can log out', async () => {
  overrides = path => {
    if (path === '/research/access') return json({ data: nurseAccess })
    if (path === monitoringPath) return nursePage([], false)
  }
  await signIn(nurseWorkspace)
  await screen.findByText('Belum ada peserta dalam penugasan Anda.')
  expect(calls.map(({ path, method }) => [method, path])).toEqual([
    ['POST', '/auth/staff/login'], ['GET', '/research/access'], ['GET', monitoringPath],
  ])
  fireEvent.click(screen.getByRole('button', { name: 'Keluar' }))
  await screen.findByText('Anda telah keluar dari ruang penelitian.')
  expect(screen.queryByRole('heading', { name: nurseWorkspace })).toBeNull()
  expect(calls.at(-1)).toMatchObject({
    method: 'POST', path: '/auth/logout', options: { headers: { Authorization: `Bearer ${token}` } },
  })
})

test('nurse can act on displayed cases and sees no enrollment, administration or export controls', async () => {
  const followUp = `${monitoringPath}/${monitoringCase.id}/follow-up`
  overrides = path => {
    if (path === '/research/access') return json({ data: nurseAccess })
    if (path === monitoringPath) return nursePage([monitoringCase])
    if (path === followUp) return json({ research_final: true, state: 'DIKONFIRMASI' })
  }
  await signIn(nurseWorkspace)
  await screen.findByText(/SYN-FINAL-ASSIGNED/)
  expect(screen.getByRole('button', { name: 'Catat kontak pasien sekarang' })).toBeTruthy()
  expect(screen.getByRole('button', { name: 'Simpan jadwal manual' })).toBeTruthy()
  expect(screen.queryByText(/partisipan penelitian|daftarkan partisipan|kredensial|publikasi|pengaturan penelitian|kelola staf|ekspor|simulasi|sintetis|\bUAT\b/i)).toBeNull()
  expect(screen.queryByText(/status pengiriman/i)).toBeNull()
  fireEvent.click(screen.getByRole('button', { name: 'Konfirmasi' }))
  await screen.findByText('Status DIKONFIRMASI.')
  expect(calls.find(call => call.path === followUp)).toMatchObject({ method: 'POST', data: { expected_step: 0 } })
  expect(calls.every(call => call.path === '/auth/staff/login' || call.path === '/research/access'
    || call.path === monitoringPath || call.path === followUp)).toBe(true)
})

test.each([401, 403])('nurse workspace clears displayed cases when server returns %s', async status => {
  let revoked = false
  overrides = path => {
    if (path === '/research/access') return json({ data: nurseAccess })
    if (path === monitoringPath) return revoked ? json({}, status) : nursePage([monitoringCase])
  }
  await signIn(nurseWorkspace)
  await screen.findByText(/SYN-FINAL-ASSIGNED/)
  revoked = true
  fireEvent.click(screen.getByRole('button', { name: 'Muat ulang' }))
  await screen.findByRole('heading', { name: 'Selamat datang kembali' })
  expect(screen.queryByText(/SYN-FINAL-ASSIGNED/)).toBeNull()
})

test('nurse workspace rejects a Synthetic UAT monitoring response', async () => {
  overrides = path => {
    if (path === '/research/access') return json({ data: nurseAccess })
    if (path === monitoringPath) return json({ synthetic_uat: true, data: [monitoringCase] })
  }
  await signIn(nurseWorkspace)
  await screen.findByText('Monitoring belum dapat dimuat.')
  expect(screen.queryByText(/SYN-FINAL-ASSIGNED/)).toBeNull()
})
