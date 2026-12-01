// @vitest-environment jsdom
import {cleanup, fireEvent, render, screen, waitFor} from '@testing-library/react'
import {afterEach, expect, test, vi} from 'vitest'
import {downloadResearchCsv, request} from './api'
import {SyntheticResearch} from './SyntheticResearch'

vi.mock('./api', async () => ({...await vi.importActual('./api'), request: vi.fn(), downloadResearchCsv: vi.fn()}))
afterEach(cleanup)

test('saves a zero observation, shows an empty preview, and requests the raw CSV separately', async () => {
  const empty = {answered: 0, missing: 20, mean: null, interpretation: null}
  vi.mocked(request).mockImplementation(async path => ({
    data: path.includes('health-itues-preview') ? [{
      participant_code: 'SYN-UAT-TEST', instrument_version: '1.0',
      preview: {overall: empty, subscales: []},
    }] : [],
    meta: {current_page: 1, last_page: 1},
  }))
  vi.mocked(downloadResearchCsv).mockResolvedValue(undefined)
  render(<SyntheticResearch session={{token: 'SYNTHETIC', expiresAt: '2099-01-01T00:00:00Z'}} onExpired={vi.fn()}/>)
  await screen.findByText('Belum ada rekaman.')
  fireEvent.change(screen.getByLabelText('Kode peserta'), {target: {value: 'SYN-UAT-TEST'}})
  fireEvent.change(screen.getByLabelText('VAS hari ke-30 (mm)'), {target: {value: '0'}})
  fireEvent.change(screen.getByLabelText('Rawat inap kembali'), {target: {value: 'no'}})
  fireEvent.change(screen.getByLabelText('Sumber observasi'), {target: {value: 'REKAM_MEDIS'}})
  fireEvent.click(screen.getByRole('button', {name: 'Simpan observasi sintetis'}))
  await screen.findByText('Observasi sintetis disimpan.')
  expect(request).toHaveBeenCalledWith('/research/synthetic-data/outcomes', 'SYNTHETIC', 'POST', {
    participant_code: 'SYN-UAT-TEST', vas_day30_mm: 0, readmission: false, readmission_date_wib: null, source: 'REKAM_MEDIS',
  })
  fireEvent.click(screen.getByRole('button', {name: 'Pratinjau simulasi Health-ITUES'}))
  expect(await screen.findByText(/0 terisi, 20 kosong · Tidak ada skor/)).toBeTruthy()
  expect(screen.getByText('SIMULASI UAT — BUKAN SKOR PENELITIAN FINAL')).toBeTruthy()
  fireEvent.change(screen.getByLabelText('Dataset CSV'), {target: {value: 'health-itues'}})
  fireEvent.click(screen.getByRole('button', {name: 'Unduh CSV'}))
  await waitFor(() => expect(downloadResearchCsv).toHaveBeenCalledWith('health-itues', 'SYNTHETIC'))
})
