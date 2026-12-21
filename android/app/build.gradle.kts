import java.security.SecureRandom
import java.util.Properties

plugins {
    id("com.android.application")
    id("org.jetbrains.kotlin.android")
}

val secretProps = Properties().apply {
    val secretsFile = rootProject.file("secrets.properties")
    val localFile = rootProject.file("local.properties")
    if (secretsFile.isFile) {
        secretsFile.inputStream().use { load(it) }
    } else if (localFile.isFile) {
        localFile.inputStream().use { load(it) }
    }
}

fun xorEncodeHex(plain: String, mask: ByteArray): String {
    if (plain.isEmpty()) return ""
    val bytes = plain.toByteArray(Charsets.UTF_8)
    val sb = StringBuilder(bytes.size * 2)
    for (i in bytes.indices) {
        val encoded = (bytes[i].toInt() xor mask[i % mask.size].toInt()) and 0xFF
        sb.append(String.format("%02x", encoded))
    }
    return sb.toString()
}

fun bytesToHex(bytes: ByteArray): String = bytes.joinToString("") { String.format("%02x", it.toInt() and 0xFF) }

val maskBytes = ByteArray(32).also { SecureRandom().nextBytes(it) }
val rawApiUrl = (
    secretProps.getProperty("AGRO_API_BASE_URL")
        ?: System.getenv("AGRO_API_BASE_URL")
        ?: "https://api.example.com/AgroLedger/api/v1"
).trim().trimEnd('/')
val rawFallbackUrls = (
    secretProps.getProperty("AGRO_API_FALLBACK_URLS")
        ?: System.getenv("AGRO_API_FALLBACK_URLS")
        ?: ""
).trim()
val rawApiSecret = (
    secretProps.getProperty("AGRO_API_SECRET")
        ?: System.getenv("AGRO_API_SECRET")
        ?: ""
).trim()

val encodedEndpointHex = xorEncodeHex(rawApiUrl, maskBytes)
val encodedFallbackHex = xorEncodeHex(rawFallbackUrls, maskBytes)
val encodedSecretHex = xorEncodeHex(rawApiSecret, maskBytes)
val maskHex = bytesToHex(maskBytes)

android {
    namespace = "com.agroledger.app"
    compileSdk = 34

    defaultConfig {
        applicationId = "com.agroledger.app"
        minSdk = 24
        targetSdk = 34
        versionCode = 10
        versionName = "0.10.0"
        testInstrumentationRunner = "androidx.test.runner.AndroidJUnitRunner"

        buildConfigField("String", "AGRO_EP_HEX", "\"$encodedEndpointHex\"")
        buildConfigField("String", "AGRO_FB_HEX", "\"$encodedFallbackHex\"")
        buildConfigField("String", "AGRO_SK_HEX", "\"$encodedSecretHex\"")
        buildConfigField("String", "AGRO_MK_HEX", "\"$maskHex\"")
    }

    buildTypes {
        release {
            isMinifyEnabled = true
            isShrinkResources = true
            proguardFiles(
                getDefaultProguardFile("proguard-android-optimize.txt"),
                "proguard-rules.pro"
            )
        }
    }

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_11
        targetCompatibility = JavaVersion.VERSION_11
    }

    kotlinOptions {
        jvmTarget = "11"
    }

    buildFeatures {
        compose = true
        buildConfig = true
    }

    composeOptions {
        kotlinCompilerExtensionVersion = "1.4.8"
    }
}

dependencies {
    implementation(platform("androidx.compose:compose-bom:2023.06.01"))
    implementation("androidx.core:core-ktx:1.10.1")
    implementation("androidx.activity:activity-compose:1.7.2")
    implementation("androidx.compose.ui:ui")
    implementation("androidx.compose.ui:ui-tooling-preview")
    implementation("androidx.compose.material3:material3")
    implementation("androidx.compose.material:material-icons-extended")
    implementation("org.jetbrains.kotlinx:kotlinx-coroutines-android:1.7.3")
    implementation("com.google.zxing:core:3.5.3")

    testImplementation("junit:junit:4.13.2")
}
