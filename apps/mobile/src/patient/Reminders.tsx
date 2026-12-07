import { createContext, useContext, useEffect, useRef, useState, type PropsWithChildren } from 'react';
import { AppState, Platform } from 'react-native';
import { router, usePathname } from 'expo-router';
import { ApiError, matchesResearchProfile } from './api';
import { usePatient } from './context';
import { communicationPath } from './SyntheticCommunication';
import { exclusive } from './offline/core';
import { Button, Card, Copy, Frame, Heading, Notice } from './ui';

const source = 'telenapas-synthetic-uat';
const routes = { DAILY: '/daily', VAS_REPEAT: '/repeat', HEALTH_ITUES: '/final' } as const;
const labels = { DAILY: 'Asesmen harian', VAS_REPEAT: 'VAS ulang', HEALTH_ITUES: 'Penilaian akhir Health-ITUES' };
type Kind = keyof typeof labels;
type Plan = { id: string; kind: Kind; due_at: string };
type Inbox = { synthetic_uat?: boolean; research_final?: boolean; data: (Plan & { read_at: string | null; delivery_status: string })[];
  schedule: Plan[]; meta: { last_page: number } };
const reminder = createContext<{ enable(): Promise<void>; refresh(): void; state: string } | null>(null);
const isKind = (kind: unknown): kind is Kind => typeof kind === 'string' && Object.hasOwn(routes, kind);
type NativeNotifications = typeof import('expo-notifications');
const native = () => require('expo-notifications') as NativeNotifications;
const channel = (notifications: NativeNotifications) => notifications.setNotificationChannelAsync(source, {
  name: process.env.EXPO_PUBLIC_RESEARCH_FINAL === 'true' ? 'Pengingat TeleNapas' : 'Pengingat TeleNapas UAT', importance: notifications.AndroidImportance.DEFAULT,
  lockscreenVisibility: notifications.AndroidNotificationVisibility.PRIVATE,
});

export async function reconcileLocal(notifications: NativeNotifications, plan: Plan[], active: () => boolean) {
  const pending = await notifications.getAllScheduledNotificationsAsync();
  const ours = pending.filter(item => item.content.data?.source === source);
  const future = plan.filter(item => isKind(item.kind) && /^[a-f0-9]{64}$/.test(item.id) && Date.parse(item.due_at) > Date.now());
  const keys = new Set(future.map(item => item.id));
  for (const item of ours) {
    if (!active()) return;
    if (!keys.has(item.identifier)) await notifications.cancelScheduledNotificationAsync(item.identifier);
  }
  const scheduled = new Set(ours.map(item => item.identifier));
  for (const item of future) {
    if (!active()) return;
    if (scheduled.has(item.id)) continue;
    await notifications.scheduleNotificationAsync({
      identifier: item.id,
      content: { title: process.env.EXPO_PUBLIC_RESEARCH_FINAL === 'true' ? 'TeleNapas' : 'TeleNapas · UAT', body: 'Buka aplikasi untuk melihat pengingat.',
        data: { source, kind: item.kind }, sound: false },
      trigger: { type: notifications.SchedulableTriggerInputTypes.DATE, date: new Date(item.due_at), channelId: source },
    });
    scheduled.add(item.id);
  }
}

