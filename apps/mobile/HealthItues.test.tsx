import { fireEvent, render, screen } from '@testing-library/react-native';
import { HealthItues } from './src/patient/HealthItues';
import { PatientContext, type Context } from './src/patient/context';
import { ApiError } from './src/patient/api';

jest.mock('expo-router', () => ({ router: { back: jest.fn(), canGoBack: () => false, replace: jest.fn() } }));

const scale = ['Sangat tidak setuju', 'Tidak setuju', 'Netral', 'Setuju', 'Sangat setuju']
  .map((label, index) => ({ value: index + 1, label }));
const instrument = {
  version: '1.0', contract_version: 'health_itues_response_v1', scale,
  subscales: Array.from({ length: 4 }, (_, group) => ({
    label: `Kelompok ${group + 1}`,
    items: Array.from({ length: 5 }, (_, index) => {
      const number = group * 5 + index + 1;
      return { code: `S${String(number).padStart(2, '0')}`, statement: `Pernyataan sintetis ${number}` };
    }),
  })),
};
const status = {
  can_submit: true, study_day: 30, reason: null, instrument, preview: null, submitted: null,
  submission_id: '11111111-1111-4111-8111-111111111111',
};
function mount(api: Context['api'], offline = false) {
  const context: Context = {
    session: { token: 'SYNTHETIC', expires: '2099-01-01T00:00:00Z' }, profile: null,
    ready: true, busy: false, offline, message: '', acknowledged: true, api,
    login: jest.fn(), logout: jest.fn(), retry: jest.fn(), acknowledge: jest.fn(),
  };
  return render(<PatientContext.Provider value={context}><HealthItues /></PatientContext.Provider>);
}
function received(answers: Record<string, number>) {
  return { submission_id: status.submission_id, version: instrument.version, answers, received_at: '2026-12-02T03:00:00Z' };
}

test.each([false, true])('shows all optional items without defaults and sends only explicit choices (partial=%s)', async partial => {
  const answers: Record<string, number> = partial ? { S01: 3 } : {};
  const api = jest.fn().mockImplementation(async (path: string) => path.endsWith('/status')
    ? { data: status } : { data: received(answers), replayed: false });
  await mount(api);
  await screen.findByText('Pernyataan sintetis 20');
  expect(screen.getAllByRole('button', { name: 'Netral' })).toHaveLength(20);
  expect(screen.queryByRole('button', { name: '✓ Netral' })).toBeNull();
  if (partial) await fireEvent.press(screen.getAllByRole('button', { name: 'Netral' })[0]);
  await fireEvent.press(screen.getAllByRole('button', { name: 'Setuju' })[1]);
  await fireEvent.press(screen.getAllByRole('button', { name: 'Kosongkan jawaban' }).at(-1)!);
  await fireEvent.press(screen.getByRole('button', { name: 'Periksa penilaian' }));
  expect(screen.getAllByText('Tidak diisi')).toHaveLength(partial ? 19 : 20);
  expect(api).toHaveBeenCalledTimes(1);
  await fireEvent.press(screen.getByRole('button', { name: 'Kirim penilaian' }));
  await screen.findByText(/Penilaian telah tersimpan/);
  expect(api).toHaveBeenLastCalledWith('/patient/health-itues/responses', {
    submission_id: status.submission_id, version: instrument.version, contract_version: instrument.contract_version, answers,
  });
});

test('retains the same UUID and body after a lost reply and restores the committed receipt after restart', async () => {
  const api = jest.fn().mockResolvedValueOnce({ data: status })
    .mockRejectedValueOnce(new ApiError(0, 'synthetic disconnect'))
    .mockResolvedValueOnce({ data: received({}), replayed: true })
    .mockResolvedValueOnce({ data: { ...status, can_submit: false, instrument: null, submitted: received({}) } });
  const view = await mount(api);
  await fireEvent.press(await screen.findByRole('button', { name: 'Periksa penilaian' }));
  await fireEvent.press(screen.getByRole('button', { name: 'Kirim penilaian' }));
  await screen.findByText(/Penyimpanan belum terkonfirmasi/);
  await fireEvent.press(screen.getByRole('button', { name: 'Kirim ulang isian yang sama' }));
  await screen.findByText(/Penilaian telah tersimpan/);
  expect(api.mock.calls[1]).toEqual(api.mock.calls[2]);
  await view.unmount();
  await mount(api);
  await screen.findByText(/Penilaian telah tersimpan/);
  expect(api.mock.calls.filter(call => call[0].endsWith('/responses'))).toHaveLength(2);
});

test('Day 29 renders no answer or submission controls', async () => {
  await mount(jest.fn().mockResolvedValue({ data: { ...status, can_submit: false, study_day: 29,
    reason: 'not_yet_eligible', instrument: null, submission_id: null } }));
  await screen.findByText(/mulai Hari 30/);
  expect(screen.queryByRole('button', { name: 'Periksa penilaian' })).toBeNull();
});

test('a malformed receipt cannot confirm an empty response', async () => {
  const api = jest.fn().mockResolvedValueOnce({ data: status })
    .mockResolvedValueOnce({ data: { ...received({}), answers: 42 }, replayed: false });
  await mount(api);
  await fireEvent.press(await screen.findByRole('button', { name: 'Periksa penilaian' }));
  await fireEvent.press(screen.getByRole('button', { name: 'Kirim penilaian' }));
  await screen.findByText(/Penyimpanan belum terkonfirmasi/);
  expect(screen.queryByText(/Penilaian telah tersimpan/)).toBeNull();
});
