package com.agroledger.app.ui.screens

import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.Button
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.FilterChip
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.unit.dp
import com.agroledger.app.data.AgroApiClient
import com.agroledger.app.data.SessionStore
import com.agroledger.app.model.AuthSession
import com.agroledger.app.model.ServerPreset
import kotlinx.coroutines.launch

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun LoginScreen(
    apiClient: AgroApiClient,
    sessionStore: SessionStore,
    onLoginSuccess: (AuthSession) -> Unit
) {
    var selectedPreset by remember { mutableStateOf(sessionStore.getServerPreset()) }
    var serverUrl by remember { mutableStateOf(sessionStore.getServerUrl()) }
    var businessCode by remember { mutableStateOf("SHS-AGRO-01") }
    var phone by remember { mutableStateOf("9800000001") }
    var password by remember { mutableStateOf("demo1234") }
    var loading by remember { mutableStateOf(false) }
    var testingHealth by remember { mutableStateOf(false) }
    var healthBadge by remember { mutableStateOf<String?>(null) }
    var errorMsg by remember { mutableStateOf<String?>(null) }
    val scope = rememberCoroutineScope()

    Column(
        modifier = Modifier
            .fillMaxSize()
            .verticalScroll(rememberScrollState())
            .padding(20.dp),
        verticalArrangement = Arrangement.Center,
        horizontalAlignment = Alignment.CenterHorizontally
    ) {
        Card(
            modifier = Modifier.fillMaxWidth(),
            colors = CardDefaults.cardColors(containerColor = Color.White),
            elevation = CardDefaults.cardElevation(defaultElevation = 2.dp)
        ) {
            Column(modifier = Modifier.padding(20.dp)) {
                Text(
                    text = "AgroLedger",
                    style = MaterialTheme.typography.headlineSmall,
                    fontWeight = FontWeight.Bold
                )
                Text(
                    text = "Multi-Business Tractor & Farm Ledger",
                    style = MaterialTheme.typography.bodySmall,
                    color = Color.Gray
                )
                Spacer(modifier = Modifier.height(14.dp))

                Text(
                    text = "API Connection Mode",
                    style = MaterialTheme.typography.labelMedium,
                    fontWeight = FontWeight.SemiBold
                )
                Row(
                    modifier = Modifier
                        .fillMaxWidth()
                        .horizontalScroll(rememberScrollState())
                        .padding(vertical = 4.dp),
                    horizontalArrangement = Arrangement.spacedBy(8.dp)
                ) {
                    ServerPreset.values().forEach { preset ->
                        FilterChip(
                            selected = selectedPreset == preset,
                            onClick = {
                                selectedPreset = preset
                                serverUrl = preset.defaultUrl
                                sessionStore.saveServerConfig(preset, serverUrl)
                                healthBadge = null
                            },
                            label = { Text(preset.label) }
                        )
                    }
                }

                OutlinedTextField(
                    value = serverUrl,
                    onValueChange = {
                        serverUrl = it
                        healthBadge = null
                    },
                    label = { Text("Server API Base URL") },
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth()
                )

                Row(
                    modifier = Modifier.fillMaxWidth().padding(top = 6.dp),
                    horizontalArrangement = Arrangement.SpaceBetween,
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    OutlinedButton(
                        onClick = {
                            testingHealth = true
                            errorMsg = null
                            healthBadge = null
                            sessionStore.saveServerConfig(selectedPreset, serverUrl)
                            scope.launch {
                                val res = apiClient.checkHealth(serverUrl)
                                testingHealth = false
                                res.onSuccess { st ->
                                    val dbText = if (st.dbConnected) "MySQL Ready" else "MySQL Offline"
                                    healthBadge = "Connected · ${st.version} · $dbText"
                                }.onFailure {
                                    errorMsg = "API unreachable: ${it.message}"
                                }
                            }
                        },
                        enabled = !testingHealth
                    ) {
                        Text(if (testingHealth) "Checking..." else "Test API Connection")
                    }

                    if (healthBadge != null) {
                        Text(
                            text = healthBadge ?: "",
                            color = MaterialTheme.colorScheme.primary,
                            style = MaterialTheme.typography.labelSmall,
                            fontWeight = FontWeight.SemiBold
                        )
                    }
                }

                Spacer(modifier = Modifier.height(12.dp))

                OutlinedTextField(
                    value = businessCode,
                    onValueChange = { businessCode = it },
                    label = { Text("Business Workspace Code") },
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth()
                )
                Spacer(modifier = Modifier.height(10.dp))

                OutlinedTextField(
                    value = phone,
                    onValueChange = { phone = it },
                    label = { Text("Mobile Number") },
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth()
                )
                Spacer(modifier = Modifier.height(10.dp))

                OutlinedTextField(
                    value = password,
                    onValueChange = { password = it },
                    label = { Text("Password") },
                    singleLine = true,
                    visualTransformation = PasswordVisualTransformation(),
                    modifier = Modifier.fillMaxWidth()
                )

                if (errorMsg != null) {
                    Spacer(modifier = Modifier.height(10.dp))
                    Text(text = errorMsg ?: "", color = MaterialTheme.colorScheme.error)
                }

                Spacer(modifier = Modifier.height(16.dp))
                Button(
                    onClick = {
                        loading = true
                        errorMsg = null
                        sessionStore.saveServerConfig(selectedPreset, serverUrl)
                        scope.launch {
                            val res = apiClient.login(serverUrl, businessCode, phone, password)
                            loading = false
                            res.onSuccess { session ->
                                sessionStore.saveSession(session)
                                onLoginSuccess(session)
                            }.onFailure {
                                errorMsg = it.message ?: "Unable to connect"
                            }
                        }
                    },
                    enabled = !loading,
                    modifier = Modifier.fillMaxWidth()
                ) {
                    if (loading) {
                        CircularProgressIndicator(strokeWidth = 2.dp, modifier = Modifier.height(20.dp))
                    } else {
                        Text("Sign In to Workspace")
                    }
                }
            }
        }
    }
}
