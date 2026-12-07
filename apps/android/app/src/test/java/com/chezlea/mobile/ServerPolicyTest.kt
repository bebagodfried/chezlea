package com.chezlea.mobile

import org.junit.Assert.*
import org.junit.Test

class ServerPolicyTest {
    private val server = "https://restaurant.example"
    @Test fun normalizesHttpsAndDefaultPort() {
        assertEquals(server, ServerPolicy.normalizeServer("  HTTPS://RESTAURANT.example:443/  "))
        assertEquals("https://192.168.1.20:8443", ServerPolicy.normalizeServer("https://192.168.1.20:8443"))
    }
    @Test fun rejectsInvalidOrInsecureConfigurations() {
        for (url in listOf("http://192.168.1.20", "http://localhost", "file:///secret", "javascript:alert(1)", "$server/login", "$server?token=x", "$server#fragment", "https://admin:secret@restaurant.example", "https://restaurant.example:0", "")) {
            try { ServerPolicy.normalizeServer(url); fail("Accepted $url") } catch (_: IllegalArgumentException) { }
        }
    }
    @Test fun comparesExactOriginIncludingPort() {
        assertTrue(ServerPolicy.isTrusted("$server/orders?table=1", server))
        for (url in listOf("https://restaurant.example.evil.test", "https://restaurant.example@evil.test", "$server:8443/orders", "http://restaurant.example", "intent://restaurant.example", "file:///secret")) assertFalse(url, ServerPolicy.isTrusted(url, server))
    }
    @Test fun limitsPrintingToRealDocumentRoutes() {
        assertTrue(ServerPolicy.isTicket("$server/caisse/recu/42", server))
        assertTrue(ServerPolicy.isTicket("$server/orders/ticket?table=1", server))
        assertTrue(ServerPolicy.isTicket("$server/orders/ticket?order=42", server))
        assertFalse(ServerPolicy.isTicket("$server/orders/ticket/other", server))
        assertFalse(ServerPolicy.isTicket("https://evil.test/orders/ticket?table=1", server))
        assertTrue(ServerPolicy.isTicket("$server/orders/bons/12/9a5d601f-89c7-447e-938c-90044e272493", server))
        for (path in listOf("/caisse", "/caisse/recu/0", "/caisse/recu/42/other", "/orders/bons/12/bad-key", "/login", "/%2Fcaisse/recu/42")) assertFalse(path, ServerPolicy.isTicket(server + path, server))
    }
    @Test fun keepsDistinctPersistentProfilesPerServer() {
        assertEquals(ServerPolicy.profileSuffix(server), ServerPolicy.profileSuffix(server))
        assertNotEquals(ServerPolicy.profileSuffix(server), ServerPolicy.profileSuffix("https://other.example"))
        assertNotEquals(ServerPolicy.profileSuffix(server), ServerPolicy.profileSuffix("$server:8443"))
        assertTrue(ServerPolicy.profileSuffix(server).matches(Regex("chezlea-[0-9a-f]{24}")))
    }
    @Test fun removesTraversalAndControlCharactersFromDownloadNames() {
        assertEquals("report.pdf", ServerPolicy.downloadName("../../report.pdf"))
        assertEquals("report.pdf", ServerPolicy.downloadName("C:\\private\\report.pdf"))
        assertFalse(ServerPolicy.downloadName("bad\nname.pdf").contains('\n'))
        assertEquals("export-chezlea", ServerPolicy.downloadName(""))
    }
}
