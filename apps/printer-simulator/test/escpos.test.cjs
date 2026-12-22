const test = require('node:test');
const assert = require('node:assert/strict');
const { describe } = require('../src/escpos.cjs');

test('detects raster dimensions and an ESC/POS paper cut', () => {
	const payload = Buffer.from([
		0x1b, 0x40,
		0x1d, 0x76, 0x30, 0x00, 0x02, 0x00, 0x03, 0x00,
		0xff, 0x00, 0x81, 0x42, 0x24, 0x18,
		0x1d, 0x56, 0x42, 0x00,
	]);
	assert.deepEqual(describe(payload), { width: 16, height: 3, rasterBands: 1, cut: true });
});

test('ignores incomplete or invalid raster commands', () => {
	assert.deepEqual(describe(Buffer.from([0x1d, 0x76, 0x30, 0, 2, 0, 4, 0, 0xff])), {
		width: 0,
		height: 0,
		rasterBands: 0,
		cut: false,
	});
});
