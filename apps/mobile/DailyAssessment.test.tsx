import { act, render, screen, fireEvent, waitFor } from '@testing-library/react-native';
import { AppState, StyleSheet, type AppStateStatus } from 'react-native';
import { DailyAssessment } from './src/patient/DailyAssessment';
import { AssessmentHistory } from './src/patient/AssessmentHistory';
import { PatientContext, type Context } from './src/patient/context';
import { ApiError } from './src/patient/api';
import type { AssessmentStatus, Submission } from './src/patient/assessment';

jest.mock('expo-router', () => ({ router: { push: jest.fn(), replace: jest.fn(), canGoBack: () => false } }));
const api = jest.fn();
const status: AssessmentStatus = {
  available: true, can_submit: true, submission_id: '11111111-1111-4111-8111-111111111111', date_wib: '2026-11-07', study_day: 1, calendar_policy: 'discharge_v1',
  questionnaire: { version: 'SYNTHETIC-V1', questions: [{ code: 'SYNTHETIC_ITEM', label: 'Item sintetis', required: true, options: [{ id: 1, label: 'Pilihan sintetis A' }] }] },
  submitted: null,
};
const receipt = { id: status.submission_id, date_wib: status.date_wib, study_day: 1, calendar_policy: 'discharge_v1', vas_mm: 0, filled_by: 'PASIEN', received_at: '2026-11-07T01:00:00Z', device_created_at: '2026-11-07T00:59:00Z', type: 'HARIAN', version: 'SYNTHETIC-V1', answers: [] };
function submitted(body: Submission) {
  return { ...receipt, device_created_at: body.device_created_at, answers: body.answers.map(a => ({ ...a, value: 'SYNTHETIC' })) };
}
function context(token = 'SYNTHETIC', offline = false): Context {
  return { session: { token, expires: '2099-01-01T00:00:00Z' }, profile: { id: 'SYNTHETIC-ID', status: 'AKTIF', tanggal_pulang: '2026-11-06' },
    ready: true, busy: false, offline, message: '', acknowledged: true,
    login: jest.fn(), logout: jest.fn(), retry: jest.fn(), acknowledge: jest.fn(), api };
}
async function mount(value = context()) {
  return render(<PatientContext.Provider value={value}><DailyAssessment /></PatientContext.Provider>);
}
async function confirm() {
  await screen.findByText('— — mm');
  await fireEvent(screen.getByRole('adjustable'), 'accessibilityAction', { nativeEvent: { actionName: 'increment' } });
  await fireEvent.press(screen.getByRole('button', { name: 'Lanjut' }));
  expect(screen.getByRole('button', { name: 'Periksa isian' })).toBeDisabled();
  await fireEvent.press(screen.getByRole('button', { name: 'Pilihan sintetis A' }));
  await fireEvent.press(screen.getByRole('button', { name: 'Pasien' }));
  await fireEvent.press(screen.getByRole('button', { name: 'Periksa isian' }));
}
beforeEach(() => {
  jest.clearAllMocks();
  api.mockReset();
  api.mockImplementation(async (path: string, body: Submission) => path.includes('/status') ? { data: status } : { data: submitted(body), replayed: false });
});

test('loads approved content, requires an explicit VAS and required answers, confirms and submits once', async () => {
  await mount(); await confirm();
  expect(api).toHaveBeenCalledTimes(1);
  await fireEvent.press(screen.getByRole('button', { name: 'Kirim isian' }));
  await screen.findByText('Isian berhasil tersimpan');
  expect(api).toHaveBeenLastCalledWith('/patient/assessments', expect.objectContaining({ submission_id: status.submission_id, vas_mm: 0, version: 'SYNTHETIC-V1', answers: [{ code: 'SYNTHETIC_ITEM', option_id: 1 }] }));
  expect(screen.queryByText(/MERAH|KUNING|HIJAU/)).toBeNull();
});

