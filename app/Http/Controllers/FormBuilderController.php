<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\FormField;
use App\Models\FormType;
use App\Models\PdfTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class FormBuilderController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->query('search');
        $query = FormType::withCount(['fields', 'submissions']);

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('form_identifier', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%");
            });
        }

        $formTypes = $query->orderByDesc('is_active')->orderBy('name')->paginate(12)->withQueryString();

        return view('admin.form-builder.index', compact('formTypes', 'search'));
    }

    public function create(): View
    {
        return view('admin.form-builder.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', 'unique:form_types,code'],
            'form_identifier' => ['nullable', 'string', 'max:100'],
            'name' => ['required', 'string', 'max:150'],
            'category' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
            'document_number_prefix' => ['required', 'string', 'max:50'],
        ]);

        $code = strtoupper(trim($validated['code']));
        $formIdentifier = !empty($validated['form_identifier'])
            ? strtoupper(trim($validated['form_identifier']))
            : "FORM-{$code}-HC-001";

        $formType = FormType::create([
            ...$validated,
            'code' => $code,
            'form_identifier' => $formIdentifier,
            'document_number_prefix' => strtoupper(trim($validated['document_number_prefix'])),
            'version' => 1,
            'is_active' => true,
            'created_by' => Auth::id(),
        ]);

        // Create default PDF template
        PdfTemplate::create([
            'form_type_id' => $formType->id,
            'paper_size' => 'A4',
            'orientation' => 'portrait',
            'show_company_header' => true,
            'show_approval_signatures' => true,
            'footer_text' => "PT Sarana Logistik Indonesia - Dokumen Resmi {$formType->name}",
        ]);

        AuditLog::log(
            action: 'CREATE_FORM_TYPE',
            notes: "Membuat master formulir baru: {$formType->name} ({$formType->code} / {$formType->form_identifier}).",
            auditable: $formType
        );

        return redirect()->route('admin.forms.builder', $formType->id)
            ->with('success', "Formulir '{$formType->name}' berhasil dibuat. Silakan tambahkan field formulir.");
    }

    public function builder(FormType $formType): View
    {
        $formType->load(['fields' => function ($q) {
            $q->orderBy('order_index');
        }, 'workflow.steps', 'pdfTemplate']);

        return view('admin.form-builder.builder', compact('formType'));
    }

    public function update(Request $request, FormType $formType): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'form_identifier' => ['nullable', 'string', 'max:100'],
            'category' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
            'document_number_prefix' => ['required', 'string', 'max:50'],
            'is_active' => ['boolean'],
        ]);

        $formType->update([
            ...$validated,
            'form_identifier' => !empty($validated['form_identifier']) ? strtoupper(trim($validated['form_identifier'])) : $formType->form_identifier,
            'document_number_prefix' => strtoupper(trim($validated['document_number_prefix'])),
            'is_active' => $request->boolean('is_active', true),
        ]);

        AuditLog::log(
            action: 'UPDATE_FORM_TYPE',
            notes: "Memperbarui konfigurasi master formulir {$formType->name}.",
            auditable: $formType
        );

        return back()->with('success', 'Konfigurasi formulir berhasil diperbarui.');
    }

    public function toggleStatus(FormType $formType): RedirectResponse
    {
        $formType->is_active = !$formType->is_active;
        $formType->save();

        $statusLabel = $formType->is_active ? 'diaktifkan' : 'dinonaktifkan';

        AuditLog::log(
            action: 'TOGGLE_FORM_TYPE_STATUS',
            notes: "Mengubah status formulir {$formType->name} ({$formType->code}) menjadi {$statusLabel}.",
            auditable: $formType
        );

        return back()->with('success', "Formulir '{$formType->name}' berhasil {$statusLabel}.");
    }

    public function destroy(FormType $formType): RedirectResponse
    {
        $name = $formType->name;
        $code = $formType->code;

        DB::transaction(function () use ($formType) {
            // Remove physical attachment files if any submissions existed
            $formType->load('submissions.attachments');
            foreach ($formType->submissions as $sub) {
                foreach ($sub->attachments as $att) {
                    if ($att->file_path && Storage::disk('public')->exists($att->file_path)) {
                        Storage::disk('public')->delete($att->file_path);
                    }
                }
            }

            $formType->delete();
        });

        AuditLog::log(
            action: 'DELETE_FORM_TYPE',
            notes: "Menghapus permanen jenis formulir '{$name}' ({$code}) beserta konfigurasi terkait dari Master Formulir."
        );

        return redirect()->route('admin.forms.index')
            ->with('success', "Formulir '{$name}' berhasil dihapus permanen.");
    }

    public function storeField(Request $request, FormType $formType): RedirectResponse
    {
        $validated = $request->validate([
            'label' => ['required', 'string', 'max:150'],
            'name' => ['nullable', 'string', 'max:50'],
            'type' => ['required', 'string'],
            'placeholder' => ['nullable', 'string', 'max:255'],
            'default_value' => ['nullable', 'string'],
            'is_required' => ['nullable', 'boolean'],
            'column_width' => ['required', 'string'],
            'section_name' => ['nullable', 'string', 'max:100'],
            'raw_options' => ['nullable', 'string'],
            'help_text' => ['nullable', 'string'],
            'scope_division' => ['nullable', 'boolean'],
            'repeater_columns_raw' => ['nullable', 'string'],
        ]);

        $fieldName = !empty($validated['name']) 
            ? Str::slug($validated['name'], '_')
            : Str::slug($validated['label'], '_');

        // Check duplicate field name in same form
        if ($formType->fields()->where('name', $fieldName)->exists()) {
            $fieldName = $fieldName . '_' . uniqid();
        }

        // Parse options (lines of "Label:Value" or "Value")
        $options = null;
        if (!empty($validated['raw_options'])) {
            $options = [];
            $lines = explode("\n", str_replace("\r", "", $validated['raw_options']));
            foreach ($lines as $line) {
                $line = trim($line);
                if (empty($line)) continue;
                if (str_contains($line, ':')) {
                    [$lbl, $val] = explode(':', $line, 2);
                    $options[] = ['label' => trim($lbl), 'value' => trim($val)];
                } else {
                    $options[] = ['label' => $line, 'value' => Str::slug($line, '_')];
                }
            }
        }

        // Parse repeater columns
        $repeaterColumns = null;
        if (!empty($validated['repeater_columns_raw'])) {
            $repeaterColumns = [];
            $lines = explode("\n", str_replace("\r", "", $validated['repeater_columns_raw']));
            foreach ($lines as $line) {
                $line = trim($line);
                if (empty($line)) continue;
                $parts = explode('|', $line);
                $colName = trim($parts[0]);
                $colLabel = isset($parts[1]) ? trim($parts[1]) : ucfirst(str_replace('_', ' ', $colName));
                $colType = isset($parts[2]) ? trim($parts[2]) : 'text';
                $repeaterColumns[] = [
                    'name' => Str::slug($colName, '_'),
                    'label' => $colLabel,
                    'type' => $colType,
                ];
            }
        }

        $maxOrder = $formType->fields()->max('order_index') ?? 0;

        $field = FormField::create([
            'form_type_id' => $formType->id,
            'label' => $validated['label'],
            'name' => $fieldName,
            'type' => $validated['type'],
            'placeholder' => $validated['placeholder'] ?? null,
            'default_value' => $validated['default_value'] ?? null,
            'is_required' => $request->boolean('is_required'),
            'column_width' => $validated['column_width'],
            'section_name' => ($validated['section_name'] ?? null) ?: null,
            'order_index' => $maxOrder + 1,
            'is_visible' => true,
            'options' => $options,
            'repeater_columns' => $repeaterColumns,
            'help_text' => $validated['help_text'] ?? null,
            'scope_division' => $request->boolean('scope_division'),
        ]);

        AuditLog::log(
            action: 'ADD_FORM_FIELD',
            notes: "Menambahkan field '{$field->label}' ({$field->type}) pada formulir {$formType->name}.",
            auditable: $formType
        );

        return back()->with('success', "Field '{$field->label}' berhasil ditambahkan ke formulir.");
    }

    public function updateField(Request $request, FormField $field): RedirectResponse
    {
        $validated = $request->validate([
            'label' => ['required', 'string', 'max:150'],
            'placeholder' => ['nullable', 'string', 'max:255'],
            'default_value' => ['nullable', 'string'],
            'is_required' => ['nullable', 'boolean'],
            'column_width' => ['required', 'string'],
            'section_name' => ['nullable', 'string', 'max:100'],
            'raw_options' => ['nullable', 'string'],
            'help_text' => ['nullable', 'string'],
            'scope_division' => ['nullable', 'boolean'],
        ]);

        $options = null;
        if (!empty($validated['raw_options'])) {
            $options = [];
            $lines = explode("\n", str_replace("\r", "", $validated['raw_options']));
            foreach ($lines as $line) {
                $line = trim($line);
                if (empty($line)) continue;
                if (str_contains($line, ':')) {
                    [$lbl, $val] = explode(':', $line, 2);
                    $options[] = ['label' => trim($lbl), 'value' => trim($val)];
                } else {
                    $options[] = ['label' => $line, 'value' => Str::slug($line, '_')];
                }
            }
        }

        $field->update([
            'label' => $validated['label'],
            'placeholder' => $validated['placeholder'] ?? null,
            'default_value' => $validated['default_value'] ?? null,
            'is_required' => $request->boolean('is_required'),
            'column_width' => $validated['column_width'],
            'section_name' => ($validated['section_name'] ?? null) ?: null,
            'options' => $options ?? $field->options,
            'help_text' => $validated['help_text'] ?? null,
            'scope_division' => $request->boolean('scope_division'),
        ]);

        return back()->with('success', "Field '{$field->label}' berhasil diperbarui.");
    }

    public function deleteField(FormField $field): RedirectResponse
    {
        $formType = $field->formType;
        $label = $field->label;
        $field->delete();

        AuditLog::log(
            action: 'DELETE_FORM_FIELD',
            notes: "Menghapus field '{$label}' dari formulir {$formType->name}.",
            auditable: $formType
        );

        return back()->with('success', "Field '{$label}' berhasil dihapus.");
    }

    public function reorder(Request $request, FormType $formType): JsonResponse
    {
        $order = $request->input('order', []); // array of field_ids
        foreach ($order as $index => $fieldId) {
            FormField::where('id', $fieldId)
                ->where('form_type_id', $formType->id)
                ->update(['order_index' => $index + 1]);
        }

        return response()->json(['success' => true]);
    }

    public function preview(FormType $formType): View
    {
        $user = Auth::user();
        $fields = $formType->fields()->where('is_visible', true)->orderBy('order_index')->get();

        return view('admin.form-builder.preview', compact('formType', 'fields', 'user'));
    }
}
