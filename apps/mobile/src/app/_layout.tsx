import { Stack } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import { ReminderRuntime } from '../patient/Reminders';
import { OfflineProvider } from '../patient/offline/Provider';
import { PatientProvider } from '../patient/session';

export default function RootLayout() {
  return (
    <SafeAreaProvider>
      <PatientProvider>
        <OfflineProvider>
        <ReminderRuntime>
        <StatusBar style="dark" />
        <Stack screenOptions={{ headerShown: false, animation: 'slide_from_right' }} />
        </ReminderRuntime>
        </OfflineProvider>
      </PatientProvider>
    </SafeAreaProvider>
  );
}
