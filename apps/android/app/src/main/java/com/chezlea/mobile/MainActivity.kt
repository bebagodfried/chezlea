package com.chezlea.mobile

import android.app.Activity
import android.app.AlertDialog
import android.content.Intent
import android.graphics.Color
import android.net.Uri
import android.net.http.SslError
import android.os.Build
import android.os.Bundle
import android.os.Handler
import android.os.Looper
import android.os.Message
import android.os.Process
import android.print.PrintAttributes
import android.print.PrintDocumentAdapter
import android.print.PrintManager
import android.os.CancellationSignal
import android.os.ParcelFileDescriptor
import android.view.Gravity
import android.view.View
import android.view.WindowInsets
import android.view.animation.AlphaAnimation
import android.view.animation.Animation
import android.webkit.CookieManager
import android.webkit.DownloadListener
import android.webkit.SslErrorHandler
import android.webkit.URLUtil
import android.webkit.ValueCallback
import android.webkit.WebChromeClient
import android.webkit.WebResourceError
import android.webkit.WebResourceRequest
import android.webkit.WebResourceResponse
import android.webkit.WebSettings
import android.webkit.WebView
import android.webkit.WebViewClient
import android.widget.Button
import android.widget.EditText
import android.widget.FrameLayout
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.TextView
import android.widget.Toast
import java.io.ByteArrayInputStream

class MainActivity : Activity() {
    private val preferences by lazy { getSharedPreferences("chezlea-client", MODE_PRIVATE) }
    private var server = ""
    private lateinit var root: LinearLayout
    private lateinit var content: FrameLayout
    private lateinit var notice: TextView
    private lateinit var printButton: Button
    private lateinit var loading: ImageView
    private val views = mutableListOf<WebView>()
    private val printed = mutableSetOf<String>()
    private val loaded = mutableMapOf<WebView, String>()
    private var printing = false
    private lateinit var networkPrinting: NetworkPrintController
    private var chooser: ValueCallback<Array<Uri>>? = null
    private var pendingDownload: Triple<String, String, String>? = null
    private val current: WebView? get() = views.lastOrNull()
    private val pink = Color.rgb(212, 15, 109)

    override fun onCreate(state: Bundle?) {
        super.onCreate(state)
        server = preferences.getString("server", "") ?: ""
        printed.addAll(state?.getStringArrayList("printed") ?: emptyList())
        createShell()
        networkPrinting = NetworkPrintController(this, { server }, ::showNotice) { active ->
            printButton.isEnabled = !active
            // A new ticket may have finished loading while the preceding transfer was busy.
            if (!active) printButton.post { if (!isFinishing) current?.let(::autoPrint) }
        }
        if (Build.VERSION.SDK_INT >= 33) {
            onBackInvokedDispatcher.registerOnBackInvokedCallback(android.window.OnBackInvokedDispatcher.PRIORITY_DEFAULT) { back() }
        }
        if (server.isEmpty()) configureServer() else networkPrinting.withNetworkPermission {
            try {
                WebProfile.ensure(server)
                val main = createWebView()
                val previous = state?.getBundle("web")
                if (previous == null || main.restoreState(previous) == null) main.loadUrl(server)
            } catch (_: Exception) { showNotice("Impossible d’ouvrir le serveur configuré. Vérifiez les paramètres."); configureServer() }
        }
    }

    private fun dp(value: Int) = (value * resources.displayMetrics.density).toInt()
    private fun label(text: String, size: Float = 14f) = TextView(this).apply { this.text = text; textSize = size; setTextColor(Color.rgb(40, 35, 45)) }
    private fun action(text: String, description: String, callback: () -> Unit) = Button(this).apply {
        this.text = text; contentDescription = description; textSize = 14f; isAllCaps = false
        setTextColor(pink); setOnClickListener { callback() }
    }

