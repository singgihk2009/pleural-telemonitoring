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

test('shows redacted failure and SMTP acceptance without implying acknowledgment', async () => {
  vi.mocked(request).mockResolvedValue({
    synthetic_uat: true, clinical_rule_v2: true, meta: {current_page: 1, last_page: 1},
    data: [{
      id: 'CASE', level: 'MERAH', step: 0, state: 'BARU', participant_code: 'SYN-UAT-EMAIL',
      date_wib: '2026-12-05', rules: ['ABSOLUTE_VAS'], rule_version: 'CLINICAL-VAS-V2',
      email_recipient_summary: {status: 'READY', eligible: 2, invalid: 1, unavailable: 0},
      email_deliveries: [
        {id: 1, mode: 'smtp', status: 'UNCERTAIN', attempts: 1, failure_code: 'LEASE_EXPIRED', history: [
          {action: 'CLAIM_EXPIRED', at: '2026-12-05T00:05:00Z', outcome: 'LEASE_EXPIRED', attempt: null},
        ]},
        {id: 2, mode: 'smtp', status: 'ACCEPTED', attempts: 1, failure_code: null},
      ],
    }],
  })
  render(<SyntheticMonitoring session={{token: 'SYNTHETIC', expiresAt: '2099-01-01'}} onExpired={vi.fn()} />)
  expect(await screen.findByText(/Hasil tidak pasti, perlu diperiksa.*LEASE_EXPIRED/)).toBeTruthy()
  expect(screen.getByText(/1 konfigurasi tidak valid/)).toBeTruthy()
  expect(screen.getByText('Riwayat percobaan email #1')).toBeTruthy()
  expect(screen.getByText(/Klaim worker kedaluwarsa/)).toBeTruthy()
  expect(screen.getByText(/Diterima SMTP, status baca tidak diketahui/)).toBeTruthy()
  expect(screen.getByRole('button', {name: 'Konfirmasi'})).toBeTruthy()
})

test('Final monitoring accepts the Final marker and presents research copy', async () => {
  vi.mocked(request).mockResolvedValue({
    research_final: true, clinical_rule_v2: true, meta: { current_page: 1, last_page: 1 },
    data: [{ id: 'CASE', level: 'MERAH', step: 0, state: 'BARU', participant_code: 'A/2026/001',
      date_wib: '2026-12-07', rules: ['ABSOLUTE_VAS'], rule_version: 'CLINICAL-VAS-V2' }],
  })
  render(<SyntheticMonitoring session={{ token: 'fixture', expiresAt: '2099-01-01', researchFinalEnabled: true }} onExpired={vi.fn()} />)
  expect(await screen.findByText('A/2026/001 · MERAH · BARU')).toBeTruthy()
  expect(screen.getByRole('heading', { name: 'Monitoring penelitian' })).toBeTruthy()
  expect(screen.queryByText(/simulasi|sintetis|\bUAT\b/i)).toBeNull()
})
