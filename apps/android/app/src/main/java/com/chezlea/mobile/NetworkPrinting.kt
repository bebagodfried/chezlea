package com.chezlea.mobile

import java.io.ByteArrayOutputStream
import java.net.InetSocketAddress
import java.net.Socket
import java.security.MessageDigest
import java.util.concurrent.Executors
import java.util.concurrent.TimeUnit

/** Explicit LAN IPv4 endpoints: no URL, credentials, DNS or public-network forwarding. */
data class PrinterEndpoint(val host: String, val port: Int = 9100, val dots: Int = 576, val cut: Boolean = true) {
    fun validate(): PrinterEndpoint {
        val parts = host.split('.')
        require(parts.size == 4 && parts.all { it.matches(Regex("0|[1-9][0-9]{0,2}")) && it.toInt() in 0..255 }) { "Saisissez une adresse IPv4 locale, par exemple 192.168.1.50." }
        val numbers = parts.map(String::toInt)
        require(numbers[0] == 10 || (numbers[0] == 172 && numbers[1] in 16..31) || (numbers[0] == 192 && numbers[1] == 168)) { "L’imprimante doit utiliser une adresse privée du réseau local." }
        require(port in 1..65535) { "Port invalide (1 à 65535)." }
        require(dots in setOf(416, 576)) { "Choisissez 58 mm / 416 points ou 80 mm / 576 points." }
        return this
    }
}

data class NetworkPrintDocument(val type: String, val text: String, val index: Int) {
    val destination: String get() = when (type) {
        "bon_cuisine" -> "cuisine"
        "ticket_client", "ticket_table", "client" -> "caisse"
        else -> error("Type de document non reconnu")
    }
    fun validate(): NetworkPrintDocument {
        require(type in setOf("bon_cuisine", "ticket_client", "ticket_table", "client")) { "Type de document non reconnu." }
        require(text.isNotBlank() && text.length <= 30_000) { "Document vide ou trop volumineux." }
        require(index in 0..9)
        return this
    }
    fun key(server: String, source: String): String {
        validate()
        return MessageDigest.getInstance("SHA-256")
            .digest("$server\u0000$source\u0000$type\u0000$index\u0000$text".toByteArray(Charsets.UTF_8))
            .joinToString("") { "%02x".format(it) }
    }
}

object EscPosRaster {
    /** Black pixels are packed MSB first. Raster rendering preserves accents without code-page guesses. */
    fun band(width: Int, height: Int, isBlack: (Int, Int) -> Boolean): ByteArray {
        require(width in 8..576 && width % 8 == 0 && height in 1..256)
        val stride = width / 8
        val output = ByteArray(8 + stride * height)
        byteArrayOf(0x1d, 0x76, 0x30, 0, stride.toByte(), 0, height.toByte(), (height shr 8).toByte()).copyInto(output)
        for (y in 0 until height) for (x in 0 until width) {
            if (isBlack(x, y)) {
                val index = 8 + y * stride + x / 8
                output[index] = (output[index].toInt() or (0x80 shr (x % 8))).toByte()
            }
        }
        return output
    }
    fun document(bands: List<ByteArray>, cut: Boolean): ByteArray {
        require(bands.isNotEmpty())
        val output = ByteArrayOutputStream()
        output.write(byteArrayOf(0x1b, 0x40)) // ESC @
        bands.forEach { output.write(it) }
        output.write(byteArrayOf(0x1b, 0x64, 4)) // Feed beyond the last printed line.
        if (cut) output.write(byteArrayOf(0x1d, 0x56, 0x42, 0)) // Feed to cutter and partial cut.
        return output.toByteArray()
    }
}

interface PrintLedger {
    fun get(key: String): String?
    /** Must be durable before the first network write. */
    fun put(key: String, status: String)
}

class PrintTransferException(val uncertain: Boolean, cause: Exception) : Exception(cause)

object NetworkPrinterTransport {
    fun send(endpoint: PrinterEndpoint, bytes: ByteArray) = transfer(endpoint, bytes) { Socket() }

    internal fun transfer(endpoint: PrinterEndpoint, bytes: ByteArray, socketFactory: () -> Socket) {
        endpoint.validate()
        require(bytes.isNotEmpty() && bytes.size <= 2_000_000) { "Ticket trop volumineux." }
        val watchdog = Executors.newSingleThreadScheduledExecutor()
        val socket = socketFactory()
        var writing = false
        try {
            watchdog.schedule({ try { socket.close() } catch (_: Exception) { } }, 30, TimeUnit.SECONDS)
            socket.connect(InetSocketAddress(endpoint.host, endpoint.port), 5_000)
            socket.soTimeout = 5_000
            writing = true
            socket.getOutputStream().use { output -> output.write(bytes); output.flush() }
        } catch (error: Exception) {
            throw PrintTransferException(writing, error)
        } finally {
            try { socket.close() } catch (_: Exception) { }
            watchdog.shutdownNow()
        }
    }
}

/** Independent destination results: success is never resent just because another printer failed. */
class NetworkPrintDispatcher(private val ledger: PrintLedger, private val send: (PrinterEndpoint, ByteArray) -> Unit = NetworkPrinterTransport::send) {
    companion object { private val dispatchLock = Any() }
    fun dispatch(key: String, endpoint: PrinterEndpoint, bytes: ByteArray, explicitReprint: Boolean = false): String = synchronized(dispatchLock) {
        val previous = ledger.get(key)
        if (previous != null && previous != "failed" && !explicitReprint) return@synchronized previous
        ledger.put(key, "uncertain")
        try {
            send(endpoint, bytes)
            ledger.put(key, "sent")
            "sent"
        } catch (error: PrintTransferException) {
            val status = if (error.uncertain) "uncertain" else "failed"
            ledger.put(key, status)
            status
        }
        // Other failures (including persistence failures) deliberately remain uncertain.
    }
}