export function ReminderRuntime({ children }: PropsWithChildren) {
  const { api, session, acknowledged, offline, ready } = usePatient();
  const token = session?.token;
  const path = usePathname();
  const [state, setState] = useState('Pengingat perangkat belum diaktifkan.');
  const [refresh, setRefresh] = useState(0);
  const owner = useRef<string | undefined>(undefined);
  const current = useRef(token);
  const tapped = useRef('');
  useEffect(() => { current.current = token; }, [token]);

  useEffect(() => {
    if ((!process.env.EXPO_PUBLIC_SYNTHETIC_UAT && process.env.EXPO_PUBLIC_RESEARCH_FINAL !== 'true') || Platform.OS !== 'android' || !ready) return;
    const switched = owner.current !== undefined && owner.current !== token;
    const clear = !token || switched;
    owner.current = token;
    if (!clear) return;
    void exclusive(source, async () => {
      const notifications = native();
      await reconcileLocal(notifications, [], () => true);
    }).catch(() => setState('Pengingat lama tidak dapat diperiksa pada perangkat.'));
  }, [ready, token]);

  useEffect(() => {
    if ((!process.env.EXPO_PUBLIC_SYNTHETIC_UAT && process.env.EXPO_PUBLIC_RESEARCH_FINAL !== 'true') || Platform.OS !== 'android' || !token || !acknowledged) return;
    let active = true;
    let subscription: ReturnType<NativeNotifications['addNotificationResponseReceivedListener']> | null = null;
    const appState = AppState.addEventListener('change', status => {
      if (status === 'active') setRefresh(n => n + 1);
    });
    try {
      const notifications = native();
      const open = (response: Awaited<ReturnType<NativeNotifications['getLastNotificationResponseAsync']>>) => {
        if (!active || !response || response.actionIdentifier !== notifications.DEFAULT_ACTION_IDENTIFIER) return;
        const { identifier, content } = response.notification.request;
        const kind = content.data?.kind;
        if (content.data?.source === source && isKind(kind) && tapped.current !== identifier) {
          tapped.current = identifier;
          void notifications.clearLastNotificationResponseAsync().catch(() => {});
          router.push(routes[kind]);
          if (/^[a-f0-9]{64}$/.test(identifier)) {
            void api<Inbox>(communicationPath + '/inbox', {}).then(() => {
              if (active && current.current === token) return api(communicationPath + `/inbox/${identifier}/read`, {});
            }).catch(() => {});
          }
        }
      };
      subscription = notifications.addNotificationResponseReceivedListener(open);
      void notifications.getLastNotificationResponseAsync().then(open).catch(() => {});
    } catch {
      // The inbox remains available on binaries without the native notification module.
    }
    return () => { active = false; subscription?.remove(); appState.remove(); };
  }, [api, token, acknowledged]);

  useEffect(() => {
    if ((!process.env.EXPO_PUBLIC_SYNTHETIC_UAT && process.env.EXPO_PUBLIC_RESEARCH_FINAL !== 'true') || Platform.OS !== 'android' || !token || !acknowledged || offline) return;
    let active = true;
    void exclusive(source, async () => {
      if (!active) return;
      const notifications = native();
      await channel(notifications);
      const permission = await notifications.getPermissionsAsync();
      if (!permission.granted) {
        if (active) setState('Izin notifikasi perangkat belum diberikan. Kotak masuk tetap tersedia.');
        return;
      }
      const result = await api<Inbox>(communicationPath + '/inbox', {});
      if (!matchesResearchProfile(result)) throw new Error('Unexpected profile');
      await reconcileLocal(notifications, result.schedule, () => active && current.current === token);
      if (active) setState(result.schedule.length
        ? 'Pengingat diminta. Periksa pengaturan pemberitahuan ponsel.'
        : 'Belum ada pengingat mendatang yang dapat dijadwalkan.');
    }).catch((failure: unknown) => {
      if (!active) return;
      setState('Pengingat di ponsel belum dapat diperbarui. Coba lagi.');
      if (failure instanceof ApiError && [401, 403, 404].includes(failure.status)) {
        void exclusive(source, () => reconcileLocal(native(), [], () => active && current.current === token)).catch(() => {});
      }
    });
    return () => { active = false; };
  }, [api, token, acknowledged, offline, path, refresh]);

  async function enable() {
    try {
      if ((!process.env.EXPO_PUBLIC_SYNTHETIC_UAT && process.env.EXPO_PUBLIC_RESEARCH_FINAL !== 'true') || Platform.OS !== 'android') throw new Error('Unavailable profile');
      const notifications = native();
      await channel(notifications);
      const permission = await notifications.requestPermissionsAsync();
      if (!permission.granted) {
        setState('Izin ditolak. Buka pengaturan Android untuk mengubah izin; kotak masuk tetap tersedia.');
        return;
      }
      setRefresh(n => n + 1);
    } catch {
      setState('Pengingat perangkat tidak tersedia. Hubungi tim penelitian.');
    }
  }

  return <reminder.Provider value={{ enable, refresh: () => setRefresh(n => n + 1), state }}>{children}</reminder.Provider>;
}