    private fun createShell() {
        root = LinearLayout(this).apply { orientation = LinearLayout.VERTICAL; setBackgroundColor(Color.rgb(250, 249, 251)) }
        root.setOnApplyWindowInsetsListener { view, insets ->
            if (Build.VERSION.SDK_INT >= 30) {
                val bars = insets.getInsets(WindowInsets.Type.systemBars())
                val keyboard = insets.getInsets(WindowInsets.Type.ime())
                view.setPadding(bars.left, bars.top, bars.right, maxOf(bars.bottom, keyboard.bottom))
            } else {
                @Suppress("DEPRECATION")
                view.setPadding(insets.systemWindowInsetLeft, insets.systemWindowInsetTop, insets.systemWindowInsetRight, insets.systemWindowInsetBottom)
            }
            insets
        }
        val toolbar = LinearLayout(this).apply { gravity = Gravity.CENTER_VERTICAL }
        toolbar.addView(action("‹", "Retour") { back() }, LinearLayout.LayoutParams(dp(48), dp(52)))
        toolbar.addView(label("Chez Léa", 18f).apply { gravity = Gravity.CENTER_VERTICAL }, LinearLayout.LayoutParams(0, dp(52), 1f).apply { gravity = Gravity.CENTER_VERTICAL })
        printButton = action("Imprimer", "Imprimer ce ticket") { current?.let { printTicket(it, manual = true) } }.apply { visibility = View.GONE }
        toolbar.addView(printButton)
        toolbar.addView(action("⋮", "Paramètres du serveur et des imprimantes") {
            if (printing || networkPrinting.busy) showNotice("Attendez la fin de l’impression avant de modifier les paramètres.")
            else AlertDialog.Builder(this).setTitle("Paramètres Chez Léa")
                .setItems(arrayOf("Serveur", "Imprimantes caisse et cuisine")) { _, index ->
                    if (index == 0) configureServer() else networkPrinting.configure()
                }.show()
        }, LinearLayout.LayoutParams(dp(48), dp(52)))
        root.addView(toolbar)
        notice = label("").apply { visibility = View.GONE; setPadding(dp(14), dp(10), dp(14), dp(10)); setBackgroundColor(Color.rgb(255, 235, 242)) }
        root.addView(notice)
        content = FrameLayout(this)
        root.addView(content, LinearLayout.LayoutParams(-1, 0, 1f))
        loading = ImageView(this).apply { setImageResource(R.drawable.brand_logo); contentDescription = "Chargement de la page"; visibility = View.GONE }
        content.addView(loading, FrameLayout.LayoutParams(dp(88), dp(88), Gravity.CENTER))
        setContentView(root)
    }

    // The selected origin must reach disk before this process is deliberately closed.
    @android.annotation.SuppressLint("ApplySharedPref")
    private fun configureServer() {
        if (::networkPrinting.isInitialized && (networkPrinting.busy || printing)) { showNotice("Attendez la fin de l’impression."); return }
        val panel = LinearLayout(this).apply { orientation = LinearLayout.VERTICAL; setPadding(dp(24), dp(8), dp(24), 0) }
        panel.addView(label("Adresse HTTPS du serveur du restaurant. Utilisez un nom ou une adresse locale dont le certificat est approuvé sur cet appareil."))
        val field = EditText(this).apply { setSingleLine(); setText(server); hint = "https://serveur-du-restaurant"; inputType = android.text.InputType.TYPE_CLASS_TEXT or android.text.InputType.TYPE_TEXT_VARIATION_URI }
        panel.addView(field)
        val dialog = AlertDialog.Builder(this).setTitle("Serveur Chez Léa").setView(panel)
            .setNegativeButton("Annuler", null).setPositiveButton("Enregistrer", null).create()
        dialog.setOnShowListener {
            dialog.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener {
                val next = try { ServerPolicy.normalizeServer(field.text.toString()) } catch (error: IllegalArgumentException) { field.error = error.message; return@setOnClickListener }
                if (next == server && views.isNotEmpty()) { dialog.dismiss(); return@setOnClickListener }
                if (WebProfile.needsRestart(next)) {
                    AlertDialog.Builder(this).setTitle("Changer de serveur ?")
                        .setMessage("Terminez les opérations en cours. Les données du serveur actuel sont conservées. Enregistrez puis relancez Chez Léa pour utiliser le nouveau serveur.")
                        .setNegativeButton("Annuler", null).setPositiveButton("Enregistrer et fermer") { _, _ ->
                            if (!preferences.edit().putString("server", next).commit()) {
                                showNotice("L’adresse n’a pas pu être enregistrée. Réessayez avant de fermer.")
                                return@setPositiveButton
                            }
                            views.forEach { it.destroy() }; views.clear(); loaded.clear()
                            finishAndRemoveTask()
                            Handler(Looper.getMainLooper()).postDelayed({ Process.killProcess(Process.myPid()) }, 200)
                        }.show()
                } else {
                    preferences.edit().putString("server", next).apply(); server = next
                    WebProfile.ensure(server)
                    if (views.isEmpty()) networkPrinting.withNetworkPermission { createWebView().loadUrl(server) }
                    dialog.dismiss()
                }
            }
        }
        dialog.show()
    }

