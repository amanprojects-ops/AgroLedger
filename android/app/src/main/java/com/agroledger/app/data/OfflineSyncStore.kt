package com.agroledger.app.data

import android.content.ContentValues
import android.content.Context
import android.database.sqlite.SQLiteDatabase
import android.database.sqlite.SQLiteOpenHelper
import com.agroledger.app.model.OfflineOperation
import java.util.UUID

/**
 * Local SQLite offline mutation queue scoped by business_code with defensive migrations.
 */
class OfflineSyncStore(context: Context) :
    SQLiteOpenHelper(context, "agroledger_offline.db", null, 2) {

    override fun onCreate(db: SQLiteDatabase) {
        db.execSQL(
            """
            CREATE TABLE IF NOT EXISTS offline_queue (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                business_code TEXT NOT NULL DEFAULT '',
                client_ref TEXT NOT NULL,
                action TEXT NOT NULL,
                payload_json TEXT NOT NULL,
                created_at TEXT NOT NULL
            )
            """.trimIndent()
        )
    }

    override fun onUpgrade(db: SQLiteDatabase, oldVersion: Int, newVersion: Int) {
        if (oldVersion < 2 && !hasColumn(db, "offline_queue", "business_code")) {
            runCatching {
                db.execSQL("ALTER TABLE offline_queue ADD COLUMN business_code TEXT NOT NULL DEFAULT ''")
            }
        }
    }

    override fun onDowngrade(db: SQLiteDatabase, oldVersion: Int, newVersion: Int) {
        runCatching {
            db.execSQL("DROP TABLE IF EXISTS offline_queue")
            onCreate(db)
        }
    }

    private fun hasColumn(db: SQLiteDatabase, table: String, column: String): Boolean {
        return runCatching {
            db.rawQuery("PRAGMA table_info($table)", null).use { cursor ->
                val nameIdx = cursor.getColumnIndex("name")
                while (cursor.moveToNext()) {
                    if (nameIdx >= 0 && cursor.getString(nameIdx) == column) {
                        return true
                    }
                }
            }
            false
        }.getOrDefault(false)
    }

    fun enqueue(businessCode: String, action: String, payloadJson: String, createdAt: String): Long {
        return runCatching {
            val values = ContentValues().apply {
                put("business_code", businessCode.trim().uppercase())
                put("client_ref", UUID.randomUUID().toString())
                put("action", action)
                put("payload_json", payloadJson)
                put("created_at", createdAt)
            }
            writableDatabase.insert("offline_queue", null, values)
        }.getOrDefault(-1L)
    }

    fun pendingOperations(businessCode: String): List<OfflineOperation> {
        return runCatching {
            val list = mutableListOf<OfflineOperation>()
            val cleanCode = businessCode.trim().uppercase()
            readableDatabase.rawQuery(
                "SELECT id, business_code, client_ref, action, payload_json, created_at FROM offline_queue WHERE business_code = ? OR business_code = '' ORDER BY id ASC",
                arrayOf(cleanCode)
            ).use { cursor ->
                while (cursor.moveToNext()) {
                    list.add(
                        OfflineOperation(
                            id = cursor.getLong(0),
                            businessCode = cursor.getString(1) ?: "",
                            clientRef = cursor.getString(2) ?: "",
                            action = cursor.getString(3) ?: "",
                            payloadJson = cursor.getString(4) ?: "{}",
                            createdAt = cursor.getString(5) ?: ""
                        )
                    )
                }
            }
            list
        }.getOrDefault(emptyList())
    }

    fun clearForBusiness(businessCode: String) {
        runCatching {
            val cleanCode = businessCode.trim().uppercase()
            writableDatabase.delete(
                "offline_queue",
                "business_code = ? OR business_code = ''",
                arrayOf(cleanCode)
            )
        }
    }

    fun clearAll() {
        runCatching { writableDatabase.delete("offline_queue", null, null) }
    }
}
