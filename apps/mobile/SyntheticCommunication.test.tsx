import { act, fireEvent, render, screen, waitFor } from '@testing-library/react-native';
import { DateTimePickerAndroid } from '@react-native-community/datetimepicker';
import { Linking, Platform } from 'react-native';
import { PatientContext, type Context } from './src/patient/context';
import { ContactDirectory, IncidentReports } from './src/patient/SyntheticCommunication';
import { NotificationInbox, reconcileLocal } from './src/patient/Reminders';
import { clinicalResult } from './src/patient/assessment';

jest.mock('@react-native-community/datetimepicker', () => ({ DateTimePickerAndroid: { open: jest.fn() } }));

const mockPush = jest.fn();
jest.mock('expo-router', () => ({ router: { push: (...args: unknown[]) => mockPush(...args), canGoBack: () => false } }));

function mount(api: Context['api'], children: React.ReactNode, profile: Context['profile'] = null, offline = false) {
  const context: Context = {
    session: { token: 'SYNTHETIC', expires: '2099-01-01T00:00:00Z' }, profile,
    ready: true, busy: false, offline, message: '', acknowledged: true, api,
    login: jest.fn(), logout: jest.fn(), retry: jest.fn(), acknowledge: jest.fn(),
  };
  return render(<PatientContext.Provider value={context}>{children}</PatientContext.Provider>);
}

test('WhatsApp opens with no text and failure leaves the explicit dialer option', async () => {
  const phone = '+120255501' + '99';
  const open = jest.spyOn(Linking, 'openURL').mockRejectedValueOnce(new Error('No app')).mockResolvedValueOnce(undefined);
  try {
    await mount(jest.fn().mockResolvedValue({ synthetic_uat: true, data: [{ id: 1, role: 'nurse', label: 'Perawat utama', phone }] }), <ContactDirectory />);
    await fireEvent.press(await screen.findByRole('button', { name: 'WhatsApp Perawat utama' }));
    await screen.findByText(/WhatsApp tidak dapat dibuka/);
    await fireEvent.press(screen.getByRole('button', { name: 'Telepon Perawat utama' }));
    expect(open.mock.calls).toEqual([[`https://wa.me/${phone.slice(1)}`], [`tel:${phone}`]]);
  } finally { open.mockRestore(); }
});

test('an expired assignment cannot open a previously visible contact', async () => {
  const open = jest.spyOn(Linking, 'openURL');
  try {
    const api = jest.fn().mockResolvedValueOnce({ synthetic_uat: true, data: [
      { id: 1, role: 'nurse', label: 'Perawat utama', phone: '+12025550199' },
    ] }).mockResolvedValue({ synthetic_uat: true, data: [] });
    await mount(api, <ContactDirectory />);
    await fireEvent.press(await screen.findByRole('button', { name: 'WhatsApp Perawat utama' }));
    await screen.findByText('Belum ada kontak yang tersedia.');
    expect(open).not.toHaveBeenCalled();
  } finally { open.mockRestore(); }
});

test('leaving the contact screen prevents a pending recheck from opening a link', async () => {
  const open = jest.spyOn(Linking, 'openURL');
  const response = { synthetic_uat: true, data: [{ id: 1, role: 'nurse', label: 'Perawat utama', phone: '+12025550199' }] };
  let complete!: (value: typeof response) => void;
  try {
    const api = jest.fn().mockResolvedValueOnce(response)
      .mockReturnValueOnce(new Promise<typeof response>(resolve => { complete = resolve; }));
    const page = await mount(api, <ContactDirectory />);
    await fireEvent.press(await screen.findByRole('button', { name: 'WhatsApp Perawat utama' }));
    expect(api).toHaveBeenCalledTimes(2);
    await act(() => { page.unmount(); });
    await act(() => { complete(response); });
    expect(open).not.toHaveBeenCalled();
  } finally { open.mockRestore(); }
});

