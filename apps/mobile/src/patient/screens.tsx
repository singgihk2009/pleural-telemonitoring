import { ContactDirectory, IncidentReports } from './SyntheticCommunication';
import { NotificationInbox } from './Reminders';
import { SyntheticMonitoring } from './SyntheticMonitoring';
import { HealthItues } from './HealthItues';
import { EducationCatalog } from './EducationCatalog';
import { useOfflineQueue } from './offline/context';
import { DailyAssessment } from './DailyAssessment';
import { AssessmentHistory } from './AssessmentHistory';
export { VasControl } from './VasControl';
import { useEffect, useState, type PropsWithChildren } from 'react';
import { ActivityIndicator, Pressable, StyleSheet, TextInput, View } from 'react-native';
import { Redirect, router } from 'expo-router';
import { usePatient } from './context';
import { studyDay } from './api';
import { Button, Card, Copy, Frame, Heading, LoginLogo, Notice } from './ui';
import { colors, styles } from './theme';

function useDays() {
  const { profile } = usePatient();
  const [now, setNow] = useState(() => new Date());
  useEffect(() => {
    const id = setInterval(() => setNow(new Date()), 30000);
    return () => clearInterval(id);
  }, []);
  return profile ? studyDay(profile.tanggal_pulang, now) : null;
}
export function Protected({ children, final = false }: PropsWithChildren<{ final?: boolean }>) {
  const session = usePatient();
  const day = useDays();
  if (!session.ready) return <Loading />;
  if (!session.session) return <Redirect href="/" />;
  if (!session.acknowledged) return <Redirect href="/acknowledgement" />;
  if (day !== null && day > 30 && !final) return <Redirect href="/" />;
  return <>{children}</>;
}
function Loading() {
  return (
    <Frame title="Menyiapkan TeleNapas" back={false}>
      <ActivityIndicator accessibilityLabel="Memeriksa sesi" />
      <Copy>Memeriksa sesi dengan aman…</Copy>
    </Frame>
  );
}

