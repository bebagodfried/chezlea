package com.chezlea.mobile

import android.app.Activity
import android.app.AlertDialog
import android.content.Context
import android.content.pm.PackageManager
import android.os.Build
import android.text.InputType
import android.webkit.WebView
import android.widget.ArrayAdapter
import android.widget.Button
import android.widget.CheckBox
import android.widget.EditText
import android.widget.LinearLayout
import android.widget.ScrollView
import android.widget.Spinner
import android.widget.TextView
import org.json.JSONObject

/** No JavaScript bridge: read ticket text only from the loaded, trusted main document. */
class NetworkPrintController(
    private val activity: Activity,
    private val server: () -> String,
    private val notice: (String) -> Unit,
    private val setBusy: (Boolean) -> Unit,
) {
    var busy = false; private set
    private var permissionAction: (() -> Unit)? = null
    private fun preferences() = activity.getSharedPreferences("printers-${ServerPolicy.profileSuffix(server())}", Context.MODE_PRIVATE)
    private fun ledgerPreferences() = activity.getSharedPreferences("print-jobs-${ServerPolicy.profileSuffix(server())}", Context.MODE_PRIVATE)
    fun enabled() = preferences().getBoolean("enabled", false)
    private fun endpoint(destination: String) = preferences().let {
        PrinterEndpoint(it.getString("$destination.host", "") ?: "", it.getInt("$destination.port", 9100), it.getInt("$destination.dots", 576), it.getBoolean("$destination.cut", true)).validate()
    }
    private fun ledger() = object : PrintLedger {
        private val store = ledgerPreferences()
        override fun get(key: String): String? = store.getString(key, null)
        @android.annotation.SuppressLint("ApplySharedPref")
        override fun put(key: String, status: String) {
            check(store.edit().putString(key, status).commit()) { "Impossible d’enregistrer le suivi d’impression. Aucun nouvel envoi automatique." }
        }
    }
    fun withNetworkPermission(action: () -> Unit) {
        if (Build.VERSION.SDK_INT < 37 || activity.checkSelfPermission("android.permission.ACCESS_LOCAL_NETWORK") == PackageManager.PERMISSION_GRANTED) { action(); return }
        if (permissionAction != null) return
        permissionAction = action
        activity.requestPermissions(arrayOf("android.permission.ACCESS_LOCAL_NETWORK"), 76)
    }
    fun onPermissionResult(requestCode: Int, grants: IntArray) {
        if (requestCode != 76) return
        val action = permissionAction; permissionAction = null
        if (grants.firstOrNull() == PackageManager.PERMISSION_GRANTED) action?.invoke()
        else notice("Accès au réseau local refusé. Autorisez-le dans les paramètres Android pour joindre le serveur et les imprimantes du restaurant.")
    }
    private fun busy(value: Boolean) { busy = value; setBusy(value) }
    private fun label(text: String) = TextView(activity).apply { this.text = text; setPadding(0, 18, 0, 6) }
    private fun button(text: String, action: () -> Unit) = Button(activity).apply { this.text = text; isAllCaps = false; setOnClickListener { action() } }
    private fun field(text: String, hint: String, numeric: Boolean = false) = EditText(activity).apply {
        setSingleLine(); setText(text); this.hint = hint
        inputType = if (numeric) InputType.TYPE_CLASS_NUMBER else InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_VARIATION_URI
    }

    fun configure() {
        if (busy) { notice("Attendez la fin de l’envoi avant de modifier les imprimantes."); return }
        if (server().isEmpty()) { notice("Configurez d’abord le serveur du restaurant."); return }
        val prefs = preferences()
        val panel = LinearLayout(activity).apply { orientation = LinearLayout.VERTICAL; setPadding(32, 8, 32, 8) }
        val enable = CheckBox(activity).apply { setText(R.string.network_print_enabled); isChecked = enabled() }
        panel.addView(enable)
        panel.addView(label("Epson TM-T20III Ethernet / ESC/POS. La tablette et les imprimantes doivent être joignables sur le réseau local. Le ticket va en caisse, le bon sans prix en cuisine. Chaque document est découpé si l’option est activée."))
        data class Fields(val host: EditText, val port: EditText, val width: Spinner, val cut: CheckBox) {
            fun value() = PrinterEndpoint(host.text.toString().trim(), port.text.toString().toIntOrNull() ?: 0, if (width.selectedItemPosition == 1) 416 else 576, cut.isChecked).validate()
        }
        val fields = mutableMapOf<String, Fields>()
        for (destination in listOf("caisse", "cuisine")) {
            panel.addView(label("Imprimante $destination"))
            panel.addView(label("Adresse IPv4"))
            val host = field(prefs.getString("$destination.host", "") ?: "", "192.168.1.50").apply { contentDescription = "Adresse IP $destination" }
            panel.addView(host)
            panel.addView(label("Port TCP (9100 par défaut)"))
            val port = field(prefs.getInt("$destination.port", 9100).toString(), "9100", true).apply { contentDescription = "Port $destination" }
            panel.addView(port)
            val width = Spinner(activity).apply {
                adapter = ArrayAdapter(activity, android.R.layout.simple_spinner_dropdown_item, listOf("80 mm · 576 points", "58 mm · 416 points utiles"))
                setSelection(if (prefs.getInt("$destination.dots", 576) == 416) 1 else 0); contentDescription = "Largeur papier $destination"
            }
            panel.addView(width)
            val cut = CheckBox(activity).apply { setText(R.string.network_print_cut); isChecked = prefs.getBoolean("$destination.cut", true) }
            panel.addView(cut)
            val entry = Fields(host, port, width, cut); fields[destination] = entry
            panel.addView(button("Test $destination") {
                if (busy) return@button
                val target = try { entry.value() } catch (error: Exception) { host.error = error.message; return@button }
                withNetworkPermission { test(destination, target) }
            })
        }
        val dialog = AlertDialog.Builder(activity).setTitle("Imprimantes caisse et cuisine")
            .setView(ScrollView(activity).apply { addView(panel) }).setNegativeButton("Annuler", null).setPositiveButton("Enregistrer", null).create()
        dialog.setOnShowListener { dialog.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener {
            if (busy) { notice("Un test est en cours. Attendez avant d’enregistrer."); return@setOnClickListener }
            val values = try { if (enable.isChecked) fields.mapValues { it.value.value() } else emptyMap() }
                catch (error: Exception) { notice(error.message ?: "Configuration invalide."); return@setOnClickListener }
            val editor = prefs.edit().putBoolean("enabled", enable.isChecked)
            values.forEach { (name, target) -> editor.putString("$name.host", target.host).putInt("$name.port", target.port).putInt("$name.dots", target.dots).putBoolean("$name.cut", target.cut) }
            editor.apply(); dialog.dismiss()
            notice(if (enable.isChecked) "Impression réseau activée : tickets en caisse, bons en cuisine. Lancez un test sur chaque imprimante avant le service." else "Impression réseau désactivée. Le dialogue d’impression Android sera utilisé.")
        } }
        dialog.show()
    }

    private fun test(destination: String, endpoint: PrinterEndpoint) {
        if (busy) return
        busy(true)
        Thread {
            val message = try {
                val bytes = TicketRasterizer.render("CHEZ LÉA\nTEST IMPRIMANTE ${destination.uppercase()}\n\nEpson TM-T20III\nAccents : é è à ç\n1 × ARTICLE TEST\n\nAucune vente enregistrée.", endpoint)
                NetworkPrinterTransport.send(endpoint, bytes)
                "Test envoyé en $destination. Vérifiez le papier et la découpe."
            } catch (_: Exception) { "Test $destination non confirmé. Vérifiez l’adresse, le réseau, le papier et l’imprimante avant de relancer." }
            activity.runOnUiThread { busy(false); if (!activity.isFinishing) notice(message) }
        }.start()
    }

    fun print(view: WebView, manual: Boolean) {
        if (busy || activity.isFinishing) return
        val origin = server()
        val source = view.url ?: return
        if (!ServerPolicy.isTicket(source, origin)) return
        val targets = try { mapOf("caisse" to endpoint("caisse"), "cuisine" to endpoint("cuisine")) }
            catch (error: Exception) { notice(error.message ?: "Configurez les deux imprimantes."); return }
        withNetworkPermission {
            if (activity.isFinishing || server() != origin || view.url != source) return@withNetworkPermission
            busy(true)
            // Return a structured result, never execute ticket content as JavaScript or printer commands.
            view.evaluateJavascript("""(() => ({url:location.href, documents:Array.from(document.querySelectorAll('[data-ticket-type]')).map((node,index)=>({type:node.dataset.ticketType,index,text:node.innerText}))}))()""") { result ->
                busy(false)
                if (activity.isFinishing || server() != origin || view.url != source) return@evaluateJavascript
                try {
                    val json = JSONObject(result)
                    require(json.getString("url") == source)
                    val array = json.getJSONArray("documents")
                    require(array.length() in 1..10) { "Aucun document d’impression reconnu. Actualisez le serveur et rouvrez le ticket." }
                    val documents = (0 until array.length()).map { index ->
                        val item = array.getJSONObject(index)
                        NetworkPrintDocument(item.getString("type"), item.getString("text"), index).validate()
                    }
                    // Receipt/table pages can never route a document to the kitchen.
                    if (!java.net.URI(source).path.startsWith("/orders/bons/")) require(documents.none { it.type == "bon_cuisine" })
                    if (manual) choose(documents, targets, origin, source) else send(documents, targets, origin, source, false)
                } catch (error: Exception) { notice(error.message ?: "Impossible de lire le ticket. Aucun document envoyé.") }
            }
        }
    }

    private fun choose(documents: List<NetworkPrintDocument>, targets: Map<String, PrinterEndpoint>, origin: String, source: String) {
        val journal = ledger()
        val states = documents.map { journal.get(it.key(origin, source)) }
        val selected = states.map { it == null || it == "failed" }.toBooleanArray()
        val labels = documents.mapIndexed { i, doc ->
            val status = when (states[i]) { "sent" -> "déjà envoyé"; "uncertain" -> "sortie papier incertaine"; "failed" -> "non envoyé"; else -> "à envoyer" }
            "${doc.destination.replaceFirstChar { it.uppercase() }} — ${i + 1} : $status"
        }.toTypedArray()
        val dialog = AlertDialog.Builder(activity).setTitle("Documents à imprimer")
            .setMultiChoiceItems(labels, selected) { _, which, checked -> selected[which] = checked }
            .setNegativeButton("Annuler", null).setPositiveButton("Envoyer", null).create()
        dialog.setOnShowListener { dialog.getButton(AlertDialog.BUTTON_POSITIVE).setOnClickListener {
            val chosen = documents.filterIndexed { index, _ -> selected[index] }
            if (chosen.isEmpty()) return@setOnClickListener
            dialog.dismiss()
            if (selected.indices.any { selected[it] && states[it] in setOf("sent", "uncertain") }) {
                AlertDialog.Builder(activity).setTitle("Confirmer la réimpression")
                    .setMessage("Un document sélectionné a déjà été envoyé ou sa sortie papier est incertaine. Vérifiez l’imprimante pour éviter un doublon. Réimprimer uniquement les documents sélectionnés ?")
                    .setNegativeButton("Annuler", null).setPositiveButton("Réimprimer") { _, _ -> send(chosen, targets, origin, source, true) }.show()
            } else send(chosen, targets, origin, source, false)
        } }
        dialog.show()
    }

    private fun send(documents: List<NetworkPrintDocument>, targets: Map<String, PrinterEndpoint>, origin: String, source: String, explicit: Boolean) {
        if (busy || activity.isFinishing || server() != origin) return
        val journal = ledger()
        busy(true)
        notice("Envoi des documents vers les imprimantes réseau…")
        Thread {
            val messages = documents.map { doc ->
                val status = try {
                    val key = doc.key(origin, source)
                    val existing = journal.get(key)
                    if (!explicit && existing != null && existing != "failed") existing
                    else {
                        val target = targets.getValue(doc.destination)
                        val bytes = TicketRasterizer.render(doc.text, target)
                        NetworkPrintDispatcher(journal).dispatch(key, target, bytes, explicit)
                    }
                } catch (_: Exception) { "uncertain" }
                "${doc.destination.replaceFirstChar { it.uppercase() }} : " + when (status) {
                    "sent" -> "envoyé (sortie papier à vérifier)"
                    "failed" -> "non envoyé, vérifiez la connexion puis reprenez avec Imprimer"
                    else -> "non confirmé, vérifiez le papier avant toute réimpression"
                }
            }
            activity.runOnUiThread { busy(false); if (!activity.isFinishing) notice(messages.joinToString("\n")) }
        }.start()
    }
}
