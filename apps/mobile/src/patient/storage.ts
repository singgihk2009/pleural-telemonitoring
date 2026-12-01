import * as SecureStore from 'expo-secure-store';
import type { Session } from './api';
const key = () => process.env.EXPO_PUBLIC_RESEARCH_PILOT === 'true'
  ? 'telenapas.research.patient.session.v1'
  : 'telenapas.patient.session.v1';
export const vault = {
  async read(): Promise<Session | null> {
    const raw = await SecureStore.getItemAsync(key());
    if (!raw) return null;
    const data = JSON.parse(raw) as Session;
    if (typeof data.token !== 'string' || !data.token || !Number.isFinite(Date.parse(data.expires)))
      throw new Error('Invalid session');
    return data;
  },
  save: (session: Session) =>
    SecureStore.setItemAsync(key(), JSON.stringify(session), {
      keychainAccessible: SecureStore.WHEN_UNLOCKED_THIS_DEVICE_ONLY,
    }),
  clear: () => SecureStore.deleteItemAsync(key()),
};
