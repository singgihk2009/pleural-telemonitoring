// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { afterEach, expect, test, vi } from 'vitest'
import { OperationalEmails } from './OperationalEmails'

const root = '/research/notification-emails'
const change = '00000000-0000-0000-0000-000000000001'
const reference = '00000000-0000-0000-0000-000000000002'
const member = {
  staff_id: 12, name: 'Staf Uji', roles: ['PERAWAT_PEMANTAU'], login_email: 'login@example.invalid',
  can_manage: true,
  current: { email: 'old@example.invalid', active: true, activation_method: null, confirmed_at: null, test: null },
  pending: { id: change, email: 'new@example.invalid', test: null },
}
const accepted = { reference, outcome: 'ACCEPTED', tested_at: '2026-12-08T00:00:00Z', confirmable: true }
function json(data: unknown, status = 200, headers?: Record<string, string>) {
  return new Response(JSON.stringify(data), { status, headers })
}
function mount() {
  render(<OperationalEmails session={{ token: 'STAFF-FIXTURE', expiresAt: '', researchFinalEnabled: true }} onExpired={vi.fn()} />)
}
async function open() {
  mount()
  fireEvent.click(await screen.findByRole('button', { name: 'Kelola email Staf Uji' }))
}
afterEach(() => { cleanup(); vi.unstubAllGlobals() })

test('nurse sees own status with no email administration controls', async () => {
  vi.stubGlobal('fetch', vi.fn(async () => json({ data: [{ ...member, can_manage: false }] })))
  mount()
  await screen.findByText(/Login|Email masuk: login@example.invalid/)
  expect(screen.getByText('Email notifikasi aktif: old@example.invalid')).toBeTruthy()
  expect(screen.queryByRole('button', { name: /Kelola email/ })).toBeNull()
})

test('operator stages a replacement and submits the reference only after explicitly confirming receipt', async () => {
  let status: 'initial' | 'staged' | 'tested' | 'confirmed' = 'initial'
  const fetch = vi.fn(async (url: string, options: RequestInit) => {
    if (options.method === 'GET') {
      if (status === 'confirmed') return json({ data: [{
        ...member, pending: null, current: { ...member.current, email: member.pending.email, activation_method: 'ADMIN_CONFIRMED', test: accepted },
      }] })
      return json({ data: [{ ...member, pending: status === 'initial' ? null
        : { ...member.pending, test: status === 'tested' ? accepted : null } }] })
    }
    if (options.method === 'PATCH') {
      expect(JSON.parse(String(options.body))).toEqual({ destination: member.pending.email, recipient_authorized: true })
      status = 'staged'
    } else if (url.endsWith('/test')) {
      expect(JSON.parse(String(options.body))).toEqual({ change_id: change })
      status = 'tested'
      return json({ outcome: 'ACCEPTED', retry_after: 60 })
    } else if (url.endsWith('/confirm')) {
      expect(JSON.parse(String(options.body))).toEqual({ change_id: change, reference, recipient_confirmed: true })
      status = 'confirmed'
    }
    return json({ saved: true })
  })
  vi.stubGlobal('fetch', fetch)
  await open()
  fireEvent.change(screen.getByLabelText('Email notifikasi pengganti'), { target: { value: member.pending.email } })
  fireEvent.click(screen.getByLabelText(/Penerima telah mengizinkan/))
  fireEvent.click(screen.getByRole('button', { name: 'Ganti Email Notifikasi' }))
  await screen.findByText('Email pengganti: new@example.invalid')
  fireEvent.click(screen.getByRole('button', { name: 'Kirim Email Test' }))
  await screen.findByText('Menunggu konfirmasi penerima')
  expect(screen.getByText('Email notifikasi aktif: old@example.invalid')).toBeTruthy()
  expect(screen.queryByText('Aktif — Konfirmasi administratif')).toBeNull()
  expect(screen.getByText(/Kirim ulang dalam/)).toBeTruthy()
  fireEvent.change(screen.getByLabelText('Referensi yang dikonfirmasi penerima'), { target: { value: reference } })
  fireEvent.click(screen.getByLabelText(/Saya telah menghubungi penerima/))
  fireEvent.click(screen.getByRole('button', { name: 'Konfirmasi Penerimaan dan Aktifkan' }))
  await screen.findByText('Aktif — Konfirmasi administratif')
  expect(screen.getByText('Email notifikasi aktif: new@example.invalid')).toBeTruthy()
  expect(fetch.mock.calls.every(([url]) => new URL(url).pathname.startsWith('/api/v1' + root))).toBe(true)
})

test.each([
  [503, 'PERMANENT_REFUSAL', 'Pengiriman gagal'],
  [503, 'UNCERTAIN', 'Status pengiriman belum pasti'],
  [429, '', 'Terlalu banyak permintaan email. Tunggu sebelum mencoba lagi.'],
])('shows an email-specific error for HTTP %s without implying receipt', async (status, outcome, message) => {
  vi.stubGlobal('fetch', vi.fn(async (_url: string, options: RequestInit) => options.method === 'GET'
    ? json({ data: [member] }) : json({ outcome }, status, { 'Retry-After': '42' })))
  await open()
  fireEvent.click(screen.getByRole('button', { name: 'Kirim Email Test' }))
  await waitFor(() => expect(screen.getByRole('alert').textContent).toBe(message))
  expect(screen.getByText(/Kirim ulang dalam 42 detik/)).toBeTruthy()
  expect(screen.queryByRole('button', { name: 'Konfirmasi Penerimaan dan Aktifkan' })).toBeNull()
})
