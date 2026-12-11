import React, { useCallback, useEffect, useState } from 'react';
import {
  Alert,
  Pressable,
  ScrollView,
  StyleSheet,
  Switch,
  Text,
  TextInput,
  View,
} from 'react-native';
import type { ScreenProps } from '../navigation/types';
import { useSync } from '../sync/SyncProvider';
import type {
  PrintDestination,
  PrinterConfig,
  PrintersConfig,
  PrintJob,
} from '../types';
import { formatDateTime } from '../utils';
import { AppScaffold, PageHeading } from '../components/AppChrome';
import { Badge, Banner, Button, Card, SectionTitle } from '../components/ui';
import { colors, fontSize, radius, spacing } from '../theme';

type Editable = {
  enabled: boolean;
  host: string;
  port: string;
  dots: 416 | 576;
  cut: boolean;
};

function toEditable(config: PrinterConfig): Editable {
  return {
    enabled: config.enabled,
    host: config.host,
    port: String(config.port),
    dots: config.dots,
    cut: config.cut,
  };
}

function toConfig(editable: Editable): PrinterConfig {
  const port = Number(editable.port);
  return {
    enabled: editable.enabled,
    host: editable.host.trim(),
    port: Number.isSafeInteger(port) && port > 0 && port < 65536 ? port : 9100,
    dots: editable.dots,
    cut: editable.cut,
  };
}

const stateLabels: Record<string, string> = {
  pending: 'En attente',
  sending: 'Envoi en cours',
  sent: 'Transmis — papier à contrôler',
  failed: 'Échec avant envoi',
  uncertain: 'Incertain — contrôler le papier',
  skipped: 'Rien à imprimer',
};

function jobTone(
  state: PrintJob['state'],
): 'neutral' | 'info' | 'success' | 'warning' | 'danger' {
  if (state === 'sent') return 'success';
  if (state === 'uncertain' || state === 'skipped') return 'warning';
  if (state === 'failed') return 'danger';
  if (state === 'sending') return 'info';
  return 'neutral';
}

function PrinterForm({
  destination,
  value,
  onChange,
  onTest,
  testing,
}: {
  destination: PrintDestination;
  value: Editable;
  onChange: (next: Editable) => void;
  onTest: () => void;
  testing: boolean;
}) {
  const title = destination === 'caisse' ? 'Imprimante caisse' : 'Imprimante cuisine';
  return (
    <Card style={styles.formCard}>
      <View style={styles.rowBetween}>
        <View style={styles.flex}>
          <Text style={styles.formTitle} accessibilityRole="header">
            {title}
          </Text>
          <Text style={styles.meta}>
            Epson TM-T20III · connexion TCP directe
          </Text>
        </View>
        <Switch
          value={value.enabled}
          onValueChange={(enabled) => onChange({ ...value, enabled })}
          accessibilityLabel={`Activer ${title.toLowerCase()}`}
          trackColor={{ false: colors.border, true: colors.brandSoft }}
          thumbColor={value.enabled ? colors.brand : '#f4f0f2'}
        />
      </View>

      <View style={styles.field}>
        <Text style={styles.label}>Adresse IP</Text>
        <TextInput
          value={value.host}
          onChangeText={(host) => onChange({ ...value, host })}
          placeholder="192.168.1.50"
          placeholderTextColor={colors.muted}
          keyboardType="numbers-and-punctuation"
          autoCapitalize="none"
          autoCorrect={false}
          style={styles.input}
          accessibilityLabel={`Adresse IP ${title}`}
          editable={value.enabled}
        />
      </View>

      <View style={styles.field}>
        <Text style={styles.label}>Port TCP</Text>
        <TextInput
          value={value.port}
          onChangeText={(port) => onChange({ ...value, port: port.replace(/\D/g, '') })}
          placeholder="9100"
          placeholderTextColor={colors.muted}
          keyboardType="number-pad"
          maxLength={5}
          style={styles.input}
          accessibilityLabel={`Port ${title}`}
          editable={value.enabled}
        />
      </View>

      <View style={styles.field}>
        <Text style={styles.label}>Largeur du papier</Text>
        <View style={styles.choiceRow}>
          <Button
            label="58 mm (32 car.)"
            size="sm"
            variant={value.dots === 416 ? 'primary' : 'secondary'}
            onPress={() => onChange({ ...value, dots: 416 })}
            disabled={!value.enabled}
            style={styles.flex}
          />
          <Button
            label="80 mm (48 car.)"
            size="sm"
            variant={value.dots === 576 ? 'primary' : 'secondary'}
            onPress={() => onChange({ ...value, dots: 576 })}
            disabled={!value.enabled}
            style={styles.flex}
          />
        </View>
      </View>

      <View style={styles.rowBetween}>
        <View style={styles.flex}>
          <Text style={styles.label}>Coupe automatique</Text>
          <Text style={styles.meta}>Découpe après le ticket</Text>
        </View>
        <Switch
          value={value.cut}
          onValueChange={(cut) => onChange({ ...value, cut })}
          accessibilityLabel={`Coupe automatique ${title}`}
          trackColor={{ false: colors.border, true: colors.brandSoft }}
          thumbColor={value.cut ? colors.brand : '#f4f0f2'}
        />
      </View>

      <Button
        label={testing ? 'Test en cours…' : 'Imprimer un test'}
        variant="secondary"
        loading={testing}
        onPress={onTest}
        disabled={!value.enabled}
      />
    </Card>
  );
}

