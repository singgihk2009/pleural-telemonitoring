import { DateTimePickerAndroid } from '@react-native-community/datetimepicker';
import { useEffect, useRef, useState } from 'react';
import { Linking, Platform, TextInput } from 'react-native';
import { ApiError } from './api';
import { usePatient } from './context';
import { Button, Card, Copy, Frame, Heading, Notice } from './ui';
import { styles } from './theme';

export const communicationPath = '/patient/synthetic-communication';
type Contact = { role: string; label: string; phone: string };

export function ContactDirectory() {
  const { api } = usePatient();
  const [contacts, setContacts] = useState<Contact[] | null>(null);
  const [error, setError] = useState('');
  const [actionError, setActionError] = useState('');
  const [reload, setReload] = useState(0);
  useEffect(() => {
    let active = true;
    void api<{ synthetic_uat: boolean; data: Contact[] }>(communicationPath + '/contacts')
      .then(result => {
        if (!result.synthetic_uat) throw new Error('Unexpected profile');
        if (active) setContacts(result.data.filter(contact => /^\+[1-9][0-9]{7,14}$/.test(contact.phone)));
      }).catch(() => { if (active) setError('Direktori kontak UAT belum dapat dimuat.'); });
    return () => { active = false; };
  }, [api, reload]);
  async function open(contact: Contact, whatsapp: boolean) {
    setActionError('');
    try {
      await Linking.openURL(whatsapp ? `whatsapp://send?phone=${contact.phone.slice(1)}` : `tel:${contact.phone}`);
    } catch {
      setActionError(whatsapp ? 'WhatsApp tidak dapat dibuka. Gunakan tombol Telepon sebagai alternatif.'
        : 'Aplikasi telepon tidak dapat dibuka pada perangkat ini.');
    }
  }
  return <Frame title="Kontak penelitian" step="UAT SINTETIS" help={false}>
    <Copy>Pilih aplikasi untuk menghubungi kontak. WhatsApp dibuka tanpa teks siap kirim.</Copy>
    {error ? <Notice>{error}</Notice> : !contacts ? <Copy>Memuat kontak…</Copy> : contacts.length === 0 && <Copy>Kontak UAT belum dikonfigurasi.</Copy>}
    {actionError && <Notice>{actionError}</Notice>}
    {contacts?.map(contact => <Card key={contact.role}>
      <Heading>{contact.label}</Heading>
      <Button title={`WhatsApp ${contact.label}`} onPress={() => { void open(contact, true); }} />
      <Button title={`Telepon ${contact.label}`} secondary onPress={() => { void open(contact, false); }} />
    </Card>)}
    <Button title="Muat ulang kontak" secondary onPress={() => { setError(''); setContacts(null); setReload(n => n + 1); }} />
  </Frame>;
}

const kinds = { IGD: 'Kunjungan IGD', RAWAT_INAP: 'Rawat inap', TINDAKAN_ULANG: 'Tindakan ulang' };
type Kind = keyof typeof kinds;
type Input = { kind: Kind; date_wib: string; place: string; reason: string };
type Receipt = Input & { submission_id: string; received_at: string; verification: string };
type Page = { synthetic_uat: boolean; data: Receipt[]; meta: { last_page: number } };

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
      if (!result.synthetic_uat) throw new Error('Unexpected profile');
      if (active) { setHistory(result); setHistoryError(''); }
    }).catch(() => { if (active) setHistoryError('Riwayat laporan belum dapat dimuat.'); });
    return () => { active = false; };
  }, [api, page, reload]);

  const today = new Date(Date.now() + 7 * 3600000).toISOString().slice(0, 10);
  const discharge = profile?.tanggal_pulang?.slice(0, 10);
  const dateAllowed = date <= today && (kind !== 'RAWAT_INAP' || (!!discharge && date >= discharge));
  const valid = !!kind && /^\d{4}-\d{2}-\d{2}$/.test(date) && dateAllowed && !!place.trim() && !!reason.trim();
  function chooseDate() {
    if (Platform.OS !== 'android' || !discharge || discharge > today) return;
    DateTimePickerAndroid.open({
      value: localDate(date && dateAllowed ? date : today), mode: 'date',
      minimumDate: localDate(discharge), maximumDate: localDate(today),
      onValueChange: (_event, value) => {
        const selected = [value.getFullYear(), value.getMonth() + 1, value.getDate()].map((part, i) =>
          String(part).padStart(i === 0 ? 4 : 2, '0')).join('-');
        if (selected >= discharge && selected <= today) setDate(selected);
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
      const result = await api<{ synthetic_uat: boolean; replayed: boolean; data: Receipt }>(communicationPath + '/incidents', body);
      if (result.synthetic_uat !== true || typeof result.replayed !== 'boolean' ||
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
  return <Frame title="Lapor kejadian" step="UAT SINTETIS" help={false}>
    <Notice>Gunakan kejadian fiktif. Hindari nama, kontak, dan nomor rekam medis.</Notice>
    {history && <Card>
      <Heading>Laporan baru</Heading>
      {(Object.entries(kinds) as [Kind, string][]).map(([value, label]) => <Button key={value}
        title={kind === value ? `✓ ${label}` : label} secondary={kind !== value} disabled={!!pending || busy}
        onPress={() => { if (kind !== value) setDate(''); setKind(value); }} />)}
      {kind === 'RAWAT_INAP' ? <>
        <Button title={date && dateAllowed ? `Tanggal rawat inap kembali: ${displayDate(date)}` : 'Pilih tanggal rawat inap kembali (WIB)'}
          secondary disabled={!!pending || busy || !discharge || discharge > today || Platform.OS !== 'android'} onPress={chooseDate} />
        {!discharge && <Notice>Tanggal pulang belum tersedia.</Notice>}
      </> : <TextInput accessibilityLabel="Tanggal WIB" placeholder="Tanggal WIB (YYYY-MM-DD)" autoCapitalize="none"
        value={date} onChangeText={setDate} maxLength={10} editable={!pending && !busy} style={styles.input} />}
      <TextInput accessibilityLabel="Tempat" placeholder="Tempat" value={place} onChangeText={setPlace}
        maxLength={120} editable={!pending && !busy} style={styles.input} />
      <TextInput accessibilityLabel="Alasan" placeholder="Alasan" value={reason} onChangeText={setReason}
        maxLength={320} editable={!pending && !busy} style={styles.input} multiline />
      {error && <Notice>{error}</Notice>}
      <Button title={pending ? 'Kirim ulang laporan yang sama' : 'Kirim laporan'} disabled={!valid || offline || busy} onPress={() => { void send(); }} />
    </Card>}
    {receipt && <Notice>Laporan diterima · {receipt.verification.replaceAll('_', ' ')}</Notice>}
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
