# Developer Activity Log (DEV_LOG)

Bulan Berjalan: Desember 2026  
Format: Tanggal - Pengembang - Ringkasan Aktivitas Teknis  

---

## 2026-12-01

### Implementasi Worker Antrean Multi-Kanal & REST API Notifikasi

- **Skema Basis Data In-App:** Menambahkan migrasi `2026_12_01_000001_create_notifications_table` bertipe `CHAR(36)` UUID, `TIMESTAMP(6)`, dan dua indeks B-Tree komposit (`notifications_notifiable_created_id_idx` serta `notifications_notifiable_read_created_id_idx`).
- **Isolasi Antrean Multi-Kanal (`notifications`):** Membangun `TaskAssignedNotification` (`ShouldQueue`, `afterCommit`, retry 3 kali dengan backoff `[10, 60, 300]` detik), `TaskAssignedMail`, dan view `resources/views/emails/task-assigned*.blade.php` dengan auto-escaping Blade penuh.
- **Kesenjangan Event & Ketahanan Koneksi:** Memperluas `TaskAssigned` (`assigneeId`, `assignedById`), memicu notifikasi pada `TaskService::create` dan delegasi ulang `TaskService::update` tanpa penugasan mandiri, menambahkan fallback otomatis `redis` ke `database` di `AppServiceProvider`, serta logging kegagalan terstruktur ke saluran harian `notifications` via `LogFailedNotification`.
- **REST API `/api/notifications`:** Menyediakan `NotificationController`, `NotificationService`, `NotificationResource`, `IndexNotificationRequest`, dan `ApiResponse::cursorPaginated` dengan keyset cursor pagination, seleksi kolom eksplisit, serta validasi kepemilikan anti-IDOR.
- **Orkestrator Paralel `composer dev`:** Menambahkan `DevServeCommand` (`app:dev`) berbasis `symfony/process` dengan penangkapan sinyal `SIGINT`/`SIGTERM` tanpa Node.js.
- **Pengujian & Dokumentasi:** Menambahkan `TaskAssignedNotificationTest`, `NotificationApiTest`, dan `DevServeCommandTest`, kontrak `docs/api/contracts/notifications.md`, pembaruan `docs/api/STANDARDIZATION.md`, `docs/database/ERD.md`, `README.md`, serta ADR-007 pada `docs/DECISION_LOG.md`, dengan pengarsipan log November 2026 ke `docs/dev-logs/DEV_LOG-2026-11.md`.
