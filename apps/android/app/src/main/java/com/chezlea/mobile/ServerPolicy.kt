package com.chezlea.mobile

import java.net.URI
import java.security.MessageDigest
import java.util.Locale

object ServerPolicy {
    private val receipt = Regex("^/caisse/recu/[1-9][0-9]*/?$")
    private val tableTicket = Regex("^/orders/ticket/?$")
    private val order = Regex("^/orders/bons/[1-9][0-9]*/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/?$", RegexOption.IGNORE_CASE)

    fun normalizeServer(value: String): String {
        require(value.length <= 2048) { "Adresse trop longue." }
        val uri = parse(value.trim()) ?: throw IllegalArgumentException("Adresse du serveur invalide.")
        require(uri.rawPath.isNullOrEmpty() || uri.rawPath == "/") { "Indiquez seulement l’adresse et le port, sans chemin." }
        require(uri.rawQuery == null && uri.rawFragment == null) { "Retirez les paramètres et le fragment de l’adresse." }
        return origin(uri) ?: throw IllegalArgumentException("Utilisez une adresse HTTPS sans identifiant ni mot de passe.")
    }

    fun isTrusted(url: String?, server: String): Boolean = parse(url)?.let { origin(it) == server } ?: false

    fun isTicket(url: String?, server: String): Boolean {
        if (!isTrusted(url, server)) return false
        val path = parse(url)?.rawPath ?: return false
        return receipt.matches(path) || order.matches(path) || tableTicket.matches(path)
    }

    fun profileSuffix(server: String): String = "chezlea-" + MessageDigest.getInstance("SHA-256")
        .digest(server.toByteArray(Charsets.UTF_8)).take(12).joinToString("") { "%02x".format(it) }

    fun downloadName(value: String): String = value.substringAfterLast('/').substringAfterLast('\\')
        .replace(Regex("[\\p{Cntrl}<>:\"|?*]"), "_").take(150).ifBlank { "export-chezlea" }

    private fun parse(value: String?): URI? = try { value?.let(::URI) } catch (_: Exception) { null }

    private fun origin(uri: URI): String? {
        if (!uri.scheme.equals("https", ignoreCase = true) || uri.rawUserInfo != null) return null
        val host = uri.host?.lowercase(Locale.ROOT) ?: return null
        if (host.isEmpty() || uri.port == 0 || uri.port > 65535 || uri.port < -1) return null
        val port = if (uri.port == 443) -1 else uri.port
        return try { URI("https", null, host, port, null, null, null).toASCIIString() } catch (_: Exception) { null }
    }
}
