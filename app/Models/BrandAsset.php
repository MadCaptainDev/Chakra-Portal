<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One file of a client's brand kit. The file itself lives in Google Drive. */
class BrandAsset extends Model
{
    /** Category key => the Drive sub-folder (and label) it lives in, in display order. */
    public const CATEGORIES = [
        'logo' => 'Logo',
        'wordmark' => 'Wordmark',
        'guidelines' => 'Brand guidelines',
        'fonts' => 'Fonts',
        'colours' => 'Colours',
        'other' => 'Other',
    ];

    protected $fillable = [
        'client_id', 'category', 'name', 'drive_file_id', 'drive_folder_id', 'mime_type', 'size',
        'web_view_link', 'thumb_path', 'uploaded_by_id', 'modified_at',
    ];

    protected $casts = ['modified_at' => 'datetime', 'size' => 'integer'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_id');
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime_type, 'image/');
    }

    /** "PDF", "PNG", "SVG"... for the file badge. */
    public function kind(): string
    {
        $ext = strtoupper(pathinfo($this->name, PATHINFO_EXTENSION));

        return $ext !== '' ? $ext : (str_contains((string) $this->mime_type, 'google-apps') ? 'Google' : 'File');
    }

    public function sizeLabel(): string
    {
        $b = (int) $this->size;

        return match (true) {
            $b <= 0 => '',
            $b < 1024 * 1024 => max(1, round($b / 1024)).' KB',
            default => round($b / 1024 / 1024, 1).' MB',
        };
    }
}
