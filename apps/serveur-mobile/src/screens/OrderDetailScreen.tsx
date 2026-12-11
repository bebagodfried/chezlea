import React, { useCallback, useMemo, useState } from 'react';
import {
   Alert,
   Pressable,
   RefreshControl,
   ScrollView,
   StyleSheet,
   Text,
   View,
} from 'react-native';
import { useFocusEffect } from '@react-navigation/native';
import type { ScreenProps } from '../navigation/types';
import { useActiveAuth } from '../auth/AuthProvider';
import { ApiError } from '../api/client';
import { fetchOrder, updatePreparation } from '../api/endpoints';
import { complementScope, useCart } from '../cart/CartProvider';
import { useSync } from '../sync/SyncProvider';
import type { Order, Preparation } from '../types';
import { formatDateTime, formatMoney } from '../utils';
import { AppScaffold, PageHeading } from '../components/AppChrome';
import {
   Badge,
   Banner,
   Button,
   Card,
   EmptyState,
   LoadingBlock,
   SectionTitle,
} from '../components/ui';
import { colors, fontSize, radius, spacing } from '../theme';

export function OrderDetailScreen({
   route,
   navigation,
}: ScreenProps<'OrderDetail'>) {
   const { orderId } = route.params;
   const { client, store } = useActiveAuth();
   const { openScope } = useCart();
   const { printTableTicket } = useSync();
   const [order, setOrder] = useState<Order | null>(null);
   const [loading, setLoading] = useState(true);
   const [refreshing, setRefreshing] = useState(false);
   const [error, setError] = useState<string | null>(null);
   const [printing, setPrinting] = useState(false);
   const [serving, setServing] = useState<number | null>(null);

   const mergeIntoCache = useCallback(
      async (next: Order) => {
         const cache = await store.loadOrders();
         if (!cache) return;
         await store.saveOrders({
            orders: cache.orders.map(entry =>
               entry.id === next.id ? next : entry,
            ),
            syncedAt: new Date().toISOString(),
         });
      },
      [store],
   );

   const load = useCallback(
      async (force: boolean) => {
         const cache = await store.loadOrders();
         const cached =
            cache?.orders.find(entry => entry.id === orderId) ?? null;
         if (cached) {
            setOrder(cached);
            setLoading(false);
         }
         if (force) setRefreshing(true);
         try {
            const fresh = await fetchOrder(client, orderId);
            setOrder(fresh);
            setError(null);
            await mergeIntoCache(fresh);
         } catch (caught) {
            if (caught instanceof ApiError && caught.status === 404) {
               setError(
                  'Cette commande n’est plus accessible avec votre compte.',
               );
            } else {
               setError(
                  caught instanceof Error
                     ? caught.message
                     : 'Actualisation impossible pour le moment.',
               );
            }
         } finally {
            setLoading(false);
            setRefreshing(false);
         }
      },
      [client, mergeIntoCache, orderId, store],
   );

   useFocusEffect(
      useCallback(() => {
         void load(false);
      }, [load]),
   );

   const addArticles = useCallback(async () => {
      if (!order) return;
      await openScope(complementScope(order.id), {
         type: order.type === 'a_emporter' ? 'a_emporter' : 'sur_place',
         tableId: order.table_id,
      });
      navigation.navigate('Catalog', { scope: complementScope(order.id) });
   }, [navigation, openScope, order]);

   const canServe = useCallback(
      (prep: Preparation) =>
         Boolean(
            order &&
               !['cancelled', 'canceled'].includes(order.status) &&
               prep.status !== 'served' &&
               prep.emise_le &&
               prep.items?.some(
                  item => !['cancelled', 'canceled'].includes(item.status),
               ),
         ),
      [order],
   );

   const handOver = useCallback(
      async (prep: Preparation) => {
         if (!order || serving !== null || !canServe(prep)) return;
         const prepId = prep.id;
         setServing(prepId);
         try {
            const fresh = await updatePreparation(
               client,
               prepId,
               prep.status,
               'served',
            );
            const next: Order = {
               ...order,
               preparations: (order.preparations ?? []).map(entry =>
                  entry.id === prepId ? { ...entry, ...fresh } : entry,
               ),
            };
            setOrder(next);
            await mergeIntoCache(next);
            const remaining = (next.preparations ?? []).some(
               entry =>
                  entry.status !== 'served' &&
                  entry.items?.some(
                     item => !['cancelled', 'canceled'].includes(item.status),
                  ),
            );
            if (!remaining) navigation.goBack();
         } catch (caught) {
            Alert.alert(
               'Remise non confirmée',
               caught instanceof Error
                  ? caught.message
                  : 'Actualisez avant de réessayer.',
            );
            void load(true);
         } finally {
            setServing(null);
         }
      },
      [canServe, client, load, mergeIntoCache, navigation, order, serving],
   );

   const printTable = useCallback(async () => {
      if (!order || printing) return;
      Alert.alert(
         'Ticket de table',
         'Envoyer le ticket de table à l’imprimante caisse ? Il ne s’agit pas d’un reçu de paiement.',
         [
            { text: 'Annuler', style: 'cancel' },
            {
               text: 'Imprimer',
               onPress: () => {
                  setPrinting(true);
                  printTableTicket(order)
                     .then(job => {
                        if (job.state === 'sent') {
                           Alert.alert(
                              'Ticket transmis',
                              'L’imprimante caisse a accepté les données. Vérifiez que le papier est bien sorti et découpé.',
                           );
                        } else if (job.state === 'skipped') {
                           Alert.alert(
                              'Aucun ticket',
                              job.error ?? 'Rien à imprimer.',
                           );
                        } else {
                           Alert.alert(
                              job.state === 'uncertain'
                                 ? 'Impression incertaine'
                                 : 'Impression échouée',
                              job.error ??
                                 'Vérifiez l’imprimante caisse avant de relancer une impression.',
                           );
                        }
                     })
                     .catch(caught => {
                        Alert.alert(
                           'Impression impossible',
                           caught instanceof Error
                              ? caught.message
                              : 'Réessayez.',
                        );
                     })
                     .finally(() => setPrinting(false));
               },
            },
         ],
      );
   }, [order, printTableTicket, printing]);

   const preparations = useMemo(() => {
      if (!order) return [];
      return order.preparations ?? [];
   }, [order]);

   if (loading && !order) {
      return (
         <AppScaffold
            back
            onBack={() => navigation.goBack()}
            showNav={false}
         >
            <LoadingBlock label="Chargement de la commande…" />
         </AppScaffold>
      );
   }

   if (!order) {
      return (
         <AppScaffold
            back
            onBack={() => navigation.goBack()}
            showNav={false}
         >
            <View style={styles.empty}>
               <EmptyState
                  title="Commande indisponible"
                  message={
                     error ??
                     'Cette commande n’est pas présente sur cet appareil.'
                  }
                  action={
                     <Button
                        label="Réessayer"
                        onPress={() => {
                           setLoading(true);
                           void load(true);
                        }}
                     />
                  }
               />
            </View>
         </AppScaffold>
      );
   }

   const canAdd = order.status === 'pending';

   return (
      <AppScaffold
         back
         onBack={() => navigation.goBack()}
         showNav={false}
      >
         <ScrollView
            contentContainerStyle={styles.content}
            refreshControl={
               <RefreshControl
                  refreshing={refreshing}
                  onRefresh={() => void load(true)}
                  colors={[colors.brand]}
                  tintColor={colors.brand}
               />
            }
         >
            <PageHeading
               title={`Commande #${order.id}`}
               right={
                  <Pressable
                     onPress={() => navigation.navigate('Printers')}
                     accessibilityRole="button"
                     accessibilityLabel="Ouvrir les réglages d’impression"
                     hitSlop={10}
                  >
                     <Text style={styles.headerAction}>Imprimantes</Text>
                  </Pressable>
               }
            />

            {error ? <Banner tone="warning" message={error} /> : null}

            <Card style={styles.summary}>
               <View style={styles.summaryHead}>
                  <Text style={styles.table} accessibilityRole="header">
                     {order.type === 'a_emporter'
                        ? 'À emporter'
                        : order.table ?? 'Sur place'}
                  </Text>
                  <Badge
                     label={order.status === 'paid' ? 'Payée' : 'Ouverte'}
                     tone={order.status === 'paid' ? 'success' : 'info'}
                  />
               </View>
               <Text style={styles.meta}>
                  Serveur : {order.server?.name ?? '—'} ·{' '}
                  {formatDateTime(order.created_at)}
               </Text>
               <View style={styles.moneyRow}>
                  <Text style={styles.meta}>Solde à régler en caisse</Text>
                  <Text style={styles.money}>
                     {formatMoney(Number(order.solde ?? order.total))}
                  </Text>
               </View>
               {order.commentaire ? (
                  <Text style={styles.comment}>
                     Consigne : {order.commentaire}
                  </Text>
               ) : null}
               <Text style={styles.warning}>
                  L’espace serveur ne gère ni encaissement, ni remboursement, ni
                  annulation.
               </Text>
            </Card>

            <View style={styles.actions}>
               <Button
                  label="Ajouter des articles"
                  onPress={() => void addArticles()}
                  disabled={!canAdd}
                  style={styles.flex}
               />
               <Button
                  label={printing ? 'Envoi…' : 'Ticket de table'}
                  variant="secondary"
                  loading={printing}
                  onPress={() => void printTable()}
               />
            </View>
            {!canAdd ? (
               <Text style={styles.meta}>
                  Cette commande n’accepte plus de complément.
               </Text>
            ) : null}

            <SectionTitle title="Bons de commande" />
            {preparations.length ? (
               preparations.map(prep => {
                  const items = prep.items ?? [];
                  return (
                     <Card key={prep.id} style={styles.prepCard}>
                        <View style={styles.prepHead}>
                           <Text style={styles.prepTitle}>
                              Bon n° {prep.numero} · commande #{prep.order_id}
                           </Text>
                           <Badge
                              label={
                                 prep.status === 'served'
                                    ? 'Servie / remise'
                                    : prep.status === 'ready'
                                      ? 'Prêt à servir'
                                      : prep.status === 'preparing'
                                        ? 'En préparation'
                                        : 'En attente cuisine'
                              }
                              tone={
                                 prep.status === 'served'
                                    ? 'success'
                                    : prep.status === 'ready'
                                      ? 'brand'
                                      : 'info'
                              }
                           />
                        </View>
                        {prep.commentaire ? (
                           <Text style={styles.comment}>
                              Consigne du bon : {prep.commentaire}
                           </Text>
                        ) : null}
                        <View style={styles.itemList}>
                           {items.map(item => (
                              <View key={item.id} style={styles.itemRow}>
                                 <Text style={styles.itemQty}>
                                    {item.quantity}×
                                 </Text>
                                 <View style={styles.flex}>
                                    <Text style={styles.itemName}>
                                       {item.name ?? 'Article'}
                                    </Text>
                                    {item.commentaire ? (
                                       <Text style={styles.itemComment}>
                                          {item.commentaire}
                                       </Text>
                                    ) : null}
                                 </View>
                              </View>
                           ))}
                           {!items.length ? (
                              <Text style={styles.meta}>
                                 Aucun article chargé.
                              </Text>
                           ) : null}
                        </View>
                        {canServe(prep) ? (
                           <Button
                              label="Servie / remise"
                              size="sm"
                              loading={serving === prep.id}
                              disabled={serving !== null}
                              onPress={() => void handOver(prep)}
                           />
                        ) : null}
                     </Card>
                  );
               })
            ) : (
               <Card>
                  <Text style={styles.meta}>Aucun bon sur cette commande.</Text>
               </Card>
            )}

            {order.items?.length ? (
               <>
                  <SectionTitle title="Articles de la commande" />
                  <Card style={styles.prepCard}>
                     {order.items.map(item => (
                        <View key={item.id} style={styles.itemRow}>
                           <Text style={styles.itemQty}>{item.quantity}×</Text>
                           <View style={styles.flex}>
                              <Text style={styles.itemName}>
                                 {item.name ?? 'Article'}
                              </Text>
                              {item.commentaire ? (
                                 <Text style={styles.itemComment}>
                                    {item.commentaire}
                                 </Text>
                              ) : null}
                           </View>
                           <Text style={styles.itemPrice}>
                              {formatMoney(Number(item.price) * item.quantity)}
                           </Text>
                        </View>
                     ))}
                  </Card>
               </>
            ) : null}
         </ScrollView>
      </AppScaffold>
   );
}

