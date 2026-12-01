# Developer Activity Log (DEV_LOG)

Bulan Berjalan: Desember 2026  
Format: Tanggal - Pengembang - Ringkasan Aktivitas Teknis  

---

## 2026-12-01

### Implementasi Modul Admin User Management & Self-Service Profile/Password

- **Skema Basis Data & Rollback SQLite/MySQL:** Menambahkan migrasi `2026_12_01_000002_add_account_management_columns_to_users_table` berisi kolom `avatar_url` (`VARCHAR(2048)`), `is_active` (`BOOLEAN NOT NULL DEFAULT true`), `has_local_password` (`BOOLEAN NOT NULL DEFAULT true`), `deactivated_at` (`TIMESTAMP(6)`), dan indeks komposit `users_active_created_id_idx` dengan urutan `dropIndex` sebelum `dropColumn` pada `down()`.
- **Admin User Management (`/api/admin/users`):** Membangun `AdminUserController`, `AdminUserService`, `UserPolicy`, `IndexUserRequest`, `ChangeUserRoleRequest`, dan `ChangeUserStatusRequest` dengan pencarian wildcard-escaped lintas SQLite/MySQL, filter `role`/`status`, paginasi, proteksi *anti self-demotion*, *anti self-deactivation*, penguncian invariant *last active admin* (`ORDER BY id ASC` + `lockForUpdate()`), serta pencabutan seluruh token `Laravel Sanctum` saat deaktivasi.
- **Self-Service Profile & Password (`/api/auth/profile`, `/api/auth/password`):** Membangun `ProfileController`, `ProfileService`, `ModifyProfileRequest`, `ChangePasswordRequest`, dan serializer tunggal `UserResource`; mendukung avatar hibrida (`avatar_url` `https://` tervalidasi dan unggah berkas `avatar` ber-UUIDv4 pada disk `public` dengan pembersihan berkas lama pasca-commit), penyetelan kata sandi awal akun murni `OAuth2` berbasis `has_local_password` *fail-closed*, pencabutan sesi perangkat lain (`whereKeyNot`), serta rate limiter `api-password` (10/menit per pengguna).
- **Integritas Lintas Domain:** Memasang middleware `EnsureUserIsActive` (`active`) pada seluruh rute `auth:sanctum`, menolak akun nonaktif pada login lokal (`403` pasca verifikasi kredensial) dan callback `OAuth2` (`403` JSON / `302 ?error=account_deactivated`), menyeragamkan aturan kata sandi ketat (huruf, angka, simbol) pada `RegisterRequest` dan `ChangePasswordRequest`, serta menolak penugasan tugas baru ke `User` nonaktif pada `StoreTaskRequest`, `UpdateTaskRequest`, dan `TaskAssignedNotification::shouldSend()`.
- **Pengujian & Dokumentasi:** Menambahkan `AdminUserManagementTest` dan `ProfilePasswordTest`, memperluas `AuthTest` dan `AuthServiceOAuthTest` (92 lulus, 600 assertions, Larastan level 5 0 galat, Pint passed), serta menyelaraskan `ERD.md`, `contracts/users.md`, `contracts/auth.md`, `contracts/oauth.md`, `contracts/tasks.md`, `STANDARDIZATION.md`, `PRD.md`, `README.md`, `GLOSSARY.md`, dan ADR-008 pada `docs/DECISION_LOG.md`.

### Implementasi Worker Antrean Multi-Kanal & REST API Notifikasi

- **Skema Basis Data In-App:** Menambahkan migrasi `2026_12_01_000001_create_notifications_table` bertipe `CHAR(36)` UUID, `TIMESTAMP(6)`, dan dua indeks B-Tree komposit (`notifications_notifiable_created_id_idx` serta `notifications_notifiable_read_created_id_idx`).
- **Isolasi Antrean Multi-Kanal (`notifications`):** Membangun `TaskAssignedNotification` (`ShouldQueue`, `afterCommit`, retry 3 kali dengan backoff `[10, 60, 300]` detik), `TaskAssignedMail`, dan view `resources/views/emails/task-assigned*.blade.php` dengan auto-escaping Blade penuh.
- **Kesenjangan Event & Ketahanan Koneksi:** Memperluas `TaskAssigned` (`assigneeId`, `assignedById`), memicu notifikasi pada `TaskService::create` dan delegasi ulang `TaskService::update` tanpa penugasan mandiri, menambahkan fallback otomatis `redis` ke `database` di `AppServiceProvider`, serta logging kegagalan terstruktur ke saluran harian `notifications` via `LogFailedNotification`.
- **REST API `/api/notifications`:** Menyediakan `NotificationController`, `NotificationService`, `NotificationResource`, `IndexNotificationRequest`, dan `ApiResponse::cursorPaginated` dengan keyset cursor pagination, seleksi kolom eksplisit, serta validasi kepemilikan anti-IDOR.
- **Orkestrator Paralel `composer dev`:** Menambahkan `DevServeCommand` (`app:dev`) berbasis `symfony/process` dengan penangkapan sinyal `SIGINT`/`SIGTERM` tanpa Node.js.
- **Pengujian & Dokumentasi:** Menambahkan `TaskAssignedNotificationTest`, `NotificationApiTest`, dan `DevServeCommandTest`, kontrak `docs/api/contracts/notifications.md`, pembaruan `docs/api/STANDARDIZATION.md`, `docs/database/ERD.md`, `README.md`, serta ADR-007 pada `docs/DECISION_LOG.md`, dengan pengarsipan log November 2026 ke `docs/dev-logs/DEV_LOG-2026-11.md`.
