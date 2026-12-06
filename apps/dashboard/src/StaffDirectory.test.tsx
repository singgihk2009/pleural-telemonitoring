// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { afterEach, expect, test, vi } from 'vitest'
import { request } from './api'
import { StaffDirectory } from './StaffDirectory'

vi.mock('./api', async importOriginal => ({
  ...await importOriginal<typeof import('./api')>(),
  request: vi.fn(),
}))

afterEach(() => { cleanup(); vi.resetAllMocks() })

test('technical access manages directory destinations without presenting participant assignment access', async () => {
  vi.mocked(request).mockResolvedValue({data: [{staff_id: 12, name: 'Staf Uji', roles: ['PERAWAT_PEMANTAU'], email: null, contact: null}]})
  render(<StaffDirectory session={{token: 'test', expiresAt: '', staffDirectoryOnly: true}} onExpired={vi.fn()} />)
  expect(screen.queryByRole('button', {name: 'Penugasan Petugas'})).toBeNull()
  fireEvent.click(await screen.findByRole('button', {name: 'Kelola Staf Uji'}))
  fireEvent.change(screen.getByLabelText('Email notifikasi'), {target: {value: 'uat@example.invalid'}})
  fireEvent.click(screen.getByRole('button', {name: 'Simpan'}))
  await waitFor(() => expect(request).toHaveBeenCalledWith('/research/synthetic-staff/email/12', 'test', 'PATCH', {
    destination: 'uat@example.invalid', active: false,
  }))
  await screen.findByText('Perubahan tercatat.')
  expect(vi.mocked(request).mock.calls.some(([path]) => path.includes('participants'))).toBe(false)
})