test('missing approved instrument shows unavailable with no wireframe answer submission', async () => {
  api.mockResolvedValue({ data: { ...status, available: false, can_submit: false, questionnaire: null } });
  await mount();
  await screen.findByText(/Pengisian harian belum tersedia/);
  expect(screen.queryByRole('adjustable')).toBeNull();
  expect(screen.queryByRole('button', { name: 'Kirim isian' })).toBeNull();
});

test('loading and failed status are retryable without offering invented choices', async () => {
  let reject!: (error: Error) => void;
  api.mockImplementationOnce(() => new Promise((_resolve, fail) => { reject = fail; }));
  await mount(); expect(screen.getByLabelText('Memuat pengisian harian…')).toBeTruthy();
  await act(() => reject(new ApiError(0, 'offline')));
  await screen.findByRole('button', { name: 'Muat ulang status' });
  await fireEvent.press(screen.getByRole('button', { name: 'Muat ulang status' }));
  await screen.findByText('— — mm');
});

test.each([422, 409, 401, 403, 429])('safe error state for server %s', async code => {
  await mount(); await confirm(); api.mockRejectedValueOnce(new ApiError(code, 'synthetic'));
  await fireEvent.press(screen.getByRole('button', { name: 'Kirim isian' }));
  await screen.findByRole('button', { name: 'Coba kirim lagi dengan isian sama' });
  expect(screen.queryByText('Isian berhasil tersimpan')).toBeNull();
});

test('lost response retries exactly the same UUID, timestamp and answers, without repeated taps', async () => {
  await mount(); await confirm(); api.mockRejectedValueOnce(new ApiError(0, 'timeout'));
  await fireEvent.press(screen.getByRole('button', { name: 'Kirim isian' }));
  await screen.findByText(/Hasil pengiriman belum dapat dipastikan/);
  const body = api.mock.calls[1][1];
  expect(screen.getByRole('button', { name: 'Ubah isian' })).toBeDisabled();
  let resolve!: (value: unknown) => void;
  api.mockImplementationOnce(() => new Promise(done => { resolve = done; }));
  await fireEvent.press(screen.getByRole('button', { name: 'Coba kirim lagi dengan isian sama' }));
  await fireEvent.press(screen.getByRole('button', { name: 'Mengirim…' }));
  expect(api).toHaveBeenCalledTimes(3); expect(api.mock.calls[2][1]).toEqual(body);
  await act(() => resolve({ data: submitted(body), replayed: true }));
  await screen.findByText('Isian berhasil tersimpan');
});

test('offline confirmation cannot submit; help remains available', async () => {
  await mount(context('SYNTHETIC', true)); await confirm();
  expect(screen.getByRole('button', { name: 'Kirim isian' })).toBeDisabled();
  expect(screen.getByRole('button', { name: 'Darurat 119' })).toBeEnabled();
  expect(screen.getByRole('button', { name: 'Hubungi perawat' })).toBeEnabled();
});

test('closing a screen with unknown outcome recovers committed status without another POST', async () => {
  const view = await mount(); await confirm(); api.mockRejectedValueOnce(new ApiError(0, 'timeout'));
  await fireEvent.press(screen.getByRole('button', { name: 'Kirim isian' }));
  await screen.findByText(/Hasil pengiriman belum dapat dipastikan/); await view.unmount();
  api.mockResolvedValue({ data: { ...status, can_submit: false, submitted: receipt } });
  await mount(); await screen.findByText('Isian hari ini sudah tersimpan');
  expect(api.mock.calls.filter(call => call[0] === '/patient/assessments')).toHaveLength(1);
});

test('session change discards an old pending response and reloads new identity', async () => {
  const view = await mount(); await confirm(); let resolve!: (value: unknown) => void;
  api.mockImplementationOnce(() => new Promise(done => { resolve = done; }));
  await fireEvent.press(screen.getByRole('button', { name: 'Kirim isian' }));
  await view.rerender(<PatientContext.Provider value={context('OTHER-SYNTHETIC')}><DailyAssessment /></PatientContext.Provider>);
  await screen.findByText('— — mm'); await act(() => resolve({ data: receipt }));
  expect(screen.queryByText('Isian berhasil tersimpan')).toBeNull();
});

