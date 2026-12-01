# Kontrak API: Autentikasi OAuth2 (Socialite)

Menangani alur pengalihan, panggilan balik (*callback*), dan penautan akun pihak ketiga.  

---

## 1. Pengalihan Penyedia OAuth

Mengarahkan klien ke halaman otorisasi penyedia pihak ketiga (`google` atau `github`).

- **Metode:** `GET`
- **Rute:** `/api/oauth/{provider}/redirect`
- **Parameter Rute:** `provider` (`google` atau `github`)
- **Autentikasi:** Tidak
- **Pembatasan Frekuensi:** 10 permintaan per menit

### Respon Sukses (302 Redirect / JSON URL)
Mengarahkan peramban secara otomatis ke URL konsen penyedia terkait.

---

## 2. Callback Otorisasi OAuth

Menangani respon pengalihan dari penyedia identitas dengan kode otorisasi, melakukan validasi profil, dan menautkan atau membuat entitas pengguna lokal.

- **Metode:** `GET`
- **Rute:** `/api/oauth/{provider}/callback`
- **Parameter Rute:** `provider` (`google` atau `github`)
- **Autentikasi:** Tidak

### Respon Sukses (200 OK / 201 Created)
```json
{
  "success": true,
  "message": "Logged in successfully",
  "data": {
    "user": {
      "id": 1,
      "name": "Budi Santoso",
      "email": "budi@gmail.com",
      "avatar_url": "https://lh3.googleusercontent.com/avatar.png",
      "is_active": true,
      "is_oauth_user": true,
      "has_local_password": false,
      "roles": [
        "member"
      ],
      "last_login_at": "2026-12-01T13:00:00.000000Z",
      "deactivated_at": null,
      "created_at": "2026-12-01T12:00:00.000000Z"
    },
    "token": "3|tokenSanctumOAuth...",
    "is_new_account": false,
    "is_new_provider": false
  },
  "meta": null
}
```

### Respon Akun Nonaktif (403 Forbidden / 302 Redirect)
- Klien API (`Accept: application/json`): menerima HTTP `403 Forbidden` dengan amplop `ApiResponse` (`Akun Anda telah dinonaktifkan. Hubungi administrator.`).
- Klien peramban: diarahkan (`302`) ke `${FRONTEND_URL}/login?error=account_deactivated`.

---

## 3. Penautan Penyedia Tambahan (Account Linking)

Menautkan akun pihak ketiga tambahan ke akun pengguna lokal yang sedang aktif login.

- **Metode:** `POST`
- **Rute:** `/api/oauth/{provider}/link`
- **Parameter Rute:** `provider` (`google` atau `github`)
- **Autentikasi:** Ya (`auth:sanctum`)

### Payload Permintaan
```json
{
  "provider_id": "gh_987654321",
  "email": "budi@gmail.com"
}
```

### Respon Sukses (200 OK)
```json
{
  "success": true,
  "message": "Provider linked successfully",
  "data": {
    "provider": "github",
    "connected_at": "2026-11-01T08:30:00.000000Z"
  },
  "meta": null
}
```