export function NotificationInbox() {
  const { api } = usePatient();
  const local = useContext(reminder);
  const [data, setData] = useState<Inbox | null>(null);
  const [error, setError] = useState('');
  const [reload, setReload] = useState(0);
  const [page, setPage] = useState(1);
  const [busy, setBusy] = useState(false);
  useEffect(() => {
    let active = true;
    void api<Inbox>(communicationPath + `/inbox?page=${page}`, {}).then(result => {
      if (!matchesResearchProfile(result)) throw new Error('Unexpected profile');
      if (active) { setData(result); setError(''); }
    }).catch(() => { if (active) setError('Kotak masuk belum dapat dimuat.'); });
    return () => { active = false; };
  }, [api, page, reload]);
  async function open(item: Inbox['data'][number]) {
    if (busy || !isKind(item.kind)) return;
    setBusy(true);
    try {
      if (!item.read_at) {
        const saved = await api<{ synthetic_uat?: boolean; research_final?: boolean; data: { id: string; read_at: string } }>(
          communicationPath + `/inbox/${encodeURIComponent(item.id)}/read`, {});
        if (!matchesResearchProfile(saved) || saved.data?.id !== item.id || !Number.isFinite(Date.parse(saved.data.read_at))) {
          throw new Error('Unverified read receipt');
        }
        setData(current => current ? { ...current, data: current.data.map(row => row.id === item.id
          ? { ...row, read_at: saved.data.read_at } : row) } : current);
      }
      if (item.kind === 'DAILY' && Date.parse(item.due_at) + 86400000 < Date.now()) {
        router.push('/history');
      } else router.push(routes[item.kind]);
    } catch {
      setError('Status baca belum tersimpan. Coba buka pengingat kembali.');
    } finally { setBusy(false); }
  }

  return <Frame title="Kotak masuk pengingat" help={false}>
    <Notice>{process.env.EXPO_PUBLIC_RESEARCH_FINAL === 'true' ? 'Pengingat tersedia di sini.' : 'Pengingat uji tersedia di sini. Pemberitahuan di luar aplikasi belum dipastikan.'}</Notice>
    {local && <Card>
      <Copy>{local.state}</Copy>
      <Button title="Izinkan pengingat perangkat" onPress={() => { void local.enable(); }} />
    </Card>}
    {error && <Notice>{error}</Notice>}
    {!error && !data && <Copy>Memuat kotak masuk…</Copy>}
    {data?.data.length === 0 && <Copy>Belum ada pengingat yang sudah jatuh tempo.</Copy>}
    {data?.data.filter(item => isKind(item.kind)).map(item => <Card key={item.id}>
      <Heading>{labels[item.kind]}</Heading>
      <Copy>{item.read_at ? 'Dibaca' : 'Belum dibaca'} · Tersedia di aplikasi</Copy>
      <Copy>{new Date(item.due_at).toLocaleString('id-ID', { timeZone: 'Asia/Jakarta' })} WIB</Copy>
      <Button title={`Buka ${labels[item.kind]}`} disabled={busy} onPress={() => { void open(item); }} />
    </Card>)}
    <Button title="Muat ulang pengingat" secondary onPress={() => { setReload(n => n + 1); local?.refresh(); }} />
    {(data?.meta.last_page ?? 1) > 1 && <>
      <Button title="Halaman sebelumnya" secondary disabled={page <= 1} onPress={() => setPage(n => n - 1)} />
      <Button title="Halaman berikutnya" secondary disabled={page >= data!.meta.last_page} onPress={() => setPage(n => n + 1)} />
    </>}
  </Frame>;
}
