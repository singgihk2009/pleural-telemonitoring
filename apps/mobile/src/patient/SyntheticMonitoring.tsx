import { matchesResearchProfile } from './api';
import { useEffect, useRef, useState } from 'react';
import { usePatient } from './context';
import { VasControl } from './VasControl';
import { Button, Card, Copy, Frame, Heading, Notice } from './ui';

type Finding = { level: string; vas: number | null; delta: number | null; rule_version: string };
type Repeat = { id: string; due_at: string; ready: boolean };
type Receipt = Finding & { kind: string; case_id: string; submission_id: string };
type Status = { latest: Finding | null; repeat: Repeat | null; reassessment: Receipt | null };

export function SyntheticMonitoring({ repeat = false }: { repeat?: boolean }) {
  const { api, offline } = usePatient();
  const [status, setStatus] = useState<Status | null>(null);
  const [reload, setReload] = useState(0);
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(true);
  const [vas, setVas] = useState<number | null>(null);
  const [receipt, setReceipt] = useState<Receipt | null>(null);
  const [pending, setPending] = useState<{ id: string; vas: number } | null>(null);
  const lock = useRef(false);
  const [busy, setBusy] = useState(false);
  const live = useRef(true);
  useEffect(() => {
    live.current = true;
    return () => { live.current = false; };
  }, []);
  useEffect(() => {
    let active = true;
    void api<{ synthetic_uat?: boolean; research_final?: boolean; data: Status }>('/patient/synthetic-monitoring').then(response => {
      if (!matchesResearchProfile(response)) throw new Error('Unexpected monitoring profile');
      if (active) { setStatus(response.data); setError(''); }
    }).catch(() => {
      if (active) setError('Hasil pemantauan belum dapat dimuat.');
    }).finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, [api, reload]);

  async function submit() {
    if (lock.current || offline || vas === null || (!pending && !status?.repeat?.ready)) return;
    const body = pending ?? { id: status!.repeat!.id, vas };
    lock.current = true;
    setBusy(true);
    setPending(body);
    setError('');
    try {
      const result = await api<{ synthetic_uat?: boolean; research_final?: boolean; data: Receipt; replayed: boolean }>(
        `/patient/synthetic-monitoring/${body.id}/repeat`, { submission_id: body.id, vas: body.vas });
      if (!matchesResearchProfile(result) || typeof result.replayed !== 'boolean' || result.data.kind !== 'ULANG'
        || result.data.case_id !== body.id || result.data.submission_id !== body.id || result.data.vas !== body.vas) {
        throw new Error('Invalid UAT receipt');
      }
      if (live.current) setReceipt(result.data);
    } catch {
      if (live.current) setError('Tanda terima belum terverifikasi. Coba ulangi isian yang sama.');
    } finally {
      lock.current = false;
      if (live.current) setBusy(false);
    }
  }
  const finding = repeat ? receipt ?? (!status?.repeat ? status?.reassessment : null) : status?.latest;
  return <Frame title={repeat ? 'Isi Ulang Skala Sesak' : 'Hasil Pemantauan'} help={false}>
    {process.env.EXPO_PUBLIC_RESEARCH_FINAL !== 'true' && <Notice>Simulasi pengujian. Hasil ini tidak digunakan untuk keputusan perawatan.</Notice>}
    {loading && <Copy>Memuat hasil pemantauan…</Copy>}
    {error && <Notice>{error}</Notice>}
    {finding && <Card>
      <Heading>{finding.level.replaceAll('_', ' ')}</Heading>
      <Copy>VAS {finding.vas ?? '—'} mm · Delta {finding.delta ?? '—'} mm</Copy>
      <Copy>Versi aturan {finding.rule_version}</Copy>
    </Card>}
    {!repeat && status && !finding && <Copy>Belum ada hasil dari isian harian.</Copy>}
    {repeat && status && !status.repeat && !finding && <Copy>Belum ada jadwal VAS ulang.</Copy>}
    {repeat && !receipt && status?.repeat && <Card>
      <Copy>Jadwal {new Date(status.repeat.due_at).toLocaleString('id-ID', { timeZone: 'Asia/Jakarta' })} WIB</Copy>
      {status.repeat.ready ? <>
        {!pending && <VasControl value={vas} onChange={setVas} />}
        {pending && <Copy>VAS ulang {pending.vas} mm</Copy>}
        <Button title={pending ? 'Kirim ulang VAS yang sama' : 'Kirim VAS ulang'} disabled={vas === null || busy || offline} onPress={() => { void submit(); }} />
      </> : <Copy>Pengisian tersedia setelah jadwal ini.</Copy>}
    </Card>}
    {!busy && !loading && <Button title="Muat ulang status" secondary onPress={() => {
      setLoading(true);
      setReload(n => n + 1);
    }} />}
  </Frame>;
}
