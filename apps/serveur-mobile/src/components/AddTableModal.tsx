import React, { useEffect, useState } from 'react';
import {
  KeyboardAvoidingView,
  Modal,
  Platform,
  Pressable,
  ScrollView,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import { Utensils } from 'lucide-react-native';
import { useActiveAuth } from '../auth/AuthProvider';
import { addTable } from '../api/endpoints';
import type { RestaurantTable } from '../types';
import { Button, Field } from './ui';
import { colors, fontSize, radius, spacing } from '../theme';

export function AddTableModal({
  visible,
  onClose,
  onCreated,
}: {
  visible: boolean;
  onClose: () => void;
  onCreated?: (table: RestaurantTable) => void;
}) {
  const { client } = useActiveAuth();
  const [label, setLabel] = useState('');
  const [description, setDescription] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    if (!visible) return;
    setLabel('');
    setDescription('');
    setError(null);
  }, [visible]);

  const create = async () => {
    setError(null);
    if (!label.trim()) {
      setError('Indiquez un libellé de table.');
      return;
    }
    setSaving(true);
    try {
      const table = await addTable(
        client,
        label.trim(),
        description.trim() || null,
      );
      onCreated?.(table);
      onClose();
    } catch (caught) {
      setError(
        caught instanceof Error
          ? caught.message
          : 'Création de la table impossible.',
      );
    } finally {
      setSaving(false);
    }
  };

  return (
    <Modal
      visible={visible}
      transparent
      animationType="fade"
      onRequestClose={onClose}
    >
      <KeyboardAvoidingView
        style={styles.backdrop}
        behavior={Platform.OS === 'ios' ? 'padding' : undefined}
      >
        <View style={styles.sheet}>
          <View style={styles.head}>
            <View style={styles.titleRow}>
              <View style={styles.icon}>
                <Utensils size={20} color={colors.brand} />
              </View>
              <View style={styles.flex}>
                <Text style={styles.title} accessibilityRole="header">
                  Nouvelle table
                </Text>
                <Text style={styles.subtitle}>
                  Elle sera immédiatement disponible pour les commandes.
                </Text>
              </View>
            </View>
            <Pressable
              onPress={onClose}
              hitSlop={12}
              accessibilityRole="button"
              accessibilityLabel="Fermer"
            >
              <Text style={styles.close}>Fermer</Text>
            </Pressable>
          </View>

          <ScrollView
            contentContainerStyle={styles.form}
            keyboardShouldPersistTaps="handled"
          >
            <Field
              label="Libellé de la table"
              inputProps={{
                value: label,
                onChangeText: setLabel,
                placeholder: 'Table 12',
                editable: !saving,
                maxLength: 40,
                autoFocus: true,
                returnKeyType: 'next',
              }}
            />
            <Field
              label="Description (facultatif)"
              inputProps={{
                value: description,
                onChangeText: setDescription,
                placeholder: 'Près de la fenêtre',
                editable: !saving,
                maxLength: 120,
                onSubmitEditing: () => void create(),
                returnKeyType: 'done',
              }}
            />
            {error ? (
              <Text style={styles.error} accessibilityRole="alert">
                {error}
              </Text>
            ) : null}
            <View style={styles.actions}>
              <Button
                label="Annuler"
                variant="ghost"
                size="sm"
                disabled={saving}
                onPress={onClose}
                style={styles.flex}
              />
              <Button
                label="Créer la table"
                size="sm"
                loading={saving}
                onPress={() => void create()}
                style={styles.flex}
              />
            </View>
          </ScrollView>
        </View>
      </KeyboardAvoidingView>
    </Modal>
  );
}

const styles = StyleSheet.create({
  backdrop: {
    flex: 1,
    backgroundColor: colors.overlay,
    justifyContent: 'flex-end',
  },
  sheet: {
    backgroundColor: colors.card,
    borderTopLeftRadius: radius.xl,
    borderTopRightRadius: radius.xl,
    padding: spacing.lg,
    paddingBottom: spacing.xl,
    gap: spacing.lg,
  },
  head: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.sm,
  },
  titleRow: {
    flex: 1,
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
  },
  icon: {
    width: 44,
    height: 44,
    borderRadius: radius.md,
    backgroundColor: colors.brandSoft,
    alignItems: 'center',
    justifyContent: 'center',
  },
  flex: { flex: 1 },
  title: {
    color: colors.ink,
    fontSize: fontSize.lg,
    fontWeight: '700',
  },
  subtitle: {
    color: colors.muted,
    fontSize: fontSize.xs,
    marginTop: 2,
  },
  close: {
    color: colors.brandDark,
    fontSize: fontSize.sm,
    fontWeight: '600',
    paddingTop: spacing.xs,
  },
  form: { gap: spacing.md },
  error: {
    color: colors.danger,
    fontSize: fontSize.xs,
  },
  actions: {
    flexDirection: 'row',
    gap: spacing.sm,
    marginTop: spacing.xs,
  },
});