export function EntryScreen() {
  const session = usePatient();
  if (!session.ready) return <Loading />;
  if (!session.session) return <Login />;
  if (!session.acknowledged) return <Redirect href="/acknowledgement" />;
  return <Home />;
}
function Login() {
  const session = usePatient();
  const [code, setCode] = useState('');
  const [pin, setPin] = useState('');
  const [error, setError] = useState('');
  async function submit() {
    if (!code.trim() || code.trim().length > 32 || !/^[0-9]{6}$/.test(pin)) {
      setError('Isi kode responden dan PIN tepat 6 digit.');
      return;
    }
    setError('');
    const secret = pin;
    setPin('');
    await session.login(code, secret);
  }
  return (
    <Frame title="Selamat datang" step="MASUK" back={false}>
      <LoginLogo />
      <Copy style={styles.muted}>{process.env.EXPO_PUBLIC_SYNTHETIC_UAT
        ? 'Mode uji. Gunakan akun dan data contoh dari tim penelitian. Jangan masukkan nama, kontak, atau nomor rekam medis asli.'
        : 'Masuk dengan akun yang diberikan tim penelitian.'}</Copy>
      {session.message ? <Notice>{session.message}</Notice> : null}
      <Card>
        <View>
          <Copy style={styles.label}>Kode responden</Copy>
          <TextInput
            accessibilityLabel="Kode responden"
            autoCapitalize="none"
            autoCorrect={false}
            maxLength={32}
            value={code}
            onChangeText={setCode}
            editable={!session.busy}
            style={styles.input}
            placeholder="Masukkan kode Anda"
          />
        </View>
        <View>
          <Copy style={styles.label}>PIN 6 digit</Copy>
          <TextInput
            accessibilityLabel="PIN 6 digit"
            secureTextEntry
            keyboardType="number-pad"
            maxLength={6}
            value={pin}
            onChangeText={setPin}
            editable={!session.busy}
            style={styles.input}
            placeholder="••••••"
            autoComplete="off"
          />
        </View>
        {error ? (
          <Copy accessibilityRole="alert" style={{ color: colors.red }}>
            {error}
          </Copy>
        ) : null}
        <Button
          title={session.busy ? 'Memeriksa…' : 'Masuk'}
          disabled={session.busy || session.offline}
          onPress={() => {
            void submit();
          }}
        />
        <Copy style={styles.muted}>
          Tidak ada pendaftaran mandiri. Percobaan PIN dibatasi. Akun dibuat peneliti.
        </Copy>
      </Card>
      <Button
        title="Periksa koneksi dan pulihkan sesi"
        secondary
        disabled={session.busy || session.offline}
        onPress={() => {
          void session.retry();
        }}
      />
      <Copy style={styles.muted}>Aplikasi penelitian Rumah Sakit Sidawangi.</Copy>
    </Frame>
  );
}
export function AcknowledgementScreen() {
  const session = usePatient();
  const [checked, setChecked] = useState(false);
  if (!session.ready) return <Loading />;
  if (!session.session) return <Redirect href="/" />;
  if (session.acknowledged) return <Redirect href="/" />;
  return (
    <Frame title="Pernyataan awal" step="SEBELUM MULAI" back={false}>
      <Card style={{ backgroundColor: '#FFF2CF', borderColor: '#D6AF47' }}>
        <Copy style={{ fontSize: 36, lineHeight: 44, fontWeight: '800', textAlign: 'center' }}>
          !
        </Copy>
        <Heading>
          Aplikasi ini bukan pengganti IGD. Bila sesak berat, segera ke IGD atau telepon 119.
        </Heading>
      </Card>
      <Pressable
        accessibilityRole="checkbox"
        accessibilityLabel="Saya sudah membaca pernyataan ini"
        accessibilityState={{ checked }}
        onPress={() => setChecked(!checked)}
        style={local.check}
      >
        <Copy style={{ fontSize: 24 }}>{checked ? '☑' : '☐'}</Copy>
        <Copy style={{ flex: 1 }}>Saya sudah membaca pernyataan ini</Copy>
      </Pressable>
      <Button title="Lanjut" disabled={!checked} onPress={() => session.acknowledge()} />
      <Copy style={styles.muted}>
        Persetujuan tertulis tetap di kertas. Konfirmasi ini berlaku selama sesi ini; pencatatan
        versi dan waktu di server belum tersedia.
      </Copy>
    </Frame>
  );
}
function Home() {
  const session = usePatient();
  const day = useDays();
  const closed = day !== null && day > 30;
  const queue = useOfflineQueue();
  return (
    <Frame title={closed ? 'Pemantauan selesai' : 'Beranda'} step="PEMANTAUAN ANDA" back={false}>
      <Card style={{ backgroundColor: '#E6EFFA' }}>
        <Heading>
          {day === null
            ? 'Hari penelitian belum tersedia'
            : day < 0
              ? 'Pemantauan belum dimulai'
              : closed
                ? 'Masa pemantauan 30 hari sudah selesai'
                : `Hari ${day} dari 30`}
        </Heading>
        <Copy>
          {closed
            ? 'Isian harian ditutup. Riwayat tersimpan dan formulir akhir dapat dibuka.'
            : day === null
              ? 'Tanggal pulang belum tercatat. Hubungi tim penelitian sebelum mengisi.'
              : 'Hari 0 adalah tanggal pulang. Pergantian hari mengikuti WIB.'}
        </Copy>
      </Card>
      {queue?.record && <Card>
        <Copy>Isian harian: {queue.record.state === 'SYNCED' ? 'pengiriman dikonfirmasi' : 'tersimpan di ponsel, pengiriman belum dikonfirmasi'} · {queue.record.body.date_wib}</Copy>
        <Button title="Periksa isian tersimpan" secondary onPress={() => router.push('/daily')} />
      </Card>}
      {!closed && (
        <>
          <Button
            title="Isi VAS"
            solidBlue
            disabled={day === null || day < 1 || day > 30}
            onPress={() => router.push('/daily')}
          />
          <Copy style={styles.muted}>
            Gunakan menu ini untuk mengisi skala sesak dan pertanyaan harian.
          </Copy>
          <Notice>
            Lihat isian yang sudah diterima di menu Riwayat.
          </Notice>
        </>
      )}
      <View style={local.grid}>
        {([
          { name: 'Riwayat', path: '/history', icon: '01' },
          { name: 'Edukasi', path: '/education', icon: '02' },
          { name: 'Lapor Kejadian', path: '/event', icon: '03' },
          { name: 'Pesan', path: '/contact', icon: '04' },
        ] as const).map((item) => (
          <Pressable key={item.path} accessibilityRole="button" accessibilityLabel={item.path === '/event' ? item.name : undefined} onPress={() => router.push(item.path)} style={[local.tile, item.path === '/event' && { backgroundColor: '#1565C0' }]}>
            <Copy style={[local.tileNumber, item.path === '/event' && { color: 'white' }]}>{item.icon}</Copy>
            <Copy style={[styles.sectionTitle, item.path === '/event' && { color: 'white', fontWeight: '700' }]}>{item.name}</Copy>
            <Copy style={{ color: item.path === '/event' ? 'white' : colors.blue }}>Buka →</Copy>
          </Pressable>
        ))}
      </View>
      {(process.env.EXPO_PUBLIC_SYNTHETIC_UAT || process.env.EXPO_PUBLIC_RESEARCH_FINAL === 'true') && <>
        <Button title="Kotak masuk pengingat" secondary onPress={() => router.push('/notifications')} />
        <Button title="Hasil Pemantauan" secondary onPress={() => router.push('/feedback')} />
        <Button title="Isi Ulang Skala Sesak" secondary onPress={() => router.push('/repeat')} />
      </>}
      <Button
        title="Isi Kuesioner Health-ITUES"
        solidBlue
        onPress={() => router.push('/final')}
      />
      <Button
        title="Keluar"
        secondary
        onPress={() => {
          void session.logout();
        }}
      />
    </Frame>
  );
}
export function DailyScreen() {
  return (
    <Protected final>
      <DailyAssessment />
    </Protected>
  );
}
export function FeedbackScreen() {
  const { session } = usePatient();
  return <Protected final><SyntheticMonitoring key={session?.token} /></Protected>;
}
export function RepeatScreen() {
  const { session } = usePatient();
  return <Protected final><SyntheticMonitoring key={session?.token} repeat /></Protected>;
}
export function ContactScreen() {
  const { session } = usePatient();
  if (!session || (!process.env.EXPO_PUBLIC_SYNTHETIC_UAT && process.env.EXPO_PUBLIC_RESEARCH_FINAL !== 'true')) {
    return <Frame title="Hubungi perawat" step="BANTUAN">
      <Copy>Gunakan kontak tim penelitian yang diberikan saat orientasi.</Copy>
    </Frame>;
  }
  return <Protected final><ContactDirectory key={session.token} /></Protected>;
}

