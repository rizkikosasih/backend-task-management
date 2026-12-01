# Kontrak API: Pengelolaan Pengguna Admin (Admin Users)

Menangani inspeksi daftar `User` berpaginasi, modifikasi peran `RBAC`, serta deaktivasi dan reaktivasi akun oleh `Admin`. Seluruh rute dilindungi middleware `auth:sanctum`, `active`, dan `role:admin` (pengguna peran `member` menerima HTTP `403 Forbidden`).

---

## 1. Daftar Pengguna Berpaginasi

Mengembalikan daftar seluruh `User` dengan dukungan pencarian nama/email serta filter peran dan status aktif.

- **Metode:** `GET`
- **Rute:** `/api/admin/users`
- **Autentikasi:** Ya (`auth:sanctum`, `active`)
- **Otorisasi RBAC:** Peran `admin`
- **Pembatasan Frekuensi:** `api-reads` (120 permintaan/menit per `User`)
- **Parameter Kueri:**
  - `search` (string, opsional, maks 100 karakter; pencarian case-insensitive pada `name` dan `email`)
  - `role` (string, opsional: `admin` atau `member`)
  - `status` (string, opsional: `active` atau `inactive`)
  - `per_page` (integer, opsional, 1-100, default: `10`)
  - `page` (integer, opsional, min: `1`, default: `1`)

### Respon Sukses (200 OK)

```json
{
  "success": true,
  "message": "Users retrieved successfully",
  "data": [
    {
      "id": 1,
      "name": "Budi Santoso",
      "email": "budi@example.com",
      "avatar_url": "https://cdn.example.com/avatars/budi.png",
      "is_active": true,
      "is_oauth_user": false,
      "has_local_password": true,
      "roles": [
        "member"
      ],
      "last_login_at": "2026-12-01T13:00:00.000000Z",
      "deactivated_at": null,
      "created_at": "2026-12-01T12:00:00.000000Z"
    }
  ],
  "meta": {
    "current_page": 1,
    "last_page": 1,
    "per_page": 10,
    "total": 1,
    "has_next_page": false
  }
}
```

---

## 2. Modifikasi Peran Pengguna

Mengubah peran global `RBAC` pengguna antara `admin` dan `member`.

- **Metode:** `PATCH`
- **Rute:** `/api/admin/users/{user}/role`
- **Autentikasi:** Ya (`auth:sanctum`, `active`)
- **Otorisasi RBAC:** Peran `admin`
- **Pembatasan Frekuensi:** `api-mutations` (60 permintaan/menit per `User`)

### Payload Permintaan

```json
{
  "role": "admin"
}
```

### Aturan Domain & Galat (422 Unprocessable Entity)

- `Admin` dilarang menurunkan perannya sendiri ke `member` (*anti self-demotion*).
- Sistem menolak penurunan peran `Admin` aktif terakhir melalui penguncian transaksi (`lockForUpdate()`).

### Respon Sukses (200 OK)

```json
{
  "success": true,
  "message": "User role changed successfully",
  "data": {
    "id": 2,
    "name": "Budi Santoso",
    "email": "budi@example.com",
    "avatar_url": null,
    "is_active": true,
    "is_oauth_user": false,
    "has_local_password": true,
    "roles": [
      "admin"
    ],
    "last_login_at": null,
    "deactivated_at": null,
    "created_at": "2026-12-01T12:00:00.000000Z"
  },
  "meta": null
}
```

---

## 3. Deaktivasi dan Reaktivasi Akun Pengguna

Mengubah status aktif akun pengguna (`is_active`). Saat deaktivasi (`is_active: false`), seluruh token `Laravel Sanctum` milik pengguna target dicabut secara atomik, login lokal maupun callback `OAuth2` ditolak (`403`), dan pengguna tidak dapat dipilih sebagai `Assignee` tugas baru.

- **Metode:** `PATCH`
- **Rute:** `/api/admin/users/{user}/status`
- **Autentikasi:** Ya (`auth:sanctum`, `active`)
- **Otorisasi RBAC:** Peran `admin`
- **Pembatasan Frekuensi:** `api-mutations` (60 permintaan/menit per `User`)

### Payload Permintaan

```json
{
  "is_active": false
}
```

### Aturan Domain & Galat (422 Unprocessable Entity)

- `Admin` dilarang mendeaktivasi akunnya sendiri (*anti self-deactivation*).
- Sistem menolak deaktivasi `Admin` aktif terakhir melalui penguncian transaksi (`lockForUpdate()`).

### Respon Sukses (200 OK)

```json
{
  "success": true,
  "message": "User deactivated successfully",
  "data": {
    "id": 2,
    "name": "Budi Santoso",
    "email": "budi@example.com",
    "avatar_url": null,
    "is_active": false,
    "is_oauth_user": false,
    "has_local_password": true,
    "roles": [
      "member"
    ],
    "last_login_at": "2026-12-01T13:00:00.000000Z",
    "deactivated_at": "2026-12-01T14:00:00.000000Z",
    "created_at": "2026-12-01T12:00:00.000000Z"
  },
  "meta": null
}
```
