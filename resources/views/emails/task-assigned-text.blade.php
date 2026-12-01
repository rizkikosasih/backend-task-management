Penugasan Tugas Baru

Halo {{ $assignee->name }},

Anda telah ditugaskan oleh {{ $assignedByName }} pada proyek {{ $projectName }}.

Judul Tugas: {{ $task->title }}
Proyek: {{ $projectName }}
Status: {{ $statusLabel }}
Tenggat Waktu: {{ $dueDateLabel }}
@if ($task->description)
Deskripsi: {{ $task->description }}
@endif

Tautan Proyek: {{ $taskUrl }}
