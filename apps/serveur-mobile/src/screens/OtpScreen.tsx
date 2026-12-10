import React, { useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import type { ScreenProps } from '../navigation/types';
import { useAuth } from '../auth/AuthProvider';
import { ApiError } from '../api/client';
import { Banner, Button, Card, Field } from '../components/ui';
import { colors, fontSize, spacing } from '../theme';

export function OtpScreen({ route, navigation }: ScreenProps<'Otp'>) {
  const { verifyOtp, logout } = useAuth();
  const { serverUrl, otpToken } = route.params;
  const [code, setCode] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [loading, setLoading] = useState(false);

  const submit = async () => {
    setError(null);
    if (code.replace(/\D/g, '').length !== 6) {
      setError('Saisissez le code à 6 chiffres reçu par e-mail.');
      return;
    }
    setLoading(true);
    try {
      await verifyOtp(serverUrl, otpToken, code.replace(/\D/g, ''));
    } catch (caught) {
      setError(
        caught instanceof ApiError
          ? caught.message
          : 'Code invalide ou expiré. Réessayez.',
      );
    } finally {
      setLoading(false);
    }
  };

  return (
    <SafeAreaView style={styles.safe}>
      <View style={styles.content}>
        <Card>
          <Text style={styles.title} accessibilityRole="header">
            Vérification en deux étapes
          </Text>
          <Text style={styles.message}>
            Un code à 6 chiffres a été envoyé à l’adresse e-mail de votre compte.
          </Text>
          <View style={styles.form}>
            <Field
              label="Code de vérification"
              inputProps={{
                value: code,
                onChangeText: setCode,
                placeholder: '123456',
                keyboardType: 'number-pad',
                maxLength: 6,
                textContentType: 'oneTimeCode',
                autoComplete: 'sms-otp',
                editable: !loading,
                onSubmitEditing: submit,
              }}
            />
            {error ? <Banner tone="danger" message={error} /> : null}
            <Button
              label="Valider le code"
              size="lg"
              loading={loading}
              onPress={submit}
            />
            <Button
              label="Revenir à la connexion"
              variant="ghost"
              onPress={() => {
                void logout();
                navigation.popToTop();
              }}
            />
          </View>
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
    padding: spacing.lg,
  },
  title: {
    fontSize: fontSize.lg,
    fontWeight: '800',
    color: colors.ink,
  },
  message: {
    marginTop: spacing.sm,
    color: colors.muted,
    fontSize: fontSize.sm,
    lineHeight: 20,
  },
  form: { marginTop: spacing.lg, gap: spacing.md },
});
