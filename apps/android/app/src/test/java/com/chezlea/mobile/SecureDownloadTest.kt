package com.chezlea.mobile

import org.junit.Assert.*
import org.junit.Test
import java.io.ByteArrayInputStream
import java.io.ByteArrayOutputStream
import java.net.HttpURLConnection
import java.net.URL

class SecureDownloadTest {
    private val server = "https://restaurant.example"
    private class Reply(code: Int, private val location: String? = null, private val mime: String = "application/pdf") : HttpURLConnection(URL("https://restaurant.example")) {
        init { responseCode = code }
        var closed = false
        override fun connect() {}
        override fun disconnect() { closed = true }
        override fun usingProxy() = false
        override fun getHeaderField(name: String) = if (name == "Location") location else null
        override fun getContentType() = mime
        override fun getInputStream() = ByteArrayInputStream("document".toByteArray())
    }

    @Test fun sameOriginRedirectKeepsAuthenticationAndDisablesAutomaticRedirects() {
        val replies = listOf(Reply(302, "/report.pdf"), Reply(200))
        val urls = mutableListOf<String>()
        val output = ByteArrayOutputStream()
        SecureDownload.copy("$server/export", server, "session=test", "ChezLea", output) {
            urls.add(it); replies[urls.lastIndex]
        }
        assertEquals(listOf("$server/export", "$server/report.pdf"), urls)
        assertEquals("document", output.toString("UTF-8"))
        replies.forEach { assertFalse(it.instanceFollowRedirects); assertTrue(it.closed); assertEquals("session=test", it.getRequestProperty("Cookie")) }
    }

    @Test fun externalRedirectNeverReceivesSessionCookies() {
        val reply = Reply(302, "https://other.example/steal")
        var calls = 0
        assertThrows(IllegalArgumentException::class.java) {
            SecureDownload.copy("$server/export", server, "session=test", "ChezLea", ByteArrayOutputStream()) { calls++; reply }
        }
        assertEquals(1, calls)
        assertTrue(reply.closed)
    }

    @Test fun loginPageCannotBeSavedAsSuccessfulReport() {
        val reply = Reply(200, mime = "text/html")
        val output = ByteArrayOutputStream()
        assertThrows(IllegalArgumentException::class.java) {
            SecureDownload.copy("$server/export", server, "", "ChezLea", output) { reply }
        }
        assertEquals(0, output.size())
    }
}
