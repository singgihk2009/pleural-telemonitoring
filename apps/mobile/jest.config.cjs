const preset = require('jest-expo/jest-preset');
const sourcePattern = '\\.[jt]sx?$';
const [transformer, options] = preset.transform[sourcePattern];

module.exports = {
  preset: 'jest-expo',
  setupFilesAfterEnv: ['<rootDir>/jest.setup.ts'],
  transform: {
    // Keep Expo's Jest transform but read public env at test runtime.
    [sourcePattern]: [transformer, {
      ...options,
      caller: { ...options.caller, preserveEnvVars: true },
    }],
  },
};
