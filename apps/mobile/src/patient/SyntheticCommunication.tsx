import { DateTimePickerAndroid } from '@react-native-community/datetimepicker';
import { useEffect, useRef, useState } from 'react';
import { AppState, Linking, Platform, TextInput } from 'react-native';
import { ApiError, matchesResearchProfile } from './api';
import { usePatient } from './context';
import { Button, Card, Copy, Frame, Heading, Notice } from './ui';
import { styles } from './theme';
import { emergency } from './nativeActions';

export const communicationPath = '/patient/synthetic-communication';
type Contact = { id: number; role: string; label: string; phone: string; availability?: string | null };
const isPhone = (value: unknown): value is string => typeof value === 'string' && /^\+[1-9][0-9]{7,14}$/.test(value);

export function ContactDirectory() {
  const { api, offline } = usePatient();
  const [contacts, setContacts] = useState<Contact[] | null>(null);
  const [error, setError] = useState('');
  const [actionError, setActionError] = useState('');
  const [reload, setReload] = useState(0);
  const contactGeneration = useRef(0);
  useEffect(() => {
    const listener = AppState.addEventListener('change', next => {
      contactGeneration.current++;
      setContacts(null);
      if (next === 'active') setReload(n => n + 1);
    });
    return () => listener.remove();
  }, []);
  useEffect(() => {
    setContacts(null);
    if (offline) return;
    let active = true;
    setError('');
    void api<{ synthetic_uat?: boolean; research_final?: boolean; data: Contact[] }>(communicationPath + '/contacts')
      .then(result => {
        if (!matchesResearchProfile(result)) throw new Error('Unexpected profile');
        if (active) setContacts(result.data.filter(contact => isPhone(contact.phone)));
      }).catch(() => { if (active) setError('Kontak belum dapat dimuat.'); });
    return () => { active = false; contactGeneration.current++; };
  }, [api, offline, reload]);
  async function open(contact: Contact, whatsapp: boolean) {
    setActionError('');
    if (offline) return;
    const generation = contactGeneration.current;
    try {
      const current = await api<{ synthetic_uat?: boolean; research_final?: boolean; data: Contact[] }>(communicationPath + '/contacts');
      if (generation !== contactGeneration.current) return;
      const latest = matchesResearchProfile(current) && current.data.find(row => row.id === contact.id && row.phone === contact.phone && isPhone(row.phone));
      if (!latest) {
        setContacts(null);
        setReload(n => n + 1);
        setActionError('Kontak berubah atau tidak lagi tersedia. Periksa daftar terbaru.');
        return;
      }
      await Linking.openURL(whatsapp ? `https://wa.me/${latest.phone.slice(1)}` : `tel:${latest.phone}`);
    } catch {
      if (generation !== contactGeneration.current) return;
      setActionError(whatsapp ? 'WhatsApp tidak dapat dibuka. Gunakan tombol Telepon sebagai alternatif.'
        : 'Aplikasi telepon tidak dapat dibuka pada perangkat ini.');
    }
  }
  return <Frame title="Kontak penelitian" help={false}>
    <Copy>Pilih WhatsApp atau Telepon untuk menghubungi tim penelitian.</Copy>
    <Button title="Darurat 119" danger onPress={() => { void emergency(); }} />
    {offline ? <Notice>Kontak terbaru memerlukan koneksi internet.</Notice> : error ? <Notice>{error}</Notice> : !contacts ? <Copy>Memuat kontak…</Copy> : contacts.length === 0 && <Copy>Belum ada kontak yang tersedia.</Copy>}
    {actionError && <Notice>{actionError}</Notice>}
    {!offline && contacts?.map(contact => <Card key={contact.id}>
      <Heading>{contact.label}</Heading>
      {!!contact.availability && <Copy>{contact.availability}</Copy>}
      <Button title={`WhatsApp ${contact.label}`} onPress={() => { void open(contact, true); }} />
      <Button title={`Telepon ${contact.label}`} secondary onPress={() => { void open(contact, false); }} />
    </Card>)}
    <Button title="Muat ulang kontak" secondary disabled={offline} onPress={() => { setError(''); setContacts(null); setReload(n => n + 1); }} />
  </Frame>;
}