export function NotificationScreen() {
  const { session } = usePatient();
  return <Protected final><NotificationInbox key={session?.token} /></Protected>;
}
export function HistoryScreen() {
  return <Protected final><AssessmentHistory /></Protected>;
}
export function EducationScreen() {
  const {session} = usePatient();
  return <Protected><EducationCatalog key={session?.token ?? 'signed-out'} /></Protected>;
}
export function EventScreen() {
  const { session } = usePatient();
  return <Protected final>
    {process.env.EXPO_PUBLIC_RESEARCH_PILOT === 'true' ? <Frame title="Lapor kejadian" step="BANTUAN">
      <Copy>Pelaporan kejadian di aplikasi belum tersedia. Gunakan kontak tim penelitian yang diberikan saat orientasi.</Copy>
    </Frame> : <IncidentReports key={session?.token} />}
  </Protected>;
}
export function FinalScreen() {
  const { session } = usePatient();
  return <Protected final><HealthItues key={session?.token ?? 'signed-out'} /></Protected>;
}

const local = StyleSheet.create({
  check: {
    minHeight: 56,
    padding: 16,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 14,
    borderRadius: 12,
    borderWidth: 1,
    borderColor: colors.border,
    backgroundColor: 'white',
  },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: 12 },
  tile: {
    flexGrow: 1,
    flexBasis: '44%',
    minWidth: 140,
    padding: 18,
    borderRadius: 18,
    borderWidth: 1,
    borderColor: colors.border,
    backgroundColor: 'white',
    gap: 12,
    minHeight: 150,
  },
  tileNumber: { color: colors.blue, fontSize: 22, fontWeight: '700', lineHeight: 30 },
});
