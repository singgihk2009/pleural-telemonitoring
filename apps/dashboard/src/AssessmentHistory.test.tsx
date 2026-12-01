// @vitest-environment jsdom
import { render, screen, fireEvent, waitFor, cleanup } from '@testing-library/react'
import { vi, beforeEach, afterEach, expect, test } from 'vitest'
import { AssessmentHistory } from './AssessmentHistory'
import { ApiError, request } from './api'
vi.mock('./api', async () => ({ ...await vi.importActual('./api'), request: vi.fn() }))
afterEach(cleanup)
const session = { token: 'SYNTHETIC', expiresAt: '2099-01-01T00:00:00Z' }
const onExpired = vi.fn()
beforeEach(() => { vi.resetAllMocks() })
test('only loads authorized read projection on demand and has no editing controls', async () => {
  vi.mocked(request).mockResolvedValue({ data: [{ id: 'SYNTHETIC', date_wib: '2026-11-07', study_day: 3, calendar_policy: 'procedure_v1', vas_mm: 0, filled_by: 'PASIEN', received_at: '2026-11-07T01:00:00Z', version: 'SYNTHETIC-V1', answers: [{ code: 'SYNTHETIC_ITEM', value: 'SYNTHETIC_A' }] }], meta: { last_page: 1 } })
  render(<AssessmentHistory participantId="SYNTHETIC" session={session} onExpired={onExpired} />)
  expect(request).not.toHaveBeenCalled()
  fireEvent.click(screen.getByRole('button', { name: 'Lihat riwayat assessment' }))
  await screen.findByText('SYNTHETIC_ITEM: SYNTHETIC_A')
  expect(screen.getByText('Hari 3 · 2026-11-07 WIB')).toBeTruthy()
  expect(screen.getByText('Basis historis: tanggal tindakan')).toBeTruthy()
  expect(request).toHaveBeenCalledWith('/participants/SYNTHETIC/assessments?page=1', session.token, 'GET', undefined, expect.any(AbortSignal))
  expect(screen.queryByRole('textbox')).toBeNull()
  expect(screen.getByText(/Jawaban tersimpan tidak dapat diedit/)).toBeTruthy()
})
test('denial reveals no data and expiration invalidates the researcher session', async () => {
  vi.mocked(request).mockRejectedValueOnce(new ApiError(403))
  render(<AssessmentHistory participantId="SYNTHETIC" session={session} onExpired={onExpired} />)
  fireEvent.click(screen.getByRole('button', { name: 'Lihat riwayat assessment' }))
  await screen.findByRole('alert'); expect(screen.queryByText(/VAS \d+ mm/)).toBeNull()
  vi.mocked(request).mockRejectedValueOnce(new ApiError(401))
  fireEvent.click(screen.getByRole('button', { name: 'Coba lagi' }))
  await waitFor(() => expect(onExpired).toHaveBeenCalled())
})
test('closing aborts read and a late response does not appear', async () => {
  let resolve!: (data: unknown) => void
  vi.mocked(request).mockImplementation(() => new Promise(done => { resolve = done }))
  render(<AssessmentHistory participantId="SYNTHETIC" session={session} onExpired={onExpired} />)
  fireEvent.click(screen.getByRole('button', { name: 'Lihat riwayat assessment' }))
  fireEvent.click(screen.getByRole('button', { name: 'Tutup riwayat assessment' }))
  expect(vi.mocked(request).mock.calls[0][4]?.aborted).toBe(true)
  resolve({ data: [], meta: { last_page: 1 } })
  expect(screen.queryByText('Belum ada assessment tersimpan.')).toBeNull()
})
test('applies inclusive date/type filters only after confirmation and requires the server echo', async () => {
  vi.mocked(request).mockResolvedValue({ data: [], meta: { last_page: 1, total: 0, filters: { from: null, to: null, type: null } } })
  render(<AssessmentHistory participantId="SYNTHETIC" session={session} onExpired={onExpired} />)
  fireEvent.click(screen.getByRole('button', { name: 'Lihat riwayat assessment' }))
  await screen.findByText('Belum ada assessment tersimpan.')
  fireEvent.change(screen.getByLabelText('Dari tanggal WIB'), { target: { value: '2026-11-07' } })
  fireEvent.change(screen.getByLabelText('Sampai tanggal WIB'), { target: { value: '2026-11-08' } })
  fireEvent.change(screen.getByLabelText('Jenis catatan'), { target: { value: 'HARIAN' } })
  expect(request).toHaveBeenCalledTimes(1)
  vi.mocked(request).mockResolvedValue({ data: [{ id: 'SYNTHETIC', date_wib: '2026-11-07', study_day: 1, vas_mm: 100, type: 'HARIAN', filled_by: 'KELUARGA', received_at: '2026-11-07T01:00:00Z', version: 'SYNTHETIC-V1', answers: [{ code: 'SYNTHETIC_ITEM', value: 'SYNTHETIC_A', question_label: 'Pertanyaan sintetis lama', answer_label: 'Jawaban sintetis lama' }] }], meta: { last_page: 1, total: 1, filters: { from: '2026-11-07', to: '2026-11-08', type: 'HARIAN' } } })
  fireEvent.click(screen.getByRole('button', { name: 'Terapkan filter assessment' }))
  await screen.findByText('Pertanyaan sintetis lama: Jawaban sintetis lama')
  expect(request).toHaveBeenLastCalledWith('/participants/SYNTHETIC/assessments?page=1&from=2026-11-07&to=2026-11-08&type=HARIAN', session.token, 'GET', undefined, expect.any(AbortSignal))
  expect(screen.getByText('Tersimpan (server) · HARIAN')).toBeTruthy()
  vi.mocked(request).mockResolvedValue({ data: [{ id: 'WRONG-UNFILTERED', date_wib: '2026-01-01', vas_mm: 99, answers: [] }], meta: { last_page: 1, total: 1 } })
  fireEvent.click(screen.getByRole('button', { name: 'Muat ulang assessment' }))
  await screen.findByText(/Filter server belum terverifikasi/)
  expect(screen.queryByText(/VAS 100/)).toBeNull(); expect(screen.queryByText(/VAS 99/)).toBeNull()
})
test('reversed dates do not request or submit the containing enrollment form; Enter applies safely', async () => {
  const submit = vi.fn(event => event.preventDefault())
  vi.mocked(request).mockResolvedValue({ data: [], meta: { last_page: 1, total: 0, filters: { from: null, to: null, type: null } } })
  render(<form onSubmit={submit}><AssessmentHistory participantId="SYNTHETIC" session={session} onExpired={onExpired} /></form>)
  fireEvent.click(screen.getByRole('button', { name: 'Lihat riwayat assessment' }))
  await screen.findByText('Belum ada assessment tersimpan.')
  fireEvent.change(screen.getByLabelText('Dari tanggal WIB'), { target: { value: '2026-11-08' } })
  fireEvent.change(screen.getByLabelText('Sampai tanggal WIB'), { target: { value: '2026-11-07' } })
  fireEvent.keyDown(screen.getByLabelText('Sampai tanggal WIB'), { key: 'Enter' })
  expect(screen.getByText(/Tanggal akhir tidak boleh/)).toBeTruthy()
  expect(request).toHaveBeenCalledTimes(1); expect(submit).not.toHaveBeenCalled()
  fireEvent.click(screen.getByRole('button', { name: 'Hapus filter assessment' }))
  await waitFor(() => expect(request).toHaveBeenCalledTimes(2))
  expect(submit).not.toHaveBeenCalled()
})
test('participant and token changes abort prior monitoring reads and hide stale data', async () => {
  let resolve!: (data: unknown) => void
  vi.mocked(request).mockImplementationOnce(() => new Promise(done => { resolve = done }))
    .mockResolvedValue({ data: [], meta: { last_page: 1, total: 0 } })
  const { rerender } = render(<AssessmentHistory participantId="SYNTHETIC-A" session={session} onExpired={onExpired} />)
  fireEvent.click(screen.getByRole('button', { name: 'Lihat riwayat assessment' }))
  rerender(<AssessmentHistory participantId="SYNTHETIC-B" session={{ ...session, token: 'OTHER-SYNTHETIC' }} onExpired={onExpired} />)
  expect(vi.mocked(request).mock.calls[0][4]?.aborted).toBe(true)
  resolve({ data: [{ id: 'OLD', date_wib: '2026-11-07', vas_mm: 99, answers: [] }], meta: { last_page: 1 } })
  await screen.findByText('Belum ada assessment tersimpan.')
  expect(screen.queryByText(/VAS 99/)).toBeNull()
  expect(screen.getByText(/Antrean lokal pasien tidak terlihat/)).toBeTruthy()
})
test('pagination retains filters and a mismatched echo cannot show broader observations', async () => {
  vi.mocked(request).mockResolvedValue({ data: [], meta: { last_page: 2, total: 26, filters: { from: null, to: null, type: null } } })
  render(<AssessmentHistory participantId="SYNTHETIC" session={session} onExpired={onExpired} />)
  fireEvent.click(screen.getByRole('button', { name: 'Lihat riwayat assessment' }))
  await screen.findByText('Belum ada assessment tersimpan.')
  fireEvent.change(screen.getByLabelText('Dari tanggal WIB'), { target: { value: '2026-11-07' } })
  vi.mocked(request).mockResolvedValue({ data: [], meta: { last_page: 2, total: 26, filters: { from: '2026-11-07', to: null, type: null } } })
  fireEvent.click(screen.getByRole('button', { name: 'Terapkan filter assessment' }))
  await screen.findByText('Belum ada assessment tersimpan.')
  fireEvent.click(screen.getByRole('button', { name: 'Assessment berikutnya' }))
  await waitFor(() => expect(request).toHaveBeenLastCalledWith('/participants/SYNTHETIC/assessments?page=2&from=2026-11-07', session.token, 'GET', undefined, expect.any(AbortSignal)))
  await screen.findByText('26 catatan tersimpan dalam hasil · halaman 2 dari 2.')
  vi.mocked(request).mockResolvedValue({ data: [{ id: 'BROAD', vas_mm: 99 }], meta: { last_page: 1, filters: { from: null, to: null, type: null } } })
  fireEvent.click(screen.getByRole('button', { name: 'Muat ulang assessment' }))
  await screen.findByText(/Filter server belum terverifikasi/)
  expect(screen.queryByText(/VAS 99/)).toBeNull()
})

