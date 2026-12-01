# Entity Relationship Diagram (ERD) & Skema Basis Data

Dokumen arsitektur data, relasi entitas, dan kamus skema tabel untuk repositori backend-task-management.  

---

## 1. Diagram Relasi Entitas (ERD)

```mermaid
erDiagram
    USERS ||--o{ PROJECTS : "creates (created_by)"
    USERS ||--o{ TASKS : "assigned (assigned_to)"
    USERS ||--o{ COMMENTS : "writes (user_id)"
    USERS ||--o{ OAUTH_PROVIDERS : "links (user_id)"
    USERS ||--o{ PERSONAL_ACCESS_TOKENS : "owns (tokenable_id)"
    USERS ||--o{ NOTIFICATIONS : "receives (notifiable_id)"
    PROJECTS ||--o{ TASKS : "contains (project_id)"
    TASKS ||--o{ COMMENTS : "has (task_id)"

    USERS {
        bigint id PK
        string name
        string email UK
        string avatar_url
        timestamp email_verified_at
        string password
        boolean is_oauth_user
        boolean is_active
        boolean has_local_password
        timestamp last_login_at
        timestamp deactivated_at
        string remember_token
        timestamp created_at
        timestamp updated_at
        timestamp deleted_at
    }

    PROJECTS {
        bigint id PK
        string name
        text description
        bigint created_by FK
        timestamp created_at
        timestamp updated_at
        timestamp deleted_at
    }

    TASKS {
        bigint id PK
        bigint project_id FK
        string title
        text description
        string status
        bigint assigned_to FK
        date due_date
        timestamp created_at
        timestamp updated_at
        timestamp deleted_at
    }

    COMMENTS {
        bigint id PK
        bigint task_id FK
        bigint user_id FK
        text message
        timestamp created_at
        timestamp updated_at
        timestamp deleted_at
    }

    OAUTH_PROVIDERS {
        bigint id PK
        bigint user_id FK
        string provider
        string provider_id
        string email
        json profile_data
        timestamp connected_at
        timestamp created_at
        timestamp updated_at
    }

    NOTIFICATIONS {
        char id PK
        string type
        string notifiable_type
        bigint notifiable_id
        text data
        timestamp read_at
        timestamp created_at
        timestamp updated_at
    }
```

---

## 2. Kamus Data Skema Tabel

### 2.1 users
Menampung entitas akun pengguna aplikasi.

| Kolom | Tipe Data | Keterangan |
| :--- | :--- | :--- |
| `id` | BIGINT UNSIGNED | Kunci utama, auto-increment |
| `name` | VARCHAR(255) | Nama lengkap pengguna |
| `email` | VARCHAR(255) | Alamat email unik (*unique index*) |
| `avatar_url` | VARCHAR(2048) | URL avatar eksternal `https://` atau path relatif lokal `avatars/{user_id}/{uuid}.{ext}` (nullable) |
| `email_verified_at` | TIMESTAMP | Waktu verifikasi email (nullable) |
| `password` | VARCHAR(255) | Hash kata sandi pengguna |
| `is_oauth_user` | BOOLEAN | Penanda tautan penyedia OAuth2 (default: false) |
| `is_active` | BOOLEAN | Status aktif akun pengguna (NOT NULL, default: true) |
| `has_local_password` | BOOLEAN | Penanda kepemilikan kata sandi lokal untuk membedakan akun murni OAuth2 (NOT NULL, default: true) |
| `last_login_at` | TIMESTAMP | Waktu login terakhir (nullable) |
| `deactivated_at` | TIMESTAMP(6) | Stempel waktu mikrodetik saat akun dinonaktifkan (nullable) |
| `remember_token` | VARCHAR(100) | Token remember me bawaan Laravel |
| `created_at` | TIMESTAMP(6) | Waktu pembuatan entitas |
| `updated_at` | TIMESTAMP(6) | Waktu modifikasi terakhir |
| `deleted_at` | TIMESTAMP | Penanda soft delete |

*Indeks:* Composite index `users_active_created_id_idx` pada `(is_active, created_at, id)`.

### 2.2 projects
Menampung kontainer proyek yang diinisiasi oleh Admin.

