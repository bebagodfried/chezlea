import type { PrintDestination, PrintLayout, PrintLayoutBlock } from '../types';

const ESC = 0x1b;
const GS = 0x1d;

// Windows-1252 code points in 0x80..0x9F. The printer code page is selected
// explicitly below; characters outside this table are replaced by "?" rather
// than silently changing the meaning of a printed instruction.
const CP1252_HIGH: Record<string, number> = {
   '€': 0x80,
   '‚': 0x82,
   ƒ: 0x83,
   '„': 0x84,
   '…': 0x85,
   '†': 0x86,
   '‡': 0x87,
   ˆ: 0x88,
   '‰': 0x89,
   Š: 0x8a,
   '‹': 0x8b,
   Œ: 0x8c,
   Ž: 0x8e,
   '‘': 0x91,
   '’': 0x92,
   '“': 0x93,
   '”': 0x94,
   '•': 0x95,
   '–': 0x96,
   '—': 0x97,
   '˜': 0x98,
   '™': 0x99,
   š: 0x9a,
   '›': 0x9b,
   œ: 0x9c,
   ž: 0x9e,
   Ÿ: 0x9f,
};

export function encodeCp1252(text: string): Uint8Array {
   const output: number[] = [];
   for (const character of Array.from(text)) {
      const code = character.codePointAt(0) ?? 0;
      if (code === 0x0a) {
         output.push(0x0a);
      } else if (code === 0x09) {
         output.push(0x20);
      } else if (code >= 0x20 && code <= 0x7e) {
         output.push(code);
      } else if (code >= 0xa0 && code <= 0xff) {
         output.push(code);
      } else if (CP1252_HIGH[character] !== undefined) {
         output.push(CP1252_HIGH[character]);
      } else {
         output.push(0x3f);
      }
   }
   return Uint8Array.from(output);
}

export function charsPerLine(dots: 416 | 576): number {
   return dots === 416 ? 32 : 48;
}

function wrapText(text: string, width: number): string[] {
   const safeWidth = Math.max(8, width);
   const lines: string[] = [];
   for (const paragraph of text.replace(/\r\n?/g, '\n').split('\n')) {
      const words = paragraph.trim().split(/\s+/).filter(Boolean);
      if (!words.length) {
         lines.push('');
         continue;
      }
      let line = '';
      for (const word of words) {
         const candidate = line ? `${line} ${word}` : word;
         if (Array.from(candidate).length <= safeWidth) {
            line = candidate;
            continue;
         }
         if (line) lines.push(line);
         line = '';
         const characters = Array.from(word);
         if (characters.length <= safeWidth) {
            line = word;
            continue;
         }
         for (const character of characters) {
            if (Array.from(line + character).length > safeWidth) {
               lines.push(line);
               line = '';
            }
            line += character;
         }
      }
      lines.push(line);
   }
   return lines;
}

function alignByte(align: 'left' | 'center' | 'right' | undefined): number {
   if (align === 'center') return 1;
   if (align === 'right') return 2;
   return 0;
}

function sizeCommand(size: string | undefined): number {
   if (size === 'item') return 0x01;
   return size === 'brand' || size === 'heading' || size === 'large'
      ? 0x11
      : 0x00;
}

class ByteBuilder {
   private readonly bytes: number[] = [];

   raw(...values: number[]): this {
      this.bytes.push(...values);
      return this;
   }

   text(value: string): this {
      this.bytes.push(...Array.from(encodeCp1252(value)));
      return this;
   }

   line(value = ''): this {
      return this.text(value).raw(0x0a);
   }

   align(align: 'left' | 'center' | 'right' | undefined): this {
      return this.raw(ESC, 0x61, alignByte(align));
   }

   bold(enabled: boolean): this {
      return this.raw(ESC, 0x45, enabled ? 1 : 0);
   }

   size(size: string | undefined): this {
      return this.raw(GS, 0x21, sizeCommand(size));
   }

   toBytes(): Uint8Array {
      return Uint8Array.from(this.bytes);
   }
}

function columnLines(
   left: string,
   right: string,
   width: number,
): { left: string; right: string }[] {
   const naturalRight = Math.max(
      10,
      ...wrapText(right, width).map(line => Array.from(line).length),
   );
   const rightWidth = Math.min(Math.floor(width * 0.45), naturalRight);
   const leftWidth = Math.max(8, width - rightWidth - 1);
   const leftLines = wrapText(left, leftWidth);
   const rightLines = wrapText(right, rightWidth);
   const rows: { left: string; right: string }[] = [];
   for (
      let index = 0;
      index < Math.max(leftLines.length, rightLines.length);
      index += 1
   ) {
      rows.push({
         left: leftLines[index] ?? '',
         right: rightLines[index] ?? '',
      });
   }
   return rows;
}

function pushColumns(
   builder: ByteBuilder,
   block: Extract<PrintLayoutBlock, { type: 'columns' }>,
   width: number,
): void {
   builder.size(block.size).bold(Boolean(block.bold)).align('left');
   for (const row of columnLines(block.left, block.right, width)) {
      const leftLength = Array.from(row.left).length;
      const rightLength = Array.from(row.right).length;
      if (!row.right) {
         builder.line(row.left);
      } else if (leftLength + 1 + rightLength <= width) {
         builder.line(
            `${row.left}${' '.repeat(width - leftLength - rightLength)}${
               row.right
            }`,
         );
      } else {
         builder.line(row.left);
         builder.line(
            `${' '.repeat(Math.max(0, width - rightLength))}${row.right}`,
         );
      }
   }
}

