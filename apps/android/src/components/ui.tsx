import React from 'react';
import {
  ActivityIndicator,
  Image,
  Pressable,
  StyleSheet,
  Text,
  TextInput,
  View,
  type ImageSourcePropType,
  type StyleProp,
  type TextInputProps,
  type ViewStyle,
} from 'react-native';
import { colors, fontSize, radius, spacing } from '../theme';

type ButtonVariant = 'primary' | 'secondary' | 'ghost' | 'danger';
type ButtonSize = 'sm' | 'md' | 'lg';

export function Button({
  label,
  onPress,
  variant = 'primary',
  size = 'md',
  disabled,
  loading,
  style,
  accessibilityLabel,
  icon,
}: {
  label: string;
  onPress: () => void;
  variant?: ButtonVariant;
  size?: ButtonSize;
  disabled?: boolean;
  loading?: boolean;
  style?: StyleProp<ViewStyle>;
  accessibilityLabel?: string;
  icon?: React.ReactNode;
}) {
  const isDisabled = Boolean(disabled || loading);
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={accessibilityLabel ?? label}
      accessibilityState={{ disabled: isDisabled, busy: Boolean(loading) }}
      disabled={isDisabled}
      onPress={onPress}
      style={({ pressed }) => [
        styles.button,
        buttonVariants[variant],
        buttonSizes[size],
        pressed && !isDisabled ? styles.pressed : null,
        isDisabled ? styles.disabled : null,
        style,
      ]}
    >
      {loading ? (
        <ActivityIndicator
          color={variant === 'primary' ? colors.white : colors.brand}
        />
      ) : (
        <>
          {icon}
          <Text
            style={[
              styles.buttonLabel,
              variant === 'primary' || variant === 'danger'
                ? styles.buttonLabelLight
                : styles.buttonLabelDark,
              size === 'sm' ? styles.buttonLabelSmall : null,
              icon ? styles.buttonLabelWithIcon : null,
            ]}
          >
            {label}
          </Text>
        </>
      )}
    </Pressable>
  );
}

const buttonVariants: Record<ButtonVariant, ViewStyle> = {
  primary: { backgroundColor: colors.brand, borderColor: colors.brand },
  secondary: { backgroundColor: colors.card, borderColor: colors.borderStrong },
  ghost: { backgroundColor: 'transparent', borderColor: 'transparent' },
  danger: { backgroundColor: colors.danger, borderColor: colors.danger },
};

const buttonSizes: Record<ButtonSize, ViewStyle> = {
  sm: { minHeight: 36, paddingHorizontal: spacing.md },
  md: { minHeight: 44, paddingHorizontal: spacing.lg },
  lg: { minHeight: 52, paddingHorizontal: spacing.xl },
};

export function Card({
  children,
  style,
}: {
  children: React.ReactNode;
  style?: StyleProp<ViewStyle>;
}) {
  return <View style={[styles.card, style]}>{children}</View>;
}

export function SectionTitle({
  title,
  subtitle,
  right,
}: {
  title: string;
  subtitle?: string;
  right?: React.ReactNode;
}) {
  return (
    <View style={styles.sectionTitleRow}>
      <View style={styles.flex}>
        <Text style={styles.sectionTitle} accessibilityRole="header">
          {title}
        </Text>
        {subtitle ? <Text style={styles.subtitle}>{subtitle}</Text> : null}
      </View>
      {right}
    </View>
  );
}

export function Badge({
  label,
  tone = 'neutral',
}: {
  label: string;
  tone?: 'neutral' | 'brand' | 'success' | 'warning' | 'danger' | 'info';
}) {
  return (
    <View style={[styles.badge, badgeTones[tone]]}>
      <Text style={[styles.badgeText, badgeTextTones[tone]]}>{label}</Text>
    </View>
  );
}

