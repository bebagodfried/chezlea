import React, { useCallback, useMemo, useState } from 'react';
import {
  Alert,
  KeyboardAvoidingView,
  Platform,
  Pressable,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  View,
} from 'react-native';
import type { ScreenProps } from '../navigation/types';
import { useCart } from '../cart/CartProvider';
import { useCatalogData } from '../data/remote';
import { useSync } from '../sync/SyncProvider';
import type { CreateOrderPayload, QueuedOrderSnapshot } from '../types';
import { createRequestKey, formatMoney } from '../utils';
import { TablePicker } from '../components/TablePicker';
import { AppScaffold, PageHeading } from '../components/AppChrome';
import {
  Banner,
  Button,
  Card,
  Divider,
  EmptyState,
  Field,
  SectionTitle,
} from '../components/ui';
import { colors, fontSize, radius, spacing } from '../theme';

export function CartScreen({ navigation }: ScreenProps<'Cart'>) {
  const {
    scope,
    draft,
    itemCount,
    totalCentimes,
    isComplement,
    complementOrderId,
    setQuantity,
    setLineComment,
    removeLine,
    setComment,
    setType,
    setTable,
    clear,
  } = useCart();
  const { data: catalog, refresh } = useCatalogData();
  const { submitOrder } = useSync();
  const [pickerVisible, setPickerVisible] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [submitting, setSubmitting] = useState(false);

  const tables = catalog.tables;
  const selectedTable =
    tables.find((table) => table.id === draft.tableId) ?? null;

  const label = useMemo(() => {
    if (draft.type === 'a_emporter') return 'À emporter';
    return selectedTable?.label ?? 'Table non choisie';
  }, [draft.type, selectedTable]);

  const submit = useCallback(async () => {
    setError(null);
    if (!draft.items.length) {
      setError('Ajoutez au moins un article avant de valider.');
      return;
    }
    if (!isComplement && draft.type === 'sur_place' && !draft.tableId) {
      setError('Choisissez une table pour une commande sur place.');
      return;
    }
    setSubmitting(true);
    const key = createRequestKey();
    const payload: CreateOrderPayload = {
      cle_idempotence: key,
      type: draft.type,
      table_id: draft.type === 'sur_place' ? draft.tableId : null,
      commentaire: draft.comment.trim() ? draft.comment.trim() : null,
      items: draft.items.map((item) => ({
        article_id: item.articleId,
        quantity: item.quantity,
        commentaire: item.comment.trim() ? item.comment.trim() : null,
      })),
    };
    const snapshot: QueuedOrderSnapshot = {
      kind: isComplement ? 'complement' : 'order',
      orderId: complementOrderId ?? undefined,
      tableId: payload.table_id,
      tableLabel:
        payload.type === 'a_emporter' ? null : selectedTable?.label ?? null,
      type: payload.type,
      commentaire: payload.commentaire,
      total: totalCentimes,
      items: draft.items.map((item) => ({
        articleId: item.articleId,
        name: item.name,
        price: item.price,
        quantity: item.quantity,
        commentaire: item.comment.trim() ? item.comment.trim() : null,
      })),
    };

    try {
      const outcome = await submitOrder({ payload, snapshot });

      if (outcome.status === 'rejected') {
        // Keep the draft: the server refused the contents, so the user must be
        // able to correct the lines instead of rebuilding the complement.
        setError(
          `${outcome.message}\n\nCorrigez les articles concernés puis renvoyez, ou revenez à la commande si elle n’accepte plus de complément. La demande refusée reste enregistrée dans « Demandes non confirmées ».`,
        );
        return;
      }

      if (outcome.status === 'confirmed') {
        // Replace the whole flow (order → catalog → cart) so the Cart screen
        // cannot bounce back into the closed complement scope.
        navigation.reset({
          index: 1,
          routes: [
            { name: 'Orders' },
            { name: 'OrderDetail', params: { orderId: outcome.orderId } },
          ],
        });
        await clear();
        Alert.alert(
          isComplement ? 'Complément confirmé' : 'Commande confirmée',
          isComplement
            ? `Les articles ont été ajoutés à la commande #${outcome.orderId}. Les tickets d’impression sont traités séparément ; contrôlez le papier.`
            : `Le serveur a confirmé la commande #${outcome.orderId}. Les tickets d’impression sont traités séparément ; contrôlez le papier.`,
          [{ text: 'Compris' }],
        );
        return;
      }

      // The request is durably queued: leave the cart and show it in the
      // pending list so it is not typed a second time.
      navigation.reset({ index: 0, routes: [{ name: 'Orders' }] });
      await clear();
      Alert.alert(
        'Commande non confirmée',
        `${outcome.message}\n\nElle reste enregistrée sur cette tablette et sera renvoyée avec la même référence. Ne la ressaisissez pas.`,
        [{ text: 'Compris' }],
      );
    } catch (caught) {
      setError(
        caught instanceof Error
          ? caught.message
          : 'Validation impossible. Le panier est conservé.',
      );
    } finally {
      setSubmitting(false);
    }
  }, [
    clear,
    complementOrderId,
    draft,
    isComplement,
    navigation,
    selectedTable,
    submitOrder,
    totalCentimes,
  ]);

  const confirmSubmit = () => {
    if (submitting) return;
    if (!isComplement && draft.type === 'sur_place' && !draft.tableId) {
      setError('Choisissez une table pour une commande sur place.');
      return;
    }
    setError(null);
    const lines = draft.items
      .map((item) => `${item.quantity}× ${item.name}`)
      .join('\n');
    Alert.alert(
      isComplement ? 'Envoyer le complément' : 'Valider la commande',
      `${label}\n\n${lines}\n\nTotal : ${formatMoney(totalCentimes)}\n\nLe serveur vérifiera les prix et le stock.`,
      [
        { text: 'Annuler', style: 'cancel' },
        { text: 'Envoyer', onPress: () => void submit() },
      ],
    );
  };

  if (!draft.items.length) {
    return (
      <AppScaffold back onBack={() => navigation.goBack()} showNav={false}>
        <View style={styles.empty}>
          <EmptyState
            title="Panier vide"
            message={
              isComplement
                ? 'Ajoutez des articles depuis la carte pour compléter cette commande.'
                : 'Parcourez la carte puis touchez « Ajouter » sur les articles souhaités.'
            }
            action={
              <Button
                label="Parcourir la carte"
                onPress={() => navigation.navigate('Catalog', { scope })}
              />
            }
          />
        </View>
      </AppScaffold>
    );
  }

  return (
    <AppScaffold back onBack={() => navigation.goBack()} showNav={false}>
      <KeyboardAvoidingView
        style={styles.flex}
        behavior={Platform.OS === 'ios' ? 'padding' : undefined}
      >
        <ScrollView
          contentContainerStyle={styles.content}
          keyboardShouldPersistTaps="handled"
        >
          <PageHeading
            title={isComplement ? 'Compléter la commande' : 'Panier'}
            subtitle={
              isComplement
                ? 'Les lignes existantes restent inchangées.'
                : 'Vérifiez les articles avant de valider.'
            }
          />

          {error ? <Banner tone="danger" message={error} /> : null}

          {isComplement ? (
            <Banner
              tone="info"
              message={`Complément de la commande #${complementOrderId}. La table et le type sont verrouillés.`}
            />
          ) : (
            <Pressable
              onPress={() => setPickerVisible(true)}
              accessibilityRole="button"
              accessibilityLabel={`Table ou type : ${label}`}
              style={({ pressed }) => [
                styles.tableChip,
                pressed ? styles.pressed : null,
              ]}
            >
              <View style={styles.flex}>
                <Text style={styles.tableChipLabel}>{label}</Text>
                <Text style={styles.tableChipMeta}>
                  {draft.type === 'sur_place'
                    ? 'Commande sur place'
                    : 'Commande à emporter'}{' '}
                  · Touchez pour changer
                </Text>
              </View>
            </Pressable>
          )}

          <SectionTitle
            title="Articles"
            subtitle={`${itemCount} article${itemCount > 1 ? 's' : ''} dans le panier`}
          />
          {draft.items.map((item) => (
            <Card key={item.articleId} style={styles.lineCard}>
              <View style={styles.lineHead}>
                <View style={styles.flex}>
                  <Text style={styles.lineName}>{item.name}</Text>
                  <Text style={styles.linePrice}>
                    {formatMoney(item.price)} l’unité
                  </Text>
                </View>
                <Pressable
                  onPress={() => removeLine(item.articleId)}
                  hitSlop={10}
                  accessibilityRole="button"
                  accessibilityLabel={`Retirer ${item.name} du panier`}
                >
                  <Text style={styles.remove}>Retirer</Text>
                </Pressable>
              </View>

              <View style={styles.qtyRow}>
                <Pressable
                  onPress={() => setQuantity(item.articleId, item.quantity - 1)}
                  style={styles.qtyButton}
                  accessibilityRole="button"
                  accessibilityLabel={`Diminuer la quantité de ${item.name}`}
                >
                  <Text style={styles.qtyButtonText}>−</Text>
                </Pressable>
                <Text
                  style={styles.qtyValue}
                  accessibilityLabel={`Quantité ${item.quantity}`}
                >
                  {item.quantity}
                </Text>
                <Pressable
                  onPress={() => setQuantity(item.articleId, item.quantity + 1)}
                  style={styles.qtyButton}
                  accessibilityRole="button"
                  accessibilityLabel={`Augmenter la quantité de ${item.name}`}
                >
                  <Text style={styles.qtyButtonText}>+</Text>
                </Pressable>
                <Text style={styles.lineTotal}>
                  {formatMoney(item.price * item.quantity)}
                </Text>
              </View>

              <TextInput
                value={item.comment}
                onChangeText={(value) => setLineComment(item.articleId, value)}
                placeholder="Consigne pour cet article (ex. sans piment)"
                placeholderTextColor={colors.muted}
                style={styles.lineComment}
                accessibilityLabel={`Consigne pour ${item.name}`}
                maxLength={1000}
                multiline
              />
            </Card>
          ))}

          <SectionTitle title="Commande" />
          <Card style={styles.noteCard}>
            <Field
              label="Consigne générale (facultatif)"
              inputProps={{
                value: draft.comment,
                onChangeText: setComment,
                placeholder: 'Allergie, service, précision…',
                multiline: true,
                maxLength: 1000,
              }}
            />
          </Card>

          <Card style={styles.totalCard}>
            <View style={styles.totalRow}>
              <Text style={styles.totalLabel}>Total</Text>
              <Text style={styles.totalValue}>{formatMoney(totalCentimes)}</Text>
            </View>
            <Divider />
            <Text style={styles.legal}>
              Le serveur vérifie les prix, le stock et le rôle avant de
              confirmer. Le paiement se fait en caisse, jamais depuis cet écran.
            </Text>
          </Card>

          <Button
            label={
              submitting
                ? 'Envoi en cours…'
                : isComplement
                  ? 'Envoyer le complément'
                  : 'Valider la commande'
            }
            size="lg"
            loading={submitting}
            onPress={confirmSubmit}
          />
          <Button
            label="Continuer la sélection"
            variant="ghost"
            onPress={() => navigation.navigate('Catalog', { scope })}
          />
        </ScrollView>
      </KeyboardAvoidingView>

      <TablePicker
        visible={pickerVisible}
        onClose={() => setPickerVisible(false)}
        tables={tables}
        type={draft.type === 'a_emporter' ? 'a_emporter' : 'sur_place'}
        selectedTableId={draft.tableId}
        allowEdit={!isComplement}
        onSelectType={setType}
        onSelectTable={setTable}
        onTableCreated={() => void refresh({ force: true })}
      />
    </AppScaffold>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1 },
  empty: { flex: 1, padding: spacing.lg, justifyContent: 'center' },
  content: { padding: spacing.lg, paddingBottom: spacing.xxl, gap: spacing.md },
  tableChip: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: colors.card,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.brand,
    padding: spacing.md,
  },
  tableChipLabel: { color: colors.ink, fontSize: fontSize.md, fontWeight: '800' },
  tableChipMeta: { color: colors.muted, fontSize: fontSize.xs, marginTop: 2 },
  lineCard: { gap: spacing.sm },
  lineHead: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    gap: spacing.sm,
  },
  lineName: { color: colors.ink, fontSize: fontSize.md, fontWeight: '800' },
  linePrice: { color: colors.muted, fontSize: fontSize.xs },
  remove: { color: colors.danger, fontSize: fontSize.sm, fontWeight: '700' },
  qtyRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
  },
  qtyButton: {
    width: 40,
    height: 40,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    backgroundColor: colors.card,
    alignItems: 'center',
    justifyContent: 'center',
  },
  qtyButtonText: { color: colors.brandDark, fontSize: fontSize.lg, fontWeight: '900' },
  qtyValue: {
    minWidth: 32,
    textAlign: 'center',
    fontSize: fontSize.md,
    fontWeight: '900',
    color: colors.ink,
  },
  lineTotal: {
    marginLeft: 'auto',
    color: colors.brandDark,
    fontSize: fontSize.md,
    fontWeight: '900',
  },
  lineComment: {
    minHeight: 44,
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: radius.sm,
    paddingHorizontal: spacing.sm,
    paddingVertical: spacing.sm,
    color: colors.ink,
    fontSize: fontSize.sm,
    textAlignVertical: 'top',
  },
  noteCard: { padding: spacing.md },
  totalCard: { gap: spacing.sm },
  totalRow: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
  },
  totalLabel: { fontSize: fontSize.lg, fontWeight: '800', color: colors.ink },
  totalValue: { fontSize: fontSize.xl, fontWeight: '900', color: colors.brandDark },
  legal: { color: colors.muted, fontSize: fontSize.xs, lineHeight: 17 },
  pressed: { opacity: 0.75 },
});
