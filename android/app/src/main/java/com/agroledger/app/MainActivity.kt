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
import com.agroledger.app.model.AuthSession
import com.agroledger.app.ui.screens.DashboardScreen
import com.agroledger.app.ui.screens.LoginScreen
import com.agroledger.app.ui.theme.AgroTheme

class MainActivity : ComponentActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)

        val apiClient = AgroApiClient()
        val offlineStore = OfflineSyncStore(applicationContext)
        val sessionStore = SessionStore(applicationContext)

        setContent {
            AgroTheme {
                var session by remember { mutableStateOf<AuthSession?>(sessionStore.loadSession()) }

                val activeSession = session
                if (activeSession == null) {
                    LoginScreen(
                        apiClient = apiClient,
                        sessionStore = sessionStore,
                        onLoginSuccess = { session = it }
                    )
                } else {
                    DashboardScreen(
                        session = activeSession,
                        apiClient = apiClient,
                        offlineStore = offlineStore,
                        sessionStore = sessionStore,
                        onLogout = { session = null }
                    )
                }
            }
        }
    }
}