test('background hides a pending form and foreground preserves the same operation', async () => {
  let listener!: (state: AppStateStatus) => void;
  const spy = jest.spyOn(AppState, 'addEventListener').mockImplementation((_event, callback) => { listener = callback; return { remove: jest.fn() }; });
  await mount(); await confirm(); let resolve!: (value: unknown) => void;
  api.mockImplementationOnce(() => new Promise(done => { resolve = done; }));
  await fireEvent.press(screen.getByRole('button', { name: 'Kirim isian' }));
  await act(() => listener('background')); expect(screen.queryByText('Item sintetis: Pilihan sintetis A')).toBeNull();
  await act(() => listener('active'));
  await act(() => resolve({ data: submitted(api.mock.calls[1][1]), replayed: false }));
  await screen.findByText('Isian berhasil tersimpan'); expect(api).toHaveBeenCalledTimes(2);
  spy.mockRestore();
});

test('history plots one server point and preserves patient-friendly paginated details', async () => {
  const entry = { ...receipt, answers: [{ code: 'HIDDEN_CODE', value: 'HIDDEN_VALUE', option_id: 1,
    question_label: 'Pertanyaan versi historis', answer_label: 'Jawaban historis' }] };
  api.mockImplementation(async (path: string) => path.includes('view=trend')
    ? { data: [entry], meta: { calendar_policy: 'discharge_v1', date_wib: '2026-11-08', study_day: 2, vas_baseline_mm: 0 } }
    : { data: [{ ...entry, id: 'REPEAT', type: 'ULANG', answers: [{ ...entry.answers[0], question_label: null, answer_label: null }] }], meta: { last_page: 2 } });
  await render(<PatientContext.Provider value={context()}><AssessmentHistory /></PatientContext.Provider>);
  await screen.findByText('Baseline: 0 mm');
  await fireEvent(screen.getByTestId('history-vas-plot'), 'layout', { nativeEvent: { layout: { width: 250 } } });
  expect(screen.getAllByTestId('history-vas-point')).toHaveLength(1);
  expect(screen.getByRole('button', { name: 'Hari 1, Diterima, skala sesak 0 mm' })).toBeTruthy();
  expect(screen.getByRole('button', { name: 'Hari 2, Hari ini belum diisi' })).toBeDisabled();
  expect(screen.getByRole('button', { name: 'Hari 30, Mendatang' })).toBeDisabled();
  expect(screen.getByText('Pertanyaan versi historis: Jawaban historis')).toBeTruthy();
  await fireEvent.press(screen.getByRole('button', { name: 'Lihat semua catatan tersimpan' }));
  await screen.findByText('Label pertanyaan tidak tersedia: Label jawaban tidak tersedia');
  expect(screen.getByText('VAS ulang')).toBeTruthy();
  expect(screen.queryByText(/HIDDEN_CODE|HIDDEN_VALUE/)).toBeNull();
  await fireEvent.press(screen.getByRole('button', { name: 'Halaman berikutnya' }));
  await waitFor(() => expect(api).toHaveBeenCalledWith('/patient/assessments?view=details&page=2'));
});

test('history renders all 30 points and opens the selected confirmed day', async () => {
  api.mockResolvedValue({
    data: Array.from({ length: 30 }, (_, i) => ({ ...receipt, id: String(i), study_day: i + 1, vas_mm: i })),
    meta: { calendar_policy: 'discharge_v1', date_wib: '2026-12-06', study_day: 30, vas_baseline_mm: 100 },
  });
  await render(<PatientContext.Provider value={context()}><AssessmentHistory /></PatientContext.Provider>);
  await screen.findByText('Baseline: 100 mm');
  await fireEvent(screen.getByTestId('history-vas-plot'), 'layout', { nativeEvent: { layout: { width: 250 } } });
  expect(screen.getAllByTestId('history-vas-point')).toHaveLength(30);
  expect(screen.getByText('VAS 29 mm · Pasien')).toBeTruthy();
  await fireEvent.press(screen.getByRole('button', { name: 'Hari 1, Diterima, skala sesak 0 mm' }));
  expect(screen.getByText('VAS 0 mm · Pasien')).toBeTruthy();
});

