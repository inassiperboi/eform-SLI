<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\FormSubmission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnnouncementController extends Controller
{
    public function index(Request $request): View
    {
        $this->ensureAdmin();

        $search = trim((string) $request->query('search', ''));
        $scopeFilter = $request->query('target_scope', '');

        $query = Announcement::with(['departments', 'creator'])->latest('id');

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('content', 'like', "%{$search}%");
            });
        }

        if (in_array($scopeFilter, [Announcement::SCOPE_ALL, Announcement::SCOPE_DEPARTMENTS], true)) {
            $query->where('target_scope', $scopeFilter);
        }

        $announcements = $query->paginate(12)->withQueryString();
        $departments = Department::with('division')
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $stats = [
            'total' => Announcement::count(),
            'active' => Announcement::where('is_active', true)->count(),
            'popup' => Announcement::where('is_active', true)->where('is_popup', true)->count(),
            'targeted' => Announcement::where('is_active', true)->where('target_scope', Announcement::SCOPE_DEPARTMENTS)->count(),
        ];

        return view('admin.announcements.index', compact(
            'announcements',
            'departments',
            'stats',
            'search',
            'scopeFilter'
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->ensureAdmin();

        $validated = $this->validateAnnouncement($request);
        [$startIso, $endIso] = $this->parseDateRange($request);

        if (empty(trim((string) ($validated['content'] ?? ''))) && !$request->hasFile('attachment')) {
            return back()->withInput()->with('error', 'Harap isi pesan pengumuman atau unggah file/gambar pengumuman.');
        }

        $attachmentData = $this->storeAttachmentIfUploaded($request);

        $announcement = Announcement::create([
            'title' => $validated['title'],
            'content' => $validated['content'] ?? null,
            'attachment_path' => $attachmentData['path'],
            'attachment_name' => $attachmentData['name'],
            'attachment_mime' => $attachmentData['mime'],
            'target_scope' => $validated['target_scope'],
            'is_popup' => $request->boolean('is_popup', true),
            'is_active' => $request->boolean('is_active', true),
            'start_date' => $startIso,
            'end_date' => $endIso,
            'created_by' => Auth::id(),
        ]);

        if ($validated['target_scope'] === Announcement::SCOPE_DEPARTMENTS) {
            $announcement->departments()->sync($validated['department_ids'] ?? []);
        } else {
            $announcement->departments()->detach();
        }

        AuditLog::log(
            action: 'CREATE_ANNOUNCEMENT',
            notes: "Membuat pengumuman baru: {$announcement->title} (Target: {$announcement->target_scope}).",
            auditable: $announcement
        );

        return redirect()->route('admin.announcements.index')
            ->with('success', "Pengumuman '{$announcement->title}' berhasil diterbitkan.");
    }

    public function update(Request $request, Announcement $announcement): RedirectResponse
    {
        $this->ensureAdmin();

        $validated = $this->validateAnnouncement($request);
        [$startIso, $endIso] = $this->parseDateRange($request);

        $removeAttachment = $request->boolean('remove_attachment');
        $hasExistingAttachment = !$removeAttachment && !empty($announcement->attachment_path);

        if (empty(trim((string) ($validated['content'] ?? ''))) && !$request->hasFile('attachment') && !$hasExistingAttachment) {
            return back()->withInput()->with('error', 'Harap isi pesan pengumuman atau unggah file/gambar pengumuman.');
        }

        $attachmentPath = $announcement->attachment_path;
        $attachmentName = $announcement->attachment_name;
        $attachmentMime = $announcement->attachment_mime;

        if ($removeAttachment && $attachmentPath) {
            Storage::disk('public')->delete($attachmentPath);
            $attachmentPath = null;
            $attachmentName = null;
            $attachmentMime = null;
        }

        if ($request->hasFile('attachment')) {
            if ($attachmentPath) {
                Storage::disk('public')->delete($attachmentPath);
            }
            $uploaded = $this->storeAttachmentIfUploaded($request);
            $attachmentPath = $uploaded['path'];
            $attachmentName = $uploaded['name'];
            $attachmentMime = $uploaded['mime'];
        }

        $announcement->update([
            'title' => $validated['title'],
            'content' => $validated['content'] ?? null,
            'attachment_path' => $attachmentPath,
            'attachment_name' => $attachmentName,
            'attachment_mime' => $attachmentMime,
            'target_scope' => $validated['target_scope'],
            'is_popup' => $request->boolean('is_popup'),
            'is_active' => $request->boolean('is_active'),
            'start_date' => $startIso,
            'end_date' => $endIso,
        ]);

        if ($validated['target_scope'] === Announcement::SCOPE_DEPARTMENTS) {
            $announcement->departments()->sync($validated['department_ids'] ?? []);
        } else {
            $announcement->departments()->detach();
        }

        AuditLog::log(
            action: 'UPDATE_ANNOUNCEMENT',
            notes: "Memperbarui pengumuman: {$announcement->title}.",
            auditable: $announcement
        );

        return redirect()->route('admin.announcements.index')
            ->with('success', "Pengumuman '{$announcement->title}' berhasil diperbarui.");
    }

    public function toggle(Announcement $announcement): RedirectResponse
    {
        $this->ensureAdmin();

        $announcement->is_active = !$announcement->is_active;
        $announcement->save();

        $statusLabel = $announcement->is_active ? 'diaktifkan' : 'dinonaktifkan';

        AuditLog::log(
            action: 'TOGGLE_ANNOUNCEMENT',
            notes: "Status pengumuman '{$announcement->title}' {$statusLabel}.",
            auditable: $announcement
        );

        return back()->with('success', "Pengumuman '{$announcement->title}' berhasil {$statusLabel}.");
    }

    public function destroy(Announcement $announcement): RedirectResponse
    {
        $this->ensureAdmin();

        $title = $announcement->title;
        if ($announcement->attachment_path && Storage::disk('public')->exists($announcement->attachment_path)) {
            Storage::disk('public')->delete($announcement->attachment_path);
        }

        $announcement->departments()->detach();
        $announcement->delete();

        AuditLog::log(
            action: 'DELETE_ANNOUNCEMENT',
            notes: "Menghapus pengumuman: {$title}."
        );

        return redirect()->route('admin.announcements.index')
            ->with('success', "Pengumuman '{$title}' berhasil dihapus.");
    }

    /**
     * Dismiss an announcement for the current authenticated login session.
     */
    public function dismiss(Request $request, Announcement $announcement): JsonResponse|RedirectResponse
    {
        $dismissed = $request->session()->get('dismissed_announcement_ids', []);
        if (!is_array($dismissed)) {
            $dismissed = [];
        }

        if (!in_array((int) $announcement->id, array_map('intval', $dismissed), true)) {
            $dismissed[] = (int) $announcement->id;
            $request->session()->put('dismissed_announcement_ids', $dismissed);
        }

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json(['ok' => true, 'dismissed_id' => $announcement->id]);
        }

        return back();
    }

    /**
     * Stream or download an announcement's uploaded image/file securely.
     */
    public function attachment(Request $request, Announcement $announcement): StreamedResponse
    {
        /** @var \App\Models\User $user */
        $user = $request->user();

        if (!$user->isAdmin()) {
            $canView = Announcement::query()
                ->where('id', $announcement->id)
                ->visibleToUser($user)
                ->exists();

            if (!$canView) {
                abort(403, 'Anda tidak berwenang mengakses lampiran pengumuman ini.');
            }
        }

        if (!$announcement->attachment_path || !Storage::disk('public')->exists($announcement->attachment_path)) {
            abort(404, 'Berkas pengumuman tidak ditemukan.');
        }

        $fileName = str_replace(['"', "\r", "\n"], '', $announcement->attachment_name ?: basename($announcement->attachment_path));
        $content = Storage::disk('public')->get($announcement->attachment_path);
        $mime = $announcement->attachment_mime ?: (Storage::disk('public')->mimeType($announcement->attachment_path) ?: 'application/octet-stream');
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return response($content, 200, [
            'Content-Type' => $mime,
            'Content-Length' => (string) strlen($content),
            'Content-Disposition' => $disposition . '; filename="' . $fileName . '"',
        ]);
    }

    protected function ensureAdmin(): void
    {
        if (!Auth::user()?->isAdmin()) {
            abort(403, 'Halaman ini khusus untuk Administrator.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function validateAnnouncement(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'content' => ['nullable', 'string', 'max:5000'],
            'attachment' => ['nullable', 'file', 'max:5120', 'mimes:jpg,jpeg,png,webp,gif,pdf,doc,docx'],
            'target_scope' => ['required', 'in:all,departments'],
            'department_ids' => ['required_if:target_scope,departments', 'nullable', 'array'],
            'department_ids.*' => ['integer', 'exists:departments,id'],
            'is_popup' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'start_date' => ['nullable', 'string', 'max:20'],
            'end_date' => ['nullable', 'string', 'max:20'],
        ], [
            'title.required' => 'Judul pengumuman wajib diisi.',
            'attachment.max' => 'Ukuran file/gambar pengumuman maksimal 5MB.',
            'attachment.mimes' => 'Format file pengumuman harus berupa JPG, PNG, WEBP, GIF, PDF, DOC, atau DOCX.',
            'department_ids.required_if' => 'Pilih minimal satu departemen tujuan apabila target adalah Departemen Tertentu.',
        ]);
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    protected function parseDateRange(Request $request): array
    {
        $startRaw = $request->input('start_date');
        $endRaw = $request->input('end_date');

        $startIso = is_scalar($startRaw) && trim((string) $startRaw) !== ''
            ? FormSubmission::normalizeDateIso((string) $startRaw)
            : null;
        $endIso = is_scalar($endRaw) && trim((string) $endRaw) !== ''
            ? FormSubmission::normalizeDateIso((string) $endRaw)
            : null;

        if ($startIso !== null && $endIso !== null && $endIso < $startIso) {
            abort(redirect()->back()->withInput()->with('error', 'Tanggal Selesai pengumuman tidak boleh lebih awal dari Tanggal Mulai.'));
        }

        return [$startIso, $endIso];
    }

    /**
     * @return array{path: ?string, name: ?string, mime: ?string}
     */
    protected function storeAttachmentIfUploaded(Request $request): array
    {
        if (!$request->hasFile('attachment')) {
            return ['path' => null, 'name' => null, 'mime' => null];
        }

        $file = $request->file('attachment');
        $path = $file->store('announcements/' . date('Ym'), 'public');

        return [
            'path' => $path,
            'name' => $file->getClientOriginalName(),
            'mime' => $file->getClientMimeType(),
        ];
    }
}
