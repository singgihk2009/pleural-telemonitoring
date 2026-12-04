// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen } from '@testing-library/react'
import { afterEach, expect, test, vi } from 'vitest'
import { SyntheticResearch } from './SyntheticResearch'

afterEach(() => {
  cleanup()
  vi.unstubAllGlobals()
})

test('readmission enables the date input only for an exact lookup and rejects dates outside WIB bounds', async () => {
  const target = 'SYN-UAT-' + '123456789012345678901234'
  const discharge = '2026-01-01'
  const lookup = vi.fn(async (url: string, options: RequestInit) => {
    if (!url.endsWith('/participant-discharge')) return Response.json({data: [], meta: {current_page: 1, last_page: 1}})
    return JSON.parse(String(options.body)).participant_code === target
      ? Response.json({data: {participant_code: target, discharge_date_wib: discharge}})
      : Response.json({}, {status: 404})
  })
  vi.stubGlobal('fetch', lookup)
  const {container} = render(<SyntheticResearch session={{token: 'test', expiresAt: '2099-01-01'}} onExpired={vi.fn()} />)
  fireEvent.change(screen.getByLabelText('Rawat inap kembali'), {target: {value: 'yes'}})
  const date = () => screen.getByLabelText(/Tanggal rawat inap kembali/) as HTMLInputElement
  expect(date().disabled).toBe(true)
  const code = screen.getByLabelText('Kode peserta')
  for (let length = 1; length <= target.length; length++) {
    fireEvent.change(code, {target: {value: target.slice(0, length)}})
  }
  fireEvent.change(code, {target: {value: 'SYN-UAT-3'}})
  expect(lookup.mock.calls.filter(([url]) => url.endsWith('/participant-discharge'))).toHaveLength(0)
  fireEvent.click(screen.getByRole('button', {name: 'Verifikasi Kode'}))
  await screen.findByText('Kode peserta tidak ditemukan.')
  expect(date().disabled).toBe(true)
  fireEvent.change(code, {target: {value: target}})
  expect(lookup.mock.calls.filter(([url]) => url.endsWith('/participant-discharge'))).toHaveLength(1)
  fireEvent.click(screen.getByRole('button', {name: 'Verifikasi Kode'}))
  await screen.findByText('Kode peserta terverifikasi.')
  expect(date().disabled).toBe(false)
  const requests = lookup.mock.calls.filter(([url]) => url.endsWith('/participant-discharge'))
  expect(requests).toHaveLength(2)
  expect(requests[1][1].body).toBe(JSON.stringify({participant_code: target}))
  expect(date().min).toBe(discharge)
  expect(date().max).toBe(new Intl.DateTimeFormat('sv-SE', {timeZone: 'Asia/Jakarta'}).format(new Date()))
  for (const value of ['2025-12-31', '2099-01-01']) {
    fireEvent.change(date(), {target: {value}})
    expect(date().validity.valid).toBe(false)
    fireEvent.submit(container.querySelector('form')!)
    expect(screen.getByRole('alert').textContent).toContain('Pilih tanggal antara tanggal pulang')
  }
  expect(lookup.mock.calls.some(([url, options]) => url.endsWith('/outcomes') && options.method === 'POST')).toBe(false)
})


test('throttling and a network failure require explicit retry; unauthorized stays distinct', async () => {
  let attempts = 0
  vi.stubGlobal('fetch', vi.fn(async (url: string) => {
    if (!url.endsWith('/participant-discharge')) return Response.json({data: [], meta: {current_page: 1, last_page: 1}})
    attempts++
    if (attempts === 2) throw new TypeError('Network unavailable')
    return Response.json({}, {status: attempts === 1 ? 429 : 403})
  }))
  render(<SyntheticResearch session={{token: 'test', expiresAt: '2099-01-01'}} onExpired={vi.fn()} />)
  fireEvent.change(screen.getByLabelText('Kode peserta'), {target: {value: 'SYN-UAT-35'}})
  fireEvent.click(screen.getByRole('button', {name: 'Verifikasi Kode'}))
  await screen.findByText(/Terlalu banyak verifikasi/)
  expect(attempts).toBe(1)
  fireEvent.click(screen.getByRole('button', {name: 'Coba Verifikasi Lagi'}))
  await screen.findByText(/Tidak dapat terhubung/)
  expect(attempts).toBe(2)
  fireEvent.click(screen.getByRole('button', {name: 'Coba Verifikasi Lagi'}))
  await screen.findByText(/tidak memiliki izin untuk memverifikasi/)
  expect(attempts).toBe(3)
})

test('code edits cancel pending verification and late responses cannot unlock the date', async () => {
  let finish!: (response: Response) => void
  const fetcher = vi.fn(async (url: string, _options: RequestInit) => {
    if (!url.endsWith('/participant-discharge')) return Response.json({data: [], meta: {current_page: 1, last_page: 1}})
    return new Promise<Response>(resolve => { finish = resolve })
  })
  vi.stubGlobal('fetch', fetcher)
  render(<SyntheticResearch session={{token: 'test', expiresAt: '2099-01-01'}} onExpired={vi.fn()} />)
  fireEvent.change(screen.getByLabelText('Rawat inap kembali'), {target: {value: 'yes'}})
  const code = screen.getByLabelText('Kode peserta')
  const date = () => screen.getByLabelText(/Tanggal rawat inap kembali/) as HTMLInputElement
  fireEvent.change(code, {target: {value: 'SYN-UAT-A'}})
  const verify = screen.getByRole('button', {name: 'Verifikasi Kode'}) as HTMLButtonElement
  fireEvent.click(verify)
  expect(verify.disabled).toBe(true)
  fireEvent.click(verify)
  const calls = fetcher.mock.calls.filter(([url]) => url.endsWith('/participant-discharge'))
  expect(calls).toHaveLength(1)
  expect(date().disabled).toBe(true)
  fireEvent.change(code, {target: {value: 'SYN-UAT-B'}})
  expect(calls[0][1].signal?.aborted).toBe(true)
  await act(async () => finish(Response.json({data: {participant_code: 'SYN-UAT-A', discharge_date_wib: '2026-01-01'}})))
  expect(date().disabled).toBe(true)
  expect(screen.queryByText('Kode peserta terverifikasi.')).toBeNull()
  fireEvent.click(verify)
  await act(async () => finish(Response.json({data: {participant_code: 'SYN-UAT-B', discharge_date_wib: '2026-01-01'}})))
  expect(date().disabled).toBe(false)
  fireEvent.change(code, {target: {value: 'SYN-UAT-C'}})
  expect(date().disabled).toBe(true)
})
