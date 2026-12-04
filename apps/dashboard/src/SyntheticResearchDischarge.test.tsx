// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { afterEach, expect, test, vi } from 'vitest'
import { SyntheticResearch } from './SyntheticResearch'

afterEach(() => {
  cleanup()
  vi.unstubAllGlobals()
})

test('readmission enables the date input only for an exact lookup and rejects dates outside WIB bounds', async () => {
  const target = 'SYN-UAT-35'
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
  fireEvent.change(code, {target: {value: 'SYN-UAT-3'}})
  await waitFor(() => expect(lookup).toHaveBeenCalledWith(expect.stringContaining('/participant-discharge'), expect.objectContaining({
    method: 'POST', body: JSON.stringify({participant_code: 'SYN-UAT-3'}),
  })))
  expect(date().disabled).toBe(true)
  fireEvent.change(code, {target: {value: target}})
  await waitFor(() => expect(date().disabled).toBe(false))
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
