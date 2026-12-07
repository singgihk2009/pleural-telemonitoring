import type { ConfigContext, ExpoConfig } from 'expo/config';
import { withAndroidManifest, withDangerousMod } from 'expo/config-plugins';

export default ({ config }: ConfigContext): ExpoConfig => {
  const variant = process.env.APP_VARIANT;
  if (!variant) return config as ExpoConfig;
  const final = variant === 'research-final';
  const research = variant === 'research-pilot';
  const release = variant === 'uat';
  const local = variant === 'synthetic-local';
  if (!final && !research && !release && !local && variant !== 'synthetic-uat') throw new Error('Unsupported APP_VARIANT');
  const endpoint = process.env.EXPO_PUBLIC_API_BASE_URL;
  const expected = final || research || release ? 'https://telenapas.sintaraniapp.net/api/v1'
    : local ? 'http://127.0.0.1:18026/api/v1' : 'https://uat-telenapas.sintaraniapp.net/api/v1';
  const mode = release ? 'release' : local ? 'local' : 'remote';
  if (endpoint !== expected || (final
    ? process.env.EXPO_PUBLIC_RESEARCH_FINAL !== 'true' || Boolean(process.env.EXPO_PUBLIC_RESEARCH_PILOT) || Boolean(process.env.EXPO_PUBLIC_SYNTHETIC_UAT)
    : Boolean(process.env.EXPO_PUBLIC_RESEARCH_FINAL) || (research
    ? process.env.EXPO_PUBLIC_RESEARCH_PILOT !== 'true' || Boolean(process.env.EXPO_PUBLIC_SYNTHETIC_UAT)
    : Boolean(process.env.EXPO_PUBLIC_RESEARCH_PILOT) || process.env.EXPO_PUBLIC_SYNTHETIC_UAT !== mode))) {
    throw new Error('The selected UAT variant requires its isolated API configuration');
  }
  const packageSuffix = research || release ? 'uat' : local ? 'synthetic.local' : 'synthetic.uat';
  const syntheticUat = variant === 'synthetic-uat';
  const app: ExpoConfig = {
    ...config,
    ...(syntheticUat ? { version: '1.0.2' } : final ? { version: '1.0.0' } : {}),
    name: final ? 'TeleNapas' : research ? 'TeleNapas Penelitian' : release ? 'TeleNapas UAT' : 'TeleNapas Synthetic UAT',
    slug: config.slug ?? 'pleural-telemonitoring',
    scheme: final ? 'telenapas-research-final' : research ? 'telenapas-research' : release ? 'telenapas-uat' : local ? 'telenapas-synthetic-local' : 'telenapas-synthetic-uat',
    android: {
      ...config.android,
      ...(syntheticUat ? { versionCode: 3 } : final ? { versionCode: 1 } : {}),
      package: final ? 'id.telenapas.patient' : `id.telenapas.patient.${packageSuffix}`,
      blockedPermissions: [
        ...(config.android?.blockedPermissions ?? []),
        'android.permission.SYSTEM_ALERT_WINDOW',
        'android.permission.READ_EXTERNAL_STORAGE',
        'android.permission.WRITE_EXTERNAL_STORAGE',
        'android.permission.VIBRATE',
      ],
    },
  };
  if (!local) return app;

  // Wired demonstration build only. All cleartext destinations except loopback remain denied.
  return withDangerousMod(withAndroidManifest(app, manifest => {
    const application = manifest.modResults.manifest.application?.[0];
    if (!application) throw new Error('Missing Android application manifest');
    application.$['android:networkSecurityConfig'] = '@xml/synthetic_uat_network';
    return manifest;
  }), ['android', mod => {
    const { mkdirSync, writeFileSync } = require('node:fs');
    const { join } = require('node:path');
    const xml = join(mod.modRequest.platformProjectRoot, 'app/src/main/res/xml');
    mkdirSync(xml, { recursive: true });
    writeFileSync(join(xml, 'synthetic_uat_network.xml'),
      '<?xml version="1.0" encoding="utf-8"?>\n<network-security-config><base-config cleartextTrafficPermitted="false"/><domain-config cleartextTrafficPermitted="true"><domain>127.0.0.1</domain></domain-config></network-security-config>\n');
    return mod;
  }]);
};
