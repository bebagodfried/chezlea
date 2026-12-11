import React from 'react';
import {
  Alert,
  Pressable,
  ScrollView,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import {
  ChevronRight,
  LogOut,
  Printer,
  Server,
  ShieldCheck,
  UserRound,
} from 'lucide-react-native';
import type { ScreenProps } from '../navigation/types';
import { useActiveAuth, useAuth } from '../auth/AuthProvider';
import { AppScaffold, PageHeading } from '../components/AppChrome';
import { Badge, Button, Card, Divider } from '../components/ui';
import { displayName } from '../utils';
import { colors, fontSize, radius, spacing } from '../theme';

function roleLabel(role: string): string {
  return role.charAt(0).toUpperCase() + role.slice(1);
}

export function AccountScreen({ navigation }: ScreenProps<'Account'>) {
  const { user, serverUrl } = useActiveAuth();
  const { logout } = useAuth();

  const confirmLogout = () => {
    Alert.alert(
      'Se déconnecter',
      'Les commandes non confirmées et les paniers restent enregistrés sur cette tablette.',
      [
        { text: 'Annuler', style: 'cancel' },
        {
          text: 'Se déconnecter',
          style: 'destructive',
          onPress: () => void logout(),
        },
      ],
    );
  };

  return (
    <AppScaffold>
      <ScrollView contentContainerStyle={styles.content}>
        <PageHeading title="Mon compte" />

        <Card style={styles.profileCard}>
          <View style={styles.avatar}>
            <UserRound size={30} color={colors.brand} />
          </View>
          <View style={styles.flex}>
            <Text style={styles.name}>{displayName(user)}</Text>
            <Text style={styles.username}>@{user.username}</Text>
            {user.email ? <Text style={styles.meta}>{user.email}</Text> : null}
          </View>
          <View style={styles.roles}>
            {(user.roles ?? []).map(role => (
              <Badge key={role} label={roleLabel(role)} tone="brand" />
            ))}
          </View>
        </Card>

        <Card style={styles.card}>
          <Text style={styles.cardTitle}>Compte</Text>
          <View style={styles.row}>
            <ShieldCheck size={18} color={colors.muted} />
            <Text style={styles.rowLabel}>Double authentification</Text>
            <Text style={styles.rowValue}>
              {user.two_fa_enabled ? 'Activée' : 'Désactivée'}
            </Text>
          </View>
          <View style={styles.row}>
            <UserRound size={18} color={colors.muted} />
            <Text style={styles.rowLabel}>E-mail</Text>
            <Text style={styles.rowValue}>
              {user.email_verified_at ? 'Vérifié' : 'Non vérifié'}
            </Text>
          </View>
        </Card>

        <Card style={styles.card}>
          <Text style={styles.cardTitle}>Connexion</Text>
          <View style={styles.row}>
            <Server size={18} color={colors.muted} />
            <Text style={styles.rowLabel}>Serveur</Text>
            <Text style={styles.rowValue} numberOfLines={1}>
              {serverUrl}
            </Text>
          </View>
          <Divider />
          <Pressable
            onPress={() => navigation.navigate('Printers')}
            accessibilityRole="button"
            accessibilityLabel="Configurer les imprimantes"
            style={({ pressed }) => [
              styles.linkRow,
              pressed ? styles.pressed : null,
            ]}
          >
            <Printer size={18} color={colors.muted} />
            <Text style={styles.rowLabel}>Imprimantes</Text>
            <ChevronRight size={18} color={colors.muted} />
          </Pressable>
        </Card>

        <Button
          label="Se déconnecter"
          variant="danger"
          icon={<LogOut size={18} color={colors.white} />}
          onPress={confirmLogout}
        />

        <Text style={styles.footer}>
          Chez Léa Serveur 1.0 · L’encaissement, les remboursements et les
          annulations restent gérés depuis l’interface web.
        </Text>
      </ScrollView>
    </AppScaffold>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1 },
  content: {
    padding: spacing.lg,
    paddingBottom: 120,
    gap: spacing.md,
  },
  profileCard: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
  },
  avatar: {
    width: 58,
    height: 58,
    borderRadius: radius.pill,
    backgroundColor: colors.brandSoft,
    alignItems: 'center',
    justifyContent: 'center',
  },
  name: {
    color: colors.ink,
    fontSize: fontSize.lg,
    fontWeight: '700',
  },
  username: {
    color: colors.muted,
    fontSize: fontSize.sm,
    marginTop: 1,
  },
  meta: {
    color: colors.muted,
    fontSize: fontSize.xs,
    marginTop: 2,
  },
  roles: {
    gap: spacing.xs,
    alignItems: 'flex-end',
  },
  card: { gap: spacing.sm },
  cardTitle: {
    color: colors.ink,
    fontSize: fontSize.md,
    fontWeight: '600',
    marginBottom: spacing.xs,
  },
  row: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    minHeight: 32,
  },
  rowLabel: {
    flex: 1,
    color: colors.ink,
    fontSize: fontSize.sm,
  },
  rowValue: {
    color: colors.muted,
    fontSize: fontSize.sm,
    maxWidth: '55%',
    textAlign: 'right',
  },
  linkRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    minHeight: 38,
  },
  pressed: { opacity: 0.7 },
  footer: {
    color: colors.muted,
    fontSize: fontSize.xs,
    lineHeight: 18,
    textAlign: 'center',
    marginTop: spacing.sm,
  },
});
