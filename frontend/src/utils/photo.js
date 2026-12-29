// The API accepts one JPEG or PNG of up to 750 KB. Phone photos are usually larger,
// so each photo is redrawn as a smaller JPEG. This also drops embedded GPS details.
export const MAX_UPLOAD = 750 * 1024
const MAX_SOURCE = 25 * 1024 * 1024
const TYPES = ['image/jpeg', 'image/png', 'image/webp']
const ATTEMPTS = [
  [1600, 0.82],
  [1600, 0.65],
  [1200, 0.65],
  [900, 0.6],
]

export function fitWithin(width, height, edge) {
  const scale = Math.min(1, edge / Math.max(width, height))
  return [Math.max(1, Math.round(width * scale)), Math.max(1, Math.round(height * scale))]
}

function encode(bitmap, edge, quality) {
  const canvas = document.createElement('canvas')
  ;[canvas.width, canvas.height] = fitWithin(bitmap.width, bitmap.height, edge)
  const context = canvas.getContext('2d')
  // JPEG has no transparency, so transparent areas would otherwise turn black.
  context.fillStyle = '#fff'
  context.fillRect(0, 0, canvas.width, canvas.height)
  context.drawImage(bitmap, 0, 0, canvas.width, canvas.height)
  return new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality))
}

/** Returns a JPEG blob that fits the API limit, or throws an Error with a message to show. */
export async function preparePhoto(file) {
  if (!TYPES.includes(file.type)) throw new Error('Choose a JPEG, PNG or WebP photo.')
  if (file.size > MAX_SOURCE) throw new Error('Choose a photo smaller than 25 MB.')
  let bitmap
  try {
    bitmap = await createImageBitmap(file)
  } catch {
    throw new Error('This file could not be read as a photo. Choose another one.')
  }
  try {
    for (const [edge, quality] of ATTEMPTS) {
      const blob = await encode(bitmap, edge, quality)
      if (blob && blob.size <= MAX_UPLOAD) return blob
    }
  } finally {
    bitmap.close()
  }
  throw new Error('This photo could not be made small enough. Choose another one.')
}
