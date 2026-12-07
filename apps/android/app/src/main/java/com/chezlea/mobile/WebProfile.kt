package com.chezlea.mobile

import android.webkit.WebView

object WebProfile {
    private var activeServer: String? = null
    fun ensure(server: String) {
        check(activeServer == null || activeServer == server) { "Relancez l’application pour changer de serveur." }
        if (activeServer == null) {
            WebView.setDataDirectorySuffix(ServerPolicy.profileSuffix(server))
            activeServer = server
        }
    }
    fun needsRestart(server: String): Boolean = activeServer?.let { it != server } ?: false
}
