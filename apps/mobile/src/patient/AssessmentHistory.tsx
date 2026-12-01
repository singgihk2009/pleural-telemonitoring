import { useEffect, useRef, useState } from 'react';
import { ActivityIndicator, Pressable, ScrollView, StyleSheet, View, useWindowDimensions } from 'react-native';
import { type Assessment } from './assessment';
import { usePatient } from './context';
import { colors, styles } from './theme';
import { Button, Card, Copy, Frame, Heading, Notice } from './ui';

type HistoryEntry = Omit<Assessment, 'device_created_at' | 'answers'> & {
  answers: Pick<Assessment['answers'][number], 'question_label' | 'answer_label'>[];
};
type Trend = {
  data: HistoryEntry[];
  meta: { study_day: number | null; date_wib: string; calendar_policy: 'discharge_v1'; vas_baseline_mm: number | null };
};
type Page = { data: Assessment[]; meta: { last_page: number } };
const height = 132;
const lineThickness = 2;
const days = Array.from({ length: 30 }, (_, index) => index + 1);

function useHistory<T>(path: string, retry: number) {
  const { api } = usePatient();
  const request = useRef(api);
  useEffect(() => { request.current = api; }, [api]);
  const key = `${path}:${retry}`;
  const [loaded, setLoaded] = useState<{ key: string; data?: T; failed?: boolean }>();
  useEffect(() => {
    let active = true;
    void request.current<T>(path)
      .then(data => { if (active) setLoaded({ key, data }); })
      .catch(() => { if (active) setLoaded({ key, failed: true }); });
    return () => { active = false; };
  }, [path, key]);
  return loaded?.key === key ? loaded : undefined;
}

function VasChart({ trend }: { trend: Trend }) {
  const [width, setWidth] = useState(0);
  const { fontScale } = useWindowDimensions();
  const baseline = trend.meta.vas_baseline_mm;
  const point = (entry: HistoryEntry) => ({
    x: (entry.study_day - 1) / 29 * width,
    y: (100 - entry.vas_mm) / 100 * height,
  });
  return <Card style={local.compact}>
    <Heading>Tren VAS (mm)</Heading>
    <Copy>Baseline: {baseline === null ? 'belum tersedia' : `${baseline} mm`}</Copy>
    <View style={[local.chart, { paddingTop: 12 * fontScale }]}>
      <View style={{ height, width: Math.ceil(30 * fontScale) }}>
        {[100, 50, 0].map(value => <Copy key={value} style={{
          position: 'absolute', right: 0, top: height * (100 - value) / 100 - 12 * fontScale,
        }}>{value}</Copy>)}
      </View>
      <View style={local.plotColumn}>
        <View testID="history-vas-plot" style={local.plot} onLayout={event => setWidth(event.nativeEvent.layout.width)}>
          <View pointerEvents="none" style={[StyleSheet.absoluteFill, local.axes]} />
          {baseline !== null && <View testID="history-baseline" style={[local.baseline, { top: height * (100 - baseline) / 100 - lineThickness / 2 }]} />}
          {width > 0 && trend.data.map((entry, index) => {
            const current = point(entry);
            const previous = trend.data[index - 1];
            const adjacent = previous?.study_day === entry.study_day - 1;
            const start = adjacent ? point(previous) : current;
            const length = Math.hypot(current.x - start.x, current.y - start.y);
            return <View key={entry.id} pointerEvents="none" style={StyleSheet.absoluteFill}>
              {adjacent && <View testID="history-vas-segment" style={[local.segment, {
                width: length, left: (current.x + start.x - length) / 2, top: (current.y + start.y - lineThickness) / 2,
                transform: [{ rotate: `${Math.atan2(current.y - start.y, current.x - start.x)}rad` }],
              }]} />}
              <View testID="history-vas-point" style={[local.point, { left: current.x - 4, top: current.y - 4 }]} />
            </View>;
          })}
        </View>
        <View style={local.ends}><Copy>1</Copy><Copy>Hari</Copy><Copy>30</Copy></View>
      </View>
    </View>
    {trend.data.length === 0 && <Copy>Belum ada isian harian tersimpan.</Copy>}
  </Card>;
}

function Details({ entry }: { entry: HistoryEntry }) {
  return <Card>
    <Heading>Hari {entry.study_day} · {entry.date_wib} WIB</Heading>
    {entry.type === 'ULANG' && <Copy>VAS ulang</Copy>}
    {entry.calendar_policy === 'procedure_v1' && <Copy>Basis historis: tanggal tindakan</Copy>}
    <Copy>VAS {entry.vas_mm} mm · {entry.filled_by === 'KELUARGA' ? 'Keluarga' : entry.filled_by === 'PASIEN' ? 'Pasien' : 'Pengisi tidak tersedia'}</Copy>
    {entry.answers.map((answer, index) => <Copy key={index}>
      {answer.question_label ?? 'Label pertanyaan tidak tersedia'}: {answer.answer_label ?? 'Label jawaban tidak tersedia'}
    </Copy>)}
    {entry.answers.length === 0 && <Copy>Tidak ada jawaban gejala tersimpan.</Copy>}
    <Copy style={styles.muted}>Diterima {new Date(entry.received_at).toLocaleString('id-ID', { timeZone: 'Asia/Jakarta' })} WIB</Copy>
    {entry.version && <Copy style={styles.muted}>Versi instrumen: {entry.version}</Copy>}
  </Card>;
}

