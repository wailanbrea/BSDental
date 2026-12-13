<?php

namespace App\Platform\Security\Uploads;

use App\Platform\Tenancy\Models\Tenant;
use App\Platform\Tenancy\Storage\TenantStorageManager;
use App\Platform\Tenancy\TenantContext;
use finfo;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use InvalidArgumentException;

class SecureUploadService
{
    /**
     * Whitelist of allowed MIME types and their trusted file extensions.
     *
     * @var array<string, list<string>>
     */
    protected const ALLOWED_MIME_TYPES = [
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png' => ['png'],
        'image/webp' => ['webp'],
        'application/pdf' => ['pdf'],
        'application/dicom' => ['dcm'],
        'application/octet-stream' => ['dcm'],
    ];

    /**
     * Default maximum file size: 15 MB (15 * 1024 * 1024 bytes).
     */
    protected const DEFAULT_MAX_SIZE_BYTES = 15728640;

    protected const CLINICAL_IMAGE_MAX_DIM = 1920;

    protected const PROFILE_PHOTO_MAX_DIM = 640;

    protected const THUMBNAIL_MAX_DIM = 420;

    public function __construct(
        protected TenantContext $tenantContext,
        protected TenantStorageManager $storageManager
    ) {}

    /**
     * Validate, optimize images (EXIF orient + resize + WebP + thumbnail),
     * randomize filename and securely store an uploaded file.
     *
     * @param  string  $category  (e.g., 'radiography', 'photo', 'document', 'profile_photo')
     * @return array{
     *     stored_path: string,
     *     filename: string,
     *     mime_type: string,
     *     size_bytes: int,
     *     original_name: string,
     *     metadata: array<string, mixed>
     * }
     */
    public function store(
        UploadedFile $file,
        string $category = 'documents',
        ?int $maxSizeBytes = null,
        ?Tenant $tenant = null
    ): array {
        $resolvedTenant = $tenant ?? $this->tenantContext->requireCurrent();
        $limit = $maxSizeBytes ?? self::DEFAULT_MAX_SIZE_BYTES;

        // 1. Verify basic upload integrity
        if (! $file->isValid()) {
            throw new InvalidArgumentException('El archivo subido no es válido o está corrupto.');
        }

        // 2. Validate max size
        $originalSize = (int) $file->getSize();
        if ($originalSize > $limit) {
            $mb = round($limit / (1024 * 1024), 2);
            throw new InvalidArgumentException("El archivo excede el tamaño máximo permitido de {$mb} MB.");
        }

        // 3. Inspect real MIME type via magic bytes
        $realPath = $file->getRealPath();
        if ($realPath === false) {
            throw new InvalidArgumentException('No se pudo leer el contenido del archivo.');
        }
        $realMime = $this->detectRealMimeType($realPath);

        if (! array_key_exists($realMime, self::ALLOWED_MIME_TYPES)) {
            throw new InvalidArgumentException("Tipo de archivo no permitido: {$realMime}.");
        }

        $uuid = Str::uuid()->toString();
        $disk = config('filesystems.patient_files');
        if (! in_array($disk, ['local', 'r2'], true)) {
            throw new InvalidArgumentException('Almacenamiento clínico no válido.');
        }
        $metadata = [
            'disk' => $disk,
            'original_size_bytes' => $originalSize,
            'optimized' => false,
        ];

        // 4. Optimize raster images (EXIF orientation + max dimension + WebP + thumbnail)
        if ($this->isOptimizableImage($realMime)) {
            $maxDim = $category === 'profile_photo'
                ? self::PROFILE_PHOTO_MAX_DIM
                : self::CLINICAL_IMAGE_MAX_DIM;
            $quality = $category === 'profile_photo' ? 80 : 82;

            $optimized = $this->optimizeImage($realPath, $realMime, $maxDim, $quality);

            if ($optimized !== null) {
                $safeFilename = $uuid.'.'.$optimized['extension'];
                $relativePath = "uploads/{$category}/{$safeFilename}";
                $this->write($relativePath, $optimized['bytes'], $resolvedTenant, $disk);

                $metadata = [
                    'disk' => $disk,
                    'original_size_bytes' => $originalSize,
                    'optimized' => true,
                    'width' => $optimized['width'],
                    'height' => $optimized['height'],
                ];

                if ($optimized['thumbnail_bytes'] !== null && $category !== 'profile_photo') {
                    $thumbRelative = "uploads/{$category}/thumbs/{$uuid}.{$optimized['extension']}";
                    $this->write($thumbRelative, $optimized['thumbnail_bytes'], $resolvedTenant, $disk);
                    $metadata['thumbnail_path'] = $this->storageManager->path($thumbRelative, $resolvedTenant);
                }

                return [
                    'stored_path' => $this->storageManager->path($relativePath, $resolvedTenant),
                    'filename' => $safeFilename,
                    'mime_type' => $optimized['mime_type'],
                    'size_bytes' => strlen($optimized['bytes']),
                    'original_name' => $file->getClientOriginalName(),
                    'metadata' => $metadata,
                ];
            }
        }

        // 5. Fallback / non-image path: resolve safe extension and store raw bytes
        $allowedExtensions = self::ALLOWED_MIME_TYPES[$realMime];
        $clientExtension = strtolower($file->getClientOriginalExtension());
        $safeExtension = in_array($clientExtension, $allowedExtensions, true)
            ? $clientExtension
            : $allowedExtensions[0];

        $safeFilename = $uuid.'.'.$safeExtension;
        $relativePath = "uploads/{$category}/{$safeFilename}";

        $fileContents = file_get_contents($realPath);
        if ($fileContents === false) {
            throw new InvalidArgumentException('No se pudo leer el contenido del archivo.');
        }

        $this->write($relativePath, $fileContents, $resolvedTenant, $disk);

        return [
            'stored_path' => $this->storageManager->path($relativePath, $resolvedTenant),
            'filename' => $safeFilename,
            'mime_type' => $realMime,
            'size_bytes' => $originalSize,
            'original_name' => $file->getClientOriginalName(),
            'metadata' => $metadata,
        ];
    }

