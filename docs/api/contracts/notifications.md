# Kontrak API: Notifikasi In-App (Notifications)

Menangani pengambilan daftar notifikasi penugasan tugas milik pengguna aktif menggunakan keyset cursor pagination serta penandaan status terbaca.

---

## 1. Daftar Notifikasi Pengguna

Mengambil riwayat notifikasi pengguna terotentikasi secara terurut dari waktu pembuatan terbaru (`created_at DESC, id DESC`) beserta jumlah notifikasi belum terbaca (`unread_count`).

- **Metode:** `GET`
- **Rute:** `/api/notifications`
- **Autentikasi:** Ya (`auth:sanctum`)
- **Rate Limiter:** `api-reads` (120 permintaan per menit)
- **Parameter Kueri:**
  - `unread_only` (boolean, opsional, default: `false`)
  - `per_page` (integer, opsional, default: `15`, rentang: `1..50`)
  - `cursor` (string, opsional, token kursor dari `meta.next_cursor` atau `meta.prev_cursor`)

### Respon Sukses (200 OK)

```json
{
  "success": true,
  "message": "Notifications retrieved successfully",
  "data": [
    {
      "id": "9d9e0f20-4a12-4c8d-9b34-01a2b3c4d5e6",
      "type": "App\\Notifications\\TaskAssignedNotification",
      "data": {
        "event": "task.assigned",
        "task_id": 12,
        "project_id": 3,
        "project_name": "Portal Internal",
        "task_title": "Integrasi Worker Antrean",
        "task_status": "todo",
        "due_date": "2026-12-10",
        "assigned_by_id": 1,
        "assigned_by_name": "Admin Proyek",
        "task_url": "http://localhost:5101/projects/3",
        "title": "Tugas Baru Didelegasikan",
        "message": "Anda ditugaskan pada tugas \"Integrasi Worker Antrean\" di proyek \"Portal Internal\"."
      },
      "is_read": false,
      "read_at": null,
      "created_at": "2026-12-01T13:00:00.000000Z"
    }
  ],
  "meta": {
    "per_page": 15,
    "next_cursor": "eyJjcmVhdGVkX2F0IjoiMjAyNi0xMi0wMVQxMzowMDowMC4wMDAwMDBaIiwiaWQiOiI5ZDllMGYyMCIsIl9wb2ludHNUb05leHRJdGVtcyI6dHJ1ZX0",
    "prev_cursor": null,
    "has_next_page": true,
    "unread_count": 4
  }
}
```

---

## 2. Tandai Satu Notifikasi Terbaca

Menandai satu entitas notifikasi milik pengguna terotentikasi sebagai sudah dibaca (`read_at` diisi stempel waktu saat ini).

- **Metode:** `PATCH`
- **Rute:** `/api/notifications/{notification}/read`
- **Autentikasi:** Ya (`auth:sanctum`)
- **Rate Limiter:** `api-mutations` (60 permintaan per menit)
- **Validasi Parameter Path:** `{notification}` wajib berbentuk UUID valid; selain UUID atau tidak ditemukan mengembalikan `404 Not Found`.
- **Otorisasi ABAC (Anti-IDOR):** Hanya pemilik notifikasi (`notification.notifiable_id === user.id`) yang berhak mengakses; akses ke notifikasi milik pengguna lain ditolak dengan `403 Forbidden`.

### Respon Sukses (200 OK)

```json
{
  "success": true,
  "message": "Notification marked as read",
  "data": {
    "id": "9d9e0f20-4a12-4c8d-9b34-01a2b3c4d5e6",
    "type": "App\\Notifications\\TaskAssignedNotification",
    "data": {
      "event": "task.assigned",
      "task_id": 12,
      "project_id": 3,
      "project_name": "Portal Internal",
      "task_title": "Integrasi Worker Antrean",
      "task_status": "todo",
      "due_date": "2026-12-10",
      "assigned_by_id": 1,
      "assigned_by_name": "Admin Proyek",
      "task_url": "http://localhost:5101/projects/3",
      "title": "Tugas Baru Didelegasikan",
      "message": "Anda ditugaskan pada tugas \"Integrasi Worker Antrean\" di proyek \"Portal Internal\"."
    },
    "is_read": true,
    "read_at": "2026-12-01T13:05:00.000000Z",
    "created_at": "2026-12-01T13:00:00.000000Z"
  },
  "meta": null
}
```

---

## 3. Tandai Seluruh Notifikasi Terbaca

Menandai seluruh notifikasi belum terbaca milik pengguna terotentikasi sebagai sudah dibaca dalam satu kueri terisolasi.

- **Metode:** `PATCH`
- **Rute:** `/api/notifications/read-all`
- **Autentikasi:** Ya (`auth:sanctum`)
- **Rate Limiter:** `api-mutations` (60 permintaan per menit)

### Respon Sukses (200 OK)

```json
{
  "success": true,
  "message": "All notifications marked as read",
  "data": {
    "marked_count": 4
  },
  "meta": null
}
```