test('published API-shaped instrument uses generated safe option IDs, separate unselected VAS and exact version in submission',async()=>{
  const listener=jest.spyOn(AppState,'addEventListener').mockReturnValue({remove:jest.fn()})
  const generated=4503599627370400
  const published={...status,questionnaire:{version:'SYNTHETIC_PUBLISHED_V1',questions:[{code:'SYNTHETIC_PUBLISHED',label:'Item versi terbit sintetis',required:true,options:[{id:generated,label:'Pilihan terbit sintetis'}]}]}}
  api.mockImplementation(async (path: string, body: Submission) => path.includes('/status')
    ? { data: published } : { data: { ...submitted(body), version: published.questionnaire.version }, replayed: false })
  const mounted=await mount();await screen.findByText('— — mm')
  expect(screen.getByRole('button',{name:'Lanjut'})).toBeDisabled()
  await fireEvent(screen.getByRole('adjustable'),'accessibilityAction',{nativeEvent:{actionName:'increment'}})
  await fireEvent.press(screen.getByRole('button',{name:'Lanjut'}))
  await fireEvent.press(screen.getByRole('button',{name:'Pilihan terbit sintetis'}));await fireEvent.press(screen.getByRole('button',{name:'Pasien'}))
  await fireEvent.press(screen.getByRole('button',{name:'Periksa isian'}));await fireEvent.press(screen.getByRole('button',{name:'Kirim isian'}))
  await screen.findByText('Isian berhasil tersimpan')
  expect(api.mock.calls.find(call=>call[0]==='/patient/assessments')?.[1]).toMatchObject({version:'SYNTHETIC_PUBLISHED_V1',vas_mm:0,answers:[{code:'SYNTHETIC_PUBLISHED',option_id:generated}]})
  await mounted.unmount();listener.mockRestore()
})