    private function write(string $path, string $bytes, Tenant $tenant, string $disk): void
    {
        if (! $this->storageManager->put($path, $bytes, $tenant, $disk)) {
            throw new \RuntimeException('No se pudo guardar el archivo clínico.');
        }
    }

    protected function isOptimizableImage(string $mime): bool
    {
        return extension_loaded('gd')
            && in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true);
    }

    /**
     * Auto-orient via EXIF, resize within max dimension, encode to WebP (or JPEG fallback),
     * and produce a lightweight gallery thumbnail.
     *
     * @return array{
     *     bytes: string,
     *     thumbnail_bytes: string|null,
     *     mime_type: string,
     *     extension: string,
     *     width: int,
     *     height: int
     * }|null
     */
    protected function optimizeImage(string $realPath, string $mime, int $maxDim, int $quality): ?array
    {
        $source = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($realPath),
            'image/png' => @imagecreatefrompng($realPath),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($realPath) : false,
            default => false,
        };

        if (! $source instanceof GdImage) {
            return null;
        }

        try {
            if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
                $source = $this->applyExifOrientation($source, $realPath);
            }

            $main = $this->resizeIfNeeded($source, $maxDim);
            $width = imagesx($main);
            $height = imagesy($main);

            $useWebp = function_exists('imagewebp');
            $targetMime = $useWebp ? 'image/webp' : 'image/jpeg';
            $targetExt = $useWebp ? 'webp' : 'jpg';

            $mainBytes = $this->encodeGdImage($main, $useWebp, $quality);
            if ($mainBytes === null) {
                if ($main !== $source) {
                    imagedestroy($main);
                }

                return null;
            }

            $thumb = $this->resizeIfNeeded($main, self::THUMBNAIL_MAX_DIM);
            $thumbBytes = $this->encodeGdImage($thumb, $useWebp, 76);

            if ($thumb !== $main) {
                imagedestroy($thumb);
            }
            if ($main !== $source) {
                imagedestroy($main);
            }

            return [
                'bytes' => $mainBytes,
                'thumbnail_bytes' => $thumbBytes,
                'mime_type' => $targetMime,
                'extension' => $targetExt,
                'width' => $width,
                'height' => $height,
            ];
        } finally {
            imagedestroy($source);
        }
    }

    protected function applyExifOrientation(GdImage $image, string $realPath): GdImage
    {
        $exif = @exif_read_data($realPath);
        $orientation = (int) ($exif['Orientation'] ?? 1);

        $rotated = match ($orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => false,
        };

        if ($rotated instanceof GdImage) {
            imagedestroy($image);

            return $rotated;
        }

        return $image;
    }

    protected function resizeIfNeeded(GdImage $source, int $maxDim): GdImage
    {
        $srcW = imagesx($source);
        $srcH = imagesy($source);

        if ($srcW <= $maxDim && $srcH <= $maxDim) {
            return $source;
        }

        $ratio = min($maxDim / $srcW, $maxDim / $srcH);
        $dstW = max(1, (int) round($srcW * $ratio));
        $dstH = max(1, (int) round($srcH * $ratio));

        $canvas = imagecreatetruecolor($dstW, $dstH);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 255, 255, 255, 127);
        imagefilledrectangle($canvas, 0, 0, $dstW, $dstH, $transparent);
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);

        return $canvas;
    }

    protected function encodeGdImage(GdImage $image, bool $useWebp, int $quality): ?string
    {
        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        ob_start();
        $ok = $useWebp
            ? @imagewebp($image, null, $quality)
            : @imagejpeg($image, null, $quality);
        $bytes = ob_get_clean();

        if (! $ok || ! is_string($bytes) || $bytes === '') {
            return null;
        }

        return $bytes;
    }

    /**
     * Inspect file signature (magic bytes) using PHP finfo.
     */
    protected function detectRealMimeType(string $realPath): string
    {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = @$finfo->file($realPath);
        if ($mime === false || $mime === '') {
            throw new InvalidArgumentException('No se pudo identificar el tipo de archivo.');
        }

        return $mime;
    }
}