test('plots confirmed observations without bridging gaps and opens the selected day', async () => {
  const entry = {id: 'TREND-A', date_wib: '2026-11-07', study_day: 1, vas_mm: 0,
    filled_by: 'KELUARGA', answers: [{code: 'HIDDEN', question_label: 'Label historis', answer_label: 'Pilihan lama'}]}
  vi.mocked(request).mockResolvedValue({
    data: [entry, {...entry, id: 'TREND-B', date_wib: '2026-11-09', study_day: 3, vas_mm: 72}],
    meta: {calendar_policy: 'discharge_v1', vas_baseline_mm: 100, study_day: 4, date_wib: '2026-11-10'},
  })
  const {container} = render(<AssessmentHistory participantId="SYNTHETIC" session={session} onExpired={onExpired} />)
  fireEvent.click(screen.getByRole('button', {name: 'Lihat tren VAS 30 hari'}))
  await screen.findByText('VAS 72 mm · Keluarga')
  expect(container.querySelectorAll('.vas-point')).toHaveLength(2)
  expect(container.querySelectorAll('.vas-segment')).toHaveLength(0)
  expect(screen.getByRole('button', {name: 'Hari 2, Hari lalu tanpa isian'})).toHaveProperty('disabled', true)
  expect(screen.getByRole('button', {name: 'Hari 4, Hari ini belum diisi'})).toHaveProperty('disabled', true)
  fireEvent.click(screen.getByRole('button', {name: 'Hari 1, Tersimpan di server, VAS 0 mm'}))
  expect(screen.getByText('VAS 0 mm · Keluarga')).toBeTruthy()
  expect(screen.getByText('Label historis: Pilihan lama')).toBeTruthy()
  expect(request).toHaveBeenCalledWith('/participants/SYNTHETIC/assessments?view=trend', session.token, 'GET', undefined, expect.any(AbortSignal))
})

