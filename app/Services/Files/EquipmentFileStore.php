<?php

declare(strict_types=1);

namespace App\Services\Files;

use App\Jobs\GenerateEquipmentThumbnail;
use App\Models\Company;
use App\Models\Equipment;
use App\Models\EquipmentFile;
use App\Models\User;
use App\Services\SettingsResolver;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class EquipmentFileStore
{
    private const DEFAULT_TYPES = 'jpg,png,webp,gif,bmp,tiff,heic,heif,avif,pdf,txt,csv,doc,docx,xls,xlsx,ppt,pptx';

    public function __construct(
        private readonly VirusScanner $scanner,
        private readonly SettingsResolver $settings,
    ) {}

    public function store(Equipment $equipment, UploadedFile $upload, string $kind, ?User $actor): EquipmentFile
    {
        $original = $this->originalName($upload);

        if ($this->hidesAnotherExtension($original)) {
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

        $max = $this->settings->integer($this->companyOf($equipment), 'equipment.files.max_bytes');

        if (is_int($size) && $size > $max) {
            throw ValidationException::withMessages(['file' => 'That file is too large.']);
        }

        $limit = $this->settings->integer($this->companyOf($equipment), 'equipment.files.max_per_unit');
        $count = EquipmentFile::query()->where('equipment_id', $equipment->id)->count();

        if ($count >= $limit) {
            throw ValidationException::withMessages(['file' => 'This unit has reached its file limit.']);
        }

        $detected = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        $mime = $this->recognizedMime($path, is_string($detected) ? $detected : '');
        $extension = $this->extension($mime);

        if ($extension === null) {
            throw ValidationException::withMessages(['file' => 'Use a photo, or a PDF, Word, Excel, PowerPoint, or text file.']);
        }

        $this->scanner->scan($path);
        $bytes = $this->payload($path, $extension);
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
        $file->setAttribute('mime', $this->storedMime($extension));
        $file->setAttribute('size_bytes', strlen($bytes));
        $file->setAttribute('sha256', $hash);
        $file->setAttribute('uploaded_by', $actor?->getKey());

        if (in_array($extension, ['jpg', 'png', 'webp', 'gif', 'bmp', 'tiff', 'heic', 'heif', 'avif'], true)) {
            try {
                $image = @imagecreatefromstring($bytes);
            } catch (\Throwable) {
                $image = false;
            }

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

    /**
     * Store a private file using the same sniffing and re-encode rules as equipment files.
     * The caller owns the database row. Signatures are always re-encoded PNG.
     *
     * @return array{path: string, mime: string, size: int, sha256: string, original: string}
     */
    public function keep(UploadedFile $upload, string $directory, bool $pngOnly = false, ?int $maxBytes = null): array
    {
        $original = $this->originalName($upload);

        if ($this->hidesAnotherExtension($original)) {
            throw ValidationException::withMessages(['file' => 'Use a file name with a single extension, such as photo.jpg.']);
        }

        $path = $upload->getRealPath();

        if (! is_string($path) || ! is_file($path)) {
            throw ValidationException::withMessages(['file' => 'The file could not be read. Please try again.']);
        }

        $detected = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        $mime = $this->recognizedMime($path, is_string($detected) ? $detected : '');
        $extension = $pngOnly ? 'png' : $this->extension($mime);

        if ($extension === null || ($pngOnly && ! str_starts_with($mime, 'image/'))) {
            throw ValidationException::withMessages(['file' => $pngOnly ? 'A signature must be an image.' : 'Use a photo or a PDF, Word, Excel, PowerPoint, or text file.']);
        }

        $this->scanner->scan($path);
        $bytes = $pngOnly ? $this->imageBytes($path, 'png') : $this->payload($path, $extension);
        $limit = $maxBytes ?? $this->settings->integer(null, 'equipment.files.max_bytes');

        if (strlen($bytes) > $limit) {
            throw ValidationException::withMessages(['file' => 'That file is too large.']);
        }

        $stored = trim($directory, '/').'/'.Str::ulid().'.'.$extension;
        Storage::disk($this->diskName())->put($stored, $bytes);

        return [
            'path' => $stored,
            'mime' => $pngOnly ? 'image/png' : $this->storedMime($extension),
            'size' => strlen($bytes),
            'sha256' => hash('sha256', $bytes),
            'original' => $original,
        ];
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

        try {
            $image = @imagecreatefromstring($bytes);
        } catch (\Throwable) {
            return;
        }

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

    public function stream(EquipmentFile $file, bool $thumbnail, bool $download = false): StreamedResponse
    {
        if ($thumbnail && ! is_string($file->getAttribute('thumbnail_path'))) {
            $this->writeThumbnail($file);
        }

        $disk = Storage::disk($this->diskName());
        $path = $thumbnail ? $file->getAttribute('thumbnail_path') : $file->getAttribute('stored_path');
        $mime = $thumbnail ? 'image/jpeg' : (string) $file->getAttribute('mime');
        $name = $thumbnail ? 'thumbnail.jpg' : (string) $file->getAttribute('original_name');

        if ($thumbnail && (! is_string($path) || $path === '' || ! $disk->exists($path))) {
            $original = $file->getAttribute('stored_path');
            $originalMime = (string) $file->getAttribute('mime');

            if (is_string($original) && $original !== '' && $disk->exists($original) && $this->browserCanShow($originalMime)) {
                $path = $original;
                $mime = $originalMime;
                $name = (string) $file->getAttribute('original_name');
            }
        }

        if (! is_string($path) || $path === '' || ! $disk->exists($path)) {
            abort(404);
        }

        $safe = $this->safeFilename($name === '' ? 'file' : $name);

        return $disk->response($path, $safe, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
            'ETag' => '"'.(string) $file->getAttribute('sha256').'"',
        ], $download ? 'attachment' : 'inline');
    }

    public function purgeExpired(): int
    {
        $removed = 0;

        EquipmentFile::query()
            ->withoutGlobalScopes()
            ->onlyTrashed()
            ->orderBy('id')
            ->chunkById(100, function ($files) use (&$removed): void {
                foreach ($files as $file) {
                    $company = Company::query()->find($file->getAttribute('company_id'));
                    $days = $this->settings->integer($company instanceof Company ? $company : null, 'equipment.files.retention_days');
                    $deleted = $file->deleted_at;

                    if ($deleted === null || $deleted->greaterThan(now()->subDays($days))) {
                        continue;
                    }

                    $this->deletePhysical($file);
                    $removed++;
                }
            });

        return $removed;
    }

    private function companyOf(Equipment $equipment): ?Company
    {
        $company = Company::query()->find($equipment->getAttribute('company_id'));

        return $company instanceof Company ? $company : null;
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

    private function hidesAnotherExtension(string $name): bool
    {
        $parts = explode('.', $name);

        if (count($parts) < 3) {
            return false;
        }

        $blocked = [
            'php', 'phtml', 'phar', 'php3', 'php4', 'php5', 'php7', 'php8',
            'exe', 'js', 'mjs', 'html', 'htm', 'svg', 'shtml', 'cgi', 'pl', 'py',
            'asp', 'aspx', 'jsp', 'sh', 'bat', 'cmd', 'com', 'scr', 'dll', 'hta', 'jar',
        ];

        foreach (array_slice($parts, 1, -1) as $part) {
            if (in_array(strtolower(trim($part)), $blocked, true)) {
                return true;
            }
        }

        return false;
    }

    private function originalName(UploadedFile $upload): string
    {
        $name = basename(str_replace('\\', '/', $upload->getClientOriginalName()));
        $name = str_replace(["\0", "\r", "\n"], '', $name);

        return $name === '' ? 'file' : $name;
    }

    private function recognizedMime(string $path, string $mime): string
    {
        if (in_array($mime, ['application/zip', 'application/x-zip-compressed', 'application/octet-stream', ''], true)) {
            return $this->officeMime($path) ?? $this->sniffedMime($path) ?? $mime;
        }

        return $mime;
    }

    private function extension(string $mime): ?string
    {
        if ($mime === '' || $mime === 'image/svg+xml') {
            return null;
        }

        $map = [
            'image/jpeg' => 'jpg',
            'image/jpg' => 'jpg',
            'image/pjpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
            'image/bmp' => 'bmp',
            'image/x-ms-bmp' => 'bmp',
            'image/tiff' => 'tiff',
            'image/tif' => 'tiff',
            'image/heic' => 'heic',
            'image/heif' => 'heif',
            'image/heic-sequence' => 'heic',
            'image/heif-sequence' => 'heif',
            'image/avif' => 'avif',
            'application/pdf' => 'pdf',
            'text/plain' => 'txt',
            'text/csv' => 'csv',
            'application/csv' => 'csv',
            'text/comma-separated-values' => 'csv',
            'application/msword' => 'doc',
            'application/vnd.ms-excel' => 'xls',
            'application/vnd.ms-powerpoint' => 'ppt',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
        ];
        if (isset($map[$mime])) {
            if (str_starts_with($mime, 'image/')) {
                return $map[$mime];
            }

            return in_array($map[$mime], $this->allowedExtensions(), true) ? $map[$mime] : null;
        }

        if (! str_starts_with($mime, 'image/')) {
            return null;
        }

        $subtype = strtolower((string) preg_replace('/[^a-z0-9]/', '', substr($mime, 6)));

        if ($subtype === '' || in_array($subtype, ['svg', 'svgxml', 'html', 'xml', 'javascript', 'js'], true)) {
            return $subtype === '' ? 'img' : null;
        }

        return substr($subtype, 0, 8);
    }

    /**
     * @return list<string>
     */
    private function allowedExtensions(): array
    {
        $stored = $this->settings->text(null, 'equipment.files.allowed');
        $types = array_filter(array_map('trim', explode(',', $stored.','.self::DEFAULT_TYPES)));

        return array_values(array_unique($types));
    }

    private function storedMime(string $extension): string
    {
        return match ($extension) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            'bmp' => 'image/bmp',
            'tiff' => 'image/tiff',
            'heic' => 'image/heic',
            'heif' => 'image/heif',
            'avif' => 'image/avif',
            'pdf' => 'application/pdf',
            'txt' => 'text/plain',
            'csv' => 'text/csv',
            'doc' => 'application/msword',
            'xls' => 'application/vnd.ms-excel',
            'ppt' => 'application/vnd.ms-powerpoint',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            default => 'image/'.$extension,
        };
    }

    private function payload(string $path, string $extension): string
    {
        return match ($extension) {
            'pdf' => $this->pdfBytes($path),
            'txt', 'csv' => $this->textBytes($path),
            'doc', 'xls', 'ppt' => $this->oleBytes($path),
            'docx' => $this->officeBytes($path, 'word/document.xml'),
            'xlsx' => $this->officeBytes($path, 'xl/workbook.xml'),
            'pptx' => $this->officeBytes($path, 'ppt/presentation.xml'),
            'jpg', 'png', 'webp', 'gif', 'bmp' => $this->imageBytes($path, $extension),
            default => $this->imageOriginal($path),
        };
    }

    private function officeMime(string $path): ?string
    {
        if (! class_exists(\ZipArchive::class)) {
            return null;
        }

        $zip = new \ZipArchive;

        if ($zip->open($path) !== true) {
            return null;
        }

        $mime = match (true) {
            $zip->locateName('word/document.xml') !== false => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            $zip->locateName('xl/workbook.xml') !== false => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $zip->locateName('ppt/presentation.xml') !== false => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            default => null,
        };
        $zip->close();

        return $mime;
    }

    private function sniffedMime(string $path): ?string
    {
        $handle = fopen($path, 'rb');
        $head = is_resource($handle) ? fread($handle, 32) : false;

        if (is_resource($handle)) {
            fclose($handle);
        }

        if (! is_string($head) || strlen($head) < 12) {
            return null;
        }

        if (str_starts_with($head, '%PDF')) {
            return 'application/pdf';
        }

        if (str_starts_with($head, 'GIF87a') || str_starts_with($head, 'GIF89a')) {
            return 'image/gif';
        }

        if (str_starts_with($head, "\xFF\xD8\xFF")) {
            return 'image/jpeg';
        }

        if (str_starts_with($head, "\x89PNG")) {
            return 'image/png';
        }

        if (substr($head, 0, 4) === 'RIFF' && substr($head, 8, 4) === 'WEBP') {
            return 'image/webp';
        }

        if (str_starts_with($head, "II*\x00") || str_starts_with($head, "MM\x00*")) {
            return 'image/tiff';
        }

        if (substr($head, 4, 4) !== 'ftyp') {
            return null;
        }

        $brand = substr($head, 8, 4);

        if (in_array($brand, ['avif', 'avis'], true)) {
            return 'image/avif';
        }

        if (in_array($brand, ['heic', 'heix', 'hevc', 'hevx', 'heim', 'heis', 'mif1', 'msf1'], true)) {
            return 'image/heic';
        }

        return null;
    }

    private function textBytes(string $path): string
    {
        $bytes = file_get_contents($path);

        if (! is_string($bytes) || $bytes === '' || str_contains($bytes, "\0") || str_contains($bytes, '<?')) {
            throw ValidationException::withMessages(['file' => 'That text file could not be read.']);
        }

        return $bytes;
    }

    private function oleBytes(string $path): string
    {
        $bytes = file_get_contents($path);

        if (! is_string($bytes) || ! str_starts_with($bytes, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1")) {
            throw ValidationException::withMessages(['file' => 'That document could not be read.']);
        }

        return $bytes;
    }

    private function officeBytes(string $path, string $marker): string
    {
        $mime = $this->officeMime($path);
        $bytes = file_get_contents($path);

        if ($mime === null || ! is_string($bytes) || $bytes === '') {
            throw ValidationException::withMessages(['file' => 'That document could not be read.']);
        }

        if (
            ($marker === 'word/document.xml' && ! str_contains($mime, 'wordprocessingml'))
            || ($marker === 'xl/workbook.xml' && ! str_contains($mime, 'spreadsheetml'))
            || ($marker === 'ppt/presentation.xml' && ! str_contains($mime, 'presentationml'))
        ) {
            throw ValidationException::withMessages(['file' => 'That document could not be read.']);
        }

        return $bytes;
    }

    private function imageOriginal(string $path): string
    {
        $bytes = file_get_contents($path);
        $trimmed = is_string($bytes) ? ltrim($bytes) : '';

        if (! is_string($bytes) || $bytes === '' || str_starts_with($trimmed, '<') || str_starts_with($bytes, '<?')) {
            throw ValidationException::withMessages(['file' => 'That image could not be saved. Please try a JPG or PNG.']);
        }

        return $bytes;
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
            'gif' => imagegif($image),
            'bmp' => function_exists('imagebmp') && imagebmp($image),
            default => imagejpeg($image, null, 90),
        };
        $bytes = ob_get_clean();
        imagedestroy($image);

        if ($ok !== true || ! is_string($bytes) || $bytes === '') {
            throw ValidationException::withMessages(['file' => 'That image could not be saved. Please try a JPG or PNG.']);
        }

        return $bytes;
    }

    private function browserCanShow(string $mime): bool
    {
        return in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/bmp'], true);
    }

    private function safeFilename(string $name): string
    {
        $clean = preg_replace('/[^A-Za-z0-9._-]+/', '-', $name) ?? 'file';

        return trim($clean, '-') === '' ? 'file' : trim($clean, '-');
    }
}
