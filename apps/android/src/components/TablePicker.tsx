import React, { useEffect, useState } from 'react';
import {
  Modal,
  Pressable,
  ScrollView,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import { useActiveAuth } from '../auth/AuthProvider';
import { addTable } from '../api/endpoints';
import type { RestaurantTable } from '../types';
import { isTableAvailableForOrder } from '../utils';
import { Badge, Button, Divider, Field } from './ui';
import { colors, fontSize, radius, spacing } from '../theme';

export function TablePicker({
  visible,
  onClose,
  tables,
  type,
  selectedTableId,
  allowEdit = true,
  onSelectType,
  onSelectTable,
  onTableCreated,
}: {
  visible: boolean;
  onClose: () => void;
  tables: RestaurantTable[];
  type: 'sur_place' | 'a_emporter';
  selectedTableId: number | null;
  allowEdit?: boolean;
  onSelectType: (type: 'sur_place' | 'a_emporter') => void;
  onSelectTable: (tableId: number | null) => void;
  onTableCreated?: (table: RestaurantTable) => void;
}) {
  const { client } = useActiveAuth();
  const [adding, setAdding] = useState(false);
  const [label, setLabel] = useState('');
  const [description, setDescription] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const selectableTables = allowEdit
    ? tables.filter(isTableAvailableForOrder)
    : tables.filter((table) => table.id === selectedTableId);

  useEffect(() => {
    if (!allowEdit || selectedTableId === null) return;
    const selected = tables.find((table) => table.id === selectedTableId);
    if (selected && !isTableAvailableForOrder(selected)) {
      onSelectTable(null);
    }
  }, [allowEdit, onSelectTable, selectedTableId, tables]);

  const createTable = async () => {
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
      onTableCreated?.(table);
      onSelectType('sur_place');
      onSelectTable(table.id);
      setAdding(false);
      setLabel('');
      setDescription('');
      onClose();
    } catch (caught) {
      setError(
        caught instanceof Error ? caught.message : 'Création de table impossible.',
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
      <View style={styles.backdrop}>
        <View style={styles.sheet}>
          <View style={styles.head}>
            <Text style={styles.title} accessibilityRole="header">
              Table et type de commande
            </Text>
            <Pressable
              onPress={onClose}
              hitSlop={12}
              accessibilityRole="button"
              accessibilityLabel="Fermer"
            >
              <Text style={styles.close}>Fermer</Text>
            </Pressable>
          </View>

          <View style={styles.typeRow}>
            <Button
              label="Sur place"
              variant={type === 'sur_place' ? 'primary' : 'secondary'}
              size="sm"
              onPress={() => {
                if (allowEdit) onSelectType('sur_place');
              }}
              disabled={!allowEdit}
              style={styles.flex}
            />
            <Button
              label="À emporter"
              variant={type === 'a_emporter' ? 'primary' : 'secondary'}
              size="sm"
              onPress={() => {
                if (allowEdit) {
                  onSelectType('a_emporter');
                  onSelectTable(null);
                }
              }}
              disabled={!allowEdit}
              style={styles.flex}
            />
          </View>

          <ScrollView style={styles.list} contentContainerStyle={styles.listContent}>
            {type === 'sur_place' ? (
              selectableTables.length ? (
                selectableTables.map((table) => {
                  const selected = table.id === selectedTableId;
                  return (
                    <Pressable
                      key={table.id}
                      onPress={() => {
                        onSelectTable(table.id);
                        onClose();
                      }}
                      disabled={!allowEdit}
                      style={({ pressed }) => [
                        styles.tableRow,
                        selected ? styles.tableSelected : null,
                        pressed ? styles.pressed : null,
                      ]}
                      accessibilityRole="radio"
                      accessibilityState={{ selected, disabled: !allowEdit }}
                    >
                      <View style={styles.flex}>
                        <Text style={styles.tableLabel}>{table.label}</Text>
                        {table.description ? (
                          <Text style={styles.meta}>{table.description}</Text>
                        ) : null}
                      </View>
                      {selected ? <Badge label="Choisie" tone="brand" /> : null}
                    </Pressable>
                  );
                })
              ) : (
                <Text style={styles.meta}>
                  Aucune table disponible. Ajoutez-la ci-dessous ou
                  synchronisez la carte.
                </Text>
              )
            ) : (
              <Text style={styles.meta}>
                Commande à emporter : aucune table n’est nécessaire.
              </Text>
            )}

            {allowEdit ? (
              <>
                <Divider />
                {adding ? (
                  <View style={styles.addForm}>
                    <Field
                      label="Libellé de la nouvelle table"
                      inputProps={{
                        value: label,
                        onChangeText: setLabel,
                        placeholder: 'Table 12',
                        editable: !saving,
                        maxLength: 40,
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
                      }}
                    />
                    {error ? <Text style={styles.error}>{error}</Text> : null}
                    <View style={styles.typeRow}>
                      <Button
                        label="Annuler"
                        variant="ghost"
                        size="sm"
                        onPress={() => setAdding(false)}
                        style={styles.flex}
                      />
                      <Button
                        label="Créer la table"
                        size="sm"
                        loading={saving}
                        onPress={() => void createTable()}
                        style={styles.flex}
                      />
                    </View>
                  </View>
                ) : (
                  <Button
                    label="Ajouter une table"
                    variant="ghost"
                    size="sm"
                    onPress={() => setAdding(true)}
                  />
                )}
              </>
            ) : null}
          </ScrollView>
        </View>
      </View>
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
    borderTopLeftRadius: radius.lg,
    borderTopRightRadius: radius.lg,
    padding: spacing.lg,
    maxHeight: '85%',
    gap: spacing.md,
  },
  head: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
  },
  title: { fontSize: fontSize.lg, fontWeight: '800', color: colors.ink, flex: 1 },
  close: { color: colors.brandDark, fontWeight: '700', fontSize: fontSize.sm },
  typeRow: { flexDirection: 'row', gap: spacing.sm },
  flex: { flex: 1 },
  list: { flexGrow: 0 },
  listContent: { gap: spacing.sm, paddingBottom: spacing.md },
  tableRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: radius.md,
    padding: spacing.md,
  },
  tableSelected: {
    borderColor: colors.brand,
    backgroundColor: colors.brandSoft,
  },
  pressed: { opacity: 0.7 },
  tableLabel: { fontSize: fontSize.md, fontWeight: '700', color: colors.ink },
  meta: { color: colors.muted, fontSize: fontSize.xs, lineHeight: 17 },
  addForm: { gap: spacing.sm },
  error: { color: colors.danger, fontSize: fontSize.xs },
});
