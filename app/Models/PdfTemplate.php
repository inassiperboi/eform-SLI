<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PdfTemplate extends Model
{
    use HasFactory;

    protected $fillable = [
        'form_type_id',
        'paper_size',
        'orientation',
        'margin_top',
        'margin_bottom',
        'margin_left',
        'margin_right',
        'header_image_path',
        'logo_image_path',
        'footer_text',
        'show_company_header',
        'show_approval_signatures',
        'show_qr_code',
        'custom_html',
        'custom_css',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'margin_top' => 'integer',
            'margin_bottom' => 'integer',
            'margin_left' => 'integer',
            'margin_right' => 'integer',
            'show_company_header' => 'boolean',
            'show_approval_signatures' => 'boolean',
            'show_qr_code' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function formType(): BelongsTo
    {
        return $this->belongsTo(FormType::class);
    }
}