    // Next.js requires JavaScript; navigation is restricted and no native JS bridge is exposed.
    @android.annotation.SuppressLint("SetJavaScriptEnabled")
    private fun createWebView(): WebView {
        WebProfile.ensure(server)
        WebView.setWebContentsDebuggingEnabled(false)
        val web = WebView(this)
        web.settings.apply {
            javaScriptEnabled = true; domStorageEnabled = true
            allowFileAccess = false; allowContentAccess = true
            mixedContentMode = WebSettings.MIXED_CONTENT_NEVER_ALLOW
            setSupportMultipleWindows(true); javaScriptCanOpenWindowsAutomatically = true
            mediaPlaybackRequiresUserGesture = true
            setGeolocationEnabled(false)
            safeBrowsingEnabled = true
        }
        CookieManager.getInstance().setAcceptCookie(true)
        CookieManager.getInstance().setAcceptThirdPartyCookies(web, false)
        web.webViewClient = object : WebViewClient() {
            override fun shouldOverrideUrlLoading(view: WebView, request: WebResourceRequest): Boolean {
                val allowed = ServerPolicy.isTrusted(request.url.toString(), server) || request.url.toString() == "about:blank"
                if (!allowed && request.isForMainFrame) showNotice("Ce lien ne fait pas partie du serveur configuré.")
                return !allowed
            }
            override fun shouldInterceptRequest(view: WebView, request: WebResourceRequest): WebResourceResponse? {
                val url = request.url.toString()
                val localImage = !request.isForMainFrame && (url.startsWith("data:image/") || (url.startsWith("blob:") && ServerPolicy.isTrusted(url.removePrefix("blob:"), server)))
                if (url == "about:blank" || ServerPolicy.isTrusted(url, server) || localImage) return null
                return WebResourceResponse("text/plain", "UTF-8", 403, "Forbidden", emptyMap(), ByteArrayInputStream("Accès refusé".toByteArray()))
            }
            override fun onPageStarted(view: WebView, url: String, favicon: android.graphics.Bitmap?) { loaded.remove(view); if (view === current) showLoading(true) }
            override fun onPageFinished(view: WebView, url: String) {
                loaded[view] = url
                CookieManager.getInstance().flush()
                if (view === current) { showLoading(false); updatePrintButton(); autoPrint(view) }
            }
            override fun onReceivedSslError(view: WebView, handler: SslErrorHandler, error: SslError) {
                handler.cancel()
                runOnUiThread { showLoading(false); showNotice("Certificat HTTPS non approuvé. Faites vérifier le certificat du serveur et sa chaîne de confiance sur cet appareil.") }
            }
            override fun onReceivedError(view: WebView, request: WebResourceRequest, error: WebResourceError) {
                if (request.isForMainFrame) { showLoading(false); showNotice("Serveur indisponible. Les commandes déjà conservées restent sur cet appareil. Si l’application a été préparée, revenez aux commandes pour continuer dans la même interface.") }
            }
            override fun onFormResubmission(view: WebView, dontResend: Message, resend: Message) { dontResend.sendToTarget() }
            override fun onRenderProcessGone(view: WebView, detail: android.webkit.RenderProcessGoneDetail): Boolean {
                content.removeView(view); views.remove(view); loaded.remove(view); view.destroy(); showLoading(false)
                showNotice("La page s’est arrêtée. Rouvrez Chez Léa et vérifiez vos commandes avant de recommencer.")
                return true
            }
        }
        web.webChromeClient = object : WebChromeClient() {
            override fun onCreateWindow(view: WebView, isDialog: Boolean, isUserGesture: Boolean, resultMsg: Message): Boolean {
                if (!ServerPolicy.isTrusted(view.url, server) || views.size >= 6) return false
                val child = createWebView()
                val transport = resultMsg.obj as WebView.WebViewTransport
                transport.webView = child; resultMsg.sendToTarget(); return true
            }
            override fun onCloseWindow(window: WebView) { closeView(window) }
            override fun onShowFileChooser(view: WebView, callback: ValueCallback<Array<Uri>>, params: FileChooserParams): Boolean {
                if (!ServerPolicy.isTrusted(view.url, server)) return false
                chooser?.onReceiveValue(null); chooser = callback
                return try { @Suppress("DEPRECATION") startActivityForResult(params.createIntent(), 40); true } catch (_: Exception) { chooser?.onReceiveValue(null); chooser = null; false }
            }
        }
        web.setDownloadListener(DownloadListener { url, userAgent, disposition, mime, _ -> download(url, userAgent, disposition, mime) })
        current?.visibility = View.GONE
        views.add(web)
        content.addView(web, 0, FrameLayout.LayoutParams(-1, -1))
        loading.bringToFront()
        updatePrintButton()
        return web
    }

