import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
  ActivityIndicator,
  FlatList,
  Pressable,
  RefreshControl,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import { RefreshCw } from 'lucide-react-native';
import { useCart } from '../cart/CartProvider';
import type { ScreenProps } from '../navigation/types';
import { useOrdersData } from '../data/remote';
import { useSync } from '../sync/SyncProvider';
import type { Order, Preparation, QueuedOrder } from '../types';
import { groupOrdersByTable, formatMoney, formatTime } from '../utils';
import { AppScaffold, PageHeading } from '../components/AppChrome';
import { Banner, Button, Card, EmptyState } from '../components/ui';
import { colors, fontSize, radius, spacing } from '../theme';
import { markPerf } from '../perf';

const prepLabels: Record<string, string> = {
  pending: 'Validée',
  preparing: 'Validée',
  ready: 'Validée',
  served: 'Servie',
};

function prepSummary(preparations: Preparation[] | undefined): string {
  if (!preparations?.length) return 'Commande validée';
  const counts = new Map<string, number>();
  for (const prep of preparations) {
    counts.set(prep.status, (counts.get(prep.status) ?? 0) + 1);
  }
  return Array.from(counts.entries())
    .map(([status, count]) => `${count} ${prepLabels[status] ?? status}`)
    .join(' · ');
}

function QueueRow({
  item,
  onRetry,
}: {
  item: QueuedOrder;
  onRetry: (localId: string) => void;
}) {
  const tone =
    item.status === 'rejected'
      ? 'danger'
      : item.status === 'uncertain'
        ? 'warning'
        : 'info';
  const label =
    item.status === 'rejected'
      ? 'Refusée par le serveur'
      : item.status === 'uncertain'
        ? 'Non confirmée — à vérifier'
        : 'En attente d’envoi';
  const where =
    item.snapshot.type === 'a_emporter'
      ? 'À emporter'
      : item.snapshot.tableLabel ?? 'Sur place';
  const itemCount = item.snapshot.items.reduce(
    (total, line) => total + line.quantity,
    0,
  );
  return (
    <Card style={styles.queueCard}>
      <View style={styles.rowBetween}>
        <View style={styles.flex}>
          <Text style={styles.queueTitle}>
            {item.snapshot.kind === 'complement'
              ? `Complément · commande #${item.snapshot.orderId}`
              : where}
          </Text>
          <Text style={styles.meta}>
            {itemCount} article{itemCount > 1 ? 's' : ''} ·{' '}
            {formatMoney(item.snapshot.total)} · {formatTime(item.createdAt)}
          </Text>
        </View>
        <View
          style={[
            styles.pill,
            tone === 'danger'
              ? styles.pillDanger
              : tone === 'warning'
                ? styles.pillWarning
                : styles.pillInfo,
          ]}
        >
          <Text
            style={[
              styles.pillText,
              tone === 'danger'
                ? styles.pillTextDanger
                : tone === 'warning'
                  ? styles.pillTextWarning
                  : styles.pillTextInfo,
            ]}
          >
            {label}
          </Text>
        </View>
      </View>
      {item.lastError ? (
        <Text style={styles.queueError}>{item.lastError}</Text>
      ) : (
        <Text style={styles.meta}>
          La demande n’est pas confirmée tant que le serveur n’a pas répondu.
        </Text>
      )}
      {item.status === 'rejected' || item.status === 'uncertain' ? (
        <Button
          label={
            item.status === 'rejected'
              ? 'Réessayer l’envoi'
              : 'Vérifier auprès du serveur'
          }
          size="sm"
          variant="secondary"
          onPress={() => onRetry(item.localId)}
        />
      ) : null}
    </Card>
  );
}