test('offline contacts require a connection while the emergency action remains available', async () => {
  const api = jest.fn();
  await mount(api, <ContactDirectory />, null, true);
  expect(api).not.toHaveBeenCalled();
  expect(screen.getByText('Kontak terbaru memerlukan koneksi internet.')).toBeTruthy();
  expect(screen.getByRole('button', { name: 'Darurat 119' })).toBeTruthy();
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

test('Final Day 30 inbox checks profile and schedules one neutral local reminder', async () => {
  const env = jest.replaceProperty(process, 'env', { ...process.env, EXPO_PUBLIC_RESEARCH_FINAL: 'true' });
  try {
    mockPush.mockClear();
    const receipt = { research_final: true, rule_version: 'CLINICAL-VAS-V2', level: 'MERAH' };
    expect(clinicalResult(receipt)).toEqual(receipt);
    expect(clinicalResult({ ...receipt, synthetic_uat: true })).toBeUndefined();
    const plan = { id: 'c'.repeat(64), kind: 'HEALTH_ITUES' as const, due_at: new Date(Date.now() + 3600000).toISOString() };
    const notification = { identifier: plan.id, content: { data: { source: 'telenapas-synthetic-uat' } } };
    const native = {
      SchedulableTriggerInputTypes: { DATE: 'date' },
      getAllScheduledNotificationsAsync: jest.fn().mockResolvedValueOnce([]).mockResolvedValueOnce([notification]),
      scheduleNotificationAsync: jest.fn().mockResolvedValue(plan.id),
      cancelScheduledNotificationAsync: jest.fn().mockResolvedValue(undefined),
    };
    const device = native as unknown as Parameters<typeof reconcileLocal>[0];
    await reconcileLocal(device, [plan, plan], () => true);
    await reconcileLocal(device, [plan], () => true);
    expect(native.scheduleNotificationAsync).toHaveBeenCalledTimes(1);
    expect(native.scheduleNotificationAsync.mock.calls[0][0].content.title).toBe('TeleNapas');

    const readAt = new Date().toISOString();
    const api = jest.fn().mockResolvedValueOnce({ research_final: true, data: [{ ...plan, read_at: null,
      delivery_status: 'IN_APP_AVAILABLE' }], schedule: [], meta: { last_page: 1 } })
      .mockResolvedValueOnce({ research_final: true, data: { id: plan.id, read_at: readAt } });
    await mount(api, <NotificationInbox />);
    await fireEvent.press(await screen.findByRole('button', { name: 'Buka Penilaian akhir Health-ITUES' }));
    await waitFor(() => expect(mockPush).toHaveBeenCalledWith('/final'));
    expect(api).toHaveBeenLastCalledWith(`/patient/synthetic-communication/inbox/${plan.id}/read`, {});
  } finally { env.restore(); }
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


test.each<[string, string, number]>([
  ['Rawat Inap', '2026-01-02T16:59:59Z', 2],
  ['Rawat Inap', '2026-01-02T17:00:00Z', 3],
  ['Kunjungan IGD', '2026-01-02T16:59:59Z', 2],
  ['Tindakan Ulang', '2026-01-02T17:00:00Z', 3],
])('%s uses the WIB date at %s and preserves the selection on cancel', async (kind, instant, wibDay) => {
  const platform = jest.replaceProperty(Platform, 'OS', 'android');
  const clock = jest.spyOn(Date, 'now').mockReturnValue(Date.parse(instant));
  try {
    const api = jest.fn().mockResolvedValue({ synthetic_uat: true, data: [], meta: { last_page: 1 } });
    await mount(api, <IncidentReports />, { id: 'SYN-UAT-35', status: 'AKTIF', tanggal_pulang: '2026-01-01' });
    await fireEvent.press(await screen.findByRole('button', { name: kind }));
    expect(screen.queryByLabelText('Tanggal WIB')).toBeNull();
    await fireEvent.press(screen.getByRole('button', { name: 'Pilih Tanggal Kejadian' }));
    const picker = jest.mocked(DateTimePickerAndroid.open).mock.calls.at(-1)![0];
    expect(picker.minimumDate).toEqual(kind === 'Rawat Inap' ? new Date(2026, 0, 1, 12) : undefined);
    expect(picker.maximumDate).toEqual(new Date(2026, 0, wibDay, 12));
    const event = { type: 'set' as const, nativeEvent: { timestamp: 0, utcOffset: 0 } };
    await act(() => picker.onValueChange!(event, undefined as unknown as Date));
    await act(() => picker.onValueChange!(event, new Date(NaN)));
    expect(screen.queryByRole('button', { name: /Tanggal kejadian:/ })).toBeNull();
    await act(() => picker.onValueChange!(event, new Date(2025, 11, 31, 12)));
    expect(screen.queryByRole('button', { name: /Tanggal kejadian:/ }) !== null).toBe(kind !== 'Rawat Inap');
    await act(() => picker.onValueChange!(event, new Date(2026, 0, wibDay + 1, 12)));
    expect(screen.queryByRole('button', { name: /Tanggal kejadian:/ }) !== null).toBe(kind !== 'Rawat Inap');
    await act(() => picker.onValueChange!(event, new Date(2026, 0, 1, 12)));
    const selected = screen.getByRole('button', { name: /Tanggal kejadian: 1 Januari 2026/ });
    await fireEvent.press(selected);
    const reopened = jest.mocked(DateTimePickerAndroid.open).mock.calls.at(-1)![0];
    expect(reopened.value).toEqual(new Date(2026, 0, 1, 12));
    // The native dismissal branch never invokes onValueChange.
    await act(() => reopened.onDismiss?.());
    await act(() => reopened.onValueChange!(event, new Date(2026, 0, 2, 12)));
    expect(screen.getByRole('button', { name: /Tanggal kejadian: 1 Januari 2026/ })).toBeTruthy();
  } finally {
    clock.mockRestore();
    platform.restore();
  }
});