| Kolom | Tipe Data | Keterangan |
| :--- | :--- | :--- |
| `id` | BIGINT UNSIGNED | Kunci utama, auto-increment |
| `name` | VARCHAR(255) | Nama proyek |
| `description` | TEXT | Deskripsi proyek (nullable) |
| `created_by` | BIGINT UNSIGNED | Kunci tamu ke `users.id` (*cascade on delete*) |
| `created_at` | TIMESTAMP(6) | Waktu pembuatan entitas |
| `updated_at` | TIMESTAMP(6) | Waktu modifikasi terakhir |
| `deleted_at` | TIMESTAMP | Penanda soft delete |

### 2.3 tasks
Menampung butir pekerjaan di bawah proyek.

| Kolom | Tipe Data | Keterangan |
| :--- | :--- | :--- |
| `id` | BIGINT UNSIGNED | Kunci utama, auto-increment |
| `project_id` | BIGINT UNSIGNED | Kunci tamu ke `projects.id` (*cascade on delete*) |
| `title` | VARCHAR(255) | Judul tugas |
| `description` | TEXT | Rincian instruksi tugas (nullable) |
| `status` | VARCHAR(50) | Status tugas (`todo`, `in_progress`, `done`) |
| `assigned_to` | BIGINT UNSIGNED | Kunci tamu ke `users.id` (nullable, *null on delete*) |
| `due_date` | DATE | Tenggat waktu penyelesaian (nullable) |
| `created_at` | TIMESTAMP(6) | Waktu pembuatan entitas |
| `updated_at` | TIMESTAMP(6) | Waktu modifikasi terakhir |
| `deleted_at` | TIMESTAMP | Penanda soft delete |

### 2.4 comments
Menampung catatan diskusi pada suatu tugas.

| Kolom | Tipe Data | Keterangan |
| :--- | :--- | :--- |
| `id` | BIGINT UNSIGNED | Kunci utama, auto-increment |
| `task_id` | BIGINT UNSIGNED | Kunci tamu ke `tasks.id` (*cascade on delete*) |
| `user_id` | BIGINT UNSIGNED | Kunci tamu ke `users.id` (*cascade on delete*) |
| `message` | TEXT | Isi pesan komentar |
| `created_at` | TIMESTAMP(6) | Waktu pembuatan entitas |
| `updated_at` | TIMESTAMP(6) | Waktu modifikasi terakhir |
| `deleted_at` | TIMESTAMP | Penanda soft delete |

### 2.5 oauth_providers
Menampung riwayat integrasi penyedia identitas OAuth2 per pengguna.

| Kolom | Tipe Data | Keterangan |
| :--- | :--- | :--- |
| `id` | BIGINT UNSIGNED | Kunci utama, auto-increment |
| `user_id` | BIGINT UNSIGNED | Kunci tamu ke `users.id` (*cascade on delete*) |
| `provider` | VARCHAR(50) | Nama penyedia (`google`, `github`) |
| `provider_id` | VARCHAR(255) | ID unik pengguna dari penyedia |
| `email` | VARCHAR(255) | Email yang diperoleh dari penyedia |
| `profile_data` | JSON | Metadata profil tambahan dari penyedia (nullable) |
| `connected_at` | TIMESTAMP | Waktu penautan akun |
| `created_at` | TIMESTAMP | Waktu pembuatan entitas |
| `updated_at` | TIMESTAMP | Waktu modifikasi terakhir |

*Indeks:* Unique composite index pada `(provider, provider_id)`.

### 2.6 notifications
Menampung rekaman notifikasi in-app polimorfik untuk pengguna sistem.

| Kolom | Tipe Data | Keterangan |
| :--- | :--- | :--- |
| `id` | CHAR(36) | Kunci utama UUID |
| `type` | VARCHAR(120) | Nama kelas notifikasi Laravel |
| `notifiable_type` | VARCHAR(100) | Tipe model penerima polimorfik |
| `notifiable_id` | BIGINT UNSIGNED | ID entitas penerima notifikasi |
| `data` | TEXT | Payload JSON terstruktur notifikasi |
| `read_at` | TIMESTAMP(6) | Stempel waktu dibaca (nullable) |
| `created_at` | TIMESTAMP(6) | Waktu pembuatan entitas |
| `updated_at` | TIMESTAMP(6) | Waktu modifikasi terakhir |

*Indeks:* Composite index `notifications_notifiable_created_id_idx` pada `(notifiable_type, notifiable_id, created_at, id)` dan `notifications_notifiable_read_created_id_idx` pada `(notifiable_type, notifiable_id, read_at, created_at, id)`.
