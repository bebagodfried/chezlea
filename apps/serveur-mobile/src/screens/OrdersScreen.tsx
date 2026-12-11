import React, { useCallback, useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import {
  ActivityIndicator,
  Alert,
  FlatList,
  Pressable,
  RefreshControl,
  StyleSheet,
  Text,
  View,
} from 'react-native';
import { useActiveAuth, useAuth } from '../auth/AuthProvider';
import { useCart } from '../cart/CartProvider';
import type { ScreenProps } from '../navigation/types';
import { useOrdersData } from '../data/remote';
import { useSync } from '../sync/SyncProvider';
import type { Order, Preparation, QueuedOrder } from '../types';
import { groupOrdersByTable, formatMoney, formatTime, displayName } from '../utils';
import { Screen } from '../components/Screen';
import { SyncStatusCard } from '../components/SyncStatusCard';
import {
  Banner,
  Button,
  Card,
  EmptyState,
  LoadingBlock,
  SectionTitle,
} from '../components/ui';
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
      <View style={styles.queueActions}>
        {item.status === 'rejected' ? (
          <Button
            label="Réessayer l’envoi"
            size="sm"
            variant="secondary"
            onPress={() => onRetry(item.localId)}
          />
        ) : null}
        {item.status === 'uncertain' ? (
          <Button
            label="Vérifier auprès du serveur"
            size="sm"
            variant="secondary"
            onPress={() => onRetry(item.localId)}
          />
        ) : null}
      </View>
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
      style={({ pressed }) => [styles.orderRow, pressed ? styles.pressed : null]}
    >
      <View style={styles.orderHead}>
        <Text style={styles.orderId}>Commande #{order.id}</Text>
        <Text style={styles.orderTotal}>{formatMoney(Number(order.solde ?? order.total))}</Text>
      </View>
      <View style={styles.orderMetaRow}>
        <Text style={styles.meta}>
          {formatTime(order.created_at ?? new Date().toISOString())} ·{' '}
          {order.type === 'a_emporter' ? 'À emporter' : 'Sur place'}
        </Text>
        {paid ? (
          <Text style={styles.paid}>Payée</Text>
        ) : (
          <Text style={styles.open}>Ouverte</Text>
        )}
      </View>
      <Text style={styles.prep}>{prepSummary(order.preparations)}</Text>
    </Pressable>
  );
}

