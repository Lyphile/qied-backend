<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AdminRecentActivityModel;
use App\Models\AttendanceModel;
use App\Models\BlogModel;
use App\Models\ChatMessageModel;
use App\Models\ChildModel;
use App\Models\PermissionModel;
use App\Models\PickupModel;
use App\Models\PickupRecordModel;
use App\Services\EmployeeNotificationService;
use App\Services\ParentNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class AdminController extends Controller
{
    public function storeBlog(Request $request)
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'content' => ['required', 'string', 'max:50000'],
            'cover_photo' => ['required', 'image', 'max:5120'],
        ]);

        $validated['cover_photo'] = $request->file('cover_photo')->store('blogs', 'public');
        $validated['category'] = 'Informasi';
        $validated['summary'] = mb_substr($validated['content'], 0, 160);
        $validated['published_at'] = now();

        $blog = BlogModel::create($validated);
        ParentNotificationService::general(
            'Blog baru telah dibuat',
            'Yuk, baca informasi dan cerita terbaru dari kami.',
            'blog',
        );

        return response()->json($blog, 201);
    }

    public function blogs()
    {
        return response()->json(BlogModel::latest('published_at')->latest()->get());
    }

    public function updateBlog(Request $request, BlogModel $blog)
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'content' => ['required', 'string', 'max:50000'],
            'cover_photo' => ['nullable', 'image', 'max:5120'],
        ]);
        if ($request->hasFile('cover_photo')) {
            if ($blog->cover_photo) {
                Storage::disk('public')->delete($blog->cover_photo);
            }
            $validated['cover_photo'] = $request->file('cover_photo')->store('blogs', 'public');
        }
        $validated['summary'] = mb_substr($validated['content'], 0, 160);
        $blog->update($validated);

        return response()->json($blog->fresh());
    }

    public function deleteBlog(BlogModel $blog)
    {
        $coverPhoto = $blog->cover_photo;
        $blog->delete();
        if ($coverPhoto) {
            Storage::disk('public')->delete($coverPhoto);
        }

        return response()->json(['deleted' => true]);
    }

    public function children()
    {
        return response()->json(
            ChildModel::with(['program', 'health', 'parent', 'pickup'])
                ->orderBy('child_name')
                ->get()
        );
    }

    public function storeAttendance(Request $request)
    {
        $validated = $request->validate([
            'child_code' => ['required', 'string', 'exists:child,child_code'],
            'attendance_date' => ['required', 'date'],
            'status' => ['required', 'in:hadir,izin,sakit,alpha'],
        ]);

        $attendance = AttendanceModel::updateOrCreate(
            ['child_code' => $validated['child_code'], 'attendance_date' => $validated['attendance_date']],
            ['status' => $validated['status']],
        );
        $child = ChildModel::findOrFail($validated['child_code']);
        $childName = ParentNotificationService::firstName($child->child_name);
        ParentNotificationService::personal(
            $child,
            "Absensi {$childName} telah dilakukan",
            "Absensi {$childName} telah berhasil dicatat. Silakan periksa status kehadiran anak.",
            'attendance',
        );

        return response()->json($attendance, 201);
    }

    public function attendance(Request $request)
    {
        $date = $request->date('date')?->toDateString() ?? today()->toDateString();

        return response()->json(AttendanceModel::whereDate('attendance_date', $date)->get());
    }

    public function exportAttendance(Request $request)
    {
        $validated = $request->validate([
            'range' => ['required', 'in:1 minggu terakhir,1 bulan terakhir,6 bulan terakhir,1 tahun terakhir'],
            'format' => ['required', 'in:PDF,Excel'],
            'child_code' => ['nullable', 'string', 'exists:child,child_code'],
        ]);

        $days = match ($validated['range']) {
            '1 minggu terakhir' => 7,
            '1 bulan terakhir' => 30,
            '6 bulan terakhir' => 183,
            '1 tahun terakhir' => 365,
        };
        $startDate = now()->subDays($days - 1)->startOfDay();
        $records = AttendanceModel::with(['child.parent'])
            ->whereDate('attendance_date', '>=', $startDate)
            ->when(
                $validated['child_code'] ?? null,
                fn ($query, $childCode) => $query->where('child_code', $childCode),
            )
            ->whereDate('attendance_date', '<=', today()->toDateString())
            ->orderByDesc('attendance_date')
            ->orderBy('child_code')
            ->get();

        if ($validated['format'] === 'PDF') {
            return response($this->buildAttendancePdfReport($records, $validated['range']), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="laporan-absensi-'.now()->format('YmdHis').'.pdf"',
            ]);
        }

        return response()->streamDownload(function () use ($records) {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Kode Anak', 'Nama Anak', 'Orang Tua', 'Tanggal Absensi', 'Status']);
            foreach ($records as $record) {
                fputcsv($output, [
                    $record->child_code,
                    $record->child?->child_name,
                    $record->child?->parent?->name,
                    $record->attendance_date?->format('Y-m-d'),
                    strtoupper((string) $record->status),
                ]);
            }
            fclose($output);
        }, 'laporan-absensi-'.now()->format('YmdHis').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function buildAttendancePdfReport($records, string $range): string
    {
        $days = match ($range) {
            '1 minggu terakhir' => 7,
            '1 bulan terakhir' => 30,
            '6 bulan terakhir' => 183,
            '1 tahun terakhir' => 365,
        };
        $lines = [
            'LAPORAN ABSENSI ANAK DAYCARE',
            'Rentang: '.now()->subDays($days - 1)->format('d/m/Y').' - '.now()->format('d/m/Y'),
            'Dibuat: '.now()->format('d/m/Y H:i'),
            '',
            'Kode Anak | Nama Anak | Orang Tua | Tanggal | Status',
        ];
        if ($records->isEmpty()) {
            $lines[] = 'Tidak ada data absensi.';
        }
        foreach ($records as $record) {
            $lines[] = sprintf(
                '%s | %s | %s | %s | %s',
                $record->child_code ?? '-',
                $record->child?->child_name ?? '-',
                $record->child?->parent?->name ?? '-',
                $record->attendance_date?->format('d/m/Y') ?? '-',
                strtoupper((string) ($record->status ?? '-')),
            );
        }

        $pages = array_chunk($lines, 42);
        if ($pages === []) {
            $pages = [['LAPORAN ABSENSI ANAK DAYCARE', 'Tidak ada data absensi.']];
        }
        $objects = [];
        $pageReferences = [];
        $objectNumber = 3;
        foreach ($pages as $pageLines) {
            $content = "BT\n/F1 10 Tf\n40 750 Td\n";
            foreach ($pageLines as $index => $line) {
                if ($index > 0) {
                    $content .= "0 -16 Td\n";
                }
                $content .= '('.$this->escapePdfText($line).") Tj\n";
            }
            $content .= "ET\n";
            $contentObject = $objectNumber++;
            $pageObject = $objectNumber++;
            $objects[$contentObject] = '<< /Length '.strlen($content)." >>\nstream\n{$content}endstream";
            $objects[$pageObject] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents {$contentObject} 0 R /Resources << /Font << /F1 ".(3 + (count($pages) * 2)).' 0 R >> >> >>';
            $pageReferences[] = $pageObject.' 0 R';
        }
        $fontObject = 3 + (count($pages) * 2);
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $pageReferences).'] /Count '.count($pageReferences).' >>';
        $objects[$fontObject] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
        ksort($objects);
        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $number => $object) {
            $offsets[$number] = strlen($pdf);
            $pdf .= "{$number} 0 obj\n{$object}\nendobj\n";
        }
        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        for ($number = 1; $number <= count($objects); $number++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$number]);
        }
        $pdf .= "trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF";

        return $pdf;
    }

    public function lastActivities()
    {
        AdminRecentActivityModel::purgeExpired();
        $activities = AdminRecentActivityModel::latest()->limit(20)->get();
        $permissionCodes = $activities
            ->where('activity_type', 'permission')
            ->pluck('source_id');
        $pickupIds = $activities
            ->where('activity_type', 'pickup')
            ->pluck('source_id');
        $permissions = PermissionModel::with(['child.parent'])
            ->whereIn('permission_code', $permissionCodes)
            ->get()
            ->keyBy('permission_code');
        $pickups = PickupRecordModel::with(['pickup', 'child.parent'])
            ->whereIn('id', $pickupIds)
            ->get()
            ->keyBy('id');

        $feed = $activities->map(function ($activity) use ($permissions, $pickups) {
            $data = $activity->activity_type === 'permission'
                ? $permissions->get($activity->source_id)
                : $pickups->get($activity->source_id);

            if (! $data) {
                return null;
            }

            return [
                'type' => $activity->activity_type,
                'created_at' => $activity->created_at,
                'data' => $data,
            ];
        })->filter()->values();

        return response()->json($feed->take(5));
    }

    public function dashboard()
    {
        return response()->json([
            'total_children' => ChildModel::count(),
            'pending_permissions' => PermissionModel::whereDate('created_at', today())
                ->where('status', 'pending')->count(),
            'pending_pickups' => PickupRecordModel::whereDate('pickup_date', today())
                ->where('status', 'pending')->count(),
            'unread_chats' => ChatMessageModel::where('sender_type', 'parent')
                ->where('is_read', false)
                ->whereNotNull('parent_code')
                ->where('parent_code', '!=', '')
                ->distinct()->count('parent_code'),
            'latest_updates' => PermissionModel::with('parent')->latest()->limit(5)->get(),
        ]);
    }

    public function permissions(Request $request)
    {
        $validated = $request->validate([
            'status' => ['nullable', 'in:pending,accepted,rejected'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        $permissions = PermissionModel::with(['parent', 'child.parent'])
            ->whereDate('created_at', today())
            ->when($validated['status'] ?? null, fn ($query, $value) => $query->where('status', $value))
            ->when($validated['search'] ?? null, function ($query, $value) {
                $query->where(function ($builder) use ($value) {
                    $builder->where('category_permission', 'like', "%{$value}%")
                        ->orWhereHas('parent', fn ($parent) => $parent->where('name', 'like', "%{$value}%"));
                });
            })
            ->latest()->get();

        return response()->json($permissions);
    }

    public function reviewPermission(Request $request, PermissionModel $permission)
    {
        $validated = $request->validate([
            'status' => ['required', 'in:accepted,rejected'],
            'review_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $permission->load('child');
        $childName = ParentNotificationService::firstName($permission->child?->child_name);
        $accepted = $validated['status'] === 'accepted';
        ParentNotificationService::personal(
            $permission->child,
            "Pengajuan izin {$childName} ".($accepted ? 'diterima' : 'ditolak'),
            $accepted
                ? "Pengajuan izin untuk {$childName} telah disetujui. Anak mendapatkan izin sesuai yang diajukan."
                : ($validated['review_note'] ?? 'Pengajuan izin ditolak.'),
            'permission',
        );

        $permission->update([
            'status' => $validated['status'],
            'review_note' => $validated['review_note'] ?? null,
            'reviewed_by_employee_code' => $request->user()->employee_code,
            'reviewed_at' => now(),
        ]);

        EmployeeNotificationService::notifyRole(
            'activity',
            'Perizinan '.($accepted ? 'Diterima' : 'Ditolak'),
            "Perizinan {$childName} telah ".($accepted ? 'diterima.' : 'ditolak.'),
            'permission_review',
        );

        return response()->json([
            'message' => 'Permintaan izin berhasil diperbarui.',
            'data' => $permission->load('parent'),
        ]);
    }

    public function exportPermissions(Request $request)
    {
        $range = $request->string('range')->toString();
        $days = match ($range) {
            '1 minggu terakhir' => 7,
            '1 bulan terakhir' => 30,
            '6 bulan terakhir' => 183,
            '1 tahun terakhir' => 365,
            default => null,
        };

        $query = PermissionModel::with(['child.parent'])->latest();
        if ($days !== null) {
            $query->where('created_at', '>=', now()->subDays($days));
        }
        if ($request->filled('child_code')) {
            $query->where('child_code', $request->string('child_code')->toString());
        }
        $permissions = $query->get();

        if (strtoupper($request->string('format')->toString()) === 'PDF') {
            return response($this->buildPermissionPdfReport($permissions), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="laporan-perizinan-'.now()->format('YmdHis').'.pdf"',
            ]);
        }

        return response()->streamDownload(function () use ($permissions) {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Kode', 'Anak', 'Orang Tua', 'Kategori', 'Alasan Perizinan', 'Status', 'Alasan Penolakan', 'Tanggal']);
            foreach ($permissions as $permission) {
                fputcsv($output, [
                    $permission->permission_code,
                    $permission->child?->child_name,
                    $permission->child?->parent?->name,
                    $permission->category_permission,
                    $permission->reason_permission,
                    $permission->status,
                    $permission->status === 'rejected' ? ($permission->review_note ?? '-') : '-',
                    $permission->created_at?->format('Y-m-d H:i:s'),
                ]);
            }
            fclose($output);
        }, 'laporan-perizinan-'.now()->format('YmdHis').'.csv', ['Content-Type' => 'text/csv']);
    }

    private function buildPermissionPdfReport($permissions): string
    {
        $lines = [
            'LAPORAN PERIZINAN DAYCARE',
            'Dibuat: '.now()->format('d/m/Y H:i'),
            '',
            'Kode | Anak | Orang Tua | Kategori | Status | Alasan Penolakan | Tanggal',
        ];
        foreach ($permissions as $permission) {
            $lines[] = sprintf(
                '%s | %s | %s | %s | %s | %s',
                $permission->permission_code ?? '-',
                $permission->child?->child_name ?? '-',
                $permission->child?->parent?->name ?? '-',
                $permission->category_permission ?? '-',
                $permission->status ?? '-',
                $permission->status === 'rejected' ? ($permission->review_note ?? '-') : '-',
                $permission->created_at?->format('d/m/Y H:i') ?? '-',
            );
        }

        $pages = array_chunk($lines, 42);
        if ($pages === []) {
            $pages = [['LAPORAN PERIZINAN DAYCARE', 'Tidak ada perizinan.']];
        }
        $objects = [];
        $pageReferences = [];
        $objectNumber = 3;
        foreach ($pages as $pageLines) {
            $content = "BT\n/F1 10 Tf\n40 750 Td\n";
            foreach ($pageLines as $index => $line) {
                if ($index > 0) {
                    $content .= "0 -16 Td\n";
                }
                $content .= '('.$this->escapePdfText($line).") Tj\n";
            }
            $content .= "ET\n";
            $contentObject = $objectNumber++;
            $pageObject = $objectNumber++;
            $objects[$contentObject] = '<< /Length '.strlen($content)." >>\nstream\n{$content}endstream";
            $objects[$pageObject] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents {$contentObject} 0 R /Resources << /Font << /F1 ".(3 + (count($pages) * 2)).' 0 R >> >> >>';
            $pageReferences[] = $pageObject.' 0 R';
        }
        $fontObject = 3 + (count($pages) * 2);
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $pageReferences).'] /Count '.count($pageReferences).' >>';
        $objects[$fontObject] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
        ksort($objects);
        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $number => $object) {
            $offsets[$number] = strlen($pdf);
            $pdf .= "{$number} 0 obj\n{$object}\nendobj\n";
        }
        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        for ($number = 1; $number <= count($objects); $number++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$number]);
        }
        $pdf .= "trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF";

        return $pdf;
    }

    private function escapePdfText(string $text): string
    {
        $text = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text) ?: $text;

        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    }

    public function pickups(Request $request)
    {
        $validated = $request->validate([
            'status' => ['nullable', 'in:pending,picked_up'],
            'date' => ['nullable', 'date'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);
        $date = $validated['date'] ?? today()->toDateString();
        $status = $validated['status'] ?? 'pending';
        $search = $validated['search'] ?? null;

        if ($status === 'picked_up') {
            $records = PickupRecordModel::with(['pickup', 'child.parent'])
                ->whereDate('pickup_date', $date)
                ->where('status', 'picked_up')
                ->when($search, function ($query, $value) {
                    $query->whereHas('child', fn ($child) => $child->where('child_name', 'like', "%{$value}%"));
                })
                ->latest('picked_up_at')
                ->get();

            return response()->json($records->map(function ($record) {
                $pickup = $record->pickup;

                return [
                    'pickup_code' => $pickup?->pickup_code,
                    'child_code' => $record->child_code,
                    'group_code' => $record->group_code,
                    'child' => $record->child,
                    'name' => $pickup?->name,
                    'relationship' => $pickup?->relationship,
                    'phone' => $pickup?->phone,
                    'photo' => $pickup?->photo,
                    'pickup_date' => $record->pickup_date?->format('Y-m-d'),
                    'status' => $record->status,
                    'created_at' => $record->created_at,
                    'picked_up_at' => $record->picked_up_at,
                ];
            })->values());
        }

        $records = PickupRecordModel::with(['pickup', 'child.parent'])
            ->whereDate('pickup_date', $date)
            ->where('status', 'pending')
            ->when($search, function ($query, $value) {
                $query->whereHas('child', fn ($child) => $child->where('child_name', 'like', "%{$value}%"));
            })
            ->latest('created_at')
            ->get();

        return response()->json($records->map(function ($record) {
            $pickup = $record->pickup;

            return [
                'pickup_code' => $pickup?->pickup_code,
                'child_code' => $record->child_code,
                'group_code' => $record->group_code,
                'child' => $record->child,
                'name' => $pickup?->name,
                'relationship' => $pickup?->relationship,
                'phone' => $pickup?->phone,
                'photo' => $pickup?->photo,
                'pickup_date' => $record->pickup_date?->format('Y-m-d'),
                'status' => $record->status,
                'created_at' => $record->created_at,
                'picked_up_at' => $record->picked_up_at,
            ];
        })->values());
    }

    public function markPickedUp(Request $request, PickupModel $pickup)
    {
        $record = PickupRecordModel::updateOrCreate(
            [
                'pickup_code' => $pickup->pickup_code,
                'pickup_date' => today()->toDateString(),
            ],
            [
                'child_code' => $pickup->child_code,
                'status' => 'picked_up',
                'picked_up_at' => now(),
                'verified_by_employee_code' => $request->user()->employee_code,
            ]
        );
        if ($record->wasRecentlyCreated) {
            AdminRecentActivityModel::firstOrCreate([
                'activity_type' => 'pickup',
                'source_id' => (string) $record->id,
            ]);
        }

        $pickup->load('child');
        $childName = ParentNotificationService::firstName($pickup->child?->child_name);
        ParentNotificationService::personal(
            $pickup->child,
            "{$childName} telah dijemput",
            'Penjemputan telah dikonfirmasi oleh pegawai.',
            'pickup',
        );

        return response()->json(['message' => 'Anak berhasil ditandai sudah dijemput.', 'data' => $record]);
    }

    public function chats(Request $request)
    {
        $validated = $request->validate([
            'parent_code' => ['nullable', 'string', 'max:255'],
        ]);

        $messages = ChatMessageModel::with(['parent.child', 'employee'])
            ->when($validated['parent_code'] ?? null, fn ($query, $value) => $query->where('parent_code', $value))
            ->latest()->limit(100)->get()->reverse()->values();

        $messages->each(function ($message) {
            if ($message->admin_hidden_at !== null) {
                $message->message = '';
                $message->photo = null;
            }
        });

        return response()->json($messages);
    }

    public function sendChat(Request $request)
    {
        $validated = $request->validate([
            'parent_code' => ['required', 'string', 'exists:parent,parent_code'],
            'message' => ['nullable', 'string', 'max:5000', 'required_without:photo'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $photo = $request->hasFile('photo')
            ? $request->file('photo')->store('photos/chat', 'local')
            : null;

        $message = ChatMessageModel::create([
            'parent_code' => $validated['parent_code'],
            'employee_code' => $request->user()->employee_code,
            'sender_type' => 'employee',
            'message' => $validated['message'] ?? '',
            'photo' => $photo,
            'is_read' => false,
        ]);

        return response()->json($message->load('employee'), 201);
    }

    public function markChatRead(Request $request, ChatMessageModel $message)
    {
        $message->update(['is_read' => true]);

        return response()->json(['message' => 'Pesan ditandai sudah dibaca.']);
    }

    public function clearChat(string $parentCode)
    {
        $photoPaths = ChatMessageModel::where('parent_code', $parentCode)
            ->whereNotNull('photo')
            ->pluck('photo')
            ->all();

        ChatMessageModel::where('parent_code', $parentCode)->update([
            'message' => '',
            'photo' => null,
            'admin_hidden_at' => now(),
            'is_read' => true,
        ]);

        if ($photoPaths !== []) {
            Storage::disk('local')->delete($photoPaths);
        }

        return response()->json(['message' => 'Riwayat chat berhasil dibersihkan.']);
    }
}