const badgeTones: Record<string, ViewStyle> = {
  neutral: { backgroundColor: '#f0e9ed' },
  brand: { backgroundColor: colors.brandSoft },
  success: { backgroundColor: colors.successSoft },
  warning: { backgroundColor: colors.warningSoft },
  danger: { backgroundColor: colors.dangerSoft },
  info: { backgroundColor: colors.infoSoft },
};
const badgeTextTones: Record<string, { color: string }> = {
  neutral: { color: colors.muted },
  brand: { color: colors.brandDark },
  success: { color: colors.success },
  warning: { color: colors.warning },
  danger: { color: colors.danger },
  info: { color: colors.info },
};

export function Banner({
  tone = 'info',
  title,
  message,
  action,
}: {
  tone?: 'info' | 'success' | 'warning' | 'danger';
  title?: string;
  message: string;
  action?: React.ReactNode;
}) {
  return (
    <View style={[styles.banner, bannerTones[tone]]} accessibilityRole="alert">
      <View style={styles.flex}>
        {title ? <Text style={[styles.bannerTitle, bannerTextTones[tone]]}>{title}</Text> : null}
        <Text style={[styles.bannerMessage, bannerTextTones[tone]]}>{message}</Text>
      </View>
      {action}
    </View>
  );
}

const bannerTones: Record<string, ViewStyle> = {
  info: { backgroundColor: colors.infoSoft, borderColor: '#cbdcf0' },
  success: { backgroundColor: colors.successSoft, borderColor: '#bfe3d3' },
  warning: { backgroundColor: colors.warningSoft, borderColor: '#f0d9ae' },
  danger: { backgroundColor: colors.dangerSoft, borderColor: '#f2c4c0' },
};
const bannerTextTones: Record<string, { color: string }> = {
  info: { color: colors.info },
  success: { color: colors.success },
  warning: { color: colors.warning },
  danger: { color: colors.danger },
};

export function Field({
  label,
  hint,
  error,
  inputProps,
  style,
}: {
  label: string;
  hint?: string;
  error?: string | null;
  inputProps: TextInputProps;
  style?: StyleProp<ViewStyle>;
}) {
  return (
    <View style={[styles.field, style]}>
      <Text style={styles.fieldLabel}>{label}</Text>
      <TextInput
        accessibilityLabel={label}
        placeholderTextColor={colors.muted}
        {...inputProps}
        style={[
          styles.input,
          inputProps.multiline ? styles.inputMultiline : null,
          error ? styles.inputError : null,
          inputProps.style,
        ]}
      />
      {error ? (
        <Text style={styles.fieldError} accessibilityLiveRegion="polite">
          {error}
        </Text>
      ) : hint ? (
        <Text style={styles.fieldHint}>{hint}</Text>
      ) : null}
    </View>
  );
}

export function Divider() {
  return <View style={styles.divider} />;
}

export function EmptyState({
  title,
  message,
  action,
}: {
  title: string;
  message: string;
  action?: React.ReactNode;
}) {
  return (
    <View style={styles.empty}>
      <Text style={styles.emptyTitle}>{title}</Text>
      <Text style={styles.emptyMessage}>{message}</Text>
      {action ? <View style={styles.emptyAction}>{action}</View> : null}
    </View>
  );
}

export function LoadingBlock({ label = 'Chargement…' }: { label?: string }) {
  return (
    <View style={styles.loading} accessibilityRole="progressbar" accessibilityLabel={label}>
      <ActivityIndicator color={colors.brand} />
      <Text style={styles.loadingText}>{label}</Text>
    </View>
  );
}

export function BrandLogo({ size = 108 }: { size?: number }) {
  const source: ImageSourcePropType = require('../../assets/logo.png');
  return (
    <Image
      source={source}
      style={{ width: size, height: size }}
      resizeMode="contain"
      accessibilityLabel="Logo Chez Léa"
    />
  );
}

export function Row({
  children,
  style,
}: {
  children: React.ReactNode;
  style?: StyleProp<ViewStyle>;
}) {
  return <View style={[styles.row, style]}>{children}</View>;
}

