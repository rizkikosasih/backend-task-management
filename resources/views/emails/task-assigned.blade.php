<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Penugasan Tugas Baru</title>
</head>
<body style="margin: 0; padding: 24px; background-color: #f8fafc; font-family: Arial, Helvetica, sans-serif; color: #0f172a;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width: 600px; margin: 0 auto; background-color: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px; overflow: hidden;">
        <tr>
            <td style="padding: 20px 24px; background-color: #0f172a; color: #ffffff;">
                <h1 style="margin: 0; font-size: 18px; font-weight: 600;">Penugasan Tugas Baru</h1>
            </td>
        </tr>
        <tr>
            <td style="padding: 24px; font-size: 14px; line-height: 1.6;">
                <p style="margin: 0 0 16px;">Halo <strong>{{ $assignee->name }}</strong>,</p>
                <p style="margin: 0 0 16px;">
                    Anda telah ditugaskan oleh <strong>{{ $assignedByName }}</strong> pada proyek <strong>{{ $projectName }}</strong>.
                </p>

                <table role="presentation" width="100%" cellspacing="0" cellpadding="8" style="margin: 0 0 20px; background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px;">
                    <tr>
                        <td style="width: 140px; color: #475569; font-weight: 600;">Judul Tugas</td>
                        <td style="color: #0f172a;">{{ $task->title }}</td>
                    </tr>
                    <tr>
                        <td style="color: #475569; font-weight: 600;">Proyek</td>
                        <td style="color: #0f172a;">{{ $projectName }}</td>
                    </tr>
                    <tr>
                        <td style="color: #475569; font-weight: 600;">Status</td>
                        <td style="color: #0f172a;">{{ $statusLabel }}</td>
                    </tr>
                    <tr>
                        <td style="color: #475569; font-weight: 600;">Tenggat Waktu</td>
                        <td style="color: #0f172a;">{{ $dueDateLabel }}</td>
                    </tr>
                    @if ($task->description)
                    <tr>
                        <td style="color: #475569; font-weight: 600; vertical-align: top;">Deskripsi</td>
                        <td style="color: #0f172a;">{{ $task->description }}</td>
                    </tr>
                    @endif
                </table>

                <p style="margin: 0 0 20px;">
                    <a href="{{ $taskUrl }}" style="display: inline-block; padding: 10px 18px; background-color: #2563eb; color: #ffffff; text-decoration: none; border-radius: 6px; font-weight: 600;">Buka Proyek</a>
                </p>

                <p style="margin: 0; font-size: 12px; color: #64748b;">
                    Jika tombol di atas tidak berfungsi, salin tautan berikut ke peramban Anda:<br>
                    <span>{{ $taskUrl }}</span>
                </p>
            </td>
        </tr>
    </table>
</body>
</html>
