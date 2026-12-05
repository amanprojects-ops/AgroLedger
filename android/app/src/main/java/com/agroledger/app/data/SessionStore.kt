package com.agroledger.app.data

import android.content.Context
import com.agroledger.app.model.AuthSession
import com.agroledger.app.model.ServerPreset
import com.agroledger.app.model.SyncMode

/**
 * Persists user server option, active Bearer session, and preferred sync mode.
 */
class SessionStore(context: Context) {
    private val prefs = context.getSharedPreferences("agroledger_session", Context.MODE_PRIVATE)

    fun saveServerConfig(preset: ServerPreset, url: String) {
        prefs.edit()
            .putString("server_preset", preset.name)
            .putString("server_url", url.trim().trimEnd('/'))
            .apply()
    }

    fun getServerPreset(): ServerPreset {
        val raw = prefs.getString("server_preset", ServerPreset.EMULATOR.name) ?: ServerPreset.EMULATOR.name
        return runCatching { ServerPreset.valueOf(raw) }.getOrDefault(ServerPreset.EMULATOR)
    }

    fun getServerUrl(): String {
        return prefs.getString("server_url", ServerPreset.EMULATOR.defaultUrl)
            ?: ServerPreset.EMULATOR.defaultUrl
    }

    fun saveSyncMode(mode: SyncMode) {
        prefs.edit().putString("sync_mode", mode.name).apply()
    }

    fun getSyncMode(): SyncMode {
        val raw = prefs.getString("sync_mode", SyncMode.AUTO.name) ?: SyncMode.AUTO.name
        return runCatching { SyncMode.valueOf(raw) }.getOrDefault(SyncMode.AUTO)
    }

    fun saveSession(session: AuthSession) {
        prefs.edit()
            .putString("access_token", session.accessToken)
            .putString("base_url", session.baseUrl)
            .putString("user_name", session.userName)
            .putString("role", session.role)
            .putString("business_code", session.businessCode)
            .putString("business_name", session.businessName)
            .apply()
    }

    fun loadSession(): AuthSession? {
        val token = prefs.getString("access_token", null) ?: return null
        val baseUrl = prefs.getString("base_url", null) ?: return null
        return AuthSession(
            accessToken = token,
            baseUrl = baseUrl,
            userName = prefs.getString("user_name", "") ?: "",
            role = prefs.getString("role", "owner") ?: "owner",
            businessCode = prefs.getString("business_code", "") ?: "",
            businessName = prefs.getString("business_name", "AgroLedger") ?: "AgroLedger"
        )
    }

    fun clearSession() {
        prefs.edit()
            .remove("access_token")
            .remove("user_name")
            .remove("role")
            .remove("business_name")
            .apply()
    }
}
