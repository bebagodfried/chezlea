import React from 'react';
import { StyleSheet, View, type StyleProp, type ViewStyle } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { colors, spacing } from '../theme';

export function Screen({
  children,
  style,
  tone = 'bg',
}: {
  children: React.ReactNode;
  style?: StyleProp<ViewStyle>;
  tone?: 'bg' | 'card';
}) {
  return (
    <SafeAreaView
      style={[styles.safe, tone === 'card' ? styles.card : styles.bg]}
      edges={['bottom', 'left', 'right']}
    >
      <View style={[styles.body, style]}>{children}</View>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1 },
  bg: { backgroundColor: colors.bg },
  card: { backgroundColor: colors.card },
  body: { flex: 1, padding: spacing.lg },
});