export function OrdersScreen({ navigation }: ScreenProps<'Orders'>) {
  const { user } = useActiveAuth();
  const { logout } = useAuth();
  const { openScope } = useCart();
  const { queue, retryQueueItem, syncNow } = useSync();
  const { data, loading, refreshing, error, refresh } = useOrdersData();
  const [retrying, setRetrying] = useState<string | null>(null);

  useLayoutEffect(() => {
    navigation.setOptions({
      headerRight: () => (
        <Pressable
          onPress={() => navigation.navigate('Printers')}
          accessibilityRole="button"
          accessibilityLabel="Ouvrir les réglages d’impression"
          hitSlop={12}
        >
          <Text style={styles.headerAction}>Imprimantes</Text>
        </Pressable>
      ),
    });
  }, [navigation]);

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

  const confirmLogout = () => {
    Alert.alert(
      'Se déconnecter',
      'Les commandes non confirmées et les paniers restent enregistrés sur cette tablette.',
      [
        { text: 'Annuler', style: 'cancel' },
        { text: 'Se déconnecter', style: 'destructive', onPress: () => void logout() },
      ],
    );
  };

  const header = (
    <View style={styles.header}>
      <Card style={styles.sessionCard}>
        <View style={styles.flex}>
          <Text style={styles.sessionLabel}>Connecté comme</Text>
          <Text style={styles.sessionName} numberOfLines={1}>
            {displayName(user)}
          </Text>
        </View>
        <Button
          label="Déconnexion"
          variant="secondary"
          size="sm"
          onPress={confirmLogout}
          accessibilityLabel="Se déconnecter"
        />
      </Card>

      <SyncStatusCard />

      <View style={styles.actionsRow}>
        <Button
          label="Nouvelle commande"
          onPress={() => void startNewOrder()}
          style={styles.flex}
        />
        <Button
          label="Actualiser"
          variant="secondary"
          loading={refreshing}
          onPress={() => void refresh({ force: true })}
        />
      </View>

      {error ? <Banner tone="warning" message={error} /> : null}

      {queue.length ? (
        <View style={styles.queueSection}>
          <SectionTitle
            title="Demandes non confirmées"
            subtitle="Conservées sur la tablette, renvoyées avec la même référence."
          />
          {queue.map((item) => (
            <QueueRow
              key={item.localId}
              item={item}
              onRetry={(localId) => {
                if (retrying) return;
                void retry(localId);
              }}
            />
          ))}
        </View>
      ) : null}

      <View style={styles.sectionHead}>
        <SectionTitle title="Commandes" />
      </View>
    </View>
  );

  if (loading) {
    return (
      <Screen>
        <LoadingBlock label="Chargement des commandes…" />
      </Screen>
    );
  }

  return (
    <Screen style={styles.screen}>
      <FlatList
        data={groups}
        keyExtractor={(group) => group.key}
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
              <Text style={styles.groupTitle}>{group.label}</Text>
              <Text style={styles.groupTotal}>{formatMoney(group.total)}</Text>
            </View>
            <View style={styles.groupMetaRow}>
              <Text style={styles.meta}>
                {group.orders.length} commande{group.orders.length > 1 ? 's' : ''}
              </Text>
            </View>
            <View style={styles.orderList}>
              {group.orders.map((order) => (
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
      {refreshing ? (
        <View style={styles.refreshBadge} accessibilityElementsHidden>
          <ActivityIndicator size="small" color={colors.brand} />
          <Text style={styles.refreshText}>Actualisation…</Text>
        </View>
      ) : null}
    </Screen>
  );
}

const styles = StyleSheet.create({
  screen: { padding: 0 },
  list: { padding: spacing.lg, paddingBottom: spacing.xxl, gap: spacing.md },
  header: { gap: spacing.md, marginBottom: spacing.sm },
  sessionCard: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    paddingVertical: spacing.md,
    paddingHorizontal: spacing.lg,
  },
  sessionLabel: {
    fontSize: 11,
    fontWeight: '800',
    color: colors.muted,
    textTransform: 'uppercase',
    letterSpacing: 1,
  },
  sessionName: {
    marginTop: 2,
    fontSize: fontSize.md,
    fontWeight: '800',
    color: colors.ink,
  },
  actionsRow: { flexDirection: 'row', gap: spacing.sm },
  flex: { flex: 1 },
  queueSection: { gap: spacing.sm },
  queueCard: { gap: spacing.sm },
  queueTitle: { fontSize: fontSize.md, fontWeight: '800', color: colors.ink },
  queueError: { fontSize: fontSize.xs, color: colors.danger, lineHeight: 17 },
  queueActions: { flexDirection: 'row', justifyContent: 'flex-end' },
  rowBetween: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.sm,
  },
  pill: {
    borderRadius: radius.pill,
    paddingHorizontal: spacing.sm,
    paddingVertical: 3,
    maxWidth: 160,
  },
  pillText: { fontSize: 11, fontWeight: '800' },
  pillInfo: { backgroundColor: colors.infoSoft },
  pillTextInfo: { color: colors.info },
  pillWarning: { backgroundColor: colors.warningSoft },
  pillTextWarning: { color: colors.warning },
  pillDanger: { backgroundColor: colors.dangerSoft },
  pillTextDanger: { color: colors.danger },
  sectionHead: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'flex-end',
  },
  groupCard: { gap: spacing.sm, padding: spacing.md },
  groupHead: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
  },
  groupTitle: { fontSize: fontSize.lg, fontWeight: '900', color: colors.ink },
  groupTotal: { fontSize: fontSize.md, fontWeight: '800', color: colors.brandDark },
  groupMetaRow: { flexDirection: 'row', justifyContent: 'space-between' },
  orderList: { gap: spacing.sm, marginTop: spacing.xs },
  orderRow: {
    borderTopWidth: StyleSheet.hairlineWidth,
    borderTopColor: colors.border,
    paddingTop: spacing.sm,
    gap: 4,
  },
  pressed: { opacity: 0.6 },
  orderHead: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
  },
  orderId: { fontSize: fontSize.md, fontWeight: '800', color: colors.ink },
  orderTotal: { fontSize: fontSize.md, fontWeight: '800', color: colors.ink },
  orderMetaRow: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
  },
  meta: { color: colors.muted, fontSize: fontSize.xs },
  open: { color: colors.info, fontSize: fontSize.xs, fontWeight: '800' },
  paid: { color: colors.success, fontSize: fontSize.xs, fontWeight: '800' },
  prep: { color: colors.muted, fontSize: fontSize.xs },
  headerAction: { color: colors.white, fontWeight: '700', fontSize: fontSize.sm },
  footer: { gap: spacing.sm, marginTop: spacing.lg },
  footerText: {
    color: colors.muted,
    fontSize: fontSize.xs,
    lineHeight: 17,
    textAlign: 'center',
  },
  refreshBadge: {
    position: 'absolute',
    top: spacing.sm,
    right: spacing.lg,
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.xs,
    backgroundColor: colors.card,
    borderRadius: radius.pill,
    borderWidth: StyleSheet.hairlineWidth,
    borderColor: colors.border,
    paddingHorizontal: spacing.sm,
    paddingVertical: 4,
  },
  refreshText: { color: colors.muted, fontSize: 11 },
});
