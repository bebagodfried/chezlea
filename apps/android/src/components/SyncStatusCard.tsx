import React from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { useSync } from '../sync/SyncProvider';
import { Badge, Button, Card } from './ui';
import { colors, fontSize, spacing } from '../theme';
import { formatTime } from '../utils';

/**
 * Single place that tells the server whether the API is reachable, how many
 * requests are still unsent, and how many print jobs are pending. It never
 * pretends a locally queued order is confirmed by the API.
 */
export function SyncStatusCard() {
  const {
    online,
    queue,
    syncing,
    pendingPrintCount,
    lastSyncAt,
    lastError,
    syncNow,
  } = useSync();
  const unsent = queue.filter((item) => item.status !== 'rejected').length;
  const rejected = queue.filter((item) => item.status === 'rejected').length;
  const uncertain = queue.filter((item) => item.status === 'uncertain').length;

  const label =
    online === null
      ? 'État réseau inconnu'
      : online
        ? 'Serveur joignable'
        : 'Hors ligne — données locales';
  const tone = online === null ? 'neutral' : online ? 'success' : 'warning';

  return (
    <Card style={styles.card}>
      <View style={styles.row}>
        <View
          style={[
            styles.dot,
            {
              backgroundColor:
                online === null
                  ? colors.muted
                  : online
                    ? colors.success
                    : colors.warning,
            },
          ]}
        />
        <View style={styles.flex}>
          <Text style={styles.label}>{label}</Text>
          {lastSyncAt ? (
            <Text style={styles.meta}>
              Dernière synchronisation à {formatTime(lastSyncAt)}
            </Text>
          ) : (
            <Text style={styles.meta}>Aucune synchronisation depuis l’ouverture</Text>
          )}
        </View>
        <Badge
          label={online === null ? 'Réseau ?' : online ? 'En ligne' : 'Hors ligne'}
          tone={tone}
        />
      </View>

      <View style={styles.stats}>
        {unsent > 0 ? (
          <Text style={styles.stat} accessibilityLabel={`${unsent} demandes non confirmées`}>
            {unsent} demande{unsent > 1 ? 's' : ''} non confirmée
            {unsent > 1 ? 's' : ''}
            {uncertain > 0
              ? ` · ${uncertain} à vérifier`
              : ''}
          </Text>
        ) : null}
        {rejected > 0 ? (
          <Text style={[styles.stat, styles.statDanger]}>
            {rejected} demande{rejected > 1 ? 's' : ''} refusée
            {rejected > 1 ? 's' : ''} à corriger
          </Text>
        ) : null}
        {pendingPrintCount > 0 ? (
          <Text style={styles.stat}>
            {pendingPrintCount} impression{pendingPrintCount > 1 ? 's' : ''} en
            attente
          </Text>
        ) : null}
      </View>

      {lastError ? (
        <Text style={styles.error} accessibilityLiveRegion="polite">
          {lastError}
        </Text>
      ) : null}

      <View style={styles.actions}>
        <Button
          label={syncing ? 'Synchronisation…' : 'Synchroniser maintenant'}
          size="sm"
          loading={syncing}
          onPress={() => void syncNow()}
          style={styles.flex}
        />
      </View>
    </Card>
  );
}

const styles = StyleSheet.create({
  card: { gap: spacing.md },
  row: { flexDirection: 'row', alignItems: 'center', gap: spacing.md },
  flex: { flex: 1 },
  dot: { width: 12, height: 12, borderRadius: 6 },
  label: { color: colors.ink, fontWeight: '800', fontSize: fontSize.md },
  meta: { color: colors.muted, fontSize: fontSize.xs, marginTop: 2 },
  stats: { gap: 4 },
  stat: { color: colors.muted, fontSize: fontSize.sm },
  statDanger: { color: colors.danger, fontWeight: '700' },
  error: { color: colors.danger, fontSize: fontSize.xs, lineHeight: 17 },
  actions: { flexDirection: 'row', gap: spacing.sm },
});