test.each([180, 560])('VAS segments land on marker centers at %i px plot width', async width => {
  const height = width / 2
  const data = [[1, 0], [2, 100], [3, 50], [5, 100]].map(([study_day, vas_mm]) => ({
    id: String(study_day), date_wib: '2026-11-07', study_day, vas_mm, filled_by: 'PASIEN', answers: [],
  }))
  vi.mocked(request).mockResolvedValue({data, meta: {
    calendar_policy: 'discharge_v1', vas_baseline_mm: 50, study_day: 5, date_wib: '2026-11-11',
  }})
  const {container} = render(<AssessmentHistory participantId="SYNTHETIC" session={session} onExpired={onExpired}/>)
  fireEvent.click(screen.getByRole('button', {name: 'Lihat tren VAS 30 hari'}))
  await screen.findByText(/Baseline: 50 mm/)
  const points = [...container.querySelectorAll<HTMLElement>('.vas-point')].map(({style}) => ({
    x: parseFloat(style.left) / 100 * width, y: parseFloat(style.top) / 100 * height,
  }))
  const segments = [...container.querySelectorAll<HTMLElement>('.vas-segment')]
  expect(points.map(point => point.y)).toEqual([height, 0, height / 2, 0])
  expect(segments).toHaveLength(2)
  segments.forEach(({style}, index) => {
    expect(style.translate).toBe('0 -50%')
    const angle = parseFloat(style.transform.slice('rotate('.length))
    const length = parseFloat(style.width) / 100 * width
    const start = {x: parseFloat(style.left) / 100 * width, y: parseFloat(style.top) / 100 * height}
    expect(start.x).toBeCloseTo(points[index].x)
    expect(start.y).toBeCloseTo(points[index].y)
    expect(start.x + Math.cos(angle) * length).toBeCloseTo(points[index + 1].x)
    expect(start.y + Math.sin(angle) * length).toBeCloseTo(points[index + 1].y)
  })
})