function OrderRow({
  order,
  onPress,
}: {
  order: Order;
  onPress: () => void;
}) {
  const paid = order.status === 'paid';
  return (
    <Pressable
      onPress={onPress}
      accessibilityRole="button"
      accessibilityLabel={`Commande ${order.id}, ${prepSummary(order.preparations)}`}
      style={({ pressed }) => [
        styles.orderRow,
        pressed ? styles.pressed : null,
      ]}
    >
      <View style={styles.flex}>
        <Text style={styles.orderId}>Commande #{order.id}</Text>
        <Text style={styles.meta}>
          {formatTime(order.created_at ?? new Date().toISOString())} ·{' '}
          {order.type === 'a_emporter' ? 'À emporter' : 'Sur place'}
        </Text>
        <Text style={styles.prep}>{prepSummary(order.preparations)}</Text>
      </View>
      <View style={styles.orderRight}>
        <Text style={styles.orderTotal}>
          {formatMoney(Number(order.solde ?? order.total))}
        </Text>
        <Text style={paid ? styles.paid : styles.open}>
          {paid ? 'Payée' : 'Ouverte'}
        </Text>
      </View>
    </Pressable>
  );
}

export function OrdersScreen({ navigation }: ScreenProps<'Orders'>) {
  const { openScope } = useCart();
  const { queue, retryQueueItem, syncNow } = useSync();
  const { data, loading, refreshing, error, refresh } = useOrdersData();
  const [retrying, setRetrying] = useState<string | null>(null);

  const groups = useMemo(() => groupOrdersByTable(data), [data]);
  const measured = useRef(false);

  useEffect(() => {
    if (measured.current || loading) return;
    measured.current = true;
    markPerf('orders.first_data', { orders: data.length });
  }, [data.length, loading]);

  const startNewOrder = useCallback(async () => {
    await openScope('new');
    navigation.navigate('Catalog', { scope: 'new' });
  }, [navigation, openScope]);

  const retry = useCallback(
    async (localId: string) => {
      setRetrying(localId);
      try {
        await retryQueueItem(localId);
      } finally {
        setRetrying(null);
      }
    },
    [retryQueueItem],
  );

  const header = (
    <View style={styles.header}>
      <PageHeading
        title="Gestion des commandes"
        right={
          <Pressable
            onPress={() => void refresh({ force: true })}
            accessibilityRole="button"
            accessibilityLabel="Actualiser les commandes"
            disabled={refreshing}
            style={({ pressed }) => [
              styles.refreshButton,
              pressed ? styles.pressed : null,
            ]}
          >
            {refreshing ? (
              <ActivityIndicator size="small" color={colors.brand} />
            ) : (
              <RefreshCw size={18} color={colors.brand} />
            )}
          </Pressable>
        }
      />

      {error ? <Banner tone="warning" message={error} /> : null}

      {queue.length ? (
        <View style={styles.queueSection}>
          <Text style={styles.sectionTitle}>Demandes non confirmées</Text>
          <Text style={styles.sectionSubtitle}>
            Conservées sur la tablette, renvoyées avec la même référence.
          </Text>
          {queue.map(item => (
            <QueueRow
              key={item.localId}
              item={item}
              onRetry={localId => {
                if (retrying) return;
                void retry(localId);
              }}
            />
          ))}
        </View>
      ) : null}

      {groups.length ? (
        <Text style={styles.sectionTitle}>Tables et commandes</Text>
      ) : null}
    </View>
  );

  if (loading) {
    return (
      <AppScaffold>
        <View style={styles.loading}>
          <ActivityIndicator color={colors.brand} size="large" />
          <Text style={styles.meta}>Chargement des commandes…</Text>
        </View>
      </AppScaffold>
    );
  }

  return (
    <AppScaffold>
      <FlatList
        data={groups}
        keyExtractor={group => group.key}
        ListHeaderComponent={header}
        contentContainerStyle={styles.list}
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={() => void refresh({ force: true })}
            colors={[colors.brand]}
            tintColor={colors.brand}
          />
        }
        ListEmptyComponent={
          <EmptyState
            title="Aucune commande ouverte"
            message="Créez une commande pour une table ou à emporter. Les commandes remises ou déjà réglées ne sont plus affichées."
            action={
              <Button
                label="Prendre une commande"
                onPress={() => void startNewOrder()}
              />
            }
          />
        }
        renderItem={({ item: group }) => (
          <Card style={styles.groupCard}>
            <View style={styles.groupHead}>
              <View style={styles.flex}>
                <Text style={styles.groupTitle}>{group.label}</Text>
                <Text style={styles.meta}>
                  {group.orders.length} commande
                  {group.orders.length > 1 ? 's' : ''}
                </Text>
              </View>
              <Text style={styles.groupTotal}>
                {formatMoney(group.total)}
              </Text>
            </View>
            <View style={styles.orderList}>
              {group.orders.map(order => (
                <OrderRow
                  key={order.id}
                  order={order}
                  onPress={() =>
                    navigation.navigate('OrderDetail', { orderId: order.id })
                  }
                />
              ))}
            </View>
          </Card>
        )}
        ListFooterComponent={
          <View style={styles.footer}>
            <Button
              label="Synchroniser la file locale"
              variant="ghost"
              onPress={() => void syncNow()}
            />
            <Text style={styles.footerText}>
              Les prix, le stock et les rôles sont vérifiés par le serveur. En
              cas de doute, synchronisez avant de valider une commande.
            </Text>
          </View>
        }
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
  header: { gap: spacing.md, marginBottom: spacing.sm },
  refreshButton: {
    width: 40,
    height: 40,
    borderRadius: radius.pill,
    borderWidth: 1,
    borderColor: colors.border,
    backgroundColor: colors.card,
    alignItems: 'center',
    justifyContent: 'center',
  },
  loading: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    gap: spacing.sm,
  },
  queueSection: { gap: spacing.sm },
  queueCard: {
    gap: spacing.sm,
    borderColor: '#fde68a',
    backgroundColor: '#fffbeb',
  },
  queueTitle: {
    color: colors.ink,
    fontSize: fontSize.sm,
    fontWeight: '600',
  },
  queueError: {
    color: colors.danger,
    fontSize: fontSize.xs,
    lineHeight: 17,
  },
  rowBetween: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.sm,
  },
  sectionTitle: {
    color: colors.ink,
    fontSize: fontSize.lg,
    fontWeight: '600',
    marginTop: spacing.xs,
  },
  sectionSubtitle: {
    color: colors.muted,
    fontSize: fontSize.xs,
    marginTop: -spacing.xs,
  },
  groupCard: { gap: spacing.sm, padding: spacing.lg },
  groupHead: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.sm,
  },
  groupTitle: {
    color: colors.ink,
    fontSize: fontSize.md,
    fontWeight: '600',
  },
  groupTotal: {
    color: colors.brand,
    fontSize: fontSize.md,
    fontWeight: '700',
  },
  orderList: { gap: 0 },
  orderRow: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.sm,
    borderTopWidth: StyleSheet.hairlineWidth,
    borderTopColor: colors.border,
    paddingVertical: spacing.md,
  },
  orderId: {
    color: colors.ink,
    fontSize: fontSize.sm,
    fontWeight: '600',
  },
  orderRight: { alignItems: 'flex-end', gap: 2 },
  orderTotal: {
    color: colors.ink,
    fontSize: fontSize.sm,
    fontWeight: '700',
  },
  meta: { color: colors.muted, fontSize: fontSize.xs, lineHeight: 17 },
  prep: { color: colors.brandDark, fontSize: fontSize.xs, marginTop: 2 },
  paid: { color: colors.success, fontSize: fontSize.xs, fontWeight: '600' },
  open: { color: colors.info, fontSize: fontSize.xs, fontWeight: '600' },
  pill: {
    borderRadius: radius.pill,
    paddingHorizontal: spacing.sm,
    paddingVertical: 4,
  },
  pillDanger: { backgroundColor: colors.dangerSoft },
  pillWarning: { backgroundColor: colors.warningSoft },
  pillInfo: { backgroundColor: colors.infoSoft },
  pillText: { fontSize: 10, fontWeight: '700' },
  pillTextDanger: { color: colors.danger },
  pillTextWarning: { color: colors.warning },
  pillTextInfo: { color: colors.info },
  footer: {
    alignItems: 'center',
    gap: spacing.xs,
    paddingTop: spacing.md,
  },
  footerText: {
    color: colors.muted,
    fontSize: fontSize.xs,
    lineHeight: 17,
    textAlign: 'center',
  },
  pressed: { opacity: 0.7 },
});
