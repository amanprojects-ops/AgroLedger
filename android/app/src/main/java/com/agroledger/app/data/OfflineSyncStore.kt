package com.agroledger.app.data

import android.content.ContentValues
import android.content.Context
import android.database.sqlite.SQLiteDatabase
import android.database.sqlite.SQLiteOpenHelper
import com.agroledger.app.model.OfflineOperation
import java.util.UUID

/**
 * Local SQLite offline mutation queue so field operators can log work, expenses,
 * and payments without internet and sync them in batch later.
 */
class OfflineSyncStore(context: Context) :
    SQLiteOpenHelper(context, "agroledger_offline.db", null, 1) {

    override fun onCreate(db: SQLiteDatabase) {
        db.execSQL(
            """
            CREATE TABLE offline_queue (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                client_ref TEXT NOT NULL,
                action TEXT NOT NULL,
                payload_json TEXT NOT NULL,
                created_at TEXT NOT NULL
            )
            """.trimIndent()
        )
    }

    override fun onUpgrade(db: SQLiteDatabase, oldVersion: Int, newVersion: Int) {
        // Schema v1
    }

    fun enqueue(action: String, payloadJson: String, createdAt: String): Long {
        val values = ContentValues().apply {
            put("client_ref", UUID.randomUUID().toString())
            put("action", action)
            put("payload_json", payloadJson)
            put("created_at", createdAt)
        }
        return writableDatabase.insert("offline_queue", null, values)
    }

    fun pendingOperations(): List<OfflineOperation> {
        val list = mutableListOf<OfflineOperation>()
        readableDatabase.rawQuery(
            "SELECT id, client_ref, action, payload_json, created_at FROM offline_queue ORDER BY id ASC",
            null
        ).use { cursor ->
            while (cursor.moveToNext()) {
                list.add(
                    OfflineOperation(
                        id = cursor.getLong(0),
                        clientRef = cursor.getString(1),
                        action = cursor.getString(2),
                        payloadJson = cursor.getString(3),
                        createdAt = cursor.getString(4)
                    )
                )
            }
        }
        return list
    }

    fun clearAll() {
        writableDatabase.delete("offline_queue", null, null)
    }
}
