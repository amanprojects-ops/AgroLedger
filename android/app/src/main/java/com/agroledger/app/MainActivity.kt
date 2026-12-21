package com.agroledger.app

import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import com.agroledger.app.data.AgroApiClient
import com.agroledger.app.data.OfflineSyncStore
import com.agroledger.app.data.SessionStore
import com.agroledger.app.ui.screens.DashboardScreen
import com.agroledger.app.ui.screens.LoginScreen
import com.agroledger.app.ui.theme.AgroTheme

class MainActivity : ComponentActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)

        val sessionStore = SessionStore(applicationContext)
        val apiClient = AgroApiClient(sessionStore)
        val offlineStore = OfflineSyncStore(applicationContext)

        setContent {
            AgroTheme {
                var session by remember { mutableStateOf(sessionStore.loadSession()) }

                val activeSession = session
                if (activeSession == null) {
                    LoginScreen(
                        apiClient = apiClient,
                        onLoginSuccess = { session = it }
                    )
                } else {
                    DashboardScreen(
                        session = activeSession,
                        apiClient = apiClient,
                        sessionStore = sessionStore,
                        offlineStore = offlineStore,
                        onLogout = { session = null }
                    )
                }
            }
        }
    }
}
