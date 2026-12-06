import { getJson, http, postJson, putJson } from '@/lib/http'
import type { CameraDetails, MediaAttachment } from '@/types/pixelfed'
import type { CameraMode } from '@/types/settings'

export interface MediaCamera {
  id: string
  status_id: string | null
  hidden: boolean
  edited: boolean
  source: CameraDetails | null
  camera: CameraDetails | null
}

export type CameraPatch = { [K in keyof CameraDetails]?: CameraDetails[K] | null } & { reset?: boolean }

export async function uploadMedia(
  file: File,
  onProgress?: (fraction: number) => void,
  fields: Record<string, string> = {},
): Promise<MediaAttachment> {
  const body = new FormData()
  body.append('file', file)
  for (const [key, value] of Object.entries(fields)) {
    body.append(key, value)
  }

  const res = await http.post<MediaAttachment>('/api/v1/media', body, {
    timeout: 0,
    onUploadProgress: (event) => {
      if (onProgress && event.total) {
        onProgress(event.loaded / event.total)
      }
    },
  })
  return res.data
}

export function updateMediaDescription(id: string, description: string): Promise<MediaAttachment> {
  return putJson<MediaAttachment>(`/api/v1/media/${id}`, { description })
}

export function updateMedia(id: string, fields: { description?: string; focus?: string }): Promise<MediaAttachment> {
  return putJson<MediaAttachment>(`/api/v1/media/${id}`, fields)
}

export function fetchMediaCamera(ids: string[]): Promise<{ data: MediaCamera[]; mode: CameraMode }> {
  const query = ids.map((id) => `ids[]=${encodeURIComponent(id)}`).join('&')
  return getJson<{ data: MediaCamera[]; mode: CameraMode }>(`/api/v1.2/media/camera?${query}`)
}

export function readMediaCamera(exif: (string | null)[]): Promise<{ data: (CameraDetails | null)[] }> {
  return postJson<{ data: (CameraDetails | null)[] }>('/api/v1.2/media/camera/read', { exif })
}

export function updateMediaCamera(id: string, patch: CameraPatch): Promise<MediaCamera> {
  return putJson<MediaCamera>(`/api/v1.2/media/${id}/camera`, patch)
}

export function setMediaCameraHidden(ids: string[], hidden: boolean): Promise<{ data: MediaCamera[] }> {
  return putJson<{ data: MediaCamera[] }>('/api/v1.2/media/camera', { ids, hidden })
}