function JobRow({
  job,
  onRetry,
  onReprint,
}: {
  job: PrintJob;
  onRetry: (job: PrintJob) => void;
  onReprint: (job: PrintJob) => void;
}) {
  const canRetry = job.state === 'failed' || job.state === 'skipped';
  const canReprint =
    job.state === 'sent' || job.state === 'uncertain' || job.state === 'failed';
  return (
    <Card style={styles.jobCard}>
      <View style={styles.rowBetween}>
        <View style={styles.flex}>
          <Text style={styles.jobTitle}>{job.label}</Text>
          <Text style={styles.meta}>
            {job.destination === 'caisse' ? 'Caisse' : 'Cuisine'} ·{' '}
            {formatDateTime(job.createdAt)}
            {job.attempts ? ` · ${job.attempts} tentative${job.attempts > 1 ? 's' : ''}` : ''}
          </Text>
        </View>
        <Badge label={stateLabels[job.state] ?? job.state} tone={jobTone(job.state)} />
      </View>
      {job.error ? <Text style={styles.jobError}>{job.error}</Text> : null}
      {job.state === 'sent' ? (
        <Text style={styles.jobNote}>
          Transmis au réseau ne signifie pas que le papier est sorti.
        </Text>
      ) : null}
      {job.state === 'uncertain' ? (
        <Text style={styles.jobError}>
          Des octets ont peut-être atteint l’imprimante. Contrôlez le papier
          avant tout duplicata.
        </Text>
      ) : null}
      {canRetry || canReprint ? (
        <View style={styles.jobActions}>
          {canRetry ? (
            <Button
              label="Relancer l’envoi"
              size="sm"
              variant="secondary"
              onPress={() => onRetry(job)}
            />
          ) : null}
          {canReprint ? (
            <Button
              label="Duplicata"
              size="sm"
              variant="ghost"
              onPress={() => onReprint(job)}
            />
          ) : null}
        </View>
      ) : null}
    </Card>
  );
}

