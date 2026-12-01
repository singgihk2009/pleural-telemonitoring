import { fireEvent, render, screen } from '@testing-library/react-native';
import { PatientContext, type Context } from './src/patient/context';
import { SyntheticMonitoring } from './src/patient/SyntheticMonitoring';

jest.mock('expo-router', () => ({ router: { back: jest.fn(), canGoBack: () => false, replace: jest.fn() } }));

function mount(api: Context['api'], repeat: boolean) {
  const context: Context = {
    session: { token: 'SYNTHETIC', expires: '2099-01-01T00:00:00Z' }, profile: null,
    ready: true, busy: false, offline: false, message: '', acknowledged: true, api,
    login: jest.fn(), logout: jest.fn(), retry: jest.fn(), acknowledge: jest.fn(),
  };
  return render(<PatientContext.Provider value={context}><SyntheticMonitoring repeat={repeat} /></PatientContext.Provider>);
}

test('does not display a result without a synthetic server marker', async () => {
  await mount(jest.fn().mockResolvedValue({ synthetic_uat: false, data: { latest: { level: 'MERAH' } } }), false);
  await screen.findByText('Monitoring sintetis belum dapat dimuat.');
  expect(screen.queryByText('MERAH')).toBeNull();
});

test('submits a due VAS repeat separately and displays its verified receipt', async () => {
  const id = '11111111-1111-4111-8111-111111111111';
  const api = jest.fn()
    .mockResolvedValueOnce({ synthetic_uat: true, data: { repeat: { id, due_at: '2026-12-01T07:00:00Z', ready: true } } })
    .mockResolvedValueOnce({ synthetic_uat: true, replayed: false, data: {
      kind: 'ULANG', submission_id: id, case_id: id, vas: 0, level: 'TINJAU_MANUAL', rule_version: 'SYNTHETIC-MONITORING-V1',
    } });
  await mount(api, true);
  await screen.findByText('— — mm');
  await fireEvent(screen.getByRole('adjustable'), 'accessibilityAction', { nativeEvent: { actionName: 'increment' } });
  await fireEvent.press(screen.getByRole('button', { name: 'Kirim VAS ulang' }));
  await screen.findByText('TINJAU MANUAL');
  expect(api).toHaveBeenLastCalledWith(`/patient/synthetic-monitoring/${id}/repeat`, { submission_id: id, vas: 0 });
  expect(screen.queryByText(/SEGERA KE IGD/)).toBeNull();
  expect(screen.queryByRole('button', { name: 'Darurat 119' })).toBeNull();
});
