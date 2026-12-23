<?php

namespace App\Services;

use App\Models\CompanyBrand;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class CompanyBrandService
{
    public const DEFAULT_NAME = 'Structura Concept';

    public const FALLBACK_LOGO = 'images/SC_logo_crna_slova.png';

    private ?bool $tableExists = null;

    private bool $loaded = false;

    private ?CompanyBrand $brand = null;

    public function displayName(): string
    {
        $name = trim((string) ($this->current()?->display_name ?? ''));

        return $name !== '' ? $name : self::DEFAULT_NAME;
    }

    public function logoUrl(): string
    {
        $path = $this->current()?->logo_path;
        if (is_string($path) && $this->isManagedLogo($path) && is_file(public_path($path))) {
            return asset($path);
        }

        return asset(self::FALLBACK_LOGO);
    }

    /**
     * Local file used on exported documents. Custom logo, then the default mark.
     */
    public function logoAbsolutePath(): string
    {
        $managed = $this->current()?->logo_path;
        if (is_string($managed) && $this->isManagedLogo($managed) && is_file(public_path($managed))) {
            return public_path($managed);
        }

        foreach ([self::FALLBACK_LOGO, 'images/SC_logo_dva_reda.jpg'] as $relative) {
            $full = public_path($relative);
            if (is_file($full)) {
                return $full;
            }
        }

        return public_path(self::FALLBACK_LOGO);
    }

    public function hasCustomLogo(): bool
    {
        $path = $this->current()?->logo_path;

        return is_string($path) && $this->isManagedLogo($path) && is_file(public_path($path));
    }

    public function current(): ?CompanyBrand
    {
        if ($this->loaded) {
            return $this->brand;
        }

        $this->loaded = true;
        if (! $this->tableExists()) {
            return $this->brand = null;
        }

        return $this->brand = CompanyBrand::query()->orderBy('id')->first();
    }

    public function save(string $displayName, ?UploadedFile $logo = null): CompanyBrand
    {
        $brand = $this->current() ?? new CompanyBrand();
        $brand->display_name = $displayName;

        if ($logo !== null) {
            $this->deleteLogoFile($brand->logo_path);
            $brand->logo_path = $this->storeLogo($logo);
        }

        $brand->save();
        $this->flush();

        return $brand;
    }

    public function clearLogo(): void
    {
        $brand = $this->current();
        if ($brand === null) {
            return;
        }

        $this->deleteLogoFile($brand->logo_path);
        $brand->logo_path = null;
        $brand->save();
        $this->flush();
    }

    public function flush(): void
    {
        $this->loaded = false;
        $this->brand = null;
    }

    private function tableExists(): bool
    {
        if ($this->tableExists !== null) {
            return $this->tableExists;
        }

        try {
            return $this->tableExists = Schema::hasTable('company_brands');
        } catch (\Throwable) {
            return $this->tableExists = false;
        }
    }

    private function storeLogo(UploadedFile $file): string
    {
        $directory = public_path('branding');
        File::ensureDirectoryExists($directory);

        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'png');
        if (! in_array($extension, ['png', 'jpg', 'jpeg', 'webp'], true)) {
            $extension = 'png';
        }

        $filename = 'logo-'.Str::uuid().'.'.$extension;
        $file->move($directory, $filename);

        return 'branding/'.$filename;
    }

    private function deleteLogoFile(?string $path): void
    {
        if (! $this->isManagedLogo($path)) {
            return;
        }

        $full = public_path($path);
        if (is_file($full)) {
            File::delete($full);
        }
    }

    private function isManagedLogo(?string $path): bool
    {
        return is_string($path)
            && $path !== ''
            && ! str_contains($path, '..')
            && str_starts_with($path, 'branding/');
    }
}
