# Firebase Cloud Messaging (FCM) Integration Guide

Dieses Dokument beschreibt die Integration von Firebase Cloud Messaging für die Questify-App (Kotlin Multiplatform).

## 1. Backend API Endpunkt

Um Benachrichtigungen zu erhalten, muss die App den FCM-Token des Geräts an das Backend senden.

### Token registrieren/aktualisieren
*   **Endpunkt:** `POST /api/v1/fcm-token`
*   **Authentifizierung:** Bearer Token (Sanctum) erforderlich.
*   **Body (JSON):**
    ```json
    {
        "token": "dein-fcm-geraete-token",
        "device_name": "Pixel 8"
    }
    ```
    *(Hinweis: device_name ist optional)*
*   **Logik:** 
    *   Sende diesen Token bei jedem App-Start (wenn eingeloggt) oder sobald ein neuer Token von Firebase generiert wurde.
    *   Das Backend verknüpft den Token automatisch mit dem aktuell eingeloggten User.
    *   Wird derselbe Token von einem anderen User gesendet, wird er automatisch dem neuen User zugewiesen (wichtig bei Account-Wechsel auf demselben Gerät).

---

## 2. Benachrichtigungs-Struktur

Wenn eine Quest fällig ist, sendet das Backend eine Nachricht mit folgendem Inhalt:

### Visuelle Informationen (Notification Object)
*   **Title:** `Quest fällig!`
*   **Body:** Der Titel der Quest (z.B. `Einkaufen gehen`)

### Metadaten (Data Object)
Diese Daten sind für die Logik in der App wichtig (z.B. für Deep-Linking):
*   **`quest_uuid`**: Die UUID der betroffenen Quest (v7 Format).
*   **`type`**: Aktuell immer `QUEST_DUE`.

---

## 3. Implementierung in KMP

### A. Token-Synchronisation
Sobald die App startet und der User authentifiziert ist, sollte der FCM-Token abgerufen und an das Backend gesendet werden:

```kotlin
// Beispiel Logik
val token = FirebaseMessaging.getInstance().token.await()
apiClient.post("/api/v1/fcm-token", FcmTokenRequest(token, getDeviceName()))
```

### B. Eingehende Nachrichten (Listener)
Du musst einen Service implementieren (z.B. `FirebaseMessagingService` unter Android), der Nachrichten empfängt.

#### Vordergrund
Wenn die App geöffnet ist, kannst du die Daten aus dem `RemoteMessage.data` Map auslesen und ggf. einen In-App-Dialog oder eine lokale Benachrichtigung anzeigen.

#### Hintergrund / Klick-Verhalten
Wenn der User auf die System-Benachrichtigung tippt, sollte die App die `quest_uuid` aus dem Intent (oder den extras) auslesen und direkt zur Detailansicht der Quest navigieren.

**Deep-Linking Beispiel:**
1. User klickt Notification.
2. App startet mit Extra `quest_uuid`.
3. App navigiert zu `QuestDetailScreen(uuid = quest_uuid)`.

---

## 4. Testen
Du kannst den Versand manuell triggern, indem du eine Quest in der Datenbank anlegst, deren `due_date` in der Vergangenheit liegt und deren `notified_at` Spalte `NULL` ist. Führe dann den Artisan Command aus:

```bash
php artisan quests:send-notifications
```

Das Backend loggt Erfolg oder Fehler in die Konsole/Logs.
