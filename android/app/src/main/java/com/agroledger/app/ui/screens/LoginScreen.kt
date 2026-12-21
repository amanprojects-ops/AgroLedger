package com.agroledger.app.ui.screens

import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Visibility
import androidx.compose.material.icons.filled.VisibilityOff
import androidx.compose.material3.Button
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.FilterChip
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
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
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.ui.unit.dp
import com.agroledger.app.data.AgroApiClient
import com.agroledger.app.model.AuthSession
import com.agroledger.app.ui.components.AgroBrandLogo
import com.agroledger.app.ui.components.AgroLoaderDialog
import com.agroledger.app.ui.components.AgroSweetAlertDialog
import com.agroledger.app.ui.components.SweetAlertData
import com.agroledger.app.ui.components.SweetAlertType
import com.agroledger.app.ui.theme.AgroCanvas
import com.agroledger.app.ui.theme.AgroEmerald
import kotlinx.coroutines.launch

/**
 * Clean workspace Login & SaaS Registration screen.
 * Keeps API URLs and secret tokens hidden and routes all alerts through SweetAlert.
 */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun LoginScreen(
    apiClient: AgroApiClient,
    onLoginSuccess: (AuthSession) -> Unit
) {
    var isRegisterMode by remember { mutableStateOf(false) }

    // Sign In fields
    var businessCode by remember { mutableStateOf("") }
    var phone by remember { mutableStateOf("") }
    var password by remember { mutableStateOf("") }
    var showPass by remember { mutableStateOf(false) }

    // Register fields
    var regBusinessName by remember { mutableStateOf("") }
    var regOwnerName by remember { mutableStateOf("") }
    var regPhone by remember { mutableStateOf("") }
    var regDistrict by remember { mutableStateOf("Saharsa, Bihar") }
    var regWorkspaceCode by remember { mutableStateOf("") }
    var regReferralCode by remember { mutableStateOf("") }
    var regPassword by remember { mutableStateOf("") }
    var regConfirm by remember { mutableStateOf("") }

    var loading by remember { mutableStateOf(false) }
    var sweetAlert by remember { mutableStateOf<SweetAlertData?>(null) }
    val scope = rememberCoroutineScope()

    Column(
        modifier = Modifier
            .fillMaxSize()
            .background(AgroCanvas)
            .verticalScroll(rememberScrollState())
            .padding(20.dp),
        verticalArrangement = Arrangement.Center,
        horizontalAlignment = Alignment.CenterHorizontally
    ) {
        Card(
            modifier = Modifier.fillMaxWidth(),
            shape = RoundedCornerShape(16.dp),
            colors = CardDefaults.cardColors(containerColor = Color.White),
            elevation = CardDefaults.cardElevation(defaultElevation = 2.dp)
        ) {
            Column(modifier = Modifier.padding(20.dp)) {
                Row(
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.spacedBy(12.dp)
                ) {
                    AgroBrandLogo(size = 44.dp)
                    Column {
                        Text(
                            text = "AgroLedger",
                            style = MaterialTheme.typography.headlineSmall,
                            fontWeight = FontWeight.Bold
                        )
                        Text(
                            text = "Smart Agriculture & Machinery Ledger",
                            style = MaterialTheme.typography.bodySmall,
                            color = Color.Gray
                        )
                    }
                }

                Spacer(modifier = Modifier.height(14.dp))

                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    FilterChip(
                        selected = !isRegisterMode,
                        onClick = { isRegisterMode = false },
                        label = { Text("Sign In") }
                    )
                    FilterChip(
                        selected = isRegisterMode,
                        onClick = { isRegisterMode = true },
                        label = { Text("Register Business") }
                    )
                }

                Spacer(modifier = Modifier.height(12.dp))

                if (!isRegisterMode) {
                    OutlinedTextField(
                        value = businessCode,
                        onValueChange = { businessCode = it.uppercase() },
                        label = { Text("Business Workspace Code") },
                        placeholder = { Text("e.g. SHS-AGRO-01") },
                        singleLine = true,
                        modifier = Modifier.fillMaxWidth()
                    )
                    Spacer(modifier = Modifier.height(10.dp))

                    OutlinedTextField(
                        value = phone,
                        onValueChange = { phone = it },
                        label = { Text("Mobile Number") },
                        placeholder = { Text("10-digit mobile number") },
                        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Phone),
                        singleLine = true,
                        modifier = Modifier.fillMaxWidth()
                    )
                    Spacer(modifier = Modifier.height(10.dp))

                    OutlinedTextField(
                        value = password,
                        onValueChange = { password = it },
                        label = { Text("Password") },
                        singleLine = true,
                        visualTransformation = if (showPass) VisualTransformation.None else PasswordVisualTransformation(),
                        trailingIcon = {
                            IconButton(onClick = { showPass = !showPass }) {
                                Icon(
                                    imageVector = if (showPass) Icons.Default.VisibilityOff else Icons.Default.Visibility,
                                    contentDescription = "Toggle password"
                                )
                            }
                        },
                        modifier = Modifier.fillMaxWidth()
                    )

                    Spacer(modifier = Modifier.height(16.dp))
                    Button(
                        onClick = {
                            if (businessCode.isBlank() || phone.isBlank() || password.isBlank()) {
                                sweetAlert = SweetAlertData(
                                    type = SweetAlertType.WARNING,
                                    title = "Missing Details",
                                    message = "Workspace code, mobile number, and password are required."
                                )
                                return@Button
                            }
                            loading = true
                            scope.launch {
                                val res = apiClient.login(businessCode, phone, password)
                                loading = false
                                res.onSuccess(onLoginSuccess).onFailure {
                                    sweetAlert = SweetAlertData(
                                        type = SweetAlertType.ERROR,
                                        title = "Sign In Failed",
                                        message = it.message ?: "Unable to connect. Please try again."
                                    )
                                }
                            }
                        },
                        enabled = !loading,
                        modifier = Modifier.fillMaxWidth()
                    ) {
                        if (loading) {
                            CircularProgressIndicator(strokeWidth = 2.dp, modifier = Modifier.size(20.dp), color = Color.White)
                        } else {
                            Text("Sign In to Workspace")
                        }
                    }
                } else {
                    OutlinedTextField(
                        value = regBusinessName,
                        onValueChange = { regBusinessName = it },
                        label = { Text("Business / Tractor Agency Name *") },
                        singleLine = true,
                        modifier = Modifier.fillMaxWidth()
                    )
                    Spacer(modifier = Modifier.height(8.dp))

                    OutlinedTextField(
                        value = regOwnerName,
                        onValueChange = { regOwnerName = it },
                        label = { Text("Owner Name *") },
                        singleLine = true,
                        modifier = Modifier.fillMaxWidth()
                    )
                    Spacer(modifier = Modifier.height(8.dp))

                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        OutlinedTextField(
                            value = regPhone,
                            onValueChange = { regPhone = it },
                            label = { Text("Mobile *") },
                            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Phone),
                            singleLine = true,
                            modifier = Modifier.weight(1f)
                        )
                        OutlinedTextField(
                            value = regDistrict,
                            onValueChange = { regDistrict = it },
                            label = { Text("District") },
                            singleLine = true,
                            modifier = Modifier.weight(1f)
                        )
                    }
                    Spacer(modifier = Modifier.height(8.dp))

                    OutlinedTextField(
                        value = regWorkspaceCode,
                        onValueChange = { regWorkspaceCode = it.uppercase() },
                        label = { Text("Workspace Code (Optional)") },
                        placeholder = { Text("Auto-generated if blank") },
                        singleLine = true,
                        modifier = Modifier.fillMaxWidth()
                    )
                    Spacer(modifier = Modifier.height(8.dp))

                    OutlinedTextField(
                        value = regReferralCode,
                        onValueChange = { regReferralCode = it.uppercase() },
                        label = { Text("Referral Code (Optional)") },
                        placeholder = { Text("e.g. REF-AGENT-101") },
                        singleLine = true,
                        modifier = Modifier.fillMaxWidth()
                    )
                    Spacer(modifier = Modifier.height(8.dp))

                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        OutlinedTextField(
                            value = regPassword,
                            onValueChange = { regPassword = it },
                            label = { Text("Password *") },
                            singleLine = true,
                            visualTransformation = PasswordVisualTransformation(),
                            modifier = Modifier.weight(1f)
                        )
                        OutlinedTextField(
                            value = regConfirm,
                            onValueChange = { regConfirm = it },
                            label = { Text("Confirm *") },
                            singleLine = true,
                            visualTransformation = PasswordVisualTransformation(),
                            modifier = Modifier.weight(1f)
                        )
                    }

                    Spacer(modifier = Modifier.height(16.dp))
                    Button(
                        onClick = {
                            if (regBusinessName.isBlank() || regOwnerName.isBlank() || regPhone.isBlank() || regPassword.length < 6) {
                                sweetAlert = SweetAlertData(
                                    type = SweetAlertType.WARNING,
                                    title = "Incomplete Form",
                                    message = "Fill Business Name, Owner Name, Mobile & Password (min 6 chars)."
                                )
                                return@Button
                            }
                            if (regPassword != regConfirm) {
                                sweetAlert = SweetAlertData(
                                    type = SweetAlertType.WARNING,
                                    title = "Password Mismatch",
                                    message = "Password and Confirm Password do not match."
                                )
                                return@Button
                            }
                            loading = true
                            scope.launch {
                                val res = apiClient.register(
                                    businessName = regBusinessName,
                                    ownerName = regOwnerName,
                                    phone = regPhone,
                                    district = regDistrict,
                                    password = regPassword,
                                    businessCode = regWorkspaceCode,
                                    referralCode = regReferralCode
                                )
                                loading = false
                                res.onSuccess(onLoginSuccess).onFailure {
                                    sweetAlert = SweetAlertData(
                                        type = SweetAlertType.ERROR,
                                        title = "Registration Failed",
                                        message = it.message ?: "Unable to create workspace."
                                    )
                                }
                            }
                        },
                        enabled = !loading,
                        modifier = Modifier.fillMaxWidth()
                    ) {
                        if (loading) {
                            CircularProgressIndicator(strokeWidth = 2.dp, modifier = Modifier.size(20.dp), color = Color.White)
                        } else {
                            Text("Create SaaS Workspace")
                        }
                    }
                }
            }
        }
    }

    sweetAlert?.let { alert ->
        AgroSweetAlertDialog(data = alert, onDismiss = { sweetAlert = null })
    }

    AgroLoaderDialog(
        visible = loading,
        message = if (isRegisterMode) "Creating business workspace..." else "Signing in to AgroLedger..."
    )
}
