import { Modal, Pressable, ScrollView, StyleSheet, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { router } from 'expo-router';
import type { ClinicalResult } from './assessment';
import { emergency } from './nativeActions';
import { Copy, HelpBar } from './ui';

export function F4Result({ result, onDone }: { result: ClinicalResult; onDone(): void }) {
  const final = process.env.EXPO_PUBLIC_RESEARCH_FINAL === 'true';
  const red = result.level === 'MERAH';
  const yellow = result.level === 'KUNING';
  const tint = red ? '#B7272D' : yellow ? '#F0AE00' : '#18794B';
  const ink = yellow ? '#142137' : '#FFFFFF';
  const content = <SafeAreaView style={[local.screen, red && { backgroundColor: tint }]}>
    <View style={[local.header, { backgroundColor: tint }]}>
      <Copy accessibilityRole="header" style={[local.title, { color: ink }]}>{red ? 'PERHATIAN' : 'Terkirim'}</Copy>
    </View>
    <ScrollView contentContainerStyle={local.content}>
      {!final && <Copy style={[local.badge, red && local.white]}>SIMULASI UAT</Copy>}
      {red ? <>
        <Copy accessibilityRole="header" style={[local.emergency, local.white]}>SEGERA KE IGD</Copy>
        <Copy style={[local.text, local.white]}>atau telepon 119</Copy>
        <Pressable accessibilityRole="button" onPress={() => { void emergency(); }} style={[local.action, local.dial]}>
          <Copy style={[local.title, { color: tint }]}>TELEPON 119</Copy>
        </Pressable>
        <Pressable accessibilityRole="button" onPress={() => router.replace('/contact')} style={[local.action, local.outlined]}>
          <Copy style={[local.title, local.white]}>Hubungi perawat</Copy>
        </Pressable>
        <Pressable accessibilityRole="button" onPress={onDone} style={local.action}>
          <Copy style={[local.title, local.white]}>{final ? 'Tutup' : 'Tutup simulasi'}</Copy>
        </Pressable>
      </> : <>
        <View style={[local.icon, { backgroundColor: tint }]}>
          <Copy style={[local.iconText, { color: ink }]}>{yellow ? '!' : '✓'}</Copy>
        </View>
        <Copy accessibilityRole="header" style={local.message}>{yellow ? 'Perawat akan menghubungi Anda.' : 'Isian harian Anda tersimpan.'}</Copy>
        <Copy style={local.text}>{yellow
          ? 'Mohon jaga ponsel tetap aktif. Bila perawat menjadwalkan, aplikasi mengingatkan Anda mengisi ulang 4 jam kemudian.'
          : final ? 'Hasil hanya mencerminkan nilai sesak yang Anda masukkan.' : 'Hasil simulasi hanya mencerminkan nilai sesak yang Anda masukkan.'}</Copy>
        <Pressable accessibilityRole="button" onPress={onDone} style={[local.action, { backgroundColor: tint }]}>
          <Copy style={[local.title, { color: ink }]}>Selesai</Copy>
        </Pressable>
      </>}
    </ScrollView>
    {!red && <HelpBar />}
  </SafeAreaView>;

  return red ? <Modal visible animationType="none" onRequestClose={() => {}}>{content}</Modal> : content;
}

const local = StyleSheet.create({
  screen: { flex: 1, backgroundColor: '#FFFFFF' },
  content: { flexGrow: 1, padding: 24, gap: 18, alignItems: 'stretch' },
  header: { padding: 12 },
  title: { textAlign: 'center', fontWeight: '800' },
  badge: { textAlign: 'center', fontWeight: '700', color: '#334866' },
  icon: { alignSelf: 'center', width: 76, height: 76, borderRadius: 38, justifyContent: 'center' },
  iconText: { textAlign: 'center', fontSize: 38, lineHeight: 48 },
  message: { textAlign: 'center', fontSize: 22, lineHeight: 30, fontWeight: '800' },
  text: { textAlign: 'center' },
  emergency: { textAlign: 'center', fontSize: 35, lineHeight: 44, fontWeight: '900' },
  action: { minHeight: 52, padding: 14, justifyContent: 'center', borderRadius: 8 },
  dial: { backgroundColor: '#FFFFFF' },
  outlined: { borderWidth: 1, borderColor: '#FFFFFF' },
  white: { color: '#FFFFFF' },
});
