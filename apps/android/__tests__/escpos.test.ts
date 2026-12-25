import {
  charsPerLine,
  encodeCp1252,
  renderLayoutToEscPos,
  renderTextFallback,
  testLayout,
} from '../src/print/escpos';

function text(bytes: Uint8Array): string {
  return String.fromCharCode(...bytes);
}

/** Removes ESC/POS control sequences and returns the printable lines. */
function printableLines(bytes: Uint8Array): string[] {
  const output: string[] = [];
  let line = '';
  let index = 0;
  while (index < bytes.length) {
    const byte = bytes[index];
    if (byte === 0x1b) {
      index += bytes[index + 1] === 0x40 || bytes[index + 1] === 0x64 ? 2 : 3;
      continue;
    }
    if (byte === 0x1d) {
      index += bytes[index + 1] === 0x56 ? 4 : 3;
      continue;
    }
    if (byte === 0x0a) {
      output.push(line);
      line = '';
      index += 1;
      continue;
    }
    if (byte >= 0x20) line += String.fromCharCode(byte);
    index += 1;
  }
  if (line) output.push(line);
  return output;
}

describe('encodeCp1252', () => {
  it('keeps ASCII and latin-1 accents', () => {
    expect(Array.from(encodeCp1252('Été'))).toEqual([0xc9, 0x74, 0xe9]);
  });

  it('maps curly quotes and dashes used in French text', () => {
    expect(Array.from(encodeCp1252('’'))).toEqual([0x92]);
    expect(Array.from(encodeCp1252('—'))).toEqual([0x97]);
  });

  it('replaces characters the printer codepage cannot represent', () => {
    expect(Array.from(encodeCp1252('☃'))).toEqual([0x3f]);
  });
});

describe('charsPerLine', () => {
  it('matches 58 mm and 80 mm paper', () => {
    expect(charsPerLine(416)).toBe(32);
    expect(charsPerLine(576)).toBe(48);
  });
});

describe('renderLayoutToEscPos', () => {
  it('initialises, selects CP1252 and cuts when asked', () => {
    const bytes = renderLayoutToEscPos(
      { version: 1, blocks: [{ type: 'text', text: 'Bonjour' }] },
      576,
      true,
    );
    // ESC @, ESC t 16, then the cut command GS V B 0.
    expect(Array.from(bytes.slice(0, 5))).toEqual([0x1b, 0x40, 0x1b, 0x74, 16]);
    expect(Array.from(bytes.slice(-4))).toEqual([0x1d, 0x56, 0x42, 0x00]);
    expect(text(bytes)).toContain('Bonjour');
  });

  it('omits the cut command when cutting is disabled', () => {
    const bytes = renderLayoutToEscPos(
      { version: 1, blocks: [{ type: 'text', text: 'Bonjour' }] },
      416,
      false,
    );
    expect(Array.from(bytes.slice(-2))).not.toEqual([0x42, 0x00]);
  });

  it('wraps long article descriptions to the paper width', () => {
    const longName = 'Poulet braisé avec alloco et sauce piment maison';
    const bytes = renderLayoutToEscPos(
      {
        version: 1,
        blocks: [{ type: 'item', quantity: '1', name: longName }],
      },
      416,
      false,
    );
    for (const line of printableLines(bytes)) {
      expect(Array.from(line).length).toBeLessThanOrEqual(32);
    }
  });

  it('rejects malformed layouts instead of printing garbage', () => {
    expect(() =>
      renderLayoutToEscPos(
        { version: 2, blocks: [] } as never,
        416,
        false,
      ),
    ).toThrow('Format de ticket invalide');
  });

  it('renders the built-in test layout for both destinations', () => {
    const fixed = new Date('2026-01-02T10:30:00.000Z');
    for (const destination of ['caisse', 'cuisine'] as const) {
      const bytes = renderLayoutToEscPos(
        testLayout(destination, fixed),
        576,
        true,
      );
      expect(text(bytes)).toContain('CHEZ LÉA');
      expect(text(bytes)).toContain(destination.toUpperCase());
    }
  });
});

describe('renderTextFallback', () => {
  it('always produces printable bytes even when the layout is refused', () => {
    const bytes = renderTextFallback(
      'Commande 12\n2 x Poulet',
      416,
      true,
    );
    expect(text(bytes)).toContain('Commande 12');
    expect(text(bytes)).toContain('Poulet');
    expect(Array.from(bytes.slice(-4))).toEqual([0x1d, 0x56, 0x42, 0x00]);
  });
});
