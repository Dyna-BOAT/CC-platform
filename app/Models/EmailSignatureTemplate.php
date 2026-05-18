<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class EmailSignatureTemplate extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'header_image',
        'footer_image',
        'body_title',
        'body_html',
        'company_name',
        'company_address',
        'company_website',
        'learn_more_text',
        'learn_more_url',
        'is_active',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function editor()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Aktivan sablon (ako postoji).
     */
    public static function active(): ?self
    {
        return static::where('is_active', true)->orderByDesc('updated_at')->first();
    }

    /**
     * Apsolutni javni URL header slike (za upotrebu u mejlu).
     */
    public function headerImageUrl(): ?string
    {
        return $this->publicUrl($this->header_image);
    }

    /**
     * Apsolutni javni URL footer slike (za upotrebu u mejlu).
     */
    public function footerImageUrl(): ?string
    {
        return $this->publicUrl($this->footer_image);
    }

    private function publicUrl(?string $path): ?string
    {
        if (!$path) {
            return null;
        }
        try {
            $url = Storage::disk('public')->url($path);
            // ako je relativni URL ("/storage/..."), pretvori u apsolutni za mejl klijente
            if ($url && str_starts_with($url, '/')) {
                $url = rtrim(config('app.url', ''), '/') . $url;
            }
            return $url;
        } catch (\Throwable $e) {
            return null;
        }
    }
}
