module.exports = {
  preset: '@react-native/jest-preset',
  // pnpm stores packages under node_modules/.pnpm/<pkg>/node_modules, so the
  // preset pattern must look through that layer before allowing React Native
  // packages to be transformed by Babel.
  transformIgnorePatterns: [
    'node_modules/(?!(\\.pnpm/[^/]+/node_modules/)?((jest-)?react-native|@react-native(-community)?)/)',
  ],
};
