/**
 * Client-side clinical image optimizer.
 * Resizes high-resolution phone/camera photos on canvas (preserving EXIF orientation
 * via createImageBitmap) and re-encodes to WebP (fallback JPEG) before upload.
 */
export interface OptimizeImageOptions {
    maxDimension?: number
    quality?: number
}

const OPTIMIZABLE_MIME_TYPES = new Set(['image/jpeg', 'image/png', 'image/webp'])

export async function optimizeImageFile(
    file: File,
    options: OptimizeImageOptions = {},
): Promise<File> {
    if (!OPTIMIZABLE_MIME_TYPES.has(file.type)) {
        return file
    }

    const maxDimension = options.maxDimension ?? 1920
    const quality = options.quality ?? 0.82

    try {
        const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' })
        const srcW = bitmap.width
        const srcH = bitmap.height

        const scale = Math.min(1, maxDimension / Math.max(srcW, srcH))
        const dstW = Math.max(1, Math.round(srcW * scale))
        const dstH = Math.max(1, Math.round(srcH * scale))

        const canvas = document.createElement('canvas')
        canvas.width = dstW
        canvas.height = dstH
        const ctx = canvas.getContext('2d')
        if (!ctx) {
            bitmap.close()
            return file
        }

        ctx.drawImage(bitmap, 0, 0, dstW, dstH)
        bitmap.close()

        const blob = await new Promise<Blob | null>((resolve) => {
            canvas.toBlob((result) => resolve(result), 'image/webp', quality)
        })

        const finalBlob = blob && blob.type === 'image/webp'
            ? blob
            : await new Promise<Blob | null>((resolve) => {
                  canvas.toBlob((result) => resolve(result), 'image/jpeg', quality)
              })

        if (!finalBlob || finalBlob.size >= file.size) {
            return file
        }

        const ext = finalBlob.type === 'image/webp' ? '.webp' : '.jpg'
        const baseName = file.name.replace(/\.[^.]+$/, '')
        return new File([finalBlob], `${baseName}${ext}`, {
            type: finalBlob.type,
            lastModified: file.lastModified,
        })
    } catch {
        return file
    }
}

export async function optimizeImageFiles(
    files: File[],
    options: OptimizeImageOptions = {},
): Promise<File[]> {
    return Promise.all(files.map((file) => optimizeImageFile(file, options)))
}
