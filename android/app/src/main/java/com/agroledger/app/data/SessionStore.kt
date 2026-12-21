package com.agroledger.app.data

import android.content.Context
import android.security.keystore.KeyGenParameterSpec
import android.security.keystore.KeyProperties
import android.util.Base64
import com.agroledger.app.model.AuthSession
import com.agroledger.app.model.SyncMode
import java.security.KeyStore
import javax.crypto.Cipher
import javax.crypto.KeyGenerator
import javax.crypto.SecretKey
import javax.crypto.spec.GCMParameterSpec

/**
 * Encrypts Bearer access tokens at rest using Android Keystore (AES-256-GCM)
 * with self-healing key recovery so keystore invalidations never crash the app.
 */
class SessionStore(context: Context) {
    private val prefs = context.getSharedPreferences("agroledger_secure_session", Context.MODE_PRIVATE)

    fun saveSyncMode(mode: SyncMode) {
        runCatching { prefs.edit().putString("sync_mode", mode.name).apply() }
    }

    fun getSyncMode(): SyncMode = runCatching {
        val raw = prefs.getString("sync_mode", SyncMode.AUTO.name) ?: SyncMode.AUTO.name
        SyncMode.valueOf(raw)
    }.getOrDefault(SyncMode.AUTO)

    internal fun saveSession(accessToken: String, session: AuthSession): Boolean {
        val encrypted = encryptToken(accessToken) ?: return false
        prefs.edit()
            .putString("enc_token", encrypted)
            .putString("user_name", session.userName)
            .putString("role", session.role)
            .putString("business_code", session.businessCode)
            .putString("business_name", session.businessName)
            .apply()
        return true
    }

    fun loadSession(): AuthSession? = runCatching {
        val enc = prefs.getString("enc_token", null) ?: return null
        val token = decryptToken(enc)
        if (token.isNullOrBlank()) {
            clearSession()
            return null
        }
        AuthSession(
            userName = prefs.getString("user_name", "") ?: "",
            role = prefs.getString("role", "owner") ?: "owner",
            businessCode = prefs.getString("business_code", "") ?: "",
            businessName = prefs.getString("business_name", "AgroLedger") ?: "AgroLedger"
        )
    }.getOrElse {
        clearSession()
        null
    }

    internal fun readAccessToken(): String? = runCatching {
        val enc = prefs.getString("enc_token", null) ?: return null
        decryptToken(enc)?.takeIf { it.isNotBlank() }
    }.getOrNull()

    fun updateBusinessName(businessName: String) {
        if (businessName.isNotBlank()) {
            runCatching { prefs.edit().putString("business_name", businessName.trim()).apply() }
        }
    }

    fun clearSession() {
        runCatching {
            prefs.edit()
                .remove("enc_token")
                .remove("user_name")
                .remove("role")
                .remove("business_code")
                .remove("business_name")
                .apply()
        }
    }

    private fun getOrCreateKey(forceRecreate: Boolean = false): SecretKey {
        val ks = KeyStore.getInstance(KEYSTORE_PROVIDER).apply { load(null) }
        if (forceRecreate && ks.containsAlias(KEY_ALIAS)) {
            runCatching { ks.deleteEntry(KEY_ALIAS) }
        }
        val existing = runCatching { ks.getKey(KEY_ALIAS, null) as? SecretKey }.getOrNull()
        if (existing != null) return existing

        val spec = KeyGenParameterSpec.Builder(
            KEY_ALIAS,
            KeyProperties.PURPOSE_ENCRYPT or KeyProperties.PURPOSE_DECRYPT
        )
            .setBlockModes(KeyProperties.BLOCK_MODE_GCM)
            .setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE)
            .setKeySize(256)
            .build()

        return KeyGenerator.getInstance(KeyProperties.KEY_ALGORITHM_AES, KEYSTORE_PROVIDER).run {
            init(spec)
            generateKey()
        }
    }

    private fun encryptToken(plain: String): String? {
        return runCatching {
            encryptWithKey(plain, getOrCreateKey(false))
        }.recoverCatching {
            encryptWithKey(plain, getOrCreateKey(true))
        }.getOrNull()
    }

    private fun encryptWithKey(plain: String, key: SecretKey): String {
        val cipher = Cipher.getInstance(TRANSFORMATION)
        cipher.init(Cipher.ENCRYPT_MODE, key)
        val iv = cipher.iv
        val ciphertext = cipher.doFinal(plain.toByteArray(Charsets.UTF_8))
        val combined = ByteArray(1 + iv.size + ciphertext.size)
        combined[0] = iv.size.toByte()
        System.arraycopy(iv, 0, combined, 1, iv.size)
        System.arraycopy(ciphertext, 0, combined, 1 + iv.size, ciphertext.size)
        return Base64.encodeToString(combined, Base64.NO_WRAP)
    }

    private fun decryptToken(encoded: String): String? = runCatching {
        val combined = Base64.decode(encoded, Base64.NO_WRAP)
        if (combined.size < 2) return null
        val ivLen = combined[0].toInt() and 0xFF
        if (combined.size <= 1 + ivLen) return null
        val iv = combined.copyOfRange(1, 1 + ivLen)
        val ciphertext = combined.copyOfRange(1 + ivLen, combined.size)
        val cipher = Cipher.getInstance(TRANSFORMATION)
        cipher.init(Cipher.DECRYPT_MODE, getOrCreateKey(false), GCMParameterSpec(128, iv))
        String(cipher.doFinal(ciphertext), Charsets.UTF_8)
    }.getOrNull()

    companion object {
        private const val KEYSTORE_PROVIDER = "AndroidKeyStore"
        private const val KEY_ALIAS = "agroledger_session_aes_key"
        private const val TRANSFORMATION = "AES/GCM/NoPadding"
    }
}