    private fun autoPrint(view: WebView) {
        val url = view.url ?: return
        if (!printing && !networkPrinting.busy && loaded[view] == url && hasWindowFocus() && !printed.contains(url) && ServerPolicy.isTicket(url, server)) {
            printed.add(url); printTicket(view)
        }
    }
    override fun onWindowFocusChanged(hasFocus: Boolean) { super.onWindowFocusChanged(hasFocus); if (hasFocus) current?.let(::autoPrint) }
    private fun updatePrintButton() { printButton.visibility = if (ServerPolicy.isTicket(current?.url, server)) View.VISIBLE else View.GONE }

    private fun printTicket(view: WebView, manual: Boolean = false) {
        if (loaded[view] != view.url || !ServerPolicy.isTicket(view.url, server)) return
        val source = view.url
        view.evaluateJavascript("document.body.dataset.printTransport === 'network'") { centralized ->
            if (view.url != source || loaded[view] != source || isFinishing) return@evaluateJavascript
            if (centralized == "true") {
                view.evaluateJavascript("window.requestPrint && window.requestPrint()", null)
            } else {
                printTicketLocally(view, manual)
            }
        }
    }

    private fun printTicketLocally(view: WebView, manual: Boolean) {
        if (printing || networkPrinting.busy || isFinishing || loaded[view] != view.url || !ServerPolicy.isTicket(view.url, server)) return
        if (networkPrinting.enabled()) { networkPrinting.print(view, manual); return }
        val manager = getSystemService(PRINT_SERVICE) as? PrintManager ?: return
        printing = true; printButton.isEnabled = false
        try {
            val delegate = view.createPrintDocumentAdapter("Chez Léa - ticket")
            val adapter = object : PrintDocumentAdapter() {
                override fun onStart() { delegate.onStart() }
                override fun onLayout(old: PrintAttributes?, new: PrintAttributes, signal: CancellationSignal, callback: LayoutResultCallback, extras: Bundle?) { delegate.onLayout(old, new, signal, callback, extras) }
                override fun onWrite(pages: Array<android.print.PageRange>, destination: ParcelFileDescriptor, signal: CancellationSignal, callback: WriteResultCallback) { delegate.onWrite(pages, destination, signal, callback) }
                override fun onFinish() { delegate.onFinish(); printing = false; printButton.isEnabled = true; current?.let(::autoPrint) }
            }
            manager.print("Chez Léa - ticket", adapter, PrintAttributes.Builder().setMediaSize(PrintAttributes.MediaSize("CHEZLEA80", "Ticket 80 mm", 3150, 11000)).setMinMargins(PrintAttributes.Margins.NO_MARGINS).build())
        } catch (_: Exception) { printing = false; printButton.isEnabled = true; showNotice("Impossible d’ouvrir l’impression Android. Vérifiez le service d’impression puis utilisez Imprimer.") }
    }