const kinds = { IGD: 'Kunjungan IGD', RAWAT_INAP: 'Rawat Inap', TINDAKAN_ULANG: 'Tindakan Ulang' };
type Kind = keyof typeof kinds;
type Input = { kind: Kind; date_wib: string; place: string; reason: string };
type Receipt = Input & { submission_id: string; received_at: string; verification: string };
type Page = { synthetic_uat?: boolean; research_final?: boolean; data: Receipt[]; meta: { last_page: number } };

function localDate(value: string): Date {
  const [year, month, day] = value.split('-').map(Number);
  return new Date(year, month - 1, day, 12);
}

function displayDate(value: string): string {
  return localDate(value).toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' });
}

export function IncidentReports() {
  const { api, offline, profile } = usePatient();
  const [kind, setKind] = useState<Kind | null>(null);
  const [date, setDate] = useState('');
  const [place, setPlace] = useState('');
  const [reason, setReason] = useState('');
  const [page, setPage] = useState(1);
  const [history, setHistory] = useState<Page | null>(null);
  const [historyError, setHistoryError] = useState('');
  const [error, setError] = useState('');
  const [receipt, setReceipt] = useState<Receipt | null>(null);
  const [pending, setPending] = useState<(Input & { submission_id: string }) | null>(null);
  const [busy, setBusy] = useState(false);
  const [reload, setReload] = useState(0);
  const lock = useRef(false);
  const mounted = useRef(true);
  useEffect(() => {
    mounted.current = true;
    return () => { mounted.current = false; };
  }, []);
  useEffect(() => {
    let active = true;
    void api<Page>(communicationPath + `/incidents?page=${page}`).then(result => {
      if (!matchesResearchProfile(result)) throw new Error('Unexpected profile');
      if (active) { setHistory(result); setHistoryError(''); }
    }).catch(() => { if (active) setHistoryError('Riwayat laporan belum dapat dimuat.'); });
    return () => { active = false; };
  }, [api, page, reload]);

  const today = new Date(Date.now() + 7 * 3600000).toISOString().slice(0, 10);
  const minimum = kind === 'RAWAT_INAP' ? profile?.tanggal_pulang?.slice(0, 10) : undefined;
  const canChoose = !!kind && Platform.OS === 'android' && (kind !== 'RAWAT_INAP' || (!!minimum && minimum <= today));
  const dateAllowed = date <= today && (kind !== 'RAWAT_INAP' || (!!minimum && date >= minimum));
  const valid = !!kind && /^\d{4}-\d{2}-\d{2}$/.test(date) && dateAllowed && !!place.trim() && !!reason.trim();
  function chooseDate() {
    if (!canChoose) return;
    let dismissed = false;
    DateTimePickerAndroid.open({
      value: localDate(date && dateAllowed ? date : today), mode: 'date',
      minimumDate: minimum ? localDate(minimum) : undefined, maximumDate: localDate(today),
      onDismiss: () => { dismissed = true; },
      onValueChange: (_event, value) => {
        if (dismissed || !value || !Number.isFinite(value.getTime())) return;
        const selected = [value.getFullYear(), value.getMonth() + 1, value.getDate()].map((part, i) =>
          String(part).padStart(i === 0 ? 4 : 2, '0')).join('-');
        if ((!minimum || selected >= minimum) && selected <= today) setDate(selected);
      },
    });
  }
  async function send() {
    if (lock.current || offline || !kind || !valid) return;
    lock.current = true; setBusy(true); setError('');
    try {
      const crypto = require('expo-crypto') as typeof import('expo-crypto');
      const body = pending ?? { submission_id: crypto.randomUUID(), kind, date_wib: date, place: place.trim(), reason: reason.trim() };
      setPending(body);
      const result = await api<{ synthetic_uat?: boolean; research_final?: boolean; replayed: boolean; data: Receipt }>(communicationPath + '/incidents', body);
      if (!matchesResearchProfile(result) || typeof result.replayed !== 'boolean' ||
        !Number.isFinite(Date.parse(result.data?.received_at)) ||
        !Object.entries(body).every(([key, value]) => result.data[key as keyof Receipt] === value)) {
        throw new Error('Unverified receipt');
      }
      if (mounted.current) {
        setReceipt(result.data); setPending(null); setKind(null); setDate(''); setPlace(''); setReason('');
        setPage(1); setReload(n => n + 1);
      }
    } catch (failure) {
      if (mounted.current) {
        if (failure instanceof ApiError && failure.status === 422) {
          setPending(null);
          setError('Periksa jenis kejadian, tanggal WIB, tempat, dan alasan.');
        } else setError('Laporan belum terkonfirmasi. Periksa riwayat atau coba kirim ulang isian yang sama.');
      }
    } finally {
      lock.current = false;
      if (mounted.current) setBusy(false);
    }
  }
  return <Frame title="Lapor kejadian" help={false}>
    {history && <Card>
      <Heading>Laporan baru</Heading>
      <Copy>Jenis kejadian</Copy>
      {(Object.entries(kinds) as [Kind, string][]).map(([value, label]) => <Button key={value}
        title={kind === value ? `✓ ${label}` : label} secondary={kind !== value} disabled={!!pending || busy}
        onPress={() => { if (kind !== value) setDate(''); setKind(value); }} />)}
      <Button title={date && dateAllowed ? `Tanggal kejadian: ${displayDate(date)}` : 'Pilih Tanggal Kejadian'}
        secondary disabled={!!pending || busy || !canChoose} onPress={chooseDate} />
      {kind === 'RAWAT_INAP' && !minimum && <Notice>Tanggal pulang belum tersedia.</Notice>}
      <Copy>Tempat</Copy>
      <TextInput accessibilityLabel="Tempat" placeholder="Tempat" value={place} onChangeText={setPlace}
        maxLength={120} editable={!pending && !busy} style={styles.input} />
      <Copy>Alasan</Copy>
      <TextInput accessibilityLabel="Alasan" placeholder="Alasan" value={reason} onChangeText={setReason}
        maxLength={320} editable={!pending && !busy} style={styles.input} multiline />
      {error && <Notice>{error}</Notice>}
      <Button title={pending ? 'Kirim ulang laporan yang sama' : 'Kirim laporan'} disabled={!valid || offline || busy} onPress={() => { void send(); }} />
    </Card>}
    {receipt && <Notice>Laporan diterima. Menunggu pemeriksaan.</Notice>}
    <Card>
      <Heading>Riwayat laporan</Heading>
      {historyError ? <Notice>{historyError}</Notice> : !history ? <Copy>Memuat riwayat…</Copy>
        : history.data.length === 0 && <Copy>Belum ada laporan.</Copy>}
      {history?.data.map(row => <Card key={row.submission_id}>
        <Heading>{kinds[row.kind]} · {displayDate(row.date_wib)} WIB</Heading>
        <Copy>{row.place} · {row.reason}</Copy><Copy>Belum diverifikasi</Copy>
      </Card>)}
      <Button title="Muat ulang riwayat" secondary onPress={() => setReload(n => n + 1)} />
      {(history?.meta.last_page ?? 1) > 1 && <>
        <Button title="Halaman sebelumnya" secondary disabled={page <= 1} onPress={() => setPage(n => n - 1)} />
        <Button title="Halaman berikutnya" secondary disabled={page >= history!.meta.last_page} onPress={() => setPage(n => n + 1)} />
      </>}
    </Card>
  </Frame>;
}