export function Muted({ children }: { children: React.ReactNode }) {
  return <Text style={styles.muted}>{children}</Text>;
}

export const uiStyles = StyleSheet.create({
  card: {
    backgroundColor: colors.card,
    borderRadius: radius.lg,
    borderWidth: 1,
    borderColor: colors.border,
    padding: spacing.lg,
  },
  greenText: { color: colors.success },
  dangerText: { color: colors.danger },
});

const styles = StyleSheet.create({
  flex: { flex: 1 },
  button: {
    borderRadius: radius.md,
    borderWidth: 1,
    alignItems: 'center',
    justifyContent: 'center',
    flexDirection: 'row',
  },
  buttonIcon: { marginRight: spacing.sm },
  pressed: { opacity: 0.82 },
  disabled: { opacity: 0.45 },
  buttonLabel: {
    fontSize: fontSize.sm,
    fontWeight: '600',
    textAlign: 'center',
  },
  buttonLabelWithIcon: { marginLeft: spacing.sm },
  buttonLabelLight: { color: colors.white },
  buttonLabelDark: { color: colors.ink },
  buttonLabelSmall: { fontSize: fontSize.sm },
  card: {
    backgroundColor: colors.card,
    borderRadius: radius.lg,
    borderWidth: 1,
    borderColor: colors.border,
    padding: spacing.lg,
  },
  sectionTitleRow: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.md,
    marginBottom: spacing.md,
  },
  sectionTitle: {
    fontSize: fontSize.lg,
    fontWeight: '600',
    color: colors.ink,
  },
  subtitle: {
    marginTop: 2,
    fontSize: fontSize.sm,
    color: colors.muted,
  },
  badge: {
    borderRadius: radius.pill,
    paddingHorizontal: spacing.sm,
    paddingVertical: 4,
    alignSelf: 'flex-start',
  },
  badgeText: { fontSize: fontSize.xs, fontWeight: '700' },
  banner: {
    borderWidth: 1,
    borderRadius: radius.md,
    padding: spacing.md,
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
  },
  bannerAction: { marginTop: spacing.sm },
  bannerTitle: { fontWeight: '800', marginBottom: 2 },
  bannerMessage: { fontSize: fontSize.sm, lineHeight: 19 },
  field: { gap: 6 },
  fieldLabel: { color: colors.ink, fontSize: fontSize.sm, fontWeight: '700' },
  input: {
    minHeight: 44,
    borderWidth: 1,
    borderColor: colors.borderStrong,
    borderRadius: radius.md,
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.sm,
    fontSize: fontSize.md,
    color: colors.ink,
    backgroundColor: colors.card,
  },
  inputMultiline: { minHeight: 88, textAlignVertical: 'top' },
  inputError: { borderColor: colors.danger },
  fieldHint: { color: colors.muted, fontSize: fontSize.xs, lineHeight: 17 },
  fieldError: { color: colors.danger, fontSize: fontSize.xs, lineHeight: 17 },
  divider: {
    height: StyleSheet.hairlineWidth,
    backgroundColor: colors.border,
    marginVertical: spacing.md,
  },
  empty: {
    backgroundColor: colors.card,
    borderRadius: radius.lg,
    borderWidth: StyleSheet.hairlineWidth,
    borderColor: colors.border,
    padding: spacing.xl,
    alignItems: 'center',
    gap: spacing.sm,
  },
  emptyTitle: { fontSize: fontSize.md, fontWeight: '800', color: colors.ink },
  emptyMessage: {
    fontSize: fontSize.sm,
    color: colors.muted,
    textAlign: 'center',
    lineHeight: 20,
  },
  emptyAction: { marginTop: spacing.sm },
  loading: {
    padding: spacing.xl,
    alignItems: 'center',
    justifyContent: 'center',
    gap: spacing.sm,
  },
  loadingText: { color: colors.muted, fontSize: fontSize.sm },
  row: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm },
  muted: { color: colors.muted, fontSize: fontSize.sm, lineHeight: 20 },
});