    private fun download(url: String, userAgent: String, disposition: String?, mime: String?) {
        if (!ServerPolicy.isTrusted(url, server)) { showNotice("Téléchargement refusé hors du serveur configuré."); return }
        try {
            val name = ServerPolicy.downloadName(URLUtil.guessFileName(url, disposition, mime))
            if (pendingDownload != null) return
            pendingDownload = Triple(url, userAgent, CookieManager.getInstance().getCookie(url) ?: "")
            @Suppress("DEPRECATION")
            startActivityForResult(Intent(Intent.ACTION_CREATE_DOCUMENT).apply {
                addCategory(Intent.CATEGORY_OPENABLE)
                type = mime?.takeIf { it.contains('/') } ?: "application/octet-stream"
                putExtra(Intent.EXTRA_TITLE, name)
            }, 41)
        } catch (_: Exception) { pendingDownload = null; showNotice("Le téléchargement n’a pas pu démarrer. Réessayez depuis le document d’origine.") }
    }

    private fun showLoading(active: Boolean) {
        if (active) {
            notice.visibility = View.GONE; loading.visibility = View.VISIBLE
            loading.startAnimation(AlphaAnimation(0.35f, 1f).apply { duration = 650; repeatMode = Animation.REVERSE; repeatCount = Animation.INFINITE })
        } else { loading.clearAnimation(); loading.visibility = View.GONE }
    }
    private fun showNotice(message: String) { notice.text = message; notice.visibility = View.VISIBLE }
    private fun closeView(view: WebView) {
        if (views.size <= 1) return
        content.removeView(view); views.remove(view); loaded.remove(view); view.destroy()
        current?.visibility = View.VISIBLE; showLoading(false); updatePrintButton()
        current?.let(::autoPrint)
    }
    private fun back() { val view = current; if (views.size > 1 && view != null) closeView(view) else if (view?.canGoBack() == true) view.goBack() else finish() }
    // Android 13+ uses the OnBackInvokedDispatcher registered in onCreate.
    @android.annotation.SuppressLint("GestureBackNavigation")
    @Deprecated("Used only below Android 13") override fun onBackPressed() { back() }
    @Deprecated("File chooser compatibility") override fun onActivityResult(requestCode: Int, resultCode: Int, data: Intent?) {
        super.onActivityResult(requestCode, resultCode, data)
        if (requestCode == 40) {
            val results = WebChromeClient.FileChooserParams.parseResult(resultCode, data)?.filter { it.scheme == "content" }?.toTypedArray()
            chooser?.onReceiveValue(results); chooser = null
        }
        if (requestCode == 41) {
            val transfer = pendingDownload; pendingDownload = null
            val target = data?.data
            if (resultCode == RESULT_OK && transfer != null && target?.scheme == "content") {
                val origin = server
                Toast.makeText(this, "Téléchargement en cours", Toast.LENGTH_SHORT).show()
                Thread {
                    try {
                        contentResolver.openOutputStream(target, "wt").use { output ->
                            requireNotNull(output)
                            SecureDownload.copy(transfer.first, origin, transfer.third, transfer.second, output)
                        }
                        runOnUiThread { Toast.makeText(this, "Document enregistré", Toast.LENGTH_SHORT).show() }
                    } catch (_: Exception) {
                        // Remove partial exports so they cannot be mistaken for complete reports.
                        try { android.provider.DocumentsContract.deleteDocument(contentResolver, target) } catch (_: Exception) { }
                        runOnUiThread { showNotice("Téléchargement incomplet ou refusé. Reprenez l’export depuis l’application.") }
                    }
                }.start()
            }
        }
    }
    override fun onSaveInstanceState(state: Bundle) {
        super.onSaveInstanceState(state)
        val web = Bundle(); views.firstOrNull()?.saveState(web); state.putBundle("web", web)
        state.putStringArrayList("printed", ArrayList(printed))
    }
    override fun onRequestPermissionsResult(requestCode: Int, permissions: Array<out String>, grantResults: IntArray) {
        super.onRequestPermissionsResult(requestCode, permissions, grantResults)
        networkPrinting.onPermissionResult(requestCode, grantResults)
    }
    override fun onPause() { if (views.isNotEmpty()) CookieManager.getInstance().flush(); super.onPause() }
    override fun onDestroy() { chooser?.onReceiveValue(null); chooser = null; views.forEach { it.destroy() }; views.clear(); loaded.clear(); super.onDestroy() }
}
