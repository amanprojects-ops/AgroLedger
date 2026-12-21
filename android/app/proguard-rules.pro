# AgroLedger ProGuard / R8 Rules
-keepattributes SourceFile,LineNumberTable
-renamesourcefileattribute SourceFile
-keep class com.agroledger.app.model.** { *; }
-dontwarn com.google.zxing.**
