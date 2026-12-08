package com.chezlea.mobile

import org.junit.Assert.*
import org.junit.Test

class NetworkPrintingTest {
    private val caisse = PrinterEndpoint("192.168.1.50")
    private val cuisine = PrinterEndpoint("192.168.1.51")
    private class Journal : PrintLedger {
        val values = mutableMapOf<String, String>()
        override fun get(key: String) = values[key]
        override fun put(key: String, status: String) { values[key] = status }
    }
    private fun refuses(action: () -> Unit) {
        try { action(); fail("Should have refused") } catch (_: IllegalArgumentException) { }
    }
    @Test fun validatesLocalEndpointsWithoutDnsOrUrlParsing() {
        for (host in listOf("192.168.1.50", "10.0.0.15", "172.16.0.2", "172.31.255.254")) assertEquals(host, PrinterEndpoint(host).validate().host)
        for (host in listOf("127.0.0.1", "169.254.1.1", "8.8.8.8", "172.32.0.1", "192.168.1.999", "192.168.01.50", "https://192.168.1.50", "192.168.1.50:9100", "printer.local", "", "::1", "192.168.1.50\n")) refuses { PrinterEndpoint(host).validate() }
        refuses { caisse.copy(port = 0).validate() }
        refuses { caisse.copy(port = 65536).validate() }
        refuses { caisse.copy(dots = 100000).validate() }
        assertEquals(416, caisse.copy(dots = 416).validate().dots)
    }
    @Test fun routesOnlyExplicitDocumentTypes() {
        for (type in listOf("ticket_client", "ticket_table", "client")) assertEquals("caisse", NetworkPrintDocument(type, "CHEZ LÉA", 0).validate().destination)
        assertEquals("cuisine", NetworkPrintDocument("bon_cuisine", "1 × Pizza sans olives", 0).validate().destination)
        refuses { NetworkPrintDocument("anything", "text", 0).validate() }
        refuses { NetworkPrintDocument("bon_cuisine", "", 0).validate() }
        refuses { NetworkPrintDocument("bon_cuisine", "x".repeat(30001), 0).validate() }
    }
    @Test fun deduplicatesPerServerSourceContentAndDocument() {
        val doc = NetworkPrintDocument("ticket_client", "1 × BEKERS\n500 XOF", 1)
        val original = doc.key("https://lea.test", "/orders/bons/1/key")
        assertEquals(original, doc.copy().key("https://lea.test", "/orders/bons/1/key"))
        assertNotEquals(original, doc.key("https://other.test", "/orders/bons/1/key"))
        assertNotEquals(original, doc.key("https://lea.test", "/orders/bons/1/duplicata-key"))
        assertNotEquals(original, doc.copy(text = "500 XOF\nAjout").key("https://lea.test", "/orders/bons/1/key"))
        assertNotEquals(original, doc.copy(type = "bon_cuisine").key("https://lea.test", "/orders/bons/1/key"))
    }
    @Test fun encodesRasterMsbFirstWithCorrectBandDimensions() {
        val result = EscPosRaster.band(576, 2) { x, y -> (y == 0 && x in setOf(0, 7, 8, 575)) || (y == 1 && x == 2) }
        assertArrayEquals(byteArrayOf(0x1d, 0x76, 0x30, 0, 72, 0, 2, 0), result.copyOfRange(0, 8))
        assertEquals(8 + 72 * 2, result.size)
        assertEquals(0x81, result[8].toInt() and 255)
        assertEquals(0x80, result[9].toInt() and 255)
        assertEquals(1, result[79].toInt() and 255)
        assertEquals(0x20, result[80].toInt() and 255)
        assertEquals(8 + 52 * 128, EscPosRaster.band(416, 128) { _, _ -> false }.size)
        refuses { EscPosRaster.band(577, 1) { _, _ -> false } }
        refuses { EscPosRaster.band(576, 0) { _, _ -> false } }
    }
    @Test fun feedsAndCutsOncePerDocumentOnlyWhenEnabled() {
        val bands = listOf(EscPosRaster.band(8, 1) { _, _ -> false }, EscPosRaster.band(8, 1) { _, _ -> true })
        val noCut = EscPosRaster.document(bands, false)
        val cut = EscPosRaster.document(bands, true)
        assertArrayEquals(byteArrayOf(0x1b, 0x40), noCut.copyOfRange(0, 2))
        assertArrayEquals(byteArrayOf(0x1b, 0x64, 4), noCut.takeLast(3).toByteArray())
        assertArrayEquals(byteArrayOf(0x1d, 0x56, 0x42, 0), cut.takeLast(4).toByteArray())
        assertEquals(noCut.size + 4, cut.size)
    }
    @Test fun persistsBeforeSendingAndSkipsAlreadySubmittedJobsAfterRestart() {
        val journal = Journal()
        var sent = 0
        val send: (PrinterEndpoint, ByteArray) -> Unit = { _, _ -> assertEquals("uncertain", journal.get("key")); sent++ }
        assertEquals("sent", NetworkPrintDispatcher(journal, send).dispatch("key", caisse, byteArrayOf(1)))
        assertEquals("sent", NetworkPrintDispatcher(journal, send).dispatch("key", caisse, byteArrayOf(1)))
        assertEquals(1, sent)
        assertEquals("sent", NetworkPrintDispatcher(journal, send).dispatch("key", caisse, byteArrayOf(1), true))
        assertEquals(2, sent)
    }
    @Test fun kitchenFailureDoesNotReprintSuccessfulCashTicket() {
        val journal = Journal()
        var cashPrints = 0
        var kitchenPrints = 0
        var kitchenOnline = false
        val send: (PrinterEndpoint, ByteArray) -> Unit = { endpoint, _ ->
            if (endpoint == caisse) cashPrints++ else {
                kitchenPrints++
                if (!kitchenOnline) throw PrintTransferException(false, java.io.IOException("Connection refused"))
            }
        }
        val dispatcher = NetworkPrintDispatcher(journal, send)
        assertEquals("sent", dispatcher.dispatch("cash", caisse, byteArrayOf(1)))
        assertEquals("failed", dispatcher.dispatch("kitchen", cuisine, byteArrayOf(1)))
        kitchenOnline = true
        assertEquals("sent", dispatcher.dispatch("cash", caisse, byteArrayOf(1)))
        assertEquals("sent", dispatcher.dispatch("kitchen", cuisine, byteArrayOf(1)))
        assertEquals(1, cashPrints); assertEquals(2, kitchenPrints)
    }
    @Test fun ambiguousWritesRequireExplicitConfirmationToResend() {
        val journal = Journal()
        var calls = 0
        val send: (PrinterEndpoint, ByteArray) -> Unit = { _, _ -> calls++; throw PrintTransferException(true, java.io.IOException("Write interrupted")) }
        val dispatcher = NetworkPrintDispatcher(journal, send)
        assertEquals("uncertain", dispatcher.dispatch("key", caisse, byteArrayOf(1)))
        assertEquals("uncertain", NetworkPrintDispatcher(journal, send).dispatch("key", caisse, byteArrayOf(1)))
        assertEquals(1, calls)
        dispatcher.dispatch("key", caisse, byteArrayOf(1), true)
        assertEquals(2, calls)
    }
    @Test fun storageFailurePreventsTheFirstNetworkWrite() {
        var sent = false
        val journal = object : PrintLedger {
            override fun get(key: String): String? = null
            override fun put(key: String, status: String) { throw IllegalStateException("Disk full") }
        }
        try { NetworkPrintDispatcher(journal) { _, _ -> sent = true }.dispatch("key", caisse, byteArrayOf(1)); fail("Must fail") }
        catch (_: IllegalStateException) { }
        assertFalse(sent)
    }
    @Test fun transportClassifiesConnectFailuresAndPartialWritesAndAlwaysCloses() {
        for (failure in listOf("connect", "write", "none")) {
            var closed = false
            var writes = 0
            val socket = object : java.net.Socket() {
                override fun connect(endpoint: java.net.SocketAddress, timeout: Int) {
                    assertEquals("192.168.1.50", (endpoint as java.net.InetSocketAddress).address.hostAddress)
                    assertEquals(9100, endpoint.port); assertEquals(5000, timeout)
                    if (failure == "connect") throw java.io.IOException("Offline")
                }
                override fun setSoTimeout(timeout: Int) { assertEquals(5000, timeout) }
                override fun getOutputStream() = object : java.io.OutputStream() {
                    override fun write(value: Int) { writes++; if (failure == "write") throw java.io.IOException("Partial write") }
                }
                override fun close() { closed = true }
            }
            try {
                NetworkPrinterTransport.transfer(caisse, byteArrayOf(1, 2, 3)) { socket }
                assertEquals("none", failure)
            } catch (error: PrintTransferException) { assertEquals(failure == "write", error.uncertain) }
            assertTrue(closed)
            assertEquals(if (failure == "connect") 0 else if (failure == "write") 1 else 3, writes)
        }
    }
}
