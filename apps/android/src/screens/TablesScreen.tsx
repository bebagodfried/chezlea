import React, { useCallback, useEffect, useMemo, useState } from 'react';
import {
  FlatList,
  Pressable,
  RefreshControl,
  StyleSheet,
  Text,
  useWindowDimensions,
  View,
} from 'react-native';
import { ArrowRight, Utensils } from 'lucide-react-native';
import type { ScreenProps } from '../navigation/types';
import { useCart } from '../cart/CartProvider';
import { useCatalogData } from '../data/remote';
import type { RestaurantTable } from '../types';
import { isTableAvailableForOrder } from '../utils';
import { AppScaffold, PageHeading } from '../components/AppChrome';
import { AddTableModal } from '../components/AddTableModal';
import { Button, EmptyState, LoadingBlock } from '../components/ui';
import { colors, fontSize, radius, spacing } from '../theme';

export function TablesScreen({ navigation, route }: ScreenProps<'Tables'>) {
  const { openScope } = useCart();
  const { data, loading, refreshing, error, refresh } = useCatalogData();
  const [addVisible, setAddVisible] = useState(false);
  const { width } = useWindowDimensions();
  const columns = width >= 700 ? 2 : 1;

  const addRequested = route.params?.addTable;

  useEffect(() => {
    if (!addRequested) return;
    navigation.setParams({ addTable: undefined });
    setAddVisible(true);
  }, [addRequested, navigation]);

  const tables = useMemo(
    () =>
      [...data.tables]
        .filter(table => table.active !== false)
        .sort((a, b) =>
          a.label.localeCompare(b.label, 'fr', { numeric: true }),
        ),
    [data.tables],
  );

  const startOrder = useCallback(
    async (table: RestaurantTable) => {
      await openScope('new', { type: 'sur_place', tableId: table.id });
      navigation.navigate('Catalog', { scope: 'new' });
    },
    [navigation, openScope],
  );

  if (loading) {
    return (
      <AppScaffold>
        <LoadingBlock label="Chargement des tables…" />
      </AppScaffold>
    );
  }

  return (
    <AppScaffold>
      <FlatList
        key={columns}
        data={tables}
        numColumns={columns}
        keyExtractor={table => String(table.id)}
        columnWrapperStyle={columns > 1 ? styles.columns : undefined}
        contentContainerStyle={styles.list}
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={() => void refresh({ force: true })}
            colors={[colors.brand]}
            tintColor={colors.brand}
          />
        }
        ListHeaderComponent={
          <View>
            <PageHeading title="Gestion des tables" />
            {error ? (
              <Text style={styles.error} accessibilityRole="alert">
                {error}
              </Text>
            ) : null}
            <Text style={styles.hint}>
              Touchez une table pour ouvrir une commande sur place, ou le
              bouton + pour en ajouter une.
            </Text>
          </View>
        }
        ListEmptyComponent={
          <EmptyState
            title="Aucune table active"
            message="Ajoutez une table avec le bouton + ou actualisez la liste."
            action={
              <Button
                label="Ajouter une table"
                onPress={() => setAddVisible(true)}
              />
            }
          />
        }
        renderItem={({ item: table }) => {
          const available = isTableAvailableForOrder(table);
          return (
            <Pressable
              onPress={() => {
                if (available) void startOrder(table);
              }}
              disabled={!available}
              accessibilityRole="button"
              accessibilityLabel={`Passer commande pour ${table.label}`}
              accessibilityState={{ disabled: !available }}
              style={({ pressed }) => [
                styles.tableCard,
                pressed && available ? styles.pressed : null,
                !available ? styles.unavailable : null,
              ]}
            >
              <View style={styles.tableIcon}>
                <Utensils size={20} color={colors.brand} />
              </View>
              <View style={styles.flex}>
                <Text style={styles.tableLabel}>{table.label}</Text>
                {!available ? (
                  <Text style={styles.unavailableLabel}>
                    {table.active === false ? 'Désactivée' : 'Occupée'}
                  </Text>
                ) : table.description ? (
                  <Text style={styles.tableDescription} numberOfLines={2}>
                    {table.description}
                  </Text>
                ) : (
                  <Text style={styles.tableMeta}>Disponible</Text>
                )}
              </View>
              <ArrowRight size={18} color={colors.muted} />
            </Pressable>
          );
        }}
      />
      <AddTableModal
        visible={addVisible}
        onClose={() => setAddVisible(false)}
        onCreated={() => void refresh({ force: true })}
      />
    </AppScaffold>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1 },
  list: {
    padding: spacing.lg,
    paddingBottom: 120,
    gap: spacing.md,
  },
  columns: { gap: spacing.md },
  hint: {
    color: colors.muted,
    fontSize: fontSize.sm,
    marginBottom: spacing.md,
  },
  error: {
    color: colors.warning,
    fontSize: fontSize.sm,
    marginBottom: spacing.md,
  },
  tableCard: {
    flex: 1,
    minHeight: 92,
    backgroundColor: colors.card,
    borderRadius: radius.lg,
    borderWidth: 1,
    borderColor: colors.border,
    padding: spacing.lg,
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
  },
  tableIcon: {
    width: 42,
    height: 42,
    borderRadius: radius.md,
    backgroundColor: colors.brandSoft,
    alignItems: 'center',
    justifyContent: 'center',
  },
  tableLabel: {
    color: colors.ink,
    fontSize: fontSize.md,
    fontWeight: '600',
  },
  tableDescription: {
    color: colors.muted,
    fontSize: fontSize.xs,
    marginTop: 2,
    lineHeight: 17,
  },
  tableMeta: {
    color: colors.muted,
    fontSize: fontSize.xs,
    marginTop: 2,
  },
  unavailable: { opacity: 0.55 },
  unavailableLabel: {
    color: colors.danger,
    fontSize: fontSize.xs,
    marginTop: 2,
  },
  pressed: { opacity: 0.75 },
});
