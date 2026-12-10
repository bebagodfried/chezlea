import React from 'react';
import { ActivityIndicator, StyleSheet, Text, View } from 'react-native';
import { createNativeStackNavigator } from '@react-navigation/native-stack';
import type { RootStackParamList } from './types';
import { useAuth } from '../auth/AuthProvider';
import { CartProvider } from '../cart/CartProvider';
import { SyncProvider } from '../sync/SyncProvider';
import { LoginScreen } from '../screens/LoginScreen';
import { OtpScreen } from '../screens/OtpScreen';
import { BlockedScreen } from '../screens/BlockedScreen';
import { OrdersScreen } from '../screens/OrdersScreen';
import { OrderDetailScreen } from '../screens/OrderDetailScreen';
import { CatalogScreen } from '../screens/CatalogScreen';
import { CartScreen } from '../screens/CartScreen';
import { PrintersScreen } from '../screens/PrintersScreen';
import { colors, fontSize, spacing } from '../theme';

const Stack = createNativeStackNavigator<RootStackParamList>();

const screenOptions = {
  headerStyle: { backgroundColor: colors.brand },
  headerTintColor: colors.white,
  headerTitleStyle: { fontWeight: '800' as const },
  contentStyle: { backgroundColor: colors.bg },
};

function Splash() {
  return (
    <View style={styles.splash}>
      <ActivityIndicator color={colors.brand} size="large" />
      <Text style={styles.splashText}>Chez Léa · Espace serveur</Text>
    </View>
  );
}

export function RootNavigator() {
  const { state } = useAuth();

  if (state.status === 'booting') return <Splash />;

  if (state.status === 'active') {
    return (
      <CartProvider>
        <SyncProvider>
          <Stack.Navigator screenOptions={screenOptions}>
            <Stack.Screen
              name="Orders"
              component={OrdersScreen}
              options={{ title: 'Commandes' }}
            />
            <Stack.Screen
              name="OrderDetail"
              component={OrderDetailScreen}
              options={{ title: 'Commande' }}
            />
            <Stack.Screen
              name="Catalog"
              component={CatalogScreen}
              options={{ title: 'Carte' }}
            />
            <Stack.Screen
              name="Cart"
              component={CartScreen}
              options={{ title: 'Panier' }}
            />
            <Stack.Screen
              name="Printers"
              component={PrintersScreen}
              options={{ title: 'Imprimantes' }}
            />
          </Stack.Navigator>
        </SyncProvider>
      </CartProvider>
    );
  }

  if (state.status === 'blocked') {
    return (
      <Stack.Navigator screenOptions={screenOptions}>
        <Stack.Screen
          name="Blocked"
          component={BlockedScreen}
          options={{ headerShown: false }}
        />
      </Stack.Navigator>
    );
  }

  return (
    <Stack.Navigator screenOptions={screenOptions}>
      <Stack.Screen
        name="Login"
        component={LoginScreen}
        options={{ headerShown: false }}
      />
      <Stack.Screen
        name="Otp"
        component={OtpScreen}
        options={{ title: 'Vérification' }}
      />
    </Stack.Navigator>
  );
}

const styles = StyleSheet.create({
  splash: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    gap: spacing.md,
    backgroundColor: colors.bg,
  },
  splashText: {
    color: colors.brandDark,
    fontWeight: '800',
    fontSize: fontSize.sm,
  },
});
