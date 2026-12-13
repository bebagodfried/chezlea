import React, { useEffect, useRef, useState } from 'react';
import {
  AccessibilityInfo,
  Animated,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import { stockAlertText, type StockAlertLevel } from '../domain/stock';
import { fontSize, spacing } from '../theme';

/**
 * Red indicator + explicit text for low/out-of-stock articles. When the
 * system asks for reduced motion the dot stays solid red instead of blinking.
 */
export function StockAlertIndicator({
  level,
  tone = 'light',
}: {
  level: StockAlertLevel;
  tone?: 'light' | 'dark';
}) {
  const text = stockAlertText(level);
  const opacity = useRef(new Animated.Value(1)).current;
  const [reduceMotion, setReduceMotion] = useState(false);

  useEffect(() => {
    let mounted = true;
    AccessibilityInfo.isReduceMotionEnabled()
      .then((enabled) => {
        if (mounted) setReduceMotion(enabled);
      })
      .catch(() => undefined);
    const subscription = AccessibilityInfo.addEventListener(
      'reduceMotionChanged',
      setReduceMotion,
    );
    return () => {
      mounted = false;
      subscription.remove();
    };
  }, []);

  useEffect(() => {
    opacity.stopAnimation();
    if (!text || reduceMotion) {
      opacity.setValue(1);
      return;
    }
    const loop = Animated.loop(
      Animated.sequence([
        Animated.timing(opacity, {
          toValue: 0.25,
          duration: 760,
          useNativeDriver: true,
        }),
        Animated.timing(opacity, {
          toValue: 1,
          duration: 760,
          useNativeDriver: true,
        }),
      ]),
    );
    loop.start();
    return () => loop.stop();
  }, [opacity, reduceMotion, text]);

  if (!text) return null;

  return (
    <View
      style={styles.row}
      accessibilityRole="alert"
      accessibilityLabel={text}
    >
      <Animated.View
        style={[styles.dot, { opacity: reduceMotion ? 1 : opacity }]}
        importantForAccessibility="no"
      />
      <Text style={[styles.text, tone === 'dark' ? styles.textDark : null]}>
        {text}
      </Text>
    </View>
  );
}

const styles = StyleSheet.create({
  row: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.xs + 2,
  },
  dot: {
    width: 10,
    height: 10,
    borderRadius: 5,
    backgroundColor: '#d60f18',
  },
  text: {
    color: '#a30b12',
    fontSize: fontSize.xs,
    fontWeight: '800',
  },
  textDark: { color: '#ffd0d2' },
});
