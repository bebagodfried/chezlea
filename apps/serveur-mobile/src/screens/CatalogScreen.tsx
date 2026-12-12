import React, {
  useCallback,
  useEffect,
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
  useWindowDimensions,
  View,
} from 'react-native';
import { Plus, Search, ShoppingCart } from 'lucide-react-native';
import type { ScreenProps } from '../navigation/types';
import { useCart } from '../cart/CartProvider';
import { useCatalogData } from '../data/remote';
import { useSync } from '../sync/SyncProvider';
import type { Article } from '../types';
import { formatMoney, formatTime } from '../utils';
import { ArticlePhoto } from '../components/ArticlePhoto';
import { StockAlertIndicator } from '../components/StockAlertIndicator';
import { TablePicker } from '../components/TablePicker';
import { AppScaffold, PageHeading } from '../components/AppChrome';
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
  const { data, loading, refreshing, error, syncedAt, refresh } =
    useCatalogData();
  const [search, setSearch] = useState('');
  const [familyId, setFamilyId] = useState<number | null>(null);
  const [pickerVisible, setPickerVisible] = useState(false);
  const [added, setAdded] = useState<string | null>(null);
  const measured = useRef(false);
  const { width } = useWindowDimensions();
  const columns = width >= 700 ? 2 : 1;

  useEffect(() => {
    if (measured.current || loading) return;
    measured.current = true;
    markPerf('catalog.first_data', { articles: data.articles.length });
  }, [data.articles.length, loading]);

  // Apply the requested scope once per screen instance. Re-running whenever
  // the shared scope changes makes this screen fight the cart right after a
  // validation, when the cart switches back to its "new" scope while this
  // screen is still mounted below it.
  const appliedScope = useRef<string | null>(null);
  useEffect(() => {
    if (appliedScope.current === requestedScope) return;
    appliedScope.current = requestedScope;
    if (scope !== requestedScope) {
      void openScope(requestedScope).catch(() => {
        appliedScope.current = null;
      });
    }
  }, [openScope, requestedScope, scope]);

  const tables = data.tables;
  const selectedTable =
    tables.find(table => table.id === draft.tableId) ?? null;
  const isComplement = scope.startsWith('order-');
  const complementId = isComplement ? scope.replace('order-', '') : null;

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
      <PageHeading
        title={
          isComplement
            ? `Compléter la commande #${complementId}`
            : 'Passer commande'
        }
        subtitle={
          isComplement
            ? 'Les lignes précédentes restent inchangées.'
            : 'Choisissez une table puis ajoutez les articles.'
        }
      />

      <Pressable
        onPress={() => setPickerVisible(true)}
        accessibilityRole="button"
        accessibilityLabel={`Table ou type de commande : ${
          draft.type === 'a_emporter'
            ? 'à emporter'
            : selectedTable?.label ?? 'aucune table choisie'
        }`}
        style={({ pressed }) => [
          styles.tableChip,
          pressed ? styles.pressed : null,
        ]}
      >
        <View style={styles.flex}>
          <Text style={styles.tableChipLabel}>
            {draft.type === 'a_emporter'
              ? 'À emporter'
              : selectedTable?.label ?? 'Choisir une table'}
          </Text>
          <Text style={styles.tableChipMeta}>
            {isComplement
              ? 'Table et type verrouillés par la commande existante'
              : 'Touchez pour changer la table ou le type'}
          </Text>
        </View>
        {!isComplement ? (
          <Text style={styles.chevron}>Changer</Text>
        ) : null}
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

      <View style={styles.searchWrap}>
        <Search size={17} color={colors.muted} />
        <TextInput
          value={search}
          onChangeText={setSearch}
          placeholder="Rechercher un article…"
          placeholderTextColor={colors.muted}
          style={styles.search}
          accessibilityLabel="Rechercher un article"
          autoCorrect={false}
          returnKeyType="search"
        />
      </View>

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
        {data.families.map(family => (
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
      <AppScaffold back onBack={() => navigation.goBack()} showNav={!isComplement}>
        <LoadingBlock label="Chargement de la carte…" />
      </AppScaffold>
    );
  }

  return (
    <AppScaffold
      back
      onBack={() => navigation.goBack()}
      showNav={!isComplement}
      headerRight={
        <Pressable
          onPress={() => navigation.navigate('Cart')}
          accessibilityRole="button"
          accessibilityLabel={`Ouvrir le panier, ${itemCount} article${itemCount > 1 ? 's' : ''}`}
          style={({ pressed }) => [
            styles.cartButton,
            pressed ? styles.pressed : null,
          ]}
        >
          <ShoppingCart size={18} color={colors.ink} />
          {itemCount ? (
            <View style={styles.cartBadge}>
              <Text style={styles.cartBadgeText}>{itemCount}</Text>
            </View>
          ) : null}
        </Pressable>
      }
    >
      <FlatList
        key={columns}
        data={filtered}
        numColumns={columns}
        keyExtractor={article => String(article.id)}
        ListHeaderComponent={header}
        columnWrapperStyle={columns > 1 ? styles.columns : undefined}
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
            title={
              search || familyId !== null
                ? 'Aucun article trouvé'
                : 'Carte vide'
            }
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
          const level = stockAlertLevel(
            article.stock,
            article.stock_threshold,
          );
          const addable = canAddArticle(article.stock);
          return (
            <Card style={styles.articleCard}>
              <View style={styles.articleHead}>
                <ArticlePhoto
                  articleId={article.id}
                  hasImage={Boolean(article.image)}
                  size={64}
                />
                <View style={styles.flex}>
                  <Text style={styles.articleName} numberOfLines={2}>
                    {article.name}
                  </Text>
                  <Text style={styles.price}>
                    {formatMoney(Number(article.price))}
                  </Text>
                </View>
              </View>
              {article.description ? (
                <Text style={styles.articleDescription} numberOfLines={2}>
                  {article.description}
                </Text>
              ) : null}
              {level ? <StockAlertIndicator level={level} /> : null}
              <Button
                label={addable ? 'Ajouter' : 'Stock épuisé'}
                variant="secondary"
                size="sm"
                disabled={!addable}
                icon={<Plus size={16} color={colors.ink} />}
                onPress={() => add(article)}
                accessibilityLabel={`Ajouter ${article.name} au panier`}
              />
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
            <Text style={styles.cartTotal}>
              {formatMoney(totalCentimes)}
            </Text>
          </View>
          <Button
            label="Voir le ticket"
            size="sm"
            icon={<ShoppingCart size={16} color={colors.white} />}
            onPress={() => navigation.navigate('Cart')}
          />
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
    </AppScaffold>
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
  flex: { flex: 1 },
  list: {
    padding: spacing.lg,
    paddingBottom: 150,
    gap: spacing.md,
  },
  columns: { gap: spacing.md },
  header: { gap: spacing.md, marginBottom: spacing.md },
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
  tableChipLabel: {
    color: colors.ink,
    fontSize: fontSize.md,
    fontWeight: '600',
  },
  tableChipMeta: { color: colors.muted, fontSize: fontSize.xs, marginTop: 2 },
  chevron: {
    color: colors.brandDark,
    fontWeight: '600',
    fontSize: fontSize.xs,
  },
  searchWrap: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.sm,
    minHeight: 44,
    borderWidth: 1,
    borderColor: colors.borderStrong,
    borderRadius: radius.md,
    paddingHorizontal: spacing.md,
    backgroundColor: colors.card,
  },
  search: {
    flex: 1,
    color: colors.ink,
    fontSize: fontSize.md,
    paddingVertical: spacing.sm,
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
  chipActive: { backgroundColor: colors.ink, borderColor: colors.ink },
  chipText: { color: colors.ink, fontSize: fontSize.sm, fontWeight: '500' },
  chipTextActive: { color: colors.white },
  synced: { color: colors.muted, fontSize: fontSize.xs },
  articleCard: { padding: spacing.lg, gap: spacing.md },
  articleHead: {
    flexDirection: 'row',
    gap: spacing.md,
    alignItems: 'center',
  },
  articleName: {
    fontSize: fontSize.md,
    fontWeight: '600',
    color: colors.ink,
  },
  articleDescription: {
    color: colors.muted,
    fontSize: fontSize.xs,
    lineHeight: 17,
  },
  price: {
    color: colors.brand,
    fontSize: fontSize.sm,
    fontWeight: '600',
    marginTop: 2,
  },
  footerNote: {
    color: colors.muted,
    fontSize: fontSize.xs,
    lineHeight: 17,
    textAlign: 'center',
    marginTop: spacing.md,
  },
  cartButton: {
    width: 36,
    height: 36,
    borderRadius: radius.pill,
    borderWidth: 1,
    borderColor: colors.border,
    backgroundColor: colors.card,
    alignItems: 'center',
    justifyContent: 'center',
  },
  cartBadge: {
    position: 'absolute',
    top: -5,
    right: -5,
    minWidth: 18,
    height: 18,
    borderRadius: radius.pill,
    backgroundColor: colors.brand,
    alignItems: 'center',
    justifyContent: 'center',
    paddingHorizontal: 4,
  },
  cartBadgeText: {
    color: colors.white,
    fontSize: 10,
    fontWeight: '700',
  },
  cartBar: {
    position: 'absolute',
    left: spacing.md,
    right: spacing.md,
    bottom: 84,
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
  cartCount: {
    color: colors.ink,
    fontSize: fontSize.sm,
    fontWeight: '600',
  },
  cartTotal: {
    color: colors.brand,
    fontSize: fontSize.md,
    fontWeight: '700',
  },
  pressed: { opacity: 0.75 },
});
