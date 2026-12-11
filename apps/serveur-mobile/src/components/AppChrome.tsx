import React, { useEffect, useState } from 'react';
import {
  Pressable,
  StyleSheet,
  Text,
  View,
  type StyleProp,
  type ViewStyle,
} from 'react-native';
import { SafeAreaView, useSafeAreaInsets } from 'react-native-safe-area-context';
import { useNavigation, useNavigationState } from '@react-navigation/native';
import type { NativeStackNavigationProp } from '@react-navigation/native-stack';
import {
  ArrowLeft,
  Plus,
  ReceiptText,
  UserRound,
  Utensils,
} from 'lucide-react-native';
import type { RootStackParamList } from '../navigation/types';
import { useCart } from '../cart/CartProvider';
import { BrandLogo } from './ui';
import { colors, fontSize, radius, spacing } from '../theme';

type MainRoute = 'Orders' | 'Tables';

const tabs: {
  name: MainRoute;
  label: string;
  icon: typeof ReceiptText;
}[] = [
  { name: 'Orders', label: 'Commandes', icon: ReceiptText },
  { name: 'Tables', label: 'Tables', icon: Utensils },
];

function Clock() {
  const [now, setNow] = useState(() => new Date());
  useEffect(() => {
    const timer = setInterval(() => setNow(new Date()), 30_000);
    return () => clearInterval(timer);
  }, []);
  return (
    <Text style={styles.clock} accessibilityLabel="Heure actuelle">
      {now.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' })}
    </Text>
  );
}

export function AppHeader({
  back = false,
  onBack,
  right,
  showAccount = true,
  style,
}: {
  back?: boolean;
  onBack?: () => void;
  right?: React.ReactNode;
  showAccount?: boolean;
  style?: StyleProp<ViewStyle>;
}) {
  const navigation =
    useNavigation<NativeStackNavigationProp<RootStackParamList>>();
  return (
    <View style={[styles.header, style]}>
      <View style={styles.headerLeft}>
        {back ? (
          <Pressable
            onPress={onBack}
            accessibilityRole="button"
            accessibilityLabel="Retour"
            hitSlop={10}
            style={({ pressed }) => [
              styles.backButton,
              pressed ? styles.pressed : null,
            ]}
          >
            <ArrowLeft size={18} color={colors.ink} />
          </Pressable>
        ) : (
          <Pressable
            onPress={() => navigation.navigate('Orders')}
            accessibilityRole="button"
            accessibilityLabel="Accueil Chez Léa"
            hitSlop={8}
          >
            <BrandLogo size={42} />
          </Pressable>
        )}
      </View>
      <View style={styles.headerRight}>
        <Clock />
        {right}
        {showAccount ? (
          <Pressable
            onPress={() => navigation.navigate('Account')}
            accessibilityRole="button"
            accessibilityLabel="Mon compte"
            style={({ pressed }) => [
              styles.accountButton,
              pressed ? styles.pressed : null,
            ]}
          >
            <UserRound size={18} color={colors.ink} />
          </Pressable>
        ) : null}
      </View>
    </View>
  );
}

export function BottomNav() {
  const navigation =
    useNavigation<NativeStackNavigationProp<RootStackParamList>>();
  const routeName = useNavigationState(
    state => state.routes[state.index]?.name,
  );
  const { openScope } = useCart();
  const insets = useSafeAreaInsets();

  const startOrder = () => {
    void openScope('new');
    navigation.navigate('Catalog', { scope: 'new' });
  };

  return (
    <View
      style={[styles.navWrap, { bottom: Math.max(insets.bottom, spacing.sm) }]}
    >
      <View style={styles.nav} accessibilityLabel="Navigation principale">
        <View style={styles.navTabs}>
          {tabs.map(tab => {
            const active = routeName === tab.name;
            const Icon = tab.icon;
            return (
              <Pressable
                key={tab.name}
                onPress={() => navigation.navigate(tab.name)}
                accessibilityRole="tab"
                accessibilityLabel={tab.label}
                accessibilityState={{ selected: active }}
                style={({ pressed }) => [
                  styles.navItem,
                  active ? styles.navItemActive : null,
                  pressed ? styles.pressed : null,
                ]}
              >
                <Icon
                  size={21}
                  color={active ? colors.white : colors.zinc100}
                />
              </Pressable>
            );
          })}
        </View>
        <View style={styles.navDivider} />
        <Pressable
          onPress={startOrder}
          accessibilityRole="button"
          accessibilityLabel="Nouvelle commande"
          style={({ pressed }) => [
            styles.plusButton,
            pressed ? styles.pressed : null,
          ]}
        >
          <Plus size={22} color={colors.white} />
        </Pressable>
      </View>
    </View>
  );
}

export function AppScaffold({
  children,
  back = false,
  onBack,
  headerRight,
  showAccount = true,
  showNav = true,
  style,
}: {
  children: React.ReactNode;
  back?: boolean;
  onBack?: () => void;
  headerRight?: React.ReactNode;
  showAccount?: boolean;
  showNav?: boolean;
  style?: StyleProp<ViewStyle>;
}) {
  return (
    <SafeAreaView style={styles.safe} edges={['top', 'left', 'right']}>
      <AppHeader
        back={back}
        onBack={onBack}
        right={headerRight}
        showAccount={showAccount}
      />
      <View style={[styles.body, style]}>{children}</View>
      {showNav ? <BottomNav /> : null}
    </SafeAreaView>
  );
}

export function PageHeading({
  title,
  subtitle,
  right,
  style,
}: {
  title: string;
  subtitle?: string;
  right?: React.ReactNode;
  style?: StyleProp<ViewStyle>;
}) {
  return (
    <View style={[styles.pageHeading, style]}>
      <View style={styles.flex}>
        <Text style={styles.pageTitle} accessibilityRole="header">
          {title}
        </Text>
        {subtitle ? <Text style={styles.pageSubtitle}>{subtitle}</Text> : null}
      </View>
      {right}
    </View>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: colors.bg },
  body: { flex: 1 },
  flex: { flex: 1 },
  header: {
    minHeight: 58,
    paddingHorizontal: spacing.lg,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: spacing.md,
    backgroundColor: colors.bg,
    borderBottomWidth: StyleSheet.hairlineWidth,
    borderBottomColor: colors.border,
  },
  headerLeft: { flexDirection: 'row', alignItems: 'center' },
  headerRight: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm },
  backButton: {
    width: 36,
    height: 36,
    borderRadius: radius.pill,
    borderWidth: 1,
    borderColor: colors.border,
    backgroundColor: colors.card,
    alignItems: 'center',
    justifyContent: 'center',
  },
  accountButton: {
    width: 36,
    height: 36,
    borderRadius: radius.pill,
    borderWidth: 1,
    borderColor: colors.border,
    backgroundColor: colors.card,
    alignItems: 'center',
    justifyContent: 'center',
  },
  clock: {
    color: colors.muted,
    fontSize: fontSize.sm,
    fontWeight: '600',
    fontVariant: ['tabular-nums'],
  },
  navWrap: {
    position: 'absolute',
    left: spacing.md,
    right: spacing.md,
  },
  nav: {
    height: 62,
    borderRadius: radius.xl,
    backgroundColor: colors.zinc900,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    paddingHorizontal: spacing.sm,
    shadowColor: '#000',
    shadowOpacity: 0.18,
    shadowRadius: 14,
    shadowOffset: { width: 0, height: 6 },
    elevation: 10,
  },
  navTabs: {
    flex: 1,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-around',
  },
  navItem: {
    width: 44,
    height: 44,
    borderRadius: radius.pill,
    alignItems: 'center',
    justifyContent: 'center',
  },
  navItemActive: { backgroundColor: colors.brand },
  navDivider: {
    width: StyleSheet.hairlineWidth,
    height: 22,
    backgroundColor: 'rgba(255,255,255,0.18)',
    marginHorizontal: 2,
  },
  plusButton: {
    width: 44,
    height: 44,
    borderRadius: radius.pill,
    backgroundColor: colors.brand,
    alignItems: 'center',
    justifyContent: 'center',
  },
  pressed: { opacity: 0.75 },
  pageHeading: {
    flexDirection: 'row',
    alignItems: 'flex-end',
    gap: spacing.md,
    borderBottomWidth: StyleSheet.hairlineWidth,
    borderBottomColor: colors.border,
    paddingBottom: spacing.md,
    marginBottom: spacing.lg,
  },
  pageTitle: {
    color: colors.ink,
    fontSize: fontSize.xl,
    fontWeight: '700',
    letterSpacing: -0.4,
  },
  pageSubtitle: {
    color: colors.muted,
    fontSize: fontSize.sm,
    marginTop: 2,
  },
});
