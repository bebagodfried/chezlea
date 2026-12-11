import React, { useEffect, useState } from 'react';
import {
  KeyboardAvoidingView,
  Platform,
  ScrollView,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import type { ScreenProps } from '../navigation/types';
import { useAuth } from '../auth/AuthProvider';
import { ApiError } from '../api/client';
import { Banner, BrandLogo, Button, Card, Field } from '../components/ui';
import { colors, fontSize, spacing } from '../theme';
import { saveLastServer } from '../storage/kv';
import { normalizeBaseUrl } from '../utils';

export function LoginScreen({ navigation }: ScreenProps<'Login'>) {
  const { state, login, clearNotice } = useAuth();
  const initialServer =
    state.status === 'signedOut' ? state.serverUrl ?? '' : '';
  const notice = state.status === 'signedOut' ? state.notice : null;
  const [serverUrl, setServerUrl] = useState(initialServer);
  const [identifier, setIdentifier] = useState('');
  const [password, setPassword] = useState('');
  const [showPassword, setShowPassword] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [loading, setLoading] = useState(false);

  // Keep the restaurant address on the device even before the first successful
  // login, so a restart or a network failure does not erase it.
  useEffect(() => {
    const value = serverUrl.trim();
    if (!value) return;
    const timer = setTimeout(() => {
      try {
        saveLastServer(normalizeBaseUrl(value)).catch(() => undefined);
      } catch {
        // Partial or invalid input is not persisted.
      }
    }, 600);
    return () => clearTimeout(timer);
  }, [serverUrl]);

  const submit = async () => {
    setError(null);
    if (!serverUrl.trim()) {
      setError('Indiquez l’adresse du serveur du restaurant.');
      return;
    }
    if (!identifier.trim() || !password) {
      setError('Renseignez votre identifiant et votre mot de passe.');
      return;
    }
    setLoading(true);
    try {
      const result = await login(serverUrl, identifier, password);
      if (result.kind === 'otp') {
        clearNotice();
        navigation.navigate('Otp', {
          serverUrl,
          otpToken: result.otpToken,
        });
      }
    } catch (caught) {
      setError(
        caught instanceof ApiError
          ? caught.message
          : caught instanceof Error
            ? caught.message
            : 'Connexion impossible. Réessayez.',
      );
    } finally {
      setLoading(false);
    }
  };

  return (
    <SafeAreaView style={styles.safe}>
      <KeyboardAvoidingView
        style={styles.flex}
        behavior={Platform.OS === 'ios' ? 'padding' : undefined}
      >
        <ScrollView
          contentContainerStyle={styles.content}
          keyboardShouldPersistTaps="handled"
        >
          <View style={styles.brand}>
            <BrandLogo size={116} />
            <Text style={styles.brandName}>Chez Léa</Text>
            <Text style={styles.brandRole}>Espace serveur</Text>
          </View>

          {notice ? (
            <Banner
              tone="warning"
              message={notice}
              action={
                <Button
                  label="Fermer"
                  variant="ghost"
                  size="sm"
                  onPress={clearNotice}
                />
              }
            />
          ) : null}

          <Card>
            <Text style={styles.cardTitle} accessibilityRole="header">
              Connexion
            </Text>
            <View style={styles.form}>
              <Field
                label="Adresse du serveur"
                hint="HTTPS uniquement. Le certificat du restaurant doit être installé sur la tablette."
                inputProps={{
                  value: serverUrl,
                  onChangeText: setServerUrl,
                  placeholder: 'https://chezlea.exemple.fr',
                  autoCapitalize: 'none',
                  autoCorrect: false,
                  keyboardType: 'url',
                  textContentType: 'URL',
                  editable: !loading,
                }}
              />
              <Field
                label="Identifiant ou e-mail"
                inputProps={{
                  value: identifier,
                  onChangeText: setIdentifier,
                  placeholder: 'prenom.serveur',
                  autoCapitalize: 'none',
                  autoCorrect: false,
                  textContentType: 'username',
                  editable: !loading,
                }}
              />
              <Field
                label="Mot de passe"
                inputProps={{
                  value: password,
                  onChangeText: setPassword,
                  placeholder: '••••••••',
                  secureTextEntry: !showPassword,
                  autoCapitalize: 'none',
                  autoCorrect: false,
                  textContentType: 'password',
                  editable: !loading,
                  onSubmitEditing: submit,
                  returnKeyType: 'go',
                }}
              />
              <Button
                label={showPassword ? 'Masquer le mot de passe' : 'Afficher le mot de passe'}
                variant="ghost"
                size="sm"
                onPress={() => setShowPassword((value) => !value)}
              />
              {error ? <Banner tone="danger" message={error} /> : null}
              <Button
                label="Se connecter"
                size="lg"
                loading={loading}
                onPress={submit}
              />
            </View>
          </Card>

          <Text style={styles.footnote}>
            Cette application fonctionne sans navigateur intégré. Les commandes
            restent sur la tablette tant que le serveur ne les a pas confirmées.
          </Text>
        </ScrollView>
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: colors.bg },
  flex: { flex: 1 },
  content: {
    flexGrow: 1,
    justifyContent: 'center',
    gap: spacing.lg,
    padding: spacing.lg,
    paddingVertical: spacing.xxl,
  },
  brand: { alignItems: 'center', gap: spacing.xs },
  brandName: {
    fontSize: fontSize.xxl,
    fontWeight: '900',
    color: colors.brandDark,
    letterSpacing: 0.5,
  },
  brandRole: {
    fontSize: fontSize.sm,
    fontWeight: '700',
    color: colors.muted,
    textTransform: 'uppercase',
    letterSpacing: 2,
  },
  cardTitle: {
    fontSize: fontSize.lg,
    fontWeight: '800',
    color: colors.ink,
    marginBottom: spacing.md,
  },
  form: { gap: spacing.md },
  footnote: {
    color: colors.muted,
    fontSize: fontSize.xs,
    lineHeight: 18,
    textAlign: 'center',
  },
});
