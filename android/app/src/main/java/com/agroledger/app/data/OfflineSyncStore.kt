package com.agroledger.app.data

import android.content.ContentValues
import android.content.Context
import android.database.sqlite.SQLiteDatabase
import android.database.sqlite.SQLiteOpenHelper
import com.agroledger.app.model.OfflineOperation
import java.util.UUID

/**
 * Local SQLite offline mutation queue scoped by business_code so field operators can log
 * customers, work, expenses, payments, advances, and settlements without internet.
 */
class OfflineSyncStore(context: Context) :
    SQLiteOpenHelper(context, "agroledger_offline.db", null, 2) {

    override fun onCreate(db: SQLiteDatabase) {
        db.execSQL(
            """
            CREATE TABLE offline_queue (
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
        if (oldVersion < 2) {
            db.execSQL("ALTER TABLE offline_queue ADD COLUMN business_code TEXT NOT NULL DEFAULT ''")
        }
    }

    fun enqueue(businessCode: String, action: String, payloadJson: String, createdAt: String): Long {
        val values = ContentValues().apply {
            put("business_code", businessCode.trim().uppercase())
            put("client_ref", UUID.randomUUID().toString())
            put("action", action)
            put("payload_json", payloadJson)
            put("created_at", createdAt)
        }
        return writableDatabase.insert("offline_queue", null, values)
    }

    fun pendingOperations(businessCode: String): List<OfflineOperation> {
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
                        businessCode = cursor.getString(1),
                        clientRef = cursor.getString(2),
                        action = cursor.getString(3),
                        payloadJson = cursor.getString(4),
                        createdAt = cursor.getString(5)
                    )
                )
            }
        }
        return list
    }

    fun clearForBusiness(businessCode: String) {
        val cleanCode = businessCode.trim().uppercase()
        writableDatabase.delete(
            "offline_queue",
            "business_code = ? OR business_code = ''",
            arrayOf(cleanCode)
        )
    }

    fun clearAll() {
        writableDatabase.delete("offline_queue", null, null)
    }
}
