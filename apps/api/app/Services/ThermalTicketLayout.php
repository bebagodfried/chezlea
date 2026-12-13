<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\Montant;

class ThermalTicketLayout
{
    /** @var list<array<string, mixed>> */
    private array $blocks = [];

    public function __construct(string $title, ?array $branding = null)
    {
        if ($branding !== null) {
            $this->blocks[] = ['type' => 'brand_header', ...$branding];
        } else {
            $this->text('CHEZ LÉA', 'brand', true, 'center');
        }
        $this->text($title, 'heading', true, 'center');
        $this->rule();
    }

    public function text(?string $text, string $size = 'normal', bool $bold = false, string $align = 'left'): self
    {
        if ($text !== null && trim($text) !== '') {
            $this->blocks[] = ['type' => 'text', 'text' => $text, 'size' => $size, 'bold' => $bold, 'align' => $align];
        }

        return $this;
    }

    public function rule(): self
    {
        $this->blocks[] = ['type' => 'rule'];

        return $this;
    }

    public function columns(string $left, string $right, bool $bold = false, string $size = 'normal'): self
    {
        $this->blocks[] = ['type' => 'columns', 'left' => $left, 'right' => $right, 'bold' => $bold, 'size' => $size];

        return $this;
    }

    public function item(int $quantity, string $name, ?string $total = null, ?string $description = null, ?string $comment = null): self
    {
        $this->blocks[] = ['type' => 'item', 'quantity' => (string) $quantity, 'name' => $name, 'total' => $total];
        $this->text($description, 'small');
        if ($comment !== null && trim($comment) !== '') {
            $this->text('Consigne : ' . $comment, 'normal', true);
        }

        return $this;
    }

    /** @param list<string> $cells */
    public function tableRow(array $cells, bool $bold = false): self
    {
        $this->blocks[] = ['type' => 'table_row', 'cells' => $cells, 'bold' => $bold];

        return $this;
    }

    /** @return array{version:int, blocks:list<array<string, mixed>>} */
    public function snapshot(): array
    {
        return ['version' => 1, 'blocks' => $this->blocks];
    }

    public static function money(string|int|float $amount): string
    {
        $cents    = Montant::centimes((string) $amount);
        $whole    = intdiv(abs($cents), 100);
        $fraction = abs($cents) % 100;

        return ($cents < 0 ? '−' : '') . number_format($whole, 0, '.', ' ') . ($fraction ? ',' . str_pad((string) $fraction, 2, '0', STR_PAD_LEFT) : '') . ' FCFA';
    }

    /** Existing snapshots are formatted without refetching or changing their historical values. */
    public static function legacy(string $content): array
    {
        $layout         = new self('');
        $layout->blocks = [];
        foreach (explode("\n", $content) as $line) {
            if (preg_match('/^(?:CHEZ LÉA|CHEZ LEA)$/u', $line)) {
                $layout->text($line, 'brand', true, 'center');
            } elseif (preg_match('/^(?:BON CUISINE|TICKET|TEST D’IMPRESSION|DUPLICATA)/u', $line)) {
                $layout->text($line, 'heading', true, 'center')->rule();
            } elseif (preg_match('/^(\d+)\s*×\s*(.+?)\s*—\s*(\d[\d .,]*\s*(?:FCFA|XOF))$/u', $line, $match)) {
                $layout->item((int) $match[1], $match[2], $match[3]);
            } elseif (preg_match('/^(.+?)\s*=\s*(\d[\d .,]*\s*(?:FCFA|XOF))$/u', $line, $match)) {
                $layout->columns($match[1], $match[2]);
            } elseif (preg_match('/^(.+?)\s*:\s*([−\-]?\d[\d .,]*\s*(?:FCFA|XOF))$/u', $line, $match)) {
                $layout->rule()->columns($match[1], $match[2], true);
            } elseif (preg_match('/^\d+\s*×/u', $line)) {
                $layout->rule()->text($line, 'normal', true);
            } else {
                $layout->text($line, 'small', false);
            }
        }

        return $layout->snapshot();
    }
}
