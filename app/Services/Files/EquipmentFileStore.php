<?php

declare(strict_types=1);

namespace App\Services\Files;

use App\Jobs\GenerateEquipmentThumbnail;
use App\Models\Company;
use App\Models\Equipment;
use App\Models\EquipmentFile;
use App\Models\PlatformSetting;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class EquipmentFileStore
{
    public function __construct(private readonly VirusScanner $scanner) {}

    public function store(Equipment $equipment, UploadedFile $upload, string $kind, ?User $actor): EquipmentFile
    {
        $original = $this->originalName($upload);

        if (substr_count($original, '.') > 1) {
            throw ValidationException::withMessages(['file' => 'Use a file name with a single extension, such as photo.jpg.']);
        }

        $path = $upload->getRealPath();

        if (! is_string($path) || ! is_file($path)) {
            throw ValidationException::withMessages(['file' => 'The file could not be read. Please try again.']);
        }

        $size = filesize($path);

        if ($size === 0) {
            throw ValidationException::withMessages(['file' => 'The file is empty.']);
        }

        $max = (int) PlatformSetting::get('equipment.files.max_bytes', '10485760');

        if (is_int($size) && $size > $max) {
            throw ValidationException::withMessages(['file' => 'That file is too large.']);
        }

        $limit = (int) PlatformSetting::get('equipment.files.max_per_unit', '20');
        $count = EquipmentFile::query()->where('equipment_id', $equipment->id)->count();

        if ($count >= $limit) {
            throw ValidationException::withMessages(['file' => 'This unit has reached its file limit.']);
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        $extension = $this->extension(is_string($mime) ? $mime : '');

        if ($extension === null) {
            throw ValidationException::withMessages(['file' => 'Use a JPG, PNG, WEBP, or PDF file.']);
        }

        $this->scanner->scan($path);
        $bytes = $extension === 'pdf' ? $this->pdfBytes($path) : $this->imageBytes($path, $extension);
        $hash = hash('sha256', $bytes);
        $company = Company::query()->find($equipment->getAttributes()['company_id'] ?? null);
        $companyUlid = $company instanceof Company ? $company->ulid : 'company';
        $stored = 'companies/'.$companyUlid.'/equipment/'.$equipment->ulid.'/'.Str::ulid().'.'.$extension;
        Storage::disk($this->diskName())->put($stored, $bytes);

        $file = new EquipmentFile([
            'kind' => $kind,
            'original_name' => $original,
        ]);
        $file->equipment_id = $equipment->id;
        $file->setAttribute('stored_path', $stored);
        $file->setAttribute('mime', match ($extension) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            'pdf' => 'application/pdf',
            default => 'image/jpeg',
        });
        $file->setAttribute('size_bytes', strlen($bytes));
        $file->setAttribute('sha256', $hash);
        $file->setAttribute('uploaded_by', $actor?->getKey());

        if ($extension !== 'pdf') {
            $image = imagecreatefromstring($bytes);

            if ($image !== false) {
                $file->setAttribute('width', imagesx($image));
                $file->setAttribute('height', imagesy($image));
                imagedestroy($image);
            }
        }

        $file->save();
        GenerateEquipmentThumbnail::dispatch($file->id);

        return $file;
    }

    public function writeThumbnail(EquipmentFile $file): void
    {
        $mime = (string) $file->getAttribute('mime');

        if (! str_starts_with($mime, 'image/')) {
            return;
        }

        $disk = Storage::disk($this->diskName());
        $stored = (string) $file->getAttribute('stored_path');

        if ($stored === '' || ! $disk->exists($stored)) {
            return;
        }

        $bytes = $disk->get($stored);

        if (! is_string($bytes) || $bytes === '') {
            return;
        }

        $image = imagecreatefromstring($bytes);

        if ($image === false) {
            return;
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $target = 320;
        $scale = min(1, $target / max($width, 1));
        $thumb = imagecreatetruecolor(max(1, (int) ($width * $scale)), max(1, (int) ($height * $scale)));

        if ($thumb === false) {
            imagedestroy($image);

            return;
        }

        imagecopyresampled($thumb, $image, 0, 0, 0, 0, imagesx($thumb), imagesy($thumb), $width, $height);
        ob_start();
        imagejpeg($thumb, null, 80);
        $encoded = ob_get_clean();
        imagedestroy($image);
        imagedestroy($thumb);

        if (! is_string($encoded) || $encoded === '') {
            return;
        }

        $path = 'companies/thumbs/'.Str::ulid().'.jpg';
        $disk->put($path, $encoded);
        $file->setAttribute('thumbnail_path', $path);
        $file->save();
    }

    public function stream(EquipmentFile $file, bool $thumbnail): StreamedResponse
    {
        $column = $thumbnail ? 'thumbnail_path' : 'stored_path';
        $path = $file->getAttribute($column);

        if (! is_string($path) || $path === '' || ! Storage::disk($this->diskName())->exists($path)) {
            abort(404);
        }

        $mime = $thumbnail ? 'image/jpeg' : (string) $file->getAttribute('mime');
        $name = $thumbnail ? 'thumbnail.jpg' : (string) $file->getAttribute('original_name');
        $hash = (string) $file->getAttribute('sha256');

        return Storage::disk($this->diskName())->response($path, $name, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="'.$this->safeFilename($name).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
            'ETag' => '"'.$hash.'"',
        ]);
    }

    public function purgeExpired(): int
    {
        $days = (int) PlatformSetting::get('equipment.files.retention_days', '30');
        $removed = 0;

        EquipmentFile::query()
            ->withoutGlobalScopes()
            ->onlyTrashed()
            ->where('deleted_at', '<', now()->subDays($days))
            ->orderBy('id')
            ->chunkById(100, function ($files) use (&$removed): void {
                foreach ($files as $file) {
                    $this->deletePhysical($file);
                    $removed++;
                }
            });

        return $removed;
    }

    public function diskName(): string
    {
        $name = config('unitledger.equipment_disk');

        if ($name === 'public' || ! is_string($name) || $name === '') {
            return 'local';
        }

        return $name;
    }

    private function deletePhysical(EquipmentFile $file): void
    {
        $disk = Storage::disk($this->diskName());

        foreach (['stored_path', 'thumbnail_path'] as $column) {
            $path = $file->getAttribute($column);

            if (is_string($path) && $path !== '' && $disk->exists($path)) {
                $disk->delete($path);
            }
        }
    }

    private function originalName(UploadedFile $upload): string
    {
        $name = basename(str_replace('\\', '/', $upload->getClientOriginalName()));
        $name = str_replace(["\0", "\r", "\n"], '', $name);

        return $name === '' ? 'file' : $name;
    }

    private function extension(string $mime): ?string
    {
        $allowed = array_filter(array_map('trim', explode(',', (string) PlatformSetting::get('equipment.files.allowed', 'jpg,png,webp,pdf'))));
        $map = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'application/pdf' => 'pdf',
        ];
        $extension = $map[$mime] ?? null;

        if ($extension === null || ! in_array($extension, $allowed, true)) {
            return null;
        }

        return $extension;
    }

    private function pdfBytes(string $path): string
    {
        $bytes = file_get_contents($path);

        if (! is_string($bytes) || ! str_starts_with($bytes, '%PDF')) {
            throw ValidationException::withMessages(['file' => 'That PDF could not be read.']);
        }

        return $bytes;
    }

    private function imageBytes(string $path, string $extension): string
    {
        $raw = file_get_contents($path);

        try {
            $image = is_string($raw) ? @imagecreatefromstring($raw) : false;
        } catch (\Throwable) {
            $image = false;
        }

        if ($image === false) {
            throw ValidationException::withMessages(['file' => 'That image is damaged. Please upload it again.']);
        }

        ob_start();
        $ok = match ($extension) {
            'png' => imagepng($image),
            'webp' => function_exists('imagewebp') && imagewebp($image),
            default => imagejpeg($image, null, 90),
        };
        $bytes = ob_get_clean();
        imagedestroy($image);

        if ($ok !== true || ! is_string($bytes) || $bytes === '') {
            throw ValidationException::withMessages(['file' => 'That image could not be saved. Please try a JPG or PNG.']);
        }

        return $bytes;
    }

    private function safeFilename(string $name): string
    {
        $clean = preg_replace('/[^A-Za-z0-9._-]+/', '-', $name) ?? 'file';

        return trim($clean, '-') === '' ? 'file' : trim($clean, '-');
    }
}