test.each([
  { author: 'Pasien', filledBy: 'PASIEN', q04Answer: 'Tidak', optionId: 7 },
  { author: 'Keluarga', filledBy: 'KELUARGA', q04Answer: 'Ya', optionId: 8 },
  { author: 'Pasien', filledBy: 'PASIEN', q04Answer: null, optionId: null },
])('all optional items stay visible and Q04 is $q04Answer for $author', async ({ author, filledBy, q04Answer, optionId }) => {
  const listener = jest.spyOn(AppState, 'addEventListener').mockReturnValue({ remove: jest.fn() });
  const optional: AssessmentStatus = {
    ...status,
    questionnaire: {
      version: 'SYNTHETIC_OPTIONAL_V1',
      questions: Array.from({ length: 8 }, (_, index) => ({
        code: `Q0${index + 1}`, label: `Item sintetis ${index + 1}`, required: false,
        options: [{ id: index * 2 + 1, label: 'Tidak' }, { id: index * 2 + 2, label: 'Ya' }],
      })),
    },
  };
  api.mockImplementation(async (path: string, body: Submission) => path.endsWith('/status')
    ? { data: optional } : { data: { ...submitted(body), filled_by: body.filled_by, version: body.version }, replayed: false });
  const mounted = await mount();
  await screen.findByText('— — mm');
  await fireEvent(screen.getByRole('adjustable'), 'accessibilityAction', { nativeEvent: { actionName: 'increment' } });
  await fireEvent.press(screen.getByRole('button', { name: 'Lanjut' }));
  expect(screen.getAllByText(/\(opsional\)$/)).toHaveLength(8);
  expect(screen.getByText('Item sintetis 4 (opsional)')).toBeTruthy();
  expect(screen.getByText('Item sintetis 7 (opsional)')).toBeTruthy();

  await fireEvent.press(screen.getByRole('button', { name: author }));
  expect(screen.getAllByText(/\(opsional\)$/)).toHaveLength(8);
  expect(screen.getByText('Item sintetis 4 (opsional)')).toBeTruthy();
  await fireEvent.press(screen.getAllByRole('button', { name: 'Tidak' })[6]);
  await fireEvent.press(screen.getByRole('button', { name: 'Kosongkan jawaban' }));
  if (q04Answer) {
    await fireEvent.press(screen.getAllByRole('button', { name: q04Answer })[3]);
  } else {
    await fireEvent.press(screen.getAllByRole('button', { name: 'Tidak' })[3]);
    await fireEvent.press(screen.getByRole('button', { name: 'Kosongkan jawaban' }));
  }
  await fireEvent.press(screen.getByRole('button', { name: 'Periksa isian' }));
  expect(screen.getByText(`Item sintetis 4: ${q04Answer ?? 'Tidak diisi'}`)).toBeTruthy();
  expect(screen.getByText('Item sintetis 7: Tidak diisi')).toBeTruthy();
  await fireEvent.press(screen.getByRole('button', { name: 'Kirim isian' }));
  await screen.findByText('Isian berhasil tersimpan');
  expect(api).toHaveBeenLastCalledWith('/patient/assessments', expect.objectContaining({
    filled_by: filledBy,
    answers: optionId === null ? [] : [{ code: 'Q04', option_id: optionId }],
  }));
  await mounted.unmount();
  listener.mockRestore();
});

test.each([180, 360])('VAS strokes meet point centers at plot width %i including 0, 50 and 100', async width => {
  const data = [[1, 0], [2, 100], [3, 50], [5, 100]].map(([study_day, vas_mm]) => ({
    ...receipt, id: String(study_day), study_day, vas_mm,
  }));
  api.mockResolvedValue({
    data,
    meta: { calendar_policy: 'discharge_v1', date_wib: '2026-11-12', study_day: 6, vas_baseline_mm: 50 },
  });
  await render(<PatientContext.Provider value={context()}><AssessmentHistory /></PatientContext.Provider>);
  await screen.findByText('Baseline: 50 mm');
  await fireEvent(screen.getByTestId('history-vas-plot'), 'layout', { nativeEvent: { layout: { width } } });
  const flatten = StyleSheet.flatten;
  const points = screen.getAllByTestId('history-vas-point').map(node => flatten(node.props.style));
  const segments = screen.getAllByTestId('history-vas-segment').map(node => flatten(node.props.style));
  expect(screen.getAllByTestId('history-calendar-row')).toHaveLength(5);
  expect(screen.getAllByRole('button', { name: /^Hari \d+, / })).toHaveLength(30);
  expect(points.map(point => point.top + point.height / 2)).toEqual([132, 0, 66, 0]);
  const baseline = flatten(screen.getByTestId('history-baseline').props.style);
  expect(baseline.top + baseline.borderTopWidth / 2).toBe(66);
  expect(segments).toHaveLength(2);
  segments.forEach((line, index) => {
    const angle = Number.parseFloat(line.transform[0].rotate);
    const centerX = line.left + line.width / 2;
    const centerY = line.top + line.height / 2;
    const halfX = Math.cos(angle) * line.width / 2;
    const halfY = Math.sin(angle) * line.width / 2;
    expect(centerX - halfX).toBeCloseTo(points[index].left + points[index].width / 2);
    expect(centerY - halfY).toBeCloseTo(points[index].top + points[index].height / 2);
    expect(centerX + halfX).toBeCloseTo(points[index + 1].left + points[index + 1].width / 2);
    expect(centerY + halfY).toBeCloseTo(points[index + 1].top + points[index + 1].height / 2);
  });
});
