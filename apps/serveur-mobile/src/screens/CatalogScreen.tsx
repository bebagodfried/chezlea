import React, {
  useCallback,
  useEffect,
  useLayoutEffect,
  useMemo,
  useRef,
  useState,
} from 'react';
import {
  FlatList,
  Pressable,
  RefreshControl,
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
import type { Article } from '../types';
import { formatMoney, formatTime } from '../utils';
import { ArticlePhoto } from '../components/ArticlePhoto';
import { StockAlertIndicator } from '../components/StockAlertIndicator';
import { TablePicker } from '../components/TablePicker';
import { Screen } from '../components/Screen';
import {
  Banner,
  Button,
  Card,
  EmptyState,
  LoadingBlock,
} from '../components/ui';
import { canAddArticle, stockAlertLevel } from '../domain/stock';
import { filterArticles } from '../domain/catalog';
import { colors, fontSize, radius, spacing } from '../theme';
import { markPerf } from '../perf';

export function CatalogScreen({ route, navigation }: ScreenProps<'Catalog'>) {
  const { scope: requestedScope } = route.params;
  const {
    scope,
    draft,
    itemCount,
    totalCentimes,
    openScope,
    addArticle,
    setType,
    setTable,
  } = useCart();
  const { online } = useSync();
  const { data, loading, refreshing, error, syncedAt, refresh } = useCatalogData();
  const [search, setSearch] = useState('');
  const [familyId, setFamilyId] = useState<number | null>(null);
  const [pickerVisible, setPickerVisible] = useState(false);
  const [added, setAdded] = useState<string | null>(null);
  const measured = useRef(false);

  useEffect(() => {
    if (measured.current || loading) return;
    measured.current = true;
    markPerf('catalog.first_data', { articles: data.articles.length });
  }, [data.articles.length, loading]);

  useEffect(() => {
    if (scope !== requestedScope) {
      void openScope(requestedScope);
    }
  }, [openScope, requestedScope, scope]);

  useLayoutEffect(() => {
    navigation.setOptions({
      title: 'Carte',
      headerRight: () => (
        <Pressable
          onPress={() => navigation.navigate('Cart')}
          accessibilityRole="button"
          accessibilityLabel={`Ouvrir le panier, ${itemCount} article${itemCount > 1 ? 's' : ''}`}
          hitSlop={10}
        >
          <Text style={styles.headerAction}>
            Panier{itemCount ? ` (${itemCount})` : ''}
          </Text>
        </Pressable>
      ),
    });
  }, [itemCount, navigation]);

  const tables = data.tables;
  const selectedTable = tables.find((table) => table.id === draft.tableId) ?? null;
  const isComplement = scope.startsWith('order-');

  const filtered = useMemo(
    () => filterArticles(data.articles, search, familyId),
    [data.articles, familyId, search],
  );

  const add = useCallback(
    (article: Article) => {
      addArticle(article, 1);
      setAdded(article.name);
      markPerf('cart.add', { article: article.id });
    },
    [addArticle],
  );

  const header = (
    <View style={styles.header}>
      <Pressable
        onPress={() => setPickerVisible(true)}
        accessibilityRole="button"
        accessibilityLabel={`Table ou type de commande : ${
          draft.type === 'a_emporter'
            ? 'à emporter'
            : selectedTable?.label ?? 'aucune table choisie'
        }`}
        style={({ pressed }) => [styles.tableChip, pressed ? styles.pressed : null]}
      >
        <View style={styles.flex}>
          <Text style={styles.tableChipLabel}>
            {draft.type === 'a_emporter'
              ? 'À emporter'
              : selectedTable?.label ?? 'Choisir une table'}
          </Text>
          <Text style={styles.tableChipMeta}>
            {isComplement
              ? 'Complément à une commande existante — table verrouillée'
              : 'Touchez pour changer la table ou le type'}
          </Text>
        </View>
        {!isComplement ? <Text style={styles.chevron}>Changer</Text> : null}
      </Pressable>

      {online === false ? (
        <Banner
          tone="warning"
          message={`Hors ligne : le stock affiché est celui de la dernière synchronisation${
            syncedAt ? ` (${formatTime(syncedAt)})` : ''
          } et n’est pas garanti. Le serveur reste l’autorité au moment de valider.`}
        />
      ) : null}

      {error ? <Banner tone="warning" message={error} /> : null}

      <TextInput
        value={search}
        onChangeText={setSearch}
        placeholder="Rechercher un article"
        placeholderTextColor={colors.muted}
        style={styles.search}
        accessibilityLabel="Rechercher un article"
        autoCorrect={false}
        returnKeyType="search"
      />

      <ScrollView
        horizontal
        showsHorizontalScrollIndicator={false}
        contentContainerStyle={styles.chips}
      >
        <Chip
          label="Tout"
          active={familyId === null}
          onPress={() => setFamilyId(null)}
        />
        {data.families.map((family) => (
          <Chip
            key={family.id}
            label={family.name}
            active={familyId === family.id}
            onPress={() => setFamilyId(family.id)}
          />
        ))}
      </ScrollView>

      {syncedAt && online !== false ? (
        <Text style={styles.synced}>
          Carte et stock synchronisés à {formatTime(syncedAt)}
        </Text>
      ) : null}
    </View>
  );

  if (loading) {
    return (
      <Screen>
        <LoadingBlock label="Chargement de la carte…" />
      </Screen>
    );
  }

  return (
    <Screen style={styles.screen}>
      <FlatList
        data={filtered}
        keyExtractor={(article) => String(article.id)}
        ListHeaderComponent={header}
        contentContainerStyle={styles.list}
        keyboardShouldPersistTaps="handled"
        initialNumToRender={12}
        maxToRenderPerBatch={12}
        windowSize={7}
        removeClippedSubviews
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
            title={search || familyId !== null ? 'Aucun article trouvé' : 'Carte vide'}
            message={
              search || familyId !== null
                ? 'Essayez un autre mot ou une autre catégorie.'
                : 'Aucun article actif n’est disponible dans le cache. Actualisez quand la connexion revient.'
            }
            action={
              search || familyId !== null ? (
                <Button
                  label="Réinitialiser les filtres"
                  variant="secondary"
                  onPress={() => {
                    setSearch('');
                    setFamilyId(null);
                  }}
                />
              ) : (
                <Button
                  label="Actualiser"
                  onPress={() => void refresh({ force: true })}
                />
              )
            }
          />
        }
        renderItem={({ item: article }) => {
          const level = stockAlertLevel(article.stock, article.stock_threshold);
          const addable = canAddArticle(article.stock);
          return (
            <Card style={styles.articleCard}>
              <View style={styles.articleRow}>
                <ArticlePhoto
                  articleId={article.id}
                  hasImage={Boolean(article.image)}
                  size={62}
                />
                <View style={styles.flex}>
                  <Text style={styles.articleName}>{article.name}</Text>
                  {article.family ? (
                    <Text style={styles.articleFamily}>{article.family}</Text>
                  ) : null}
                  {article.description ? (
                    <Text style={styles.articleDescription} numberOfLines={2}>
                      {article.description}
                    </Text>
                  ) : null}
                  {level ? <StockAlertIndicator level={level} /> : null}
                </View>
                <View style={styles.articleRight}>
                  <Text style={styles.price}>{formatMoney(Number(article.price))}</Text>
                  <Button
                    label={addable ? 'Ajouter' : 'Épuisé'}
                    size="sm"
                    disabled={!addable}
                    onPress={() => add(article)}
                    accessibilityLabel={`Ajouter ${article.name} au panier`}
                  />
                </View>
              </View>
            </Card>
          );
        }}
        ListFooterComponent={
          <Text style={styles.footerNote}>
            Les photos sont chargées à la demande. Les prix et disponibilités
            définitifs sont vérifiés par le serveur lors de la validation.
          </Text>
        }
      />

      {itemCount > 0 ? (
        <View style={styles.cartBar}>
          <View style={styles.flex}>
            <Text style={styles.cartCount}>
              {itemCount} article{itemCount > 1 ? 's' : ''}
              {added ? ` · ${added} ajouté` : ''}
            </Text>
            <Text style={styles.cartTotal}>{formatMoney(totalCentimes)}</Text>
          </View>
          <Button label="Voir le panier" onPress={() => navigation.navigate('Cart')} />
        </View>
      ) : null}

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
    </Screen>
  );
}