export function PrintersScreen(_props: ScreenProps<'Printers'>) {
  const {
    printers,
    printJobs,
    savePrinters,
    testPrinter,
    retryPrintJob,
    reprintJob,
    pendingPrintCount,
  } = useSync();
  const [caisse, setCaisse] = useState<Editable>(() => toEditable(printers.caisse));
  const [cuisine, setCuisine] = useState<Editable>(() => toEditable(printers.cuisine));
  const [saving, setSaving] = useState(false);
  const [testing, setTesting] = useState<PrintDestination | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    setCaisse(toEditable(printers.caisse));
    setCuisine(toEditable(printers.cuisine));
  }, [printers]);

  const save = async () => {
    setError(null);
    const config: PrintersConfig = {
      caisse: toConfig(caisse),
      cuisine: toConfig(cuisine),
    };
    if (config.caisse.enabled && !config.caisse.host) {
      setError('Renseignez l’adresse IP de l’imprimante caisse.');
      return;
    }
    if (config.cuisine.enabled && !config.cuisine.host) {
      setError('Renseignez l’adresse IP de l’imprimante cuisine.');
      return;
    }
    setSaving(true);
    try {
      await savePrinters(config);
      Alert.alert('Réglages enregistrés', 'Les deux imprimantes sont configurées sur cette tablette.');
    } catch (caught) {
      setError(
        caught instanceof Error ? caught.message : 'Enregistrement impossible.',
      );
    } finally {
      setSaving(false);
    }
  };

  const test = async (destination: PrintDestination, editable: Editable) => {
    setError(null);
    setTesting(destination);
    try {
      const job = await testPrinter(destination, toConfig(editable));
      if (job.state === 'sent') {
        Alert.alert(
          'Test transmis',
          `L’imprimante ${destination} a accepté les données. Vérifiez que le ticket de test est bien sorti et coupé.`,
        );
      } else if (job.state === 'uncertain') {
        Alert.alert(
          'Test incertain',
          job.error ?? 'Contrôlez le papier avant de relancer un test.',
        );
      } else {
        Alert.alert(
          'Test échoué',
          job.error ??
            'Vérifiez l’adresse IP, le réseau local et l’imprimante allumée.',
        );
      }
    } catch (caught) {
      Alert.alert(
        'Test impossible',
        caught instanceof Error ? caught.message : 'Réessayez.',
      );
    } finally {
      setTesting(null);
    }
  };

  const confirmReprint = useCallback(
    (job: PrintJob) => {
      Alert.alert(
        'Imprimer un duplicata',
        `Contrôlez d’abord le papier de l’imprimante ${
          job.destination === 'caisse' ? 'caisse' : 'cuisine'
        }. Un duplicata est marqué « DUPLICATA ».\n\n${job.error ?? ''}`,
        [
          { text: 'Annuler', style: 'cancel' },
          {
            text: 'Imprimer le duplicata',
            style: 'destructive',
            onPress: () => void reprintJob(job.id),
          },
        ],
      );
    },
    [reprintJob],
  );

  return (
    <AppScaffold>
      <ScrollView contentContainerStyle={styles.content}>
        <PageHeading
          title="Imprimantes"
          subtitle="Deux Epson TM-T20III en réseau local"
        />
        <Banner
          tone="info"
          message="Envoi direct depuis la tablette vers l’imprimante (TCP 9100), sans navigateur ni relais Windows. Android peut demander l’accès aux appareils du réseau local : autorisez-le, sinon les impressions échoueront."
        />
        {error ? <Banner tone="danger" message={error} /> : null}

        <PrinterForm
          destination="caisse"
          value={caisse}
          onChange={setCaisse}
          testing={testing === 'caisse'}
          onTest={() => void test('caisse', caisse)}
        />
        <PrinterForm
          destination="cuisine"
          value={cuisine}
          onChange={setCuisine}
          testing={testing === 'cuisine'}
          onTest={() => void test('cuisine', cuisine)}
        />

        <Button label="Enregistrer les réglages" loading={saving} onPress={() => void save()} />

        <Banner
          tone="warning"
          message="« Transmis » signifie que l’imprimante a accepté les octets sur le réseau, pas que le papier est sorti. Une impression incertaine (coupure après connexion) ne doit jamais être relancée sans contrôle visuel."
        />

        <SectionTitle
          title="Journal d’impression"
          subtitle={
            pendingPrintCount
              ? `${pendingPrintCount} impression${pendingPrintCount > 1 ? 's' : ''} en attente`
              : 'Conservé sur cette tablette'
          }
        />
        {printJobs.length ? (
          printJobs
            .slice(0, 60)
            .map((job) => (
              <JobRow
                key={job.id}
                job={job}
                onRetry={(entry) => void retryPrintJob(entry.id)}
                onReprint={confirmReprint}
              />
            ))
        ) : (
          <Card>
            <Text style={styles.meta}>
              Aucune impression sur cet appareil pour le moment.
            </Text>
          </Card>
        )}

        <Pressable
          onPress={() =>
            Alert.alert(
              'Réimpression contrôlée',
              'Le duplicata nécessite toujours une confirmation. Les tickets définitifs ne sont créés qu’après confirmation de la commande par le serveur.',
            )
          }
          accessibilityRole="button"
        >
          <Text style={styles.help}>Pourquoi une confirmation avant duplicata ?</Text>
        </Pressable>
      </ScrollView>
    </AppScaffold>
  );
}

const styles = StyleSheet.create({
  content: { padding: spacing.lg, paddingBottom: 120, gap: spacing.md },
  flex: { flex: 1 },
  formCard: { gap: spacing.md },
  formTitle: { fontSize: fontSize.lg, fontWeight: '900', color: colors.ink },
  rowBetween: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: spacing.md,
  },
  field: { gap: 6 },
  label: { color: colors.ink, fontSize: fontSize.sm, fontWeight: '700' },
  input: {
    minHeight: 44,
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: radius.md,
    paddingHorizontal: spacing.md,
    color: colors.ink,
    fontSize: fontSize.md,
    backgroundColor: colors.card,
  },
  choiceRow: { flexDirection: 'row', gap: spacing.sm },
  meta: { color: colors.muted, fontSize: fontSize.xs, lineHeight: 17 },
  jobCard: { gap: spacing.sm },
  jobTitle: { color: colors.ink, fontSize: fontSize.sm, fontWeight: '800' },
  jobError: { color: colors.danger, fontSize: fontSize.xs, lineHeight: 17 },
  jobNote: { color: colors.muted, fontSize: fontSize.xs, lineHeight: 17 },
  jobActions: {
    flexDirection: 'row',
    justifyContent: 'flex-end',
    gap: spacing.sm,
    flexWrap: 'wrap',
  },
  help: {
    color: colors.brandDark,
    fontSize: fontSize.xs,
    fontWeight: '700',
    textAlign: 'center',
    marginTop: spacing.sm,
  },
});
