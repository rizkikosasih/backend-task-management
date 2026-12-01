# Kontrak API: Autentikasi Lokal, Profil & Kata Sandi (Auth)

Menangani registrasi, sesi login, penarikan token, profil pengguna aktif, modifikasi profil, serta pengelolaan kata sandi lokal dan penyetelan awal akun `OAuth2`.

---

## 1. Registrasi Akun

Mendaftarkan akun `User` baru ke dalam sistem dan memberikan peran bawaan `member`.

- **Metode:** `POST`
- **Rute:** `/api/auth/register`
- **Autentikasi:** Tidak
- **Pembatasan Frekuensi:** `api-auth` (10 permintaan/menit per kombinasi IP dan email)
- **Aturan Kata Sandi:** Minimal 8 karakter, maksimal 128 karakter, wajib memuat kombinasi huruf, angka, dan simbol, serta cocok dengan `password_confirmation`.

### Header Permintaan

```http
Accept: application/json
Content-Type: application/json
```

### Payload Permintaan

```json
{
  "name": "Budi Santoso",
  "email": "budi@example.com",
  "password": "Password123!",
  "password_confirmation": "Password123!"
}
```

### Respon Sukses (201 Created)

```json
{
  "success": true,
  "message": "User registered successfully",
  "data": {
    "user": {
      "id": 1,
      "name": "Budi Santoso",
      "email": "budi@example.com",
      "avatar_url": null,
      "is_active": true,
      "is_oauth_user": false,
      "has_local_password": true,
      "roles": [
        "member"
      ],
      "last_login_at": null,
      "deactivated_at": null,
      "created_at": "2026-12-01T12:00:00.000000Z"
    },
    "token": "1|rahasiaTokenSanctum..."
  },
  "meta": null
}
```

---

## 2. Login Pengguna

Memvalidasi kredensial pengguna lokal dan menerbitkan token otentikasi `Laravel Sanctum` baru. Akun murni `OAuth2` yang belum menyetel kata sandi lokal (`has_local_password: false`) ditolak dengan HTTP `401`. Akun nonaktif (`is_active: false`) ditolak dengan HTTP `403` hanya setelah kredensial terverifikasi benar.

- **Metode:** `POST`
- **Rute:** `/api/auth/login`
- **Autentikasi:** Tidak
- **Pembatasan Frekuensi:** `api-auth` (10 permintaan/menit)

### Payload Permintaan

```json
{
  "email": "budi@example.com",
  "password": "Password123!"
}
```

### Respon Sukses (200 OK)

```json
{
  "success": true,
  "message": "Login successful",
  "data": {
    "user": {
      "id": 1,
      "name": "Budi Santoso",
      "email": "budi@example.com",
      "avatar_url": null,
      "is_active": true,
      "is_oauth_user": false,
      "has_local_password": true,
      "roles": [
        "member"
      ],
      "last_login_at": "2026-12-01T13:00:00.000000Z",
      "deactivated_at": null,
      "created_at": "2026-12-01T12:00:00.000000Z"
    },
    "token": "2|tokenBaruSanctum..."
  },
  "meta": null
}
```

### Respon Akun Nonaktif (403 Forbidden)

```json
{
  "success": false,
  "message": "Akun Anda telah dinonaktifkan. Hubungi administrator.",
  "errors": {
    "account": [
      "Akun berstatus nonaktif."
    ]
  }
}
```

---

## 3. Profil Pengguna Aktif

Mengambil informasi akun `User` yang sedang terotentikasi beserta daftar peran dan izinnya.

- **Metode:** `GET`
- **Rute:** `/api/auth/me`
- **Autentikasi:** Ya (`auth:sanctum`, `active`)
- **Pembatasan Frekuensi:** `api-reads` (120 permintaan/menit)

### Header Permintaan

```http
Accept: application/json
Authorization: Bearer 2|tokenBaruSanctum...
```

### Respon Sukses (200 OK)

```json
{
  "success": true,
  "message": "User profile retrieved successfully",
  "data": {
    "user": {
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
    },
    "roles": [
      "member"
    ],
    "permissions": []
  },
  "meta": null
}
```

---

## 4. Modifikasi Profil Pengguna Aktif

Mengubah `name` dan/atau avatar pengguna yang sedang terotentikasi. Mendukung payload JSON (`avatar_url` eksternal `https://` maks 2048 karakter atau `null` untuk menghapus) maupun unggah berkas lokal `avatar` (`jpeg`/`png`/`webp`, maks 2 MB, dimensi maks 2048x2048) melalui `POST /api/auth/profile` disertai field `_method=PUT` (`multipart/form-data`). Field `avatar_url` dan `avatar` bersifat saling eksklusif.

- **Metode:** `PUT` (atau `POST` dengan `_method=PUT` untuk `multipart/form-data`)
- **Rute:** `/api/auth/profile`
- **Autentikasi:** Ya (`auth:sanctum`, `active`)
- **Pembatasan Frekuensi:** `api-mutations` (60 permintaan/menit)

### Payload Permintaan (JSON)

```json
{
  "name": "Budi Santoso",
  "avatar_url": "https://cdn.example.com/avatars/budi.png"
}
```

### Respon Sukses (200 OK)

Mengembalikan struktur amplop identik dengan `GET /api/auth/me`:

```json
{
  "success": true,
  "message": "Profile modified successfully",
  "data": {
    "user": {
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
    },
    "roles": [
      "member"
    ],
    "permissions": []
  },
  "meta": null
}
```

---

## 5. Penggantian & Penyetelan Awal Kata Sandi

Mengganti kata sandi lokal dengan verifikasi `current_password` (bagi akun dengan `has_local_password: true`) atau menyetel kata sandi lokal awal tanpa `current_password` khusus akun murni `OAuth2` (`has_local_password: false`). Setelah berhasil, seluruh token `Laravel Sanctum` milik sesi perangkat lain dicabut sementara token sesi berjalan tetap aktif.

- **Metode:** `PUT`
- **Rute:** `/api/auth/password`
- **Autentikasi:** Ya (`auth:sanctum`, `active`)
- **Pembatasan Frekuensi:** `api-password` (10 permintaan/menit per `User`)
- **Aturan Kata Sandi Baru:** Minimal 8 karakter, maksimal 128 karakter, wajib memuat huruf, angka, dan simbol, cocok dengan `password_confirmation`, serta tidak boleh identik dengan kata sandi lama.

### Payload Permintaan (Akun dengan Kata Sandi Lokal)

```json
{
  "current_password": "Password123!",
  "password": "NewPassword456@",
  "password_confirmation": "NewPassword456@"
}
```

### Payload Permintaan (Akun Murni OAuth2 / `has_local_password: false`)

```json
{
  "password": "InitialPassword123!",
  "password_confirmation": "InitialPassword123!"
}
```

### Respon Sukses (200 OK)

```json
{
  "success": true,
  "message": "Password changed successfully",
  "data": {
    "has_local_password": true,
    "revoked_other_sessions": 2
  },
  "meta": null
}
```

---

## 6. Logout Pengguna

Mencabut dan menghapus token akses aktif saat ini.

- **Metode:** `POST`
- **Rute:** `/api/auth/logout`
- **Autentikasi:** Ya (`auth:sanctum`, `active`)

### Respon Sukses (200 OK)

```json
{
  "success": true,
  "message": "Logout successful",
  "data": null,
  "meta": null
}
```
