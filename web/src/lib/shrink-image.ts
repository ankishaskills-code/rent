/**
 * Makes a phone photo smaller before upload, without visible quality loss: the long side is cut to 2000 px
 * (the site shows at most 1600 px) and it's saved as a high-quality JPEG (90%). An 8 MB photo becomes ~0.6–1 MB.
 * Photos turned sideways by the camera are put upright. If anything goes wrong, the original file is used.
 */
export const SHRINK_MAX_SIDE = 2000;
export const SHRINK_QUALITY = 0.9;

export async function shrinkImage(file: File, maxSide = SHRINK_MAX_SIDE, quality = SHRINK_QUALITY): Promise<File> {
  if (!/^image\/(jpeg|png|webp)$/.test(file.type) || typeof createImageBitmap !== "function") return file;
  try {
    const bmp = await createImageBitmap(file, { imageOrientation: "from-image" });
    const scale = Math.min(1, maxSide / Math.max(bmp.width, bmp.height));
    // Already small (in pixels and bytes): nothing to gain.
    if (scale === 1 && file.size <= 1_500_000) { bmp.close(); return file; }
    const w = Math.round(bmp.width * scale), h = Math.round(bmp.height * scale);
    const canvas = document.createElement("canvas");
    canvas.width = w; canvas.height = h;
    const ctx = canvas.getContext("2d");
    if (!ctx) { bmp.close(); return file; }
    ctx.fillStyle = "#fff"; // PNGs with see-through parts get a white background
    ctx.fillRect(0, 0, w, h);
    ctx.imageSmoothingEnabled = true;
    ctx.imageSmoothingQuality = "high";
    ctx.drawImage(bmp, 0, 0, w, h);
    bmp.close();
    const blob = await new Promise<Blob | null>((ok) => canvas.toBlob(ok, "image/jpeg", quality));
    if (!blob || blob.size >= file.size) return file;
    return new File([blob], file.name.replace(/\.[^.]+$/, "") + ".jpg", { type: "image/jpeg", lastModified: file.lastModified });
  } catch {
    return file;
  }
}
