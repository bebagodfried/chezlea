import React, { useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { useAuth } from '../auth/AuthProvider';
import { Banner, BrandLogo, Button, Card } from '../components/ui';
import { colors, fontSize, spacing } from '../theme';

export function BlockedScreen() {
  const { state, logout, refreshUser } = useAuth();
  const [error, setError] = useState<string | null>(null);
  const [loading, setLoading] = useState(false);
  const message =
    state.status === 'blocked'
      ? state.message
      : 'Ce compte ne peut pas utiliser l’espace serveur.';

  const retry = async () => {
    setError(null);
    setLoading(true);
    try {
      await refreshUser();
    } catch (caught) {
      setError(
        caught instanceof Error
          ? caught.message
          : 'Vérification du rôle impossible pour le moment.',
      );
    } finally {
      setLoading(false);
    }
  };

  return (
    <SafeAreaView style={styles.safe}>
      <View style={styles.content}>
        <BrandLogo size={92} />
        <Card>
          <Text style={styles.title} accessibilityRole="header">
            Accès serveur requis
          </Text>
          <Text style={styles.message}>{message}</Text>
          {error ? <Banner tone="danger" message={error} /> : null}
          <View style={styles.actions}>
            <Button label="Vérifier mon rôle" loading={loading} onPress={retry} />
            <Button
              label="Se déconnecter"
              variant="secondary"
              onPress={() => void logout()}
            />
          </View>
          <Text style={styles.hint}>
            Un administrateur doit activer le rôle « serveur » sur votre compte
            et vérifier votre adresse e-mail.
          </Text>
        </Card>
      </View>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: colors.bg },
  content: {
    flex: 1,
    justifyContent: 'center',
    gap: spacing.lg,
    padding: spacing.lg,
  },
  title: {
    fontSize: fontSize.lg,
    fontWeight: '800',
    color: colors.ink,
    marginBottom: spacing.sm,
  },
  message: { color: colors.muted, fontSize: fontSize.sm, lineHeight: 20 },
  actions: { marginTop: spacing.lg, gap: spacing.md },
  hint: {
    marginTop: spacing.md,
    color: colors.muted,
    fontSize: fontSize.xs,
    lineHeight: 17,
  },
});
