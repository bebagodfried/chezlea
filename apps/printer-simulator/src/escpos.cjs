function describe(bytes) {
	let width = 0;
	let height = 0;
	let rasterBands = 0;
	let cuts = 0;
	for (let i = 0; i < bytes.length; i += 1) {
		if (bytes[i] === 0x1d && bytes[i + 1] === 0x76 && bytes[i + 2] === 0x30 && i + 7 < bytes.length) {
			const bandWidth = bytes[i + 4] | (bytes[i + 5] << 8);
			const bandHeight = bytes[i + 6] | (bytes[i + 7] << 8);
			const size = bandWidth * bandHeight;
			if (bandWidth > 0 && bandHeight > 0 && i + 8 + size <= bytes.length) {
				if (width === 0) width = bandWidth * 8;
				height += bandHeight;
				rasterBands += 1;
				i += 7 + size;
			}
		}
		if (bytes[i] === 0x1d && bytes[i + 1] === 0x56) cuts += 1;
	}
	return { width, height, rasterBands, cut: cuts > 0 };
}

module.exports = { describe };