function pushItem(
   builder: ByteBuilder,
   block: Extract<PrintLayoutBlock, { type: 'item' }>,
   width: number,
): void {
   builder.size('item').bold(true).align('left');
   const quantity = String(block.quantity ?? '');
   const name = String(block.name ?? '');
   const total = block.total ? String(block.total) : '';
   const prefix = `${quantity} × ${name}`;
   if (total) {
      const totalLength = Array.from(total).length;
      const available = width - totalLength - 1;
      const wrapped = wrapText(prefix, Math.max(8, available));
      if (wrapped.length === 1) {
         const prefixLength = Array.from(wrapped[0]).length;
         builder.line(
            `${wrapped[0]}${' '.repeat(
               Math.max(1, width - prefixLength - totalLength),
            )}${total}`,
         );
      } else {
         for (const line of wrapText(prefix, width)) builder.line(line);
         builder.line(
            `${' '.repeat(Math.max(0, width - totalLength))}${total}`,
         );
      }
   } else {
      for (const line of wrapText(prefix, width)) builder.line(line);
   }
}

export function renderLayoutToEscPos(
   layout: PrintLayout,
   dots: 416 | 576,
   cut: boolean,
): Uint8Array {
   if (layout?.version !== 1 || !Array.isArray(layout.blocks)) {
      throw new Error('Format de ticket invalide.');
   }
   if (layout.blocks.length > 2000) {
      throw new Error('Ticket trop long.');
   }
   const width = charsPerLine(dots);
   const builder = new ByteBuilder()
      .raw(ESC, 0x40)
      .raw(ESC, 0x74, 16)
      .raw(ESC, 0x20, 0);

   for (const block of layout.blocks) {
      switch (block.type) {
         case 'rule':
            builder
               .size('normal')
               .bold(false)
               .align('left')
               .line('-'.repeat(width));
            break;
         case 'text': {
            builder
               .size(block.size)
               .bold(Boolean(block.bold))
               .align(block.align ?? 'left');
            const effectiveWidth =
               block.size === 'brand' ||
               block.size === 'heading' ||
               block.size === 'large'
                  ? Math.max(8, Math.floor(width / 2))
                  : width;
            for (const line of wrapText(
               String(block.text ?? ''),
               effectiveWidth,
            )) {
               builder.line(line);
            }
            builder.align('left').size('normal').bold(false);
            break;
         }
         case 'columns':
            pushColumns(builder, block, width);
            builder.size('normal').bold(false).align('left');
            break;
         case 'item':
            pushItem(builder, block, width);
            builder.size('normal').bold(false).align('left');
            break;
         default:
            throw new Error('Bloc de ticket inconnu.');
      }
   }

   builder.raw(ESC, 0x45, 0).raw(GS, 0x21, 0).raw(ESC, 0x61, 0);
   builder.raw(ESC, 0x64, 4);
   if (cut) builder.raw(GS, 0x56, 0x42, 0x00);
   return builder.toBytes();
}

export function renderTextFallback(
   content: string,
   dots: 416 | 576,
   cut: boolean,
): Uint8Array {
   const width = charsPerLine(dots);
   const builder = new ByteBuilder().raw(ESC, 0x40).raw(ESC, 0x74, 16);
   for (const paragraph of content.replace(/\r\n?/g, '\n').split('\n')) {
      for (const line of wrapText(paragraph, width)) builder.line(line);
   }
   builder.raw(ESC, 0x64, 4);
   if (cut) builder.raw(GS, 0x56, 0x42, 0x00);
   return builder.toBytes();
}

export function testLayout(
   destination: PrintDestination,
   now: Date = new Date(),
): PrintLayout {
   const stamp = now.toLocaleString('fr-FR', {
      day: '2-digit',
      month: '2-digit',
      year: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
   });
   return {
      version: 1,
      blocks: [
         {
            type: 'text',
            text: 'CHEZ LÉA',
            size: 'brand',
            bold: true,
            align: 'center',
         },
         {
            type: 'text',
            text: `TEST — ${destination === 'caisse' ? 'CAISSE' : 'CUISINE'}`,
            size: 'heading',
            bold: true,
            align: 'center',
         },
         { type: 'rule' },
         { type: 'text', text: stamp, size: 'small', align: 'center' },
         {
            type: 'text',
            text: 'Été, crème, riz épicé',
            size: 'normal',
            bold: true,
         },
         {
            type: 'columns',
            left: 'Qté / Article',
            right: 'Montant',
            size: 'small',
         },
         {
            type: 'item',
            quantity: '2',
            name: 'Produit de démonstration',
            total: '1 000 FCFA',
         },
         {
            type: 'text',
            text: 'Consigne : sans piment',
            size: 'normal',
            bold: true,
         },
         { type: 'rule' },
         { type: 'columns', left: 'TOTAL', right: '1 000 FCFA', bold: true },
         {
            type: 'text',
            text: 'Vérifier largeur, accents et découpe.',
            size: 'small',
            align: 'center',
         },
      ],
   };
}
