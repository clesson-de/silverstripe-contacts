/**
 * Crop coordinates use the oriented image dimensions, not CSS/display pixels.
 */
export function cropGeometry(width, height, zoom, centerX = 0.5, centerY = 0.5) {
    if (![width, height, zoom, centerX, centerY].every(Number.isFinite)
        || width <= 0 || height <= 0 || zoom < 1 || zoom > 4) {
        throw new RangeError('Invalid avatar crop geometry');
    }
    const side = Math.min(width, height) / zoom;
    const left = Math.max(0, Math.min(width - side, centerX * width - side / 2));
    const top = Math.max(0, Math.min(height - side, centerY * height - side / 2));
    return {
        left, top, side,
        centerX: (left + side / 2) / width,
        centerY: (top + side / 2) / height,
        crop: { x: left / width, y: top / height, size: side / Math.min(width, height) },
    };
}
