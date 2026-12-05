<?php

declare(strict_types=1);

namespace App\Services;

use Carbon\CarbonImmutable;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SalesExportService
{
    public const COLUMNS = [
        'types'         => ['type_label' => 'Type', 'orders_count' => 'Commandes payées', 'quantity' => 'Quantité', 'gross_revenue' => 'CA brut', 'discounts' => 'Remises', 'net_revenue' => 'CA net', 'average_ticket' => 'Panier moyen net'],
        'articles'      => ['family_name' => 'Famille', 'article_name' => 'Article', 'orders_count' => 'Commandes', 'quantity' => 'Quantité', 'stock' => 'Stock actuel', 'gross_revenue' => 'CA brut'],
        'families'      => ['family_name' => 'Famille', 'orders_count' => 'Commandes', 'quantity' => 'Quantité', 'gross_revenue' => 'CA brut'],
        'servers'       => ['server_name' => 'Serveur', 'orders_count' => 'Commandes', 'quantity' => 'Quantité', 'gross_revenue' => 'CA brut', 'discounts' => 'Remises', 'net_revenue' => 'CA net'],
        'payments'      => ['mode_label' => 'Mode', 'count' => 'Opérations', 'collected' => 'Encaissé', 'refunded' => 'Remboursé', 'net_collected' => 'Encaissement net'],
        'cancellations' => ['updated_at' => 'Date', 'order_id' => 'Commande', 'server_name' => 'Serveur', 'article_name' => 'Article', 'scope_label' => 'Portée', 'quantity' => 'Quantité', 'amount' => 'Brut annulé', 'comment' => 'Motif / commentaire'],
    ];

    public const TITLES = ['types' => 'Sur place / À emporter', 'articles' => 'Ventes par article', 'families' => 'Ventes par famille', 'servers' => 'Ventes par serveur', 'payments' => 'Règlements et remboursements', 'cancellations' => 'Annulations'];

    public function __construct(private SalesReportService $reports) {}

    /** @param array<string, mixed> $filters */
    public function download(array $filters): Response
    {
        $report    = $this->reports->report($filters);
        $generated = CarbonImmutable::now();
        $view      = $filters['view'] ?? 'articles';
        $base      = 'ventes-' . $report['filters']['start_date'] . '-' . $report['filters']['end_date'] . '-' . $generated->format('Ymd-His');
        if ($filters['format'] === 'csv') {
            return $this->csv($report, $view, $generated, $base);
        }
        $totalRows = $report['cancellations']['total'] + array_sum(array_map(fn (string $key): int => count($report[$key]), ['types', 'articles', 'families', 'servers', 'payments']));
        if ($totalRows > (int) config('reports.pdf_max_rows', 5000)) {
            throw ValidationException::withMessages(['period' => 'Le PDF contient trop de lignes. Réduisez la période ou utilisez le CSV complet.']);
        }
        $report['cancellations']['data'] = $this->reports->allCancellations($report['filters'])->all();

        return $this->pdf($report, $generated, $base);
    }

    /** @param array<string, mixed> $report */
    private function csv(array $report, string $view, CarbonImmutable $generated, string $base): StreamedResponse
    {
        return response()->streamDownload(function () use ($report, $view, $generated): void {
            $output = fopen('php://output', 'wb');
            fwrite($output, "\xEF\xBB\xBF");
            $metadata = ['periode_debut' => $report['filters']['start_date'], 'periode_fin' => $report['filters']['end_date'], 'genere_le' => $generated->toIso8601String(), 'fuseau' => $report['timezone'], 'filtre_serveur' => $this->serverLabel($report), 'filtre_type' => $this->typeLabel($report['filters']['order_type'])];
            fputcsv($output, [...array_keys($metadata), ...array_values(self::COLUMNS[$view])], ';', '"', '', "\r\n");
            $rows = $view === 'cancellations' ? $this->reports->allCancellations($report['filters']) : $report[$view];
            foreach ($rows as $row) {
                $row   = $this->formatRow($row, $report['timezone']);
                $cells = [...array_values($metadata), ...array_map(fn (string $key): mixed => $row[$key] ?? '', array_keys(self::COLUMNS[$view]))];
                fputcsv($output, array_map($this->csvCell(...), $cells), ';', '"', '', "\r\n");
            }
            fclose($output);
        }, $base . '-' . $view . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function csvCell(mixed $value): string
    {
        $text = (string) $value;
        if (preg_match('/\A[\x00-\x20]*[=+@-]/', $text) && ! preg_match('/\A-?\d+(?:\.\d+)?\z/', $text)) {
            return "'" . $text;
        }

        return $text;
    }

    /** @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function formatRow(array $row, string $timezone): array
    {
        if (isset($row['type'])) {
            $row['type_label'] = $this->typeLabel($row['type']);
        }
        if (isset($row['mode'])) {
            $row['mode_label'] = ['especes' => 'Espèces', 'mobile_money' => 'Mobile Money', 'carte' => 'Carte', 'autre' => 'Autre'][$row['mode']] ?? $row['mode'];
        }
        if (isset($row['scope'])) {
            $row['scope_label'] = $row['scope'] === 'commande' ? 'Commande entière' : 'Ligne article';
            $row['updated_at']  = CarbonImmutable::parse($row['updated_at'])->setTimezone($timezone)->format('d/m/Y H:i:s');
        }

        return $row;
    }

    private function typeLabel(?string $type): string
    {
        return match ($type) {
            'sur_place' => 'Sur place', 'a_emporter' => 'À emporter', default => 'Tous les types'
        };
    }

    /** @param array<string, mixed> $report */
    private function serverLabel(array $report): string
    {
        return $report['filters']['server_id'] === null ? 'Tous les serveurs' : (collect($report['server_options'])->firstWhere('id', $report['filters']['server_id'])['name'] ?? 'Serveur #' . $report['filters']['server_id']);
    }

    /** @param array<string, mixed> $report */
    private function pdf(array $report, CarbonImmutable $generated, string $base): Response
    {
        $sections = [];
        foreach (self::COLUMNS as $key => $columns) {
            $rows       = $key === 'cancellations' ? $report[$key]['data'] : $report[$key];
            $sections[] = ['title' => self::TITLES[$key], 'key' => $key, 'columns' => $columns, 'rows' => array_map(fn (array $row): array => $this->formatRow($row, $report['timezone']), $rows)];
        }
        $cache = storage_path('framework/cache/dompdf');
        File::ensureDirectoryExists($cache);
        $options = new Options(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false, 'defaultFont' => 'DejaVu Sans', 'fontCache' => $cache, 'tempDir' => $cache, 'chroot' => resource_path('views/reports')]);
        $pdf     = new Dompdf($options);
        $pdf->setPaper('A4', 'landscape');
        $pdf->loadHtml(view('reports.sales', ['report' => $report, 'sections' => $sections, 'generated' => $generated->setTimezone($report['timezone'])->format('d/m/Y H:i:s'), 'serverLabel' => $this->serverLabel($report), 'typeLabel' => $this->typeLabel($report['filters']['order_type'])])->render());
        $pdf->render();
        $pdf->getCanvas()->page_text(735, 567, 'Page {PAGE_NUM} / {PAGE_COUNT}', null, 8, [0.35, 0.40, 0.46]);

        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="' . $base . '.pdf"', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