const styles = StyleSheet.create({
   empty: { flex: 1, padding: spacing.lg, justifyContent: 'center' },
   content: {
      padding: spacing.lg,
      paddingBottom: spacing.xxl,
      gap: spacing.md,
   },
   flex: { flex: 1 },
   headerAction: {
      color: colors.brandDark,
      fontWeight: '600',
      fontSize: fontSize.sm,
   },
   summary: { gap: spacing.sm },
   summaryHead: {
      flexDirection: 'row',
      justifyContent: 'space-between',
      alignItems: 'center',
      gap: spacing.sm,
   },
   table: {
      fontSize: fontSize.xl,
      fontWeight: '900',
      color: colors.ink,
      flex: 1,
   },
   meta: { color: colors.muted, fontSize: fontSize.sm, lineHeight: 19 },
   moneyRow: {
      flexDirection: 'row',
      justifyContent: 'space-between',
      alignItems: 'center',
      borderTopWidth: StyleSheet.hairlineWidth,
      borderTopColor: colors.border,
      paddingTop: spacing.sm,
   },
   money: { fontSize: fontSize.lg, fontWeight: '900', color: colors.brandDark },
   comment: {
      color: colors.ink,
      fontSize: fontSize.sm,
      lineHeight: 19,
      fontWeight: '600',
   },
   warning: {
      color: colors.muted,
      fontSize: fontSize.xs,
      lineHeight: 17,
      fontStyle: 'italic',
   },
   actions: { flexDirection: 'row', gap: spacing.sm },
   prepCard: { gap: spacing.sm },
   prepHead: {
      flexDirection: 'row',
      justifyContent: 'space-between',
      alignItems: 'center',
      gap: spacing.sm,
   },
   prepTitle: {
      fontSize: fontSize.md,
      fontWeight: '800',
      color: colors.ink,
      flex: 1,
   },
   itemList: { gap: spacing.sm },
   itemRow: { flexDirection: 'row', gap: spacing.sm, alignItems: 'flex-start' },
   itemQty: {
      fontWeight: '900',
      color: colors.brandDark,
      minWidth: 28,
      fontSize: fontSize.sm,
   },
   itemName: { color: colors.ink, fontSize: fontSize.sm, fontWeight: '700' },
   itemComment: { color: colors.muted, fontSize: fontSize.xs, marginTop: 2 },
   itemPrice: { color: colors.ink, fontSize: fontSize.sm, fontWeight: '700' },
   pill: {
      borderRadius: radius.pill,
      paddingHorizontal: spacing.sm,
      paddingVertical: 3,
   },
});
