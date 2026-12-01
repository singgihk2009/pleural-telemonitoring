import { fireEvent, render, screen } from '@testing-library/react-native';
import { F4Result } from './src/patient/F4Result';
import { emergency } from './src/patient/nativeActions';

jest.mock('expo-router', () => ({ router: { replace: jest.fn(), push: jest.fn() } }));
jest.mock('./src/patient/nativeActions', () => ({ emergency: jest.fn(async () => {}) }));

test.each([
  ['HIJAU', 'Isian harian Anda tersimpan.'],
  ['KUNING', 'Perawat akan menghubungi Anda.'],
] as const)('F4 %s displays the synthetic result and explicit completion', async (level, message) => {
  const done = jest.fn();
  await render(<F4Result result={{ level, rule_version: 'CLINICAL-VAS-V2', synthetic_uat: true }} onDone={done} />);
  expect(screen.getByText('SIMULASI UAT')).toBeTruthy();
  expect(screen.getByText(message)).toBeTruthy();
  expect(screen.getByText('Terkirim')).toBeTruthy();
  await fireEvent.press(screen.getByRole('button', { name: 'Selesai' }));
  expect(done).toHaveBeenCalledTimes(1);
});

test('RED is an explicit modal and requires pressing the dialer action', async () => {
  const done = jest.fn();
  await render(<F4Result result={{ level: 'MERAH', rule_version: 'CLINICAL-VAS-V2', synthetic_uat: true }} onDone={done} />);
  expect(screen.getByText('SEGERA KE IGD')).toBeTruthy();
  expect(emergency).not.toHaveBeenCalled();
  await fireEvent.press(screen.getByRole('button', { name: 'TELEPON 119' }));
  expect(emergency).toHaveBeenCalledTimes(1);
  await fireEvent.press(screen.getByRole('button', { name: 'Tutup simulasi' }));
  expect(done).toHaveBeenCalledTimes(1);
});
