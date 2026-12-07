package com.chezlea.mobile

import java.io.OutputStream
import java.net.HttpURLConnection
import java.net.URI

/** Authenticated GET only; validate every redirect before forwarding session cookies. */
object SecureDownload {
    fun copy(url: String, server: String, cookie: String, userAgent: String, output: OutputStream,
             connect: (String) -> HttpURLConnection = { URI(it).toURL().openConnection() as HttpURLConnection }) {
        var next = url
        repeat(6) {
            require(ServerPolicy.isTrusted(next, server)) { "Untrusted download origin" }
            val connection = connect(next)
            try {
                connection.instanceFollowRedirects = false
                connection.connectTimeout = 15_000
                connection.readTimeout = 30_000
                connection.setRequestProperty("User-Agent", userAgent)
                if (cookie.isNotEmpty()) connection.setRequestProperty("Cookie", cookie)
                when (connection.responseCode) {
                    301, 302, 303, 307, 308 -> {
                        val location = connection.getHeaderField("Location") ?: error("Missing redirect")
                        next = URI(next).resolve(location).toString()
                    }
                    200 -> {
                        val type = connection.contentType?.substringBefore(';')?.trim()?.lowercase()
                        require(type in setOf("application/pdf", "text/csv", "application/csv", "application/octet-stream")) { "Unexpected document type" }
                        var count = 0L
                        connection.inputStream.use { input ->
                            val buffer = ByteArray(8192)
                            while (true) {
                                val read = input.read(buffer)
                                if (read < 0) break
                                count += read
                                require(count <= 50L * 1024 * 1024) { "Document too large" }
                                output.write(buffer, 0, read)
                            }
                        }
                        return
                    }
                    else -> error("Download refused")
                }
            } finally { connection.disconnect() }
        }
        error("Too many redirects")
    }
}
