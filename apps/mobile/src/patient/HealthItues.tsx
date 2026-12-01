import { useEffect, useRef, useState } from 'react';
import { usePatient } from './context';
import { Button, Card, Copy, Frame, Heading, Notice } from './ui';

type Instrument = {
  version: string;
  contract_version: string;
  scale: { value: number; label: string }[];
  subscales: { label: string; items: { code: string; statement: string }[] }[];
};
type Answers = Record<string, number>;
type Receipt = { submission_id: string; version: string; answers: Answers; received_at: string };
type Status = {
  can_submit: boolean;
  study_day: number | null;
  reason: 'not_yet_eligible' | 'collection_disabled' | 'closure_pending' | 'submitted' | null;
  instrument: Instrument | null;
  submission_id: string | null;
  submitted: Receipt | null;
  preview: Instrument | null;
};
type Submission = { submission_id: string; version: string; contract_version: string; answers: Answers };

const statusMessages = {
  not_yet_eligible: 'Penilaian tersedia mulai Hari 30 setelah tanggal pulang.',
  collection_disabled: 'Pengumpulan Health-ITUES belum dibuka.',
  closure_pending: 'Jadwal setelah Hari 30 masih menunggu keputusan peneliti.',
  submitted: 'Penilaian telah tersimpan.',
};

function receiptMatches(receipt: Receipt, pending: Submission) {
  return receipt?.submission_id === pending.submission_id && receipt.version === pending.version &&
    typeof receipt.received_at === 'string' && Number.isFinite(Date.parse(receipt.received_at)) &&
    receipt.answers && typeof receipt.answers === 'object' && !Array.isArray(receipt.answers) &&
    Object.keys(receipt.answers).length === Object.keys(pending.answers).length &&
    Object.entries(pending.answers).every(([code, value]) => receipt.answers[code] === value);
}

export function HealthItues() {
  const { api, offline } = usePatient();
  const [status, setStatus] = useState<Status | null>(null);
  const [answers, setAnswers] = useState<Answers>({});
  const [reviewing, setReviewing] = useState(false);
  const [pending, setPending] = useState<Submission | null>(null);
  const [receipt, setReceipt] = useState<Receipt | null>(null);
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(true);
  const [busy, setBusy] = useState(false);
  const [requestRevision, setRequestRevision] = useState(0);
  const lock = useRef(false);
  const mounted = useRef(false);

  useEffect(() => {
    mounted.current = true;
    return () => { mounted.current = false; };
  }, []);
  useEffect(() => {
    let live = true;
    void api<{ data: Status }>('/patient/health-itues/status')
      .then(({ data }) => {
        if (!live) return;
        setStatus(data);
        setError('');
        if (data.submitted) setReceipt(data.submitted);
      })
      .catch(() => { if (live) setError('Status penilaian belum dapat dimuat.'); })
      .finally(() => { if (live) setLoading(false); });
    return () => { live = false; };
  }, [api, requestRevision]);

  const instrument = status?.instrument;
  const versionChanged = !!pending && !!instrument &&
    (pending.version !== instrument.version || pending.contract_version !== instrument.contract_version);
  async function submit() {
    if (lock.current || offline || !status?.submission_id || !instrument || versionChanged) return;
    const body = pending ?? {
      submission_id: status.submission_id, version: instrument.version,
      contract_version: instrument.contract_version, answers,
    };
    lock.current = true;
    setPending(body);
    setBusy(true);
    setError('');
    try {
      const result = await api<{ data: Receipt; replayed: boolean }>('/patient/health-itues/responses', body);
      if (typeof result.replayed !== 'boolean' || !receiptMatches(result.data, body)) throw new Error('Invalid receipt');
      if (mounted.current) setReceipt(result.data);
    } catch {
      if (mounted.current) setError('Penyimpanan belum terkonfirmasi. Periksa status server atau kirim ulang isian yang sama.');
    } finally {
      lock.current = false;
      if (mounted.current) setBusy(false);
    }
  }

  function retryStatus() {
    setLoading(true);
    setRequestRevision(revision => revision + 1);
  }

  return <Frame title="Penilaian aplikasi" step="F10 · FORMULIR AKHIR">
    <Card>
      <Heading>Health-ITUES</Heading>
      {loading && <Copy>Memuat status penilaian…</Copy>}
      {error && <Notice>{error}</Notice>}
      {receipt ? <Copy>Penilaian telah tersimpan · versi {receipt.version}.</Copy>
        : !status?.can_submit ? <>
          {status?.reason && <Copy>{statusMessages[status.reason]}</Copy>}
          {!loading && <Button title="Kirim penilaian · belum tersedia" disabled />}
        </> : <Copy>Semua pernyataan boleh dilewati. Periksa isian sebelum mengirim.</Copy>}
      {!loading && !busy && !receipt && (!status?.can_submit || pending) && <Button title="Periksa status server" secondary onPress={retryStatus} />}
    </Card>
    {status?.can_submit && instrument && !receipt && <>
      {instrument.subscales.map(group => <Card key={group.label}>
        <Heading>{group.label}</Heading>
        {group.items.map(item => <Card key={item.code}>
          <Copy>{item.statement}</Copy>
          {reviewing ? <Copy>{instrument.scale.find(option => option.value === answers[item.code])?.label ?? 'Tidak diisi'}</Copy>
            : <>
              {instrument.scale.map(option => <Button key={option.value}
                title={`${answers[item.code] === option.value ? '✓ ' : ''}${option.label}`}
                secondary={answers[item.code] !== option.value}
                onPress={() => setAnswers(previous => ({ ...previous, [item.code]: option.value }))} />)}
              {answers[item.code] !== undefined && <Button title="Kosongkan jawaban" secondary onPress={() => setAnswers(previous => {
                const next = { ...previous };
                delete next[item.code];
                return next;
              })} />}
            </>}
        </Card>)}
      </Card>)}
      {reviewing ? <Card>
        <Heading>Konfirmasi penilaian</Heading>
        <Copy>{Object.keys(answers).length} dari 20 pernyataan dijawab. Pengiriman menyimpan penilaian ini sebagai respons akhir.</Copy>
        {versionChanged && <Notice>Versi instrumen berubah. Buka ulang formulir untuk mengambil versi terbaru.</Notice>}
        {offline && <Notice>Sambungkan kembali untuk mengirim. Isian belum disimpan di perangkat.</Notice>}
        <Button title={pending ? 'Kirim ulang isian yang sama' : 'Kirim penilaian'} disabled={busy || offline || loading || versionChanged} onPress={() => { void submit(); }} />
        {!pending && <Button title="Ubah jawaban" secondary onPress={() => setReviewing(false)} />}
      </Card> : <Button title="Periksa penilaian" onPress={() => setReviewing(true)} />}
    </>}
    {!status?.can_submit && status?.preview && !receipt && <>
      <Notice>Pratinjau UAT sintetis · versi {status.preview.version}. Tidak ada jawaban yang dikumpulkan.</Notice>
      {status.preview.subscales.map(group => <Card key={group.label}>
        <Heading>{group.label}</Heading>
        {group.items.map(item => <Copy key={item.code}>{item.code} · {item.statement}</Copy>)}
      </Card>)}
    </>}
  </Frame>;
}
