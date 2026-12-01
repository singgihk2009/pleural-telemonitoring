// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { afterEach, expect, test, vi } from 'vitest'
import { request } from './api'
import { SyntheticMonitoring } from './SyntheticMonitoring'

vi.mock('./api', async () => ({ ...await vi.importActual('./api'), request: vi.fn() }))
afterEach(cleanup)

test('filters synthetic cases and sends the displayed follow-up step', async () => {
  const row = { id: 'SYNTHETIC', level: 'MERAH', step: 0, state: 'BARU', participant_code: 'SYN-UAT-TEST',
    date_wib: '2026-12-01', rules: ['VAS_GE_70'], rule_version: 'SYNTHETIC-MONITORING-V1' }
  vi.mocked(request).mockImplementation(async (_path, _token, method) => method === 'POST'
    ? { synthetic_uat: true, state: 'DIKONFIRMASI' }
    : { synthetic_uat: true, data: [row], meta: { current_page: 1, last_page: 1 } })
  render(<SyntheticMonitoring session={{ token: 'SYNTHETIC', expiresAt: '2099-01-01T00:00:00Z' }} onExpired={vi.fn()} />)
  fireEvent.change(screen.getByLabelText('Tingkat'), { target: { value: 'MERAH' } })
  expect(await screen.findByText('SYN-UAT-TEST · MERAH · BARU')).toBeTruthy()
  expect(vi.mocked(request)).toHaveBeenCalledWith('/research/synthetic-monitoring?page=1&level=MERAH', 'SYNTHETIC', 'GET', undefined, expect.any(AbortSignal))
  fireEvent.click(screen.getByRole('button', { name: 'Konfirmasi' }))
  await waitFor(() => expect(vi.mocked(request)).toHaveBeenCalledWith('/research/synthetic-monitoring/SYNTHETIC/follow-up', 'SYNTHETIC', 'POST', { expected_step: 0 }))
  expect(await screen.findByText(/Status simulasi DIKONFIRMASI/)).toBeTruthy()
})
