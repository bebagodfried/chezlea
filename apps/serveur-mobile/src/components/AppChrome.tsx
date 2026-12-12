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

  const onTables = routeName === 'Tables';
  const primaryLabel = onTables ? 'Ajouter une table' : 'Nouvelle commande';

  const primaryAction = () => {
    if (onTables) {
      navigation.navigate('Tables', { addTable: true });
      return;
    }
    void openScope('new');
    navigation.navigate('Catalog', { scope: 'new' });
  };

  const renderTab = (tab: (typeof tabs)[number]) => {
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
          pressed ? styles.pressed : null,
        ]}
      >
        <View
          style={[
            styles.navIcon,
            active ? styles.navIconActive : null,
          ]}
        >
          <Icon size={21} color={active ? colors.white : colors.zinc100} />
        </View>
      </Pressable>
    );
  };

  return (
    <View
      style={[styles.navWrap, { bottom: Math.max(insets.bottom, spacing.sm) }]}
    >
      <View style={styles.nav} accessibilityLabel="Navigation principale">
        {renderTab(tabs[0])}
        <View style={styles.plusWrap}>
          <Pressable
            onPress={primaryAction}
            accessibilityRole="button"
            accessibilityLabel={primaryLabel}
            style={({ pressed }) => [
              styles.plusButton,
              pressed ? styles.pressed : null,
            ]}
          >
            <Plus size={26} color={colors.white} strokeWidth={2.6} />
          </Pressable>
        </View>
        {renderTab(tabs[1])}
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
    height: 60,
    borderRadius: 15,
    backgroundColor: colors.zinc900,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    paddingHorizontal: spacing.sm,
    shadowColor: '#000',
    shadowOpacity: 0.22,
    shadowRadius: 18,
    shadowOffset: { width: 0, height: 8 },
    elevation: 12,
  },
  navItem: {
    flex: 1,
    height: 70,
    alignItems: 'center',
    justifyContent: 'center',
  },
  navIcon: {
    width: 46,
    height: 46,
    borderRadius: radius.pill,
    alignItems: 'center',
    justifyContent: 'center',
  },
  navIconActive: { backgroundColor: colors.brand },
  plusWrap: {
    width: 84,
    height: 70,
    alignItems: 'center',
    justifyContent: 'center',
  },
  plusButton: {
    width: 70,
    height: 70,
    borderRadius: 50,
    backgroundColor: colors.brand,
    borderWidth: 3,
    borderColor: colors.card,
    alignItems: 'center',
    justifyContent: 'center',
    shadowColor: colors.brand,
    shadowOpacity: 0.42,
    shadowRadius: 12,
    shadowOffset: { width: 0, height: 6 },
    elevation: 14,
    marginBottom: 50,
    position: 'absolute',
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
