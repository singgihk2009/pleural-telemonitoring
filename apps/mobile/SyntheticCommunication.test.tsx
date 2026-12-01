import { fireEvent, render, screen, waitFor } from '@testing-library/react-native';
import { Linking } from 'react-native';
import { PatientContext, type Context } from './src/patient/context';
import { ContactDirectory } from './src/patient/SyntheticCommunication';
import { NotificationInbox, reconcileLocal } from './src/patient/Reminders';

const mockPush = jest.fn();
jest.mock('expo-router', () => ({ router: { push: (...args: unknown[]) => mockPush(...args), canGoBack: () => false } }));

function mount(api: Context['api'], children: React.ReactNode) {
  const context: Context = {
    session: { token: 'SYNTHETIC', expires: '2099-01-01T00:00:00Z' }, profile: null,
    ready: true, busy: false, offline: false, message: '', acknowledged: true, api,
    login: jest.fn(), logout: jest.fn(), retry: jest.fn(), acknowledge: jest.fn(),
  };
  return render(<PatientContext.Provider value={context}>{children}</PatientContext.Provider>);
}

test('WhatsApp opens with no text and failure leaves the explicit dialer option', async () => {
  const phone = '+120255501' + '99';
  const open = jest.spyOn(Linking, 'openURL').mockRejectedValueOnce(new Error('No app')).mockResolvedValueOnce(undefined);
  try {
    await mount(jest.fn().mockResolvedValue({ synthetic_uat: true, data: [{ role: 'nurse', label: 'Perawat utama', phone }] }), <ContactDirectory />);
    await fireEvent.press(await screen.findByRole('button', { name: 'WhatsApp Perawat utama' }));
    await screen.findByText(/WhatsApp tidak dapat dibuka/);
    await fireEvent.press(screen.getByRole('button', { name: 'Telepon Perawat utama' }));
    expect(open.mock.calls).toEqual([[`whatsapp://send?phone=${phone.slice(1)}`], [`tel:${phone}`]]);
  } finally { open.mockRestore(); }
});

test('inbox marks a reminder read before navigating to the named screen', async () => {
  mockPush.mockClear();
  const id = 'a'.repeat(64);
  const api = jest.fn().mockResolvedValueOnce({ synthetic_uat: true, data: [{ id, kind: 'HEALTH_ITUES',
    due_at: '2026-12-01T01:00:00Z', read_at: null, delivery_status: 'IN_APP_AVAILABLE' }], schedule: [], meta: { last_page: 1 } })
    .mockResolvedValueOnce({ synthetic_uat: true, data: { id, read_at: '2026-12-01T03:00:00Z' } });
  await mount(api, <NotificationInbox />);
  await fireEvent.press(await screen.findByRole('button', { name: 'Buka Penilaian akhir Health-ITUES' }));
  await waitFor(() => expect(mockPush).toHaveBeenCalledWith('/final'));
  expect(api).toHaveBeenLastCalledWith(`/patient/synthetic-communication/inbox/${id}/read`, {});
  expect(screen.getByText(/Dibaca · Tersedia/)).toBeTruthy();
});

test('local plans deduplicate existing alarms and cancel only app-owned stale alarms', async () => {
  const id = 'a'.repeat(64);
  const due = new Date(Date.now() + 3600000).toISOString();
  const native = {
    SchedulableTriggerInputTypes: { DATE: 'date' },
    getAllScheduledNotificationsAsync: jest.fn().mockResolvedValue([
      { identifier: id, content: { data: { source: 'telenapas-synthetic-uat' } } },
      { identifier: 'stale', content: { data: { source: 'telenapas-synthetic-uat' } } },
      { identifier: 'other', content: { data: {} } },
    ]),
    scheduleNotificationAsync: jest.fn().mockResolvedValue('new'),
    cancelScheduledNotificationAsync: jest.fn().mockResolvedValue(undefined),
  };
  await reconcileLocal(native as unknown as Parameters<typeof reconcileLocal>[0], [
    { id, kind: 'DAILY', due_at: due }, { id: 'b'.repeat(64), kind: 'VAS_REPEAT', due_at: due },
  ], () => true);
  expect(native.cancelScheduledNotificationAsync.mock.calls).toEqual([['stale']]);
  expect(native.scheduleNotificationAsync).toHaveBeenCalledTimes(1);
  expect(native.scheduleNotificationAsync.mock.calls[0][0].content.data).toEqual({ source: 'telenapas-synthetic-uat', kind: 'VAS_REPEAT' });
});