function Chip({
  label,
  active,
  onPress,
}: {
  label: string;
  active: boolean;
  onPress: () => void;
}) {
  return (
    <Pressable
      onPress={onPress}
      accessibilityRole="button"
      accessibilityState={{ selected: active }}
      style={({ pressed }) => [
        styles.chip,
        active ? styles.chipActive : null,
        pressed ? styles.pressed : null,
      ]}
    >
      <Text style={[styles.chipText, active ? styles.chipTextActive : null]}>
        {label}
      </Text>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  screen: { padding: 0 },
  list: {
    padding: spacing.lg,
    paddingBottom: 120,
    gap: spacing.sm,
  },
  header: { gap: spacing.md, marginBottom: spacing.sm },
  flex: { flex: 1 },
  tableChip: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    backgroundColor: colors.card,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.brand,
    padding: spacing.md,
  },
  tableChipLabel: { color: colors.ink, fontSize: fontSize.md, fontWeight: '800' },
  tableChipMeta: { color: colors.muted, fontSize: fontSize.xs, marginTop: 2 },
  chevron: { color: colors.brandDark, fontWeight: '700', fontSize: fontSize.xs },
  search: {
    minHeight: 46,
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: radius.md,
    paddingHorizontal: spacing.md,
    backgroundColor: colors.card,
    color: colors.ink,
    fontSize: fontSize.md,
  },
  chips: { gap: spacing.sm, paddingRight: spacing.lg },
  chip: {
    paddingHorizontal: spacing.md,
    paddingVertical: spacing.sm,
    borderRadius: radius.pill,
    borderWidth: 1,
    borderColor: colors.border,
    backgroundColor: colors.card,
  },
  chipActive: { backgroundColor: colors.brand, borderColor: colors.brand },
  chipText: { color: colors.ink, fontSize: fontSize.sm, fontWeight: '700' },
  chipTextActive: { color: colors.white },
  synced: { color: colors.muted, fontSize: fontSize.xs },
  articleCard: { padding: spacing.md },
  articleRow: { flexDirection: 'row', gap: spacing.md, alignItems: 'center' },
  articleName: { fontSize: fontSize.md, fontWeight: '800', color: colors.ink },
  articleFamily: {
    color: colors.brandDark,
    fontSize: 11,
    fontWeight: '700',
    textTransform: 'uppercase',
    letterSpacing: 0.5,
  },
  articleDescription: {
    color: colors.muted,
    fontSize: fontSize.xs,
    lineHeight: 16,
    marginBottom: 2,
  },
  articleRight: { alignItems: 'flex-end', gap: spacing.xs, maxWidth: 104 },
  price: { color: colors.brandDark, fontSize: fontSize.sm, fontWeight: '900' },
  footerNote: {
    color: colors.muted,
    fontSize: fontSize.xs,
    lineHeight: 17,
    textAlign: 'center',
    marginTop: spacing.md,
  },
  cartBar: {
    position: 'absolute',
    left: spacing.lg,
    right: spacing.lg,
    bottom: spacing.lg,
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
    backgroundColor: colors.card,
    borderRadius: radius.lg,
    borderWidth: 1,
    borderColor: colors.border,
    padding: spacing.md,
    shadowColor: '#000',
    shadowOpacity: 0.12,
    shadowRadius: 12,
    shadowOffset: { width: 0, height: 4 },
    elevation: 6,
  },
  cartCount: { color: colors.ink, fontSize: fontSize.sm, fontWeight: '800' },
  cartTotal: { color: colors.brandDark, fontSize: fontSize.md, fontWeight: '900' },
  headerAction: { color: colors.white, fontWeight: '700', fontSize: fontSize.sm },
  pressed: { opacity: 0.75 },
});
