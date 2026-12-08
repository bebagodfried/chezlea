package com.chezlea.mobile

import android.graphics.Bitmap
import android.graphics.Canvas
import android.graphics.Color
import android.graphics.Typeface
import android.text.Layout
import android.text.StaticLayout
import android.text.TextPaint

object TicketRasterizer {
    fun render(text: String, endpoint: PrinterEndpoint): ByteArray {
        endpoint.validate()
        require(text.isNotBlank() && text.length <= 30_000) { "Ticket vide ou trop volumineux." }
        val paint = TextPaint().apply { color = Color.BLACK; textSize = 24f; typeface = Typeface.MONOSPACE; isAntiAlias = false }
        val layout = StaticLayout.Builder.obtain(text, 0, text.length, paint, endpoint.dots - 24)
            .setAlignment(Layout.Alignment.ALIGN_NORMAL).setIncludePad(true).setLineSpacing(5f, 1f).build()
        val height = layout.height + 24
        require(height <= 20_000) { "Ticket trop long. Utilisez l’impression Android pour ce document." }
        val bands = mutableListOf<ByteArray>()
        for (top in 0 until height step 128) {
            val bandHeight = minOf(128, height - top)
            val bitmap = Bitmap.createBitmap(endpoint.dots, bandHeight, Bitmap.Config.ARGB_8888)
            try {
                val canvas = Canvas(bitmap)
                canvas.drawColor(Color.WHITE); canvas.translate(12f, 12f - top); layout.draw(canvas)
                val pixels = IntArray(endpoint.dots * bandHeight)
                bitmap.getPixels(pixels, 0, endpoint.dots, 0, 0, endpoint.dots, bandHeight)
                bands.add(EscPosRaster.band(endpoint.dots, bandHeight) { x, y -> Color.red(pixels[y * endpoint.dots + x]) < 160 })
            } finally { bitmap.recycle() }
        }
        return EscPosRaster.document(bands, endpoint.cut)
    }
}
