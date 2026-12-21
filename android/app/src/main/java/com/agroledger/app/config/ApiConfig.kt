package com.agroledger.app.config

import com.agroledger.app.BuildConfig

/**
 * Centralized, hidden API configuration.
 * API Base URLs and Client Secret Token are injected from gitignored secrets.properties
 * as XOR-masked bytes in BuildConfig and are NEVER exposed to UI, logs, or normal users.
 */
internal object ApiConfig {
    const val HEADER_CLIENT_TOKEN = "X-Agro-Client-Token"

    private val mask: ByteArray by lazy { hexToBytes(BuildConfig.AGRO_MK_HEX) }

    private val primaryBaseUrl: String by lazy {
        decodeXor(BuildConfig.AGRO_EP_HEX, mask).trim().trimEnd('/')
    }

    private val fallbackBaseUrls: List<String> by lazy {
        decodeXor(BuildConfig.AGRO_FB_HEX, mask)
            .split(',')
            .map { it.trim().trimEnd('/') }
            .filter { it.isNotBlank() }
    }

    internal val candidateBaseUrls: List<String> by lazy {
        (listOf(primaryBaseUrl) + fallbackBaseUrls)
            .filter { it.isNotBlank() }
            .distinct()
    }

    @Volatile
    internal var activeBaseUrl: String? = null

    private val clientSecretToken: String by lazy {
        decodeXor(BuildConfig.AGRO_SK_HEX, mask).trim()
    }

    internal fun endpoint(baseUrl: String, path: String): String {
        val cleanBase = baseUrl.trimEnd('/')
        val cleanPath = path.trimStart('/')
        return "$cleanBase/$cleanPath"
    }

    internal fun clientSecret(): String = clientSecretToken

    private fun decodeXor(hex: String, key: ByteArray): String {
        if (hex.isEmpty() || key.isEmpty()) return ""
        val data = hexToBytes(hex)
        val out = ByteArray(data.size)
        for (i in data.indices) {
            out[i] = (data[i].toInt() xor key[i % key.size].toInt()).toByte()
        }
        return String(out, Charsets.UTF_8)
    }

    private fun hexToBytes(hex: String): ByteArray {
        if (hex.length % 2 != 0) return ByteArray(0)
        return ByteArray(hex.length / 2) { idx ->
            val pos = idx * 2
            hex.substring(pos, pos + 2).toInt(16).toByte()
        }
    }
}