function AllRecords() {
  const [page, setPage] = useState(1);
  const [retry, setRetry] = useState(0);
  const loaded = useHistory<Page>(`/patient/assessments?view=details&page=${page}`, retry);
  if (loaded?.failed) return <Button title="Coba muat semua catatan" onPress={() => setRetry(n => n + 1)} />;
  if (!loaded?.data) return <ActivityIndicator accessibilityLabel="Memuat semua catatan" />;
  const { data, meta } = loaded.data;
  return <>
    {data.length === 0 && <Notice>Belum ada catatan tersimpan.</Notice>}
    {data.map(entry => <Details key={entry.id} entry={entry} />)}
    <Button title="Halaman sebelumnya" secondary disabled={page <= 1} onPress={() => setPage(n => n - 1)} />
    <Button title="Halaman berikutnya" secondary disabled={page >= meta.last_page} onPress={() => setPage(n => n + 1)} />
  </>;
}

export function AssessmentHistory() {
  const { session } = usePatient();
  return <History key={session?.token ?? 'signed-out'} />;
}

function History() {
  const { fontScale } = useWindowDimensions();
  const cellWidth = Math.max(36, Math.ceil(19 * fontScale));
  const [showAll, setShowAll] = useState(false);
  const [selectedDay, setSelectedDay] = useState<number>();
  const [retry, setRetry] = useState(0);
  const loaded = useHistory<Trend>('/patient/assessments?view=trend', retry);
  const trend = loaded?.data?.meta.calendar_policy === 'discharge_v1' ? loaded.data : undefined;
  const failed = loaded?.failed || (loaded?.data && !trend);
  const byDay = new Map(trend?.data.map(entry => [entry.study_day, entry]));
  const selected = byDay.get(selectedDay ?? 0) ?? trend?.data.at(-1);
  return <Frame title="Riwayat 30 hari" step="F9 · RIWAYAT">
    {failed ? <>
      <Notice>Riwayat harian tidak dapat dimuat.</Notice>
      <Button title="Coba muat riwayat" onPress={() => setRetry(n => n + 1)} />
    </> : !trend ? <ActivityIndicator accessibilityLabel="Memuat riwayat" /> : <>
      <VasChart trend={trend} />
      <Card style={local.compact}>
        <Heading>Kalender pengisian</Heading>
        <Copy>{trend.meta.date_wib} WIB · {trend.meta.study_day === null ? 'Hari penelitian belum tersedia' : `Hari ${trend.meta.study_day}`}</Copy>
        <Copy>✓ Tersimpan · • Hari ini · – Hari lalu tanpa isian · ○ Mendatang · ? Hari belum diketahui</Copy>
        <ScrollView horizontal contentContainerStyle={local.calendar} accessibilityLabel="Kalender 30 hari">
          <View style={{ minWidth: cellWidth * 6 + 15, flexGrow: 1, gap: 4 }}>
            {Array.from({ length: 5 }, (_, row) => <View key={row} testID="history-calendar-row" style={local.row}>
              {days.slice(row * 6, row * 6 + 6).map(day => {
                const entry = byDay.get(day);
                const current = trend.meta.study_day;
                const symbol = entry ? '✓' : current === null ? '?' : day === current ? '•' : day < current ? '–' : '○';
                const status = entry ? `Tersimpan di server, VAS ${entry.vas_mm} mm` : current === null ? 'Hari belum diketahui' : day === current ? 'Hari ini belum diisi' : day < current ? 'Hari lalu tanpa isian' : 'Mendatang';
                const isSelected = selected?.study_day === day;
                return <Pressable key={day} accessibilityRole="button" accessibilityLabel={`Hari ${day}, ${status}`}
                  accessibilityState={{ disabled: !entry, selected: isSelected }} disabled={!entry} onPress={() => setSelectedDay(day)}
                  style={[local.day, { minWidth: cellWidth }, symbol === '•' && local.today, entry && local.saved, isSelected && local.selected]}>
                  <Copy style={local.dayText}>{day}{'\n'}{symbol}</Copy>
                </Pressable>;
              })}
            </View>)}
          </View>
        </ScrollView>
      </Card>
      {selected && <Details entry={selected} />}
    </>}
    <Copy>Catatan VAS ulang dan riwayat berbasis tanggal tindakan tersedia di semua catatan tersimpan.</Copy>
    <Button title={showAll ? 'Tutup semua catatan' : 'Lihat semua catatan tersimpan'} secondary onPress={() => setShowAll(value => !value)} />
    {showAll && <AllRecords />}
  </Frame>;
}

const local = StyleSheet.create({
  compact: { padding: 12 },
  chart: { flexDirection: 'row', gap: 8, paddingHorizontal: 5, marginTop: 10 },
  plotColumn: { flex: 1 },
  plot: { height },
  axes: { borderLeftWidth: 1, borderBottomWidth: 1, borderColor: colors.border },
  ends: { flexDirection: 'row', justifyContent: 'space-between', flexWrap: 'wrap', marginTop: 7 },
  baseline: { position: 'absolute', width: '100%', borderTopWidth: lineThickness, borderColor: '#526278' },
  segment: { position: 'absolute', height: lineThickness, backgroundColor: colors.blue },
  point: { position: 'absolute', width: 8, height: 8, borderRadius: 4, backgroundColor: colors.blue },
  calendar: { flexGrow: 1 },
  row: { flexDirection: 'row', gap: 3 },
  day: { flex: 1, minHeight: 48, alignItems: 'center', justifyContent: 'center', borderRadius: 6, borderWidth: 1, borderColor: colors.border },
  dayText: { fontSize: 14, lineHeight: 20, textAlign: 'center', fontVariant: ['tabular-nums'] },
  today: { backgroundColor: '#FFF2CF' },
  saved: { backgroundColor: '#DDF2E6' },
  selected: { borderColor: colors.blue, borderWidth: 2 },
});
