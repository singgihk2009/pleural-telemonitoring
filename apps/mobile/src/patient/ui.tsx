import {
  useWindowDimensions,
  Image,
  Pressable,
  ScrollView,
  Text,
  View,
  type TextProps,
  type ViewStyle,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { router } from 'expo-router';
import type { PropsWithChildren } from 'react';
import { usePatient } from './context';
import { colors, styles } from './theme';
import { emergency } from './nativeActions';

export function LoginLogo() {
  return <Image source={require('../../assets/brand-lockup.png')} resizeMode="contain"
    accessible accessibilityLabel="Logo TeleNapas" style={styles.loginLogo} />;
}

export function Copy({ style, ...props }: TextProps) {
  return <Text {...props} allowFontScaling style={[styles.copy, style]} />;
}
export function Heading({ children }: PropsWithChildren) {
  return (
    <Copy accessibilityRole="header" style={styles.heading}>
      {children}
    </Copy>
  );
}
export function Card({ children, style }: PropsWithChildren<{ style?: ViewStyle }>) {
  return <View style={[styles.card, style]}>{children}</View>;
}
export function Button({
  title,
  onPress,
  disabled,
  secondary,
  danger,
  solidBlue,
  testID,
}: {
  title: string;
  onPress?: () => void;
  disabled?: boolean;
  secondary?: boolean;
  danger?: boolean;
  solidBlue?: boolean;
  testID?: string;
}) {
  return (
    <Pressable
      testID={testID}
      accessibilityRole="button"
      accessibilityLabel={title}
      accessibilityState={{ disabled: !!disabled }}
      disabled={disabled}
      onPress={onPress}
      style={({ pressed }) => [
        styles.button,
        secondary && styles.secondary,
        solidBlue && { backgroundColor: '#1565C0' },
        danger && styles.danger,
        disabled && styles.disabled,
        pressed && { opacity: 0.75 },
      ]}
    >
      <Copy
        style={[
          styles.buttonLabel,
          secondary && { color: colors.blue },
          solidBlue && { color: 'white', fontWeight: '700' },
          disabled && { color: '#4A586A' },
        ]}
      >
        {title}
      </Copy>
    </Pressable>
  );
}
export function Notice({ children }: PropsWithChildren) {
  return (
    <View style={styles.notice}>
      <Copy accessibilityLiveRegion="polite">{children}</Copy>
    </View>
  );
}
export function HelpBar() {
  return (
    <View style={styles.help}>
      <View style={styles.helpItem}>
        <Button title="Hubungi perawat" secondary onPress={() => router.push('/contact')} />
      </View>
      <View style={styles.helpItem}>
        <Button
          title="Darurat 119"
          danger
          onPress={() => {
            void emergency();
          }}
        />
      </View>
    </View>
  );
}
export function Frame({
  title,
  step,
  back = true,
  help = true,
  onBack,
  children,
}: PropsWithChildren<{ title: string; step?: string; back?: boolean; help?: boolean; onBack?: () => void }>) {
  const patient = usePatient();
  const compact = useWindowDimensions().fontScale > 1.3;
  return (
    <SafeAreaView style={styles.safe} edges={['top', 'bottom']}>
      <View style={[styles.top, { paddingVertical: 12 }]}>
        <View style={styles.wordmark}>
          <Image source={require('../../assets/brand-emblem.png')} resizeMode="contain"
            accessible={false} style={styles.mark} />
          <View style={{ flex: 1 }}>
            <Copy style={styles.brand}>TeleNapas</Copy>
            {process.env.EXPO_PUBLIC_SYNTHETIC_UAT && <Copy style={{ color: 'white', fontSize: 13 }}>UAT SINTETIS</Copy>}
          </View>
        </View>
      </View>
      <View style={[styles.titleRow, compact && { paddingTop: 16, paddingBottom: 12 }]}>
        {back && (
          <Pressable
            accessibilityRole="button"
            accessibilityLabel="Kembali"
            onPress={onBack ?? (() => (router.canGoBack() ? router.back() : router.replace('/')))}
            style={styles.back}
          >
            <Copy style={{ color: colors.blue, fontSize: 28 }}>‹</Copy>
          </Pressable>
        )}
        <View style={{ flex: 1 }}>
          {step && !compact && <Copy style={styles.eyebrow}>{step.replace(/^F\d+ · /, '')}</Copy>}
          <Heading>{title}</Heading>
        </View>
      </View>
      <ScrollView
        key={title}
        style={{ flex: 1 }}
        contentContainerStyle={styles.content}
        keyboardShouldPersistTaps="handled"
        automaticallyAdjustKeyboardInsets
      >
        {patient.offline && (
          <Notice>
            Tidak ada koneksi internet. Isian belum dikirim.{help ? ' Tombol darurat tetap tersedia.' : ''}
          </Notice>
        )}
        {children}
      </ScrollView>
      {help && <HelpBar />}
    </SafeAreaView>
  );
}
